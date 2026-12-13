<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Money;
use RuntimeException;

/**
 * PayPal REST v2 (bac à sable gratuit : developer.paypal.com), par cURL, sans SDK ni Composer.
 * Actif seulement si config/config.php contient paypal.client_id et paypal.secret (jamais dans le dépôt).
 * Les cartes Visa / Mastercard passent par le formulaire hébergé de PayPal (bouton "Debit or Credit Card") :
 * aucun numéro de carte n'arrive sur notre serveur.
 */
final class PayPalGateway
{
    private const URLS = ['sandbox' => 'https://api-m.sandbox.paypal.com', 'live' => 'https://api-m.paypal.com'];

    /** @var array<string, mixed> */
    private readonly array $config;
    private ?string $token = null;

    /** @param array<string, mixed>|null $config null = config/config.php, clé "paypal" */
    public function __construct(?array $config = null)
    {
        $config ??= Config::get('paypal', []);
        $this->config = is_array($config) ? $config : [];
    }

    public function enabled(): bool
    {
        return ($this->config['client_id'] ?? '') !== '' && ($this->config['secret'] ?? '') !== '';
    }

    /** Identifiant public (chargement du SDK JavaScript de PayPal). */
    public function clientId(): string
    {
        return (string) ($this->config['client_id'] ?? '');
    }

    /**
     * Crée la commande PayPal du montant exact de notre commande.
     * @return string identifiant de la commande PayPal
     */
    public function createOrder(string $reference, int $amountCents, string $currency): string
    {
        $response = $this->request('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $reference,
                'custom_id' => $reference,
                'description' => "Ultra order {$reference}",
                'amount' => ['currency_code' => $currency, 'value' => Money::fromCents($amountCents)],
            ]],
        ], $reference . '-create');
        $id = $response['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new RuntimeException('PayPal did not return an order id.');
        }
        return $id;
    }

    /**
     * Capture après accord de l'acheteur.
     * @return array{completed:bool, reference:?string, amount:?int, currency:?string}
     */
    public function capture(string $paypalOrderId): array
    {
        if (!preg_match('/^[A-Z0-9]{5,40}$/', $paypalOrderId)) {
            throw new RuntimeException('Invalid PayPal order id.');
        }
        $response = $this->request('POST', "/v2/checkout/orders/{$paypalOrderId}/capture", null, $paypalOrderId . '-capture');
        $unit = $response['purchase_units'][0] ?? [];
        $capture = $unit['payments']['captures'][0] ?? [];
        $value = $capture['amount']['value'] ?? null;
        return [
            'completed' => ($response['status'] ?? '') === 'COMPLETED' && ($capture['status'] ?? '') === 'COMPLETED',
            'reference' => $unit['reference_id'] ?? ($capture['custom_id'] ?? null),
            'amount' => is_string($value) && preg_match('/^\d+(\.\d{1,2})?$/', $value) ? Money::toCents($value) : null,
            'currency' => $capture['amount']['currency_code'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function request(string $method, string $path, ?array $body, ?string $idempotencyKey = null): array
    {
        $headers = ['Content-Type: application/json', 'Authorization: Bearer ' . $this->accessToken()];
        if ($idempotencyKey !== null) {
            $headers[] = 'PayPal-Request-Id: ' . $idempotencyKey; // un nouvel essai ne crée pas de doublon
        }
        [$status, $raw] = $this->http($method, $this->baseUrl() . $path, $headers, $body === null ? '{}' : json_encode($body, JSON_THROW_ON_ERROR));
        $data = json_decode($raw, true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            throw new RuntimeException("PayPal API error ({$status}).");
        }
        return $data;
    }

    private function accessToken(): string
    {
        if ($this->token !== null) {
            return $this->token;
        }
        if (!$this->enabled()) {
            throw new RuntimeException('PayPal is not configured.');
        }
        [$status, $raw] = $this->http('POST', $this->baseUrl() . '/v1/oauth2/token', [
            'Content-Type: application/x-www-form-urlencoded',
            'Authorization: Basic ' . base64_encode($this->config['client_id'] . ':' . $this->config['secret']),
        ], 'grant_type=client_credentials');
        $token = json_decode($raw, true)['access_token'] ?? null;
        if ($status !== 200 || !is_string($token)) {
            throw new RuntimeException("PayPal authentication failed ({$status}).");
        }
        return $this->token = $token;
    }

    /** @return array{0:int, 1:string} statut HTTP, corps */
    private function http(string $method, string $url, array $headers, string $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new RuntimeException('PayPal unreachable: ' . $error);
        }
        return [$status, (string) $raw];
    }

    private function baseUrl(): string
    {
        $override = (string) ($this->config['base_url'] ?? ''); // tests : faux serveur PayPal local
        return rtrim($override !== '' ? $override : self::URLS[$this->config['mode'] ?? 'sandbox'] ?? self::URLS['sandbox'], '/');
    }
}
