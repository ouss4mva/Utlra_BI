<?php

declare(strict_types=1);

/**
 * Espace client (provisoire).
 * @var array<string, mixed> $user      profil public
 * @var string               $currency
 * @var array|null           $utmFirst
 * @var array|null           $utmLast
 */

$utmText = static fn (?array $utm): string => $utm === null
    ? '—'
    : implode(' / ', array_map(static fn ($v): string => $v ?? '-', [$utm['source'], $utm['medium'], $utm['campaign']]));

?>
<section>
    <h1>My account</h1>
    <p class="lead">Hello, <?= e($user['first_name']) ?>.</p>

    <div class="panel">
        <h2>Profile</h2>
        <dl class="details">
            <dt>Name</dt><dd><?= e($user['first_name'] . ' ' . $user['last_name']) ?></dd>
            <dt>Email</dt><dd><?= e($user['email']) ?></dd>
            <dt>City</dt><dd><?= e(($user['city_name'] ?? '') . ', ' . ($user['country_name'] ?? '')) ?></dd>
            <dt>Shopping currency</dt><dd><?= e($currency) ?></dd>
            <dt>Membership</dt><dd><?= e(ucfirst((string) $user['loyalty_tier'])) ?><?= $user['role'] === 'admin' ? ' · administrator' : '' ?></dd>
        </dl>
    </div>

    <div class="panel">
        <h2>Orders, returns and reviews</h2>
        <p class="muted">Coming soon.</p>
    </div>

    <div class="panel">
        <h2>Visit attribution <span class="hint">(provisional, for testing)</span></h2>
        <dl class="details">
            <dt>First visit (source / medium / campaign)</dt><dd><?= e($utmText($utmFirst)) ?></dd>
            <dt>Last visit (source / medium / campaign)</dt><dd><?= e($utmText($utmLast)) ?></dd>
        </dl>
    </div>
</section>
