<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Models\Review;

/**
 * Avis clients. Autorisé seulement si le client a reçu (commande 'delivered') une variante du produit.
 * Un avis par client et par produit : une nouvelle soumission met à jour note et commentaire.
 * Le commentaire est enregistré tel quel (texte brut) et échappé à l'affichage.
 */
final class ReviewService
{
    public const COMMENT_MAX = 1000;

    public function __construct(private readonly Review $reviews = new Review())
    {
    }

    public function canReview(int $customerId, int $productId): bool
    {
        return $this->reviews->customerReceivedProduct($customerId, $productId);
    }

    /**
     * Pour la fiche produit : le client peut-il noter ce produit, et son avis actuel (pré-remplissage).
     * @return array{can_review:bool, review:?array{rating:int, comment:?string, updated_at:?string}}
     */
    public function forCustomer(int $customerId, int $productId): array
    {
        $review = $this->reviews->findByCustomerAndProduct($customerId, $productId);
        return [
            'can_review' => $this->canReview($customerId, $productId),
            'review' => $review === null ? null : self::present($review),
        ];
    }

    /**
     * Crée ou met à jour l'avis du client.
     * @param array<string, mixed> $input product_id, rating (1 à 5), comment (facultatif, 1000 caractères max)
     * @return array{result:'created'|'updated'|'unchanged', product_id:int, review:array{rating:int, comment:?string, updated_at:?string}}
     * @throws ValidationException 422 (note ou commentaire invalide)
     * @throws HttpException 404 (produit jamais reçu par ce client, ou inexistant)
     */
    public function submit(int $customerId, array $input): array
    {
        $v = Validator::make($input, [
            'product_id' => 'required|int|min:1',
            'rating' => 'required|int|min:1|max:5',
            'comment' => 'string|max:' . self::COMMENT_MAX,
        ]);
        $fields = $v->firstErrors();
        if (isset($fields['rating'])) {
            $fields['rating'] = 'Please choose a rating from 1 to 5.';
        }
        if ($fields !== []) {
            throw new ValidationException($fields);
        }
        $data = $v->validated();
        $productId = (int) $data['product_id'];
        $comment = $data['comment'] === null ? null : (string) $data['comment']; // vide -> null (trim fait par Validator)

        if (!$this->canReview($customerId, $productId)) {
            // Même réponse pour un produit inexistant et un produit jamais reçu
            throw HttpException::notFound('You can only review products from your delivered orders.');
        }
        $result = $this->reviews->upsert($customerId, $productId, (int) $data['rating'], $comment);
        $review = $this->reviews->findByCustomerAndProduct($customerId, $productId);

        return [
            'result' => $result,
            'product_id' => $productId,
            'review' => $review === null ? null : self::present($review),
        ];
    }

    /** @return array{rating:int, comment:?string, updated_at:?string} */
    public static function present(array $review): array
    {
        return ['rating' => $review['rating'], 'comment' => $review['comment'], 'updated_at' => Clock::iso($review['updated_at'])];
    }
}
