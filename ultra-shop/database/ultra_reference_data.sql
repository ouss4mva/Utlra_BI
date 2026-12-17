-- =====================================================================
--  ULTRA : données de référence de la base ultra_oltp
--
--  À charger après ultra_oltp.sql (structure) :
--    mysql -u root --default-character-set=utf8mb4 < database/ultra_reference_data.sql
--
--  Contenu : currencies, countries, cities, categories (5 familles,
--  11 sous-catégories), collections (SS25 à AW26) et coupons.
--  Rejouable : chaque ligne a un identifiant fixe, une seconde exécution
--  met à jour les valeurs (INSERT ... ON DUPLICATE KEY UPDATE).
--  Aucun client, produit ni commande : le catalogue vient du générateur
--  de données (ou de scripts/seed_demo_catalog.php pour une démonstration).
-- =====================================================================

USE ultra_oltp;

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- 1. Devises (symbol contient le code : l'affichage utilise Money::format)
--    rate_to_eur : 1 unité de la devise = x EUR
-- ---------------------------------------------------------------------
INSERT INTO currencies (currency_code, name, symbol, rate_to_eur) VALUES
  ('EUR', 'Euro',           'EUR', 1.000000),
  ('GBP', 'Pound sterling', 'GBP', 1.170000),
  ('USD', 'US dollar',      'USD', 0.920000),
  ('MAD', 'Moroccan dirham','MAD', 0.092000)
ON DUPLICATE KEY UPDATE name = VALUES(name), symbol = VALUES(symbol), rate_to_eur = VALUES(rate_to_eur);

-- ---------------------------------------------------------------------
-- 2. Pays desservis (6)
-- ---------------------------------------------------------------------
INSERT INTO countries (country_id, iso_code, name, region, currency_code) VALUES
  (1, 'FR', 'France',         'Europe',        'EUR'),
  (2, 'DE', 'Germany',        'Europe',        'EUR'),
  (3, 'ES', 'Spain',          'Europe',        'EUR'),
  (4, 'GB', 'United Kingdom', 'Europe',        'GBP'),
  (5, 'US', 'United States',  'North America', 'USD'),
  (6, 'MA', 'Morocco',        'Africa',        'MAD')
ON DUPLICATE KEY UPDATE iso_code = VALUES(iso_code), name = VALUES(name),
  region = VALUES(region), currency_code = VALUES(currency_code);

-- ---------------------------------------------------------------------
-- 3. Villes (4 par pays, coordonnées pour la carte des commandes)
-- ---------------------------------------------------------------------
INSERT INTO cities (city_id, country_id, name, latitude, longitude) VALUES
  ( 1, 1, 'Paris',        48.856600,    2.352200),
  ( 2, 1, 'Lyon',         45.764000,    4.835700),
  ( 3, 1, 'Marseille',    43.296500,    5.369800),
  ( 4, 1, 'Lille',        50.629200,    3.057300),
  ( 5, 2, 'Berlin',       52.520000,   13.405000),
  ( 6, 2, 'Hamburg',      53.551100,    9.993700),
  ( 7, 2, 'Munich',       48.135100,   11.582000),
  ( 8, 2, 'Cologne',      50.937500,    6.960300),
  ( 9, 3, 'Madrid',       40.416800,   -3.703800),
  (10, 3, 'Barcelona',    41.387400,    2.168600),
  (11, 3, 'Valencia',     39.469900,   -0.376300),
  (12, 3, 'Seville',      37.389100,   -5.984500),
  (13, 4, 'London',       51.507200,   -0.127600),
  (14, 4, 'Manchester',   53.480800,   -2.242600),
  (15, 4, 'Birmingham',   52.486200,   -1.890400),
  (16, 4, 'Edinburgh',    55.953300,   -3.188300),
  (17, 5, 'New York',     40.712800,  -74.006000),
  (18, 5, 'Los Angeles',  34.052200, -118.243700),
  (19, 5, 'Chicago',      41.878100,  -87.629800),
  (20, 5, 'Miami',        25.761700,  -80.191800),
  (21, 6, 'Casablanca',   33.573100,   -7.589800),
  (22, 6, 'Rabat',        34.020900,   -6.841600),
  (23, 6, 'Marrakech',    31.629500,   -7.981100),
  (24, 6, 'Tangier',      35.759500,   -5.834000)
ON DUPLICATE KEY UPDATE country_id = VALUES(country_id), name = VALUES(name),
  latitude = VALUES(latitude), longitude = VALUES(longitude);

-- ---------------------------------------------------------------------
-- 4. Catégories : 5 familles (parent_id NULL), puis 11 sous-catégories
-- ---------------------------------------------------------------------
INSERT INTO categories (category_id, parent_id, name, slug) VALUES
  ( 1, NULL, 'Tops',        'tops'),
  ( 2, NULL, 'Bottoms',     'bottoms'),
  ( 3, NULL, 'Outerwear',   'outerwear'),
  ( 4, NULL, 'Footwear',    'footwear'),
  ( 5, NULL, 'Accessories', 'accessories')
ON DUPLICATE KEY UPDATE parent_id = VALUES(parent_id), name = VALUES(name), slug = VALUES(slug);

INSERT INTO categories (category_id, parent_id, name, slug) VALUES
  ( 6, 1, 'T-shirts',  't-shirts'),
  ( 7, 1, 'Shirts',    'shirts'),
  ( 8, 1, 'Knitwear',  'knitwear'),
  ( 9, 2, 'Jeans',     'jeans'),
  (10, 2, 'Trousers',  'trousers'),
  (11, 2, 'Skirts',    'skirts'),
  (12, 3, 'Jackets',   'jackets'),
  (13, 3, 'Coats',     'coats'),
  (14, 4, 'Sneakers',  'sneakers'),
  (15, 5, 'Bags',      'bags'),
  (16, 5, 'Hats',      'hats')
ON DUPLICATE KEY UPDATE parent_id = VALUES(parent_id), name = VALUES(name), slug = VALUES(slug);

-- ---------------------------------------------------------------------
-- 5. Collections saisonnières (la courante = la plus récente déjà lancée)
-- ---------------------------------------------------------------------
INSERT INTO collections (collection_id, name, season, season_year, launch_date, description) VALUES
  (1, 'Spring-Summer 2025', 'SS', 2025, '2025-02-20', 'Light fabrics and bright colours for the warm season.'),
  (2, 'Autumn-Winter 2025', 'AW', 2025, '2025-09-04', 'Warm layers, wool and denim for the cold months.'),
  (3, 'Spring-Summer 2026', 'SS', 2026, '2026-02-19', 'Linen, cotton and relaxed cuts.'),
  (4, 'Autumn-Winter 2026', 'AW', 2026, '2026-10-02', 'The new winter collection: outerwear, knitwear and selvedge denim.')
ON DUPLICATE KEY UPDATE name = VALUES(name), season = VALUES(season), season_year = VALUES(season_year),
  launch_date = VALUES(launch_date), description = VALUES(description);

-- ---------------------------------------------------------------------
-- 6. Codes promo (times_used ne change qu'à la commande)
-- ---------------------------------------------------------------------
INSERT INTO coupons (coupon_id, code, discount_percent, start_date, end_date, max_uses, times_used, utm_campaign, is_active) VALUES
  (1, 'WELCOME10',  10.00, NULL,         NULL,         NULL, 0, NULL,         1),
  (2, 'AW26LAUNCH', 20.00, '2026-10-02', '2026-10-16', NULL, 0, 'aw26_launch', 1)
ON DUPLICATE KEY UPDATE code = VALUES(code), discount_percent = VALUES(discount_percent),
  start_date = VALUES(start_date), end_date = VALUES(end_date), max_uses = VALUES(max_uses),
  utm_campaign = VALUES(utm_campaign), is_active = VALUES(is_active);
