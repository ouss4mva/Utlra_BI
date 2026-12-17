# Dictionnaire de données : `ultra_oltp`

Base transactionnelle d'Ultra Shop : 16 tables, MySQL 8 ou MariaDB 10.4+, InnoDB, `utf8mb4`. La structure de référence est `ultra_oltp.sql` (ce document la décrit, il ne la modifie pas).

Ce dictionnaire sert surtout à l'ETL Pentaho : pour chaque colonne, son sens, son unité, qui l'écrit et quand.

## Conventions

- **Dates** : `DATETIME` en **UTC** (PHP et la session MySQL sont réglés sur UTC). `DATE` = jour calendaire, sans heure.
- **Montants** : `DECIMAL`, jamais de flottant. L'application calcule en centimes entiers (`Money`).
  - Les montants d'une commande (`orders`, `order_items`, `payments`, `returns`) sont dans la **devise de la commande** (`orders.currency_code`).
  - Les coûts (`unit_cost_eur`) sont toujours en **EUR**.
  - Conversion vers l'EUR : `montant × orders.fx_rate_to_eur` (taux figé à la commande).
- **`updated_at`** : mis à jour **par la base** (`ON UPDATE CURRENT_TIMESTAMP`), jamais par l'application. C'est le **filigrane** du chargement incrémental : `WHERE updated_at > :dernier_chargement`. Index `ix_*_updated` sur les grosses tables.
  - Tables **sans** `updated_at` : `countries`, `cities`, `categories`, `collections`, `product_prices`. Elles sont petites : **rechargement complet** à chaque exécution.
  - `product_prices` mérite l'attention : un changement de prix par l'admin ne touche pas `products.updated_at` (le prix est dans une autre table). D'où le rechargement complet.
- **Aucune suppression physique** par l'application (sauf le panier, qui est en session). Un produit, une variante ou un code promo se **désactive** (`is_active = 0`). L'ETL n'a donc pas à détecter de suppressions.
- `created_at` : posé par la base à l'insertion, jamais modifié.
- Préfixes : `uq_` unicité, `ix_` index, `fk_` clé étrangère, `ck_` contrôle (CHECK).

## Vue d'ensemble

```
currencies 1─N countries 1─N cities 1─N customers 1─N orders 1─N order_items N─1 product_variants N─1 products
                                   └──────────────── orders.ship_city_id      products N─1 categories (2 niveaux)
products 1─N product_prices N─1 currencies                                      products N─1 collections
orders 1─1 payments · orders 0..1 shipments · orders N─0..1 coupons
order_items 1─N returns · customers N─N products via reviews
```

| Groupe | Tables | Écrites par |
|---|---|---|
| Référence | currencies, countries, cities, categories | `database/ultra_reference_data.sql` (aucun écran) |
| Clients | customers | inscription, profil, `create_admin.php` |
| Catalogue | collections, products, product_prices, product_variants | admin ; le stock aussi par les commandes et les retours |
| Promotions | coupons | admin ; `times_used` par les commandes |
| Ventes | orders, order_items, payments, shipments | commande client, paiement, admin |
| Après-vente | returns, reviews | client (demande, avis), admin (statuts de retour) |

---

## 1. Géographie et devises

### `currencies` — devises vendues

| Colonne | Type | Null | Description |
|---|---|---|---|
| `currency_code` | CHAR(3) | non | **PK**. Code ISO 4217 : `EUR`, `GBP`, `USD`, `MAD` (dirham marocain). |
| `name` | VARCHAR(50) | non | Nom affiché. |
| `symbol` | VARCHAR(5) | non | `€`, `£`, `$`. |
| `rate_to_eur` | DECIMAL(12,6) | non | Taux **courant** : 1 unité = x EUR. > 0. Copié dans `orders.fx_rate_to_eur` à chaque commande. |
| `updated_at` | DATETIME | non | Filigrane. |

### `countries` — pays desservis

| Colonne | Type | Null | Description |
|---|---|---|---|
| `country_id` | SMALLINT UNSIGNED | non | **PK**. |
| `iso_code` | CHAR(2) | non | ISO 3166-1 alpha-2, unique (`FR`, `GB`, `US`, …). |
| `name` | VARCHAR(80) | non | Nom anglais. |
| `region` | VARCHAR(50) | non | Région commerciale (Europe, North America, Africa). |
| `currency_code` | CHAR(3) | non | **FK** `currencies`. Devise dans laquelle le pays achète. |

### `cities` — villes (carte des commandes)

| Colonne | Type | Null | Description |
|---|---|---|---|
| `city_id` | INT UNSIGNED | non | **PK**. |
| `country_id` | SMALLINT UNSIGNED | non | **FK** `countries`. Unique avec `name`. |
| `name` | VARCHAR(80) | non | Nom de la ville. |
| `latitude` | DECIMAL(9,6) | non | −90 à 90. |
| `longitude` | DECIMAL(9,6) | non | −180 à 180. |

## 2. Clients

### `customers` — clients et administrateurs

| Colonne | Type | Null | Description |
|---|---|---|---|
| `customer_id` | INT UNSIGNED | non | **PK**. |
| `city_id` | INT UNSIGNED | non | **FK** `cities`. Ville de résidence ; le pays et la devise en découlent. |
| `first_name`, `last_name` | VARCHAR(60) | non | Nom. |
| `email` | VARCHAR(150) | non | Unique (collation insensible à la casse). Ne change pas après l'inscription. |
| `password_hash` | VARCHAR(255) | non | bcrypt. **Ne quitte jamais l'OLTP** : à exclure de l'extraction. |
| `role` | ENUM | non | `customer` (défaut) ou `admin`. `admin` n'est posé que par `scripts/create_admin.php`. À filtrer : un admin n'est pas un client. |
| `phone` | VARCHAR(30) | oui | Facultatif. |
| `gender` | ENUM('F','M','X') | oui | Facultatif. |
| `birth_date` | DATE | oui | Facultatif ; 18 ans au moins. |
| `loyalty_tier` | ENUM | non | `standard` (défaut), `silver`, `gold`. Non modifiable par le client ; aucun écran ne le change. Calculé par le générateur de données (`docs/DATA_GENERATOR.md`) à partir du montant net des commandes livrées, en EUR, hors frais de port : `silver` dès 600 €, `gold` dès 2 000 €. |
| `marketing_opt_in` | TINYINT(1) | non | 1 = accepte les e-mails marketing. |
| `first_utm_source`, `first_utm_campaign` | VARCHAR(100) | oui | UTM de la **première visite** (cookie de 90 jours, attribution d'acquisition), posés à l'inscription, jamais modifiés. |
| `created_at` | DATETIME | non | Date d'inscription. |
| `updated_at` | DATETIME | non | Filigrane (profil, mot de passe). |

## 3. Catalogue

### `categories` — hiérarchie à deux niveaux

| Colonne | Type | Null | Description |
|---|---|---|---|
| `category_id` | INT UNSIGNED | non | **PK**. |
| `parent_id` | INT UNSIGNED | oui | **FK** `categories`. NULL = famille (niveau 1) ; sinon sous-catégorie (niveau 2). Un produit est toujours rattaché à une sous-catégorie (feuille). |
| `name` | VARCHAR(80) | non | Nom affiché. |
| `slug` | VARCHAR(100) | non | Unique ; utilisé dans les URL (`/shop?category=jeans`). |

### `collections` — collections saisonnières

| Colonne | Type | Null | Description |
|---|---|---|---|
| `collection_id` | INT UNSIGNED | non | **PK**. |
| `name` | VARCHAR(80) | non | Nom commercial ; modifiable. |
| `season` | ENUM('SS','AW') | non | Printemps-été / automne-hiver. Unique avec `season_year`. |
| `season_year` | SMALLINT | non | 2000 à 2100. |
| `launch_date` | DATE | non | Date de lancement : l'axe de comparaison des lancements. |
| `description` | TEXT | oui | Texte de l'accueil. |

Règles applicatives : `season`, `season_year` et `launch_date` sont **figés dès qu'un produit est rattaché** (les analyses par saison restent justes). Pas de suppression ni de désactivation. La collection « courante » de l'accueil est la plus récente déjà lancée qui a un produit actif (calculée, non stockée).

### `products` — modèles (sans taille ni coloris)

| Colonne | Type | Null | Description |
|---|---|---|---|
| `product_id` | INT UNSIGNED | non | **PK**. |
| `category_id` | INT UNSIGNED | non | **FK** `categories` (sous-catégorie). |
| `collection_id` | INT UNSIGNED | non | **FK** `collections`. |
| `name` | VARCHAR(150) | non | Nom affiché. |
| `slug` | VARCHAR(180) | non | Unique. Généré depuis le nom à la création, **jamais modifié** ensuite (URL stables). |
| `description` | TEXT | oui | |
| `gender` | ENUM | non | `women`, `men`, `unisex`, `kids`. |
| `material` | VARCHAR(100) | oui | Matière. |
| `unit_cost_eur` | DECIMAL(10,2) | non | Coût de revient **courant**, en EUR, ≥ 0. Copié dans `order_items.unit_cost_eur` à la vente : la marge historique utilise la copie. |
| `image_url` | VARCHAR(255) | oui | Adresse `http(s)://` ou chemin `/…` (autres schémas refusés). |
| `is_active` | TINYINT(1) | non | 1 = en vente. Un produit créé par l'admin est inactif ; il ne s'active qu'avec ses 3 prix et une variante active. |
| `created_at` | DATETIME | non | |
| `updated_at` | DATETIME | non | Filigrane (ne bouge pas quand seul un prix change). |

### `product_prices` — prix catalogue par devise

| Colonne | Type | Null | Description |
|---|---|---|---|
| `product_id` | INT UNSIGNED | non | **PK** avec `currency_code`. **FK** `products`. |
| `currency_code` | CHAR(3) | non | **FK** `currencies`. |
| `price` | DECIMAL(10,2) | non | Prix TTC courant dans cette devise, > 0. Copié dans `order_items.unit_price` à la vente. |

Prix fixés par devise (pas de conversion) : chaque produit actif a ses 3 prix (contrôlé par `check_integrity.php`). Pas d'historique de prix dans l'OLTP : l'historique se lit dans `order_items`.

### `product_variants` — unités vendables (taille × coloris)

| Colonne | Type | Null | Description |
|---|---|---|---|
| `variant_id` | INT UNSIGNED | non | **PK**. |
| `product_id` | INT UNSIGNED | non | **FK** `products`. Unique avec `size` et `color`. |
| `sku` | VARCHAR(40) | non | Unique, en majuscules. |
| `size` | VARCHAR(10) | non | `XS`…`XXL`, tailles numériques… |
| `color` | VARCHAR(40) | non | |
| `stock_qty` | INT | non | Stock disponible, ≥ 0. Diminue à la commande, revient à l'annulation et à la réception d'un retour (sauf motif `defect`), change par ajustement admin. |
| `is_active` | TINYINT(1) | non | 1 = vendable. |
| `created_at` | DATETIME | non | |
| `updated_at` | DATETIME | non | Filigrane (chaque mouvement de stock le déplace). |

Il n'y a pas de table de mouvements de stock : le **motif** d'un ajustement admin (`restock`, `inventory_correction`, `damaged`, `other`) n'est que dans le journal d'audit (`storage/logs/admin_audit.log`).

## 4. Promotions

### `coupons` — codes promo en pourcentage

| Colonne | Type | Null | Description |
|---|---|---|---|
| `coupon_id` | INT UNSIGNED | non | **PK**. |
| `code` | VARCHAR(30) | non | Unique, majuscules. Figé dès la première utilisation. |
| `discount_percent` | DECIMAL(5,2) | non | 0 < x ≤ 100. Remise sur les articles (pas sur les frais de port). |
| `start_date`, `end_date` | DATE | oui | Validité (bornes incluses) ; NULL = sans limite. `end_date ≥ start_date`. |
| `max_uses` | INT | oui | NULL = illimité ; sinon > 0 et ≥ `times_used`. |
| `times_used` | INT | non | Nombre de commandes **non annulées** qui utilisent le code. +1 à la commande, −1 à l'annulation. |
| `utm_campaign` | VARCHAR(100) | oui | Campagne marketing du code : obligatoire pour un code créé par l'admin, figée dès la première utilisation. NULL pour d'anciens codes. Permet de relier un code à `orders.utm_campaign`. |
| `is_active` | TINYINT(1) | non | 0 = refusé au panier. |
| `updated_at` | DATETIME | non | Filigrane (`times_used` le déplace). |

## 5. Ventes

### `orders` — une ligne par commande

| Colonne | Type | Null | Description |
|---|---|---|---|
| `order_id` | INT UNSIGNED | non | **PK**. Affiché `ULT-000123`. |
| `customer_id` | INT UNSIGNED | non | **FK** `customers`. |
| `coupon_id` | INT UNSIGNED | oui | **FK** `coupons`. NULL = sans code. |
| `ship_city_id` | INT UNSIGNED | non | **FK** `cities`. Ville de **livraison** (peut différer de la ville du client). |
| `currency_code` | CHAR(3) | non | **FK** `currencies`. Devise du pays de livraison. |
| `order_datetime` | DATETIME | non | Date de la commande (UTC). Axe temps des ventes. |
| `status` | ENUM | non | Voir « Statuts ». |
| `fx_rate_to_eur` | DECIMAL(12,6) | non | Taux vers l'EUR **figé** à la commande. |
| `device` | ENUM | non | `desktop`, `mobile`, `tablet`, déduit du User-Agent. |
| `utm_source`, `utm_medium`, `utm_campaign` | VARCHAR(100) | oui | UTM de la **dernière visite avec UTM** dans la session (attribution au dernier contact). Minuscules, `a-z 0-9 . - _`. |
| `ship_address` | VARCHAR(255) | non | Adresse saisie (donnée personnelle : ne pas charger dans l'entrepôt). |
| `ship_postal_code` | VARCHAR(20) | non | |
| `shipping_fee` | DECIMAL(10,2) | non | Frais de port, devise de la commande, ≥ 0 (0 au-delà du seuil de livraison offerte). |
| `total_amount` | DECIMAL(12,2) | non | Σ(`quantity × unit_price − discount_amount`) + `shipping_fee`. Devise de la commande. |
| `created_at` | DATETIME | non | |
| `updated_at` | DATETIME | non | Filigrane (chaque changement de statut). |

### `order_items` — lignes de commande

| Colonne | Type | Null | Description |
|---|---|---|---|
| `order_item_id` | INT UNSIGNED | non | **PK**. |
| `order_id` | INT UNSIGNED | non | **FK** `orders`. |
| `variant_id` | INT UNSIGNED | non | **FK** `product_variants`. Une ligne par variante. |
| `quantity` | INT | non | > 0. |
| `unit_price` | DECIMAL(10,2) | non | Prix unitaire **au moment de la vente**, devise de la commande. |
| `discount_amount` | DECIMAL(10,2) | non | Part de la remise du code sur la ligne (répartie au centime près, la somme des lignes = remise totale). 0 ≤ x ≤ `quantity × unit_price`. |
| `unit_cost_eur` | DECIMAL(10,2) | non | Coût de revient **au moment de la vente**, EUR. |
| `created_at`, `updated_at` | DATETIME | non | Lignes jamais modifiées après création. |

Mesures dérivées : CA net de la ligne = `quantity × unit_price − discount_amount` ; en EUR, × `orders.fx_rate_to_eur` ; marge EUR = CA net EUR − `quantity × unit_cost_eur`.

### `payments` — un paiement par commande

| Colonne | Type | Null | Description |
|---|---|---|---|
| `payment_id` | INT UNSIGNED | non | **PK**. |
| `order_id` | INT UNSIGNED | non | **FK** `orders`, unique. |
| `method` | ENUM | non | `card`, `paypal` (confirmés en ligne), `bank_transfer`, `cash_on_delivery` (encaissés hors ligne, marqués payés par l'admin). |
| `status` | ENUM | non | Voir « Statuts ». |
| `amount` | DECIMAL(12,2) | non | = `orders.total_amount`. |
| `paid_at` | DATETIME | oui | Date d'encaissement. Seulement si `paid` ou `refunded` ; **conservée** au remboursement. |
| `created_at`, `updated_at` | DATETIME | non | |

Aucun numéro de carte n'est enregistré nulle part. L'identifiant de capture PayPal n'est pas stocké.

### `shipments` — expédition (0 ou 1 par commande)

| Colonne | Type | Null | Description |
|---|---|---|---|
| `shipment_id` | INT UNSIGNED | non | **PK**. |
| `order_id` | INT UNSIGNED | non | **FK** `orders`, unique. Créée quand l'admin expédie. |
| `carrier` | VARCHAR(50) | non | Transporteur, choisi dans la liste `shipping.carriers` de la configuration. |
| `tracking_number` | VARCHAR(60) | oui | 6 à 40 lettres ou chiffres, en majuscules. |
| `status` | ENUM | non | `preparing`, `in_transit`, `delivered`, `lost`. L'application crée en `in_transit` puis passe à `delivered` ; `preparing` et `lost` ne sont pas utilisés par les écrans. |
| `shipped_at` | DATETIME | oui | Date d'expédition. |
| `delivered_at` | DATETIME | oui | Date de livraison, ≥ `shipped_at`. Point de départ du délai de retour (30 jours). |
| `updated_at` | DATETIME | non | Filigrane. |

Délai de livraison = `delivered_at − shipped_at` ; délai de traitement = `shipped_at − orders.order_datetime`.

## 6. Après-vente

### `returns` — retours de lignes de commande

| Colonne | Type | Null | Description |
|---|---|---|---|
| `return_id` | INT UNSIGNED | non | **PK**. |
| `order_item_id` | INT UNSIGNED | non | **FK** `order_items`. Plusieurs retours possibles par ligne, dans la limite de la quantité. |
| `quantity` | INT | non | > 0. |
| `reason` | ENUM | non | `size_too_small`, `size_too_large`, `defect`, `not_as_described`, `changed_mind`, `other`. |
| `status` | ENUM | non | Voir « Statuts ». |
| `refund_amount` | DECIMAL(10,2) | non | Montant à rembourser, devise de la commande, **fixé à la demande** et jamais modifié. Frais de port non remboursés. |
| `requested_at` | DATETIME | non | Date de la demande (≤ livraison + 30 jours). |
| `refunded_at` | DATETIME | oui | Seulement si `refunded`. |
| `updated_at` | DATETIME | non | Filigrane. |

Le remboursement d'un retour ne change pas `payments.status` (qui reste `paid`) : le montant remboursé se lit dans `returns`.

### `reviews` — avis

| Colonne | Type | Null | Description |
|---|---|---|---|
| `review_id` | INT UNSIGNED | non | **PK**. |
| `customer_id` | INT UNSIGNED | non | **FK** `customers`. Unique avec `product_id` : un avis par client et par produit (une nouvelle soumission le met à jour). |
| `product_id` | INT UNSIGNED | non | **FK** `products`. Le client doit avoir reçu le produit (commande `delivered`). |
| `rating` | TINYINT | non | 1 à 5. |
| `comment` | TEXT | oui | 1000 caractères au plus. |
| `created_at`, `updated_at` | DATETIME | non | |

---

## Statuts et transitions

### Commande (`orders.status`) et paiement (`payments.status`)

```
           mark_paid (virement, livraison)           ship                  deliver
 pending ─────────────────────────────────► paid ─────────────► shipped ─────────────► delivered
   │  carte / PayPal confirmé en ligne ───────►│
   │                                           │
   └──────────── cancel ───────► cancelled ◄───┘ cancel
```

| Transition | Qui | Effets |
|---|---|---|
| (création) `pending` | client | paiement `pending`, stock décrémenté, `coupons.times_used + 1` |
| `pending → paid` | PayPal ou simulateur (carte, PayPal) ; admin *mark_paid* (virement, paiement à la livraison) | paiement `paid`, `paid_at` |
| `paid → shipped` | admin *ship* | ligne `shipments` (`in_transit`, `shipped_at`) |
| `shipped → delivered` | admin *deliver* | `shipments.status = delivered`, `delivered_at ≥ shipped_at` |
| `pending → cancelled` | client (virement / livraison non réglés), paiement refusé, admin | paiement `failed`, stock rendu, `times_used − 1` |
| `paid → cancelled` | admin | paiement `refunded` (`paid_at` conservé), stock rendu, `times_used − 1` |

`shipped`, `delivered` et `cancelled` ne s'annulent pas. Un paiement à la livraison est marqué payé **avant** l'expédition (choix validé).

| `payments.status` | Sens |
|---|---|
| `pending` | en attente (fenêtre PayPal ouverte, virement non reçu, paiement à la livraison) |
| `paid` | encaissé |
| `failed` | refusé, ou commande annulée avant paiement |
| `refunded` | commande payée puis annulée (remboursement total) |

### Retour (`returns.status`)

```
requested ──approve──► approved ──receive──► received ──refund──► refunded
    └──────reject────► rejected
```

- `received` : le stock remonte de `quantity`, **sauf** motif `defect`.
- `refunded` : `refunded_at` posé ; `refund_amount` inchangé.
- `rejected` et `refunded` sont finaux. Un retour rejeté libère la quantité (le client peut redemander).

## Pour l'ETL

- **Incrémental** sur `updated_at` : customers, products, product_variants, coupons, orders, order_items, payments, shipments, returns, reviews, currencies.
- **Complet** : countries, cities, categories, collections, product_prices.
- **À exclure** : `customers.password_hash` ; données personnelles directes (`email`, `phone`, `ship_address`) selon la politique de l'entrepôt.
- **À filtrer** : `customers.role = 'admin'` ; commandes `cancelled` pour le CA (à garder pour les taux d'annulation).
- **Cohérence avant chargement** : `php scripts/check_integrity.php` (code de sortie 1 en cas de violation).
