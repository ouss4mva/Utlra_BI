<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AdminStats;
use DateTimeImmutable;

/**
 * Tableau de bord admin : commandes du jour (UTC), CA du jour et sur 30 jours en EUR, travail en attente,
 * stock bas (<= 5) et top 5 produits sur 30 jours. L'instant présent est passé en paramètre (tests).
 */
final class AdminDashboardService
{
    public const LOW_STOCK_THRESHOLD = 5;
    private const LOW_STOCK_LIMIT = 20;
    private const TOP_LIMIT = 5;

    public function __construct(private readonly AdminStats $stats = new AdminStats())
    {
    }

    public function stats(DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d') . ' 00:00:00';
        $tomorrow = $now->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        $from30 = $now->modify('-30 days')->format('Y-m-d H:i:s');

        $day = $this->stats->ordersBetween($today, $tomorrow);
        $month = $this->stats->ordersBetween($from30, $tomorrow);
        $eur = static fn (int $cents): array => CatalogService::money($cents, 'EUR');
        $low = $this->stats->lowStock(self::LOW_STOCK_THRESHOLD, self::LOW_STOCK_LIMIT);

        return [
            'date' => $now->format('Y-m-d'),
            'orders_today' => $day['orders'],
            'revenue_today' => $eur($day['revenue_eur']),
            'orders_30_days' => $month['orders'],
            'revenue_30_days' => $eur($month['revenue_eur']),
            'workload' => $this->stats->workload(),
            'low_stock' => ['threshold' => self::LOW_STOCK_THRESHOLD, 'total' => $low['total'], 'items' => $low['items']],
            'top_products' => array_map(static fn (array $p): array => ['product_id' => $p['product_id'], 'name' => $p['name'], 'units' => $p['units'], 'revenue' => $eur($p['revenue_eur'])], $this->stats->topProducts($from30, self::TOP_LIMIT)),
        ];
    }
}
