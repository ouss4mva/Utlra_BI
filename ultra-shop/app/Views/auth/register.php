<?php

declare(strict_types=1);

/**
 * Formulaire d'inscription.
 * @var list<array{iso_code:string, name:string}>  $countries
 * @var list<array{id:int, name:string}>           $cities   villes du pays déjà choisi
 * @var array<string, mixed>                       $old      saisie précédente (sans mots de passe)
 * @var array<string, string>                      $errors   champ => message
 */

$val = static fn (string $key): string => is_scalar($old[$key] ?? null) ? (string) $old[$key] : '';
$err = static fn (string $key): string => isset($errors[$key])
    ? '<p class="field-error" id="' . e($key) . '-error">' . e($errors[$key]) . '</p>'
    : '';
$invalid = static fn (string $key): string => isset($errors[$key])
    ? ' aria-invalid="true" aria-describedby="' . e($key) . '-error"'
    : '';
$selectedCountry = strtoupper($val('country'));

?>
<section class="form-page">
    <h1>Create your account</h1>
    <p class="muted">Already have an account? <a href="<?= e(url('/login')) ?>">Sign in</a></p>

    <?php if ($errors !== []): ?>
        <div class="flash flash-error" role="alert">Please correct the highlighted fields.</div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/register')) ?>" class="form" novalidate>
        <?= csrf_field() ?>

        <div class="form-row">
            <div class="field">
                <label for="first_name">First name</label>
                <input id="first_name" name="first_name" maxlength="60" required autocomplete="given-name"
                       value="<?= e($val('first_name')) ?>"<?= $invalid('first_name') ?>>
                <?= $err('first_name') ?>
            </div>
            <div class="field">
                <label for="last_name">Last name</label>
                <input id="last_name" name="last_name" maxlength="60" required autocomplete="family-name"
                       value="<?= e($val('last_name')) ?>"<?= $invalid('last_name') ?>>
                <?= $err('last_name') ?>
            </div>
        </div>

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" maxlength="150" required autocomplete="email"
                   value="<?= e($val('email')) ?>"<?= $invalid('email') ?>>
            <?= $err('email') ?>
        </div>

        <div class="form-row">
            <div class="field">
                <label for="password">Password <span class="hint">(8 characters minimum)</span></label>
                <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password"<?= $invalid('password') ?>>
                <?= $err('password') ?>
            </div>
            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" required
                       autocomplete="new-password"<?= $invalid('password_confirmation') ?>>
                <?= $err('password_confirmation') ?>
            </div>
        </div>

        <div class="form-row">
            <div class="field">
                <label for="country">Country</label>
                <select id="country" name="country" required data-country-select<?= $invalid('country') ?>>
                    <option value="">Select a country</option>
                    <?php foreach ($countries as $country): ?>
                        <option value="<?= e($country['iso_code']) ?>"<?= $country['iso_code'] === $selectedCountry ? ' selected' : '' ?>>
                            <?= e($country['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $err('country') ?>
            </div>
            <div class="field">
                <label for="city">City</label>
                <select id="city" name="city" required data-city-select data-selected="<?= e($val('city')) ?>"<?= $invalid('city') ?>>
                    <option value=""><?= $cities === [] ? 'Select a country first' : 'Select a city' ?></option>
                    <?php foreach ($cities as $city): ?>
                        <option value="<?= e($city['id']) ?>"<?= (string) $city['id'] === $val('city') ? ' selected' : '' ?>>
                            <?= e($city['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= $err('city') ?>
            </div>
        </div>

        <div class="form-row">
            <div class="field">
                <label for="gender">Gender <span class="hint">(optional)</span></label>
                <select id="gender" name="gender"<?= $invalid('gender') ?>>
                    <option value="">Prefer not to say</option>
                    <?php foreach (['F' => 'Female', 'M' => 'Male', 'X' => 'Non-binary / other'] as $code => $label): ?>
                        <option value="<?= e($code) ?>"<?= $val('gender') === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $err('gender') ?>
            </div>
            <div class="field">
                <label for="birth_date">Date of birth <span class="hint">(optional, 18+)</span></label>
                <input id="birth_date" name="birth_date" type="date" value="<?= e($val('birth_date')) ?>"
                       max="<?= e(date('Y-m-d', strtotime('-18 years'))) ?>"<?= $invalid('birth_date') ?>>
                <?= $err('birth_date') ?>
            </div>
        </div>

        <div class="field field-check">
            <input id="marketing_opt_in" name="marketing_opt_in" type="checkbox" value="1"<?= $val('marketing_opt_in') !== '' ? ' checked' : '' ?>>
            <label for="marketing_opt_in">Send me news and offers from Ultra</label>
        </div>

        <button type="submit" class="button">Create account</button>
    </form>
</section>
