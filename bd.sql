-- =====================================================================
--  ULTRA : base transactionnelle (OLTP) de l'application e-commerce
--  Marque fictive internationale de vetements.
--
--  Cible      : MySQL 8.x ou MariaDB 10.5+ (InnoDB est le moteur par defaut,
--               aucun moteur n'est donc precise dans ce script).
--  Contenu    : structure uniquement (16 tables), aucune donnee.
--  Utilisation: mysql -u root -p < ultra_oltp.sql
--
--  Ordre de creation (chaque table ne reference que des tables deja creees) :
--    1. Geographie et devises : currencies, countries, cities
--    2. Clients               : customers
--    3. Catalogue             : categories, collections, products,
--                               product_prices, product_variants
--    4. Promotions            : coupons
--    5. Ventes                : orders, order_items, payments, shipments
--    6. Apres-vente           : returns, reviews
--
--  Relations principales :
--    countries 1-N cities 1-N customers 1-N orders 1-N order_items N-1 product_variants
--    product_variants N-1 products N-1 (categories, collections)
--    products 1-N product_prices N-1 currencies
--    orders 1-1 payments, orders 0..1 shipments, orders N-1 coupons (optionnel)
--    order_items 1-N returns ; customers N-N products via reviews
--
--  Conventions :
--    pk = cle primaire, uq_ = unicite, ix_ = index, fk_ = cle etrangere, ck_ = controle.
--    updated_at se met a jour automatiquement : c'est le filigrane du
--    chargement incremental de l'ETL (updated_at > date du dernier chargement).
--    Les montants d'une commande sont dans la devise de la commande ; son taux
--    vers l'EUR est conserve (fx_rate_to_eur) pour convertir sans table d'historique.
--
--  Donnees de reference a charger avant la premiere utilisation (par un script
--  a part) : currencies, countries, cities, categories, collections.
-- =====================================================================

-- Pour repartir de zero, decommenter la ligne suivante :
-- DROP DATABASE IF EXISTS ultra_oltp;

CREATE DATABASE IF NOT EXISTS ultra_oltp
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE ultra_oltp;

-- ---------------------------------------------------------------------
-- 1. GEOGRAPHIE ET DEVISES
-- ---------------------------------------------------------------------

CREATE TABLE currencies (
  currency_code CHAR(3)       NOT NULL,
  name          VARCHAR(50)   NOT NULL,
  symbol        VARCHAR(5)    NOT NULL,
  rate_to_eur   DECIMAL(12,6) NOT NULL COMMENT '1 unite de cette devise = x EUR (taux courant)',
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (currency_code),
  CONSTRAINT ck_currencies_rate CHECK (rate_to_eur > 0)
) COMMENT = 'Devises vendues et taux courant vers l EUR';

CREATE TABLE countries (
  country_id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  iso_code      CHAR(2)       NOT NULL COMMENT 'code ISO 3166-1 alpha-2',
  name          VARCHAR(80)   NOT NULL,
  region        VARCHAR(50)   NOT NULL,
  currency_code CHAR(3)       NOT NULL COMMENT 'devise utilisee dans ce pays',
  PRIMARY KEY (country_id),
  UNIQUE KEY uq_countries_iso (iso_code),
  KEY ix_countries_currency (currency_code),
  CONSTRAINT fk_countries_currency
    FOREIGN KEY (currency_code) REFERENCES currencies (currency_code)
) COMMENT = 'Pays desservis';

CREATE TABLE cities (
  city_id    INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  country_id SMALLINT UNSIGNED NOT NULL,
  name       VARCHAR(80)       NOT NULL,
  latitude   DECIMAL(9,6)      NOT NULL,
  longitude  DECIMAL(9,6)      NOT NULL,
  PRIMARY KEY (city_id),
  UNIQUE KEY uq_cities_country_name (country_id, name),
  CONSTRAINT fk_cities_country
    FOREIGN KEY (country_id) REFERENCES countries (country_id),
  CONSTRAINT ck_cities_latitude  CHECK (latitude  BETWEEN -90  AND 90),
  CONSTRAINT ck_cities_longitude CHECK (longitude BETWEEN -180 AND 180)
) COMMENT = 'Villes avec coordonnees (carte des commandes)';

-- ---------------------------------------------------------------------
-- 2. CLIENTS (et administrateurs de l'application)
-- ---------------------------------------------------------------------

CREATE TABLE customers (
  customer_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  city_id            INT UNSIGNED NOT NULL,
  first_name         VARCHAR(60)  NOT NULL,
  last_name          VARCHAR(60)  NOT NULL,
  email              VARCHAR(150) NOT NULL,
  password_hash      VARCHAR(255) NOT NULL COMMENT 'bcrypt ; ne quitte jamais l OLTP',
  role               ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  phone              VARCHAR(30)  NULL,
  gender             ENUM('F','M','X') NULL,
  birth_date         DATE         NULL,
  loyalty_tier       ENUM('standard','silver','gold') NOT NULL DEFAULT 'standard',
  marketing_opt_in   TINYINT(1)   NOT NULL DEFAULT 0,
  first_utm_source   VARCHAR(100) NULL COMMENT 'source d acquisition a l inscription',
  first_utm_campaign VARCHAR(100) NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_customers_email (email),
  KEY ix_customers_city (city_id),
  KEY ix_customers_updated (updated_at),
  CONSTRAINT fk_customers_city
    FOREIGN KEY (city_id) REFERENCES cities (city_id)
) COMMENT = 'Clients et administrateurs';

-- ---------------------------------------------------------------------
-- 3. CATALOGUE
-- ---------------------------------------------------------------------

CREATE TABLE categories (
  category_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  parent_id   INT UNSIGNED NULL COMMENT 'NULL pour une famille, sinon la famille parente',
  name        VARCHAR(80)  NOT NULL,
  slug        VARCHAR(100) NOT NULL,
  PRIMARY KEY (category_id),
  UNIQUE KEY uq_categories_slug (slug),
  KEY ix_categories_parent (parent_id),
  CONSTRAINT fk_categories_parent
    FOREIGN KEY (parent_id) REFERENCES categories (category_id)
) COMMENT = 'Hierarchie de categories sur deux niveaux';

CREATE TABLE collections (
  collection_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(80)  NOT NULL,
  season        ENUM('SS','AW') NOT NULL COMMENT 'SS printemps-ete, AW automne-hiver',
  season_year   SMALLINT     NOT NULL,
  launch_date   DATE         NOT NULL,
  description   TEXT         NULL,
  PRIMARY KEY (collection_id),
  UNIQUE KEY uq_collections_season (season, season_year),
  CONSTRAINT ck_collections_year CHECK (season_year BETWEEN 2000 AND 2100)
) COMMENT = 'Collections saisonnieres (les lancements a comparer)';

CREATE TABLE products (
  product_id    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  category_id   INT UNSIGNED  NOT NULL,
  collection_id INT UNSIGNED  NOT NULL,
  name          VARCHAR(150)  NOT NULL,
  slug          VARCHAR(180)  NOT NULL,
  description   TEXT          NULL,
  gender        ENUM('women','men','unisex','kids') NOT NULL,
  material      VARCHAR(100)  NULL,
  unit_cost_eur DECIMAL(10,2) NOT NULL COMMENT 'cout de revient en EUR',
  image_url     VARCHAR(255)  NULL,
  is_active     TINYINT(1)    NOT NULL DEFAULT 1,
  created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (product_id),
  UNIQUE KEY uq_products_slug (slug),
  KEY ix_products_category (category_id),
  KEY ix_products_collection (collection_id),
  KEY ix_products_updated (updated_at),
  CONSTRAINT fk_products_category
    FOREIGN KEY (category_id) REFERENCES categories (category_id),
  CONSTRAINT fk_products_collection
    FOREIGN KEY (collection_id) REFERENCES collections (collection_id),
  CONSTRAINT ck_products_cost CHECK (unit_cost_eur >= 0)
) COMMENT = 'Produits (modeles), sans taille ni coloris';

CREATE TABLE product_prices (
  product_id    INT UNSIGNED  NOT NULL,
  currency_code CHAR(3)       NOT NULL,
  price         DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (product_id, currency_code),
  KEY ix_prices_currency (currency_code),
  CONSTRAINT fk_prices_product
    FOREIGN KEY (product_id) REFERENCES products (product_id) ON DELETE CASCADE,
  CONSTRAINT fk_prices_currency
    FOREIGN KEY (currency_code) REFERENCES currencies (currency_code),
  CONSTRAINT ck_prices_price CHECK (price > 0)
) COMMENT = 'Prix catalogue par produit et par devise';

CREATE TABLE product_variants (
  variant_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  sku        VARCHAR(40)  NOT NULL,
  size       VARCHAR(10)  NOT NULL,
  color      VARCHAR(40)  NOT NULL,
  stock_qty  INT          NOT NULL DEFAULT 0,
  is_active  TINYINT(1)   NOT NULL DEFAULT 1,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (variant_id),
  UNIQUE KEY uq_variants_sku (sku),
  UNIQUE KEY uq_variants_product_size_color (product_id, size, color),
  KEY ix_variants_updated (updated_at),
  CONSTRAINT fk_variants_product
    FOREIGN KEY (product_id) REFERENCES products (product_id),
  CONSTRAINT ck_variants_stock CHECK (stock_qty >= 0)
) COMMENT = 'Variantes vendables : un produit par taille et par coloris, avec son stock';

-- ---------------------------------------------------------------------
-- 4. PROMOTIONS
-- ---------------------------------------------------------------------

CREATE TABLE coupons (
  coupon_id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  code             VARCHAR(30)   NOT NULL,
  discount_percent DECIMAL(5,2)  NOT NULL,
  start_date       DATE          NULL,
  end_date         DATE          NULL,
  max_uses         INT           NULL COMMENT 'NULL = illimite',
  times_used       INT           NOT NULL DEFAULT 0,
  utm_campaign     VARCHAR(100)  NULL COMMENT 'campagne marketing associee au code',
  is_active        TINYINT(1)    NOT NULL DEFAULT 1,
  updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (coupon_id),
  UNIQUE KEY uq_coupons_code (code),
  CONSTRAINT ck_coupons_percent CHECK (discount_percent > 0 AND discount_percent <= 100),
  CONSTRAINT ck_coupons_dates   CHECK (start_date IS NULL OR end_date IS NULL OR end_date >= start_date),
  CONSTRAINT ck_coupons_uses    CHECK (times_used >= 0 AND (max_uses IS NULL OR max_uses > 0))
) COMMENT = 'Codes promo en pourcentage';

-- ---------------------------------------------------------------------
-- 5. VENTES
-- ---------------------------------------------------------------------

CREATE TABLE orders (
  order_id         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  customer_id      INT UNSIGNED  NOT NULL,
  coupon_id        INT UNSIGNED  NULL,
  ship_city_id     INT UNSIGNED  NOT NULL,
  currency_code    CHAR(3)       NOT NULL,
  order_datetime   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status           ENUM('pending','paid','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
  fx_rate_to_eur   DECIMAL(12,6) NOT NULL DEFAULT 1 COMMENT 'taux vers l EUR au moment de la commande',
  device           ENUM('desktop','mobile','tablet') NOT NULL DEFAULT 'desktop',
  utm_source       VARCHAR(100)  NULL COMMENT 'derniere visite avant la commande',
  utm_medium       VARCHAR(100)  NULL,
  utm_campaign     VARCHAR(100)  NULL,
  ship_address     VARCHAR(255)  NOT NULL,
  ship_postal_code VARCHAR(20)   NOT NULL,
  shipping_fee     DECIMAL(10,2) NOT NULL DEFAULT 0,
  total_amount     DECIMAL(12,2) NOT NULL COMMENT 'devise de la commande, frais de port inclus',
  created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  KEY ix_orders_customer (customer_id),
  KEY ix_orders_coupon (coupon_id),
  KEY ix_orders_ship_city (ship_city_id),
  KEY ix_orders_currency (currency_code),
  KEY ix_orders_datetime (order_datetime),
  KEY ix_orders_status (status),
  KEY ix_orders_campaign (utm_campaign),
  KEY ix_orders_updated (updated_at),
  CONSTRAINT fk_orders_customer
    FOREIGN KEY (customer_id) REFERENCES customers (customer_id),
  CONSTRAINT fk_orders_coupon
    FOREIGN KEY (coupon_id) REFERENCES coupons (coupon_id),
  CONSTRAINT fk_orders_ship_city
    FOREIGN KEY (ship_city_id) REFERENCES cities (city_id),
  CONSTRAINT fk_orders_currency
    FOREIGN KEY (currency_code) REFERENCES currencies (currency_code),
  CONSTRAINT ck_orders_fx    CHECK (fx_rate_to_eur > 0),
  CONSTRAINT ck_orders_fee   CHECK (shipping_fee >= 0),
  CONSTRAINT ck_orders_total CHECK (total_amount >= 0)
) COMMENT = 'Commandes : une ligne par commande, avec devise, taux EUR et UTM';

CREATE TABLE order_items (
  order_item_id   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_id        INT UNSIGNED  NOT NULL,
  variant_id      INT UNSIGNED  NOT NULL,
  quantity        INT           NOT NULL,
  unit_price      DECIMAL(10,2) NOT NULL COMMENT 'devise de la commande',
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'remise de la ligne, devise de la commande',
  unit_cost_eur   DECIMAL(10,2) NOT NULL COMMENT 'cout de revient au moment de la vente',
  created_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (order_item_id),
  KEY ix_items_order (order_id),
  KEY ix_items_variant (variant_id),
  KEY ix_items_updated (updated_at),
  CONSTRAINT fk_items_order
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
  CONSTRAINT fk_items_variant
    FOREIGN KEY (variant_id) REFERENCES product_variants (variant_id),
  CONSTRAINT ck_items_quantity     CHECK (quantity > 0),
  CONSTRAINT ck_items_unit_price   CHECK (unit_price >= 0),
  CONSTRAINT ck_items_unit_cost    CHECK (unit_cost_eur >= 0),
  CONSTRAINT ck_items_discount     CHECK (discount_amount >= 0 AND discount_amount <= quantity * unit_price)
) COMMENT = 'Lignes de commande : une ligne par variante commandee';

CREATE TABLE payments (
  payment_id INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_id   INT UNSIGNED  NOT NULL,
  method     ENUM('card','paypal','bank_transfer','cash_on_delivery') NOT NULL,
  status     ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  amount     DECIMAL(12,2) NOT NULL,
  paid_at    DATETIME      NULL,
  created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_payments_order (order_id),
  CONSTRAINT fk_payments_order
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
  CONSTRAINT ck_payments_amount  CHECK (amount >= 0),
  CONSTRAINT ck_payments_paid_at CHECK (paid_at IS NULL OR status IN ('paid','refunded'))
) COMMENT = 'Un paiement par commande (simplification assumee)';

CREATE TABLE shipments (
  shipment_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id        INT UNSIGNED NOT NULL,
  carrier         VARCHAR(50)  NOT NULL,
  tracking_number VARCHAR(60)  NULL,
  status          ENUM('preparing','in_transit','delivered','lost') NOT NULL DEFAULT 'preparing',
  shipped_at      DATETIME     NULL,
  delivered_at    DATETIME     NULL,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (shipment_id),
  UNIQUE KEY uq_shipments_order (order_id),
  CONSTRAINT fk_shipments_order
    FOREIGN KEY (order_id) REFERENCES orders (order_id) ON DELETE CASCADE,
  CONSTRAINT ck_shipments_dates
    CHECK (delivered_at IS NULL OR (shipped_at IS NOT NULL AND delivered_at >= shipped_at)),
  CONSTRAINT ck_shipments_delivered CHECK (delivered_at IS NULL OR status = 'delivered')
) COMMENT = 'Expedition d une commande (creee quand la commande passe a shipped)';

-- ---------------------------------------------------------------------
-- 6. APRES-VENTE
-- ---------------------------------------------------------------------

CREATE TABLE returns (
  return_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_item_id INT UNSIGNED  NOT NULL,
  quantity      INT           NOT NULL,
  reason        ENUM('size_too_small','size_too_large','defect','not_as_described','changed_mind','other') NOT NULL,
  status        ENUM('requested','approved','received','refunded','rejected') NOT NULL DEFAULT 'requested',
  refund_amount DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'devise de la commande',
  requested_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  refunded_at   DATETIME      NULL,
  updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (return_id),
  KEY ix_returns_item (order_item_id),
  KEY ix_returns_reason (reason),
  KEY ix_returns_updated (updated_at),
  CONSTRAINT fk_returns_item
    FOREIGN KEY (order_item_id) REFERENCES order_items (order_item_id),
  CONSTRAINT ck_returns_quantity CHECK (quantity > 0),
  CONSTRAINT ck_returns_refund   CHECK (refund_amount >= 0),
  CONSTRAINT ck_returns_refunded CHECK (refunded_at IS NULL OR status = 'refunded')
) COMMENT = 'Retours de lignes de commande, avec motif';

CREATE TABLE reviews (
  review_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  customer_id INT UNSIGNED NOT NULL,
  product_id  INT UNSIGNED NOT NULL,
  rating      TINYINT      NOT NULL,
  comment     TEXT         NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  UNIQUE KEY uq_reviews_customer_product (customer_id, product_id),
  KEY ix_reviews_product (product_id),
  KEY ix_reviews_updated (updated_at),
  CONSTRAINT fk_reviews_customer
    FOREIGN KEY (customer_id) REFERENCES customers (customer_id),
  CONSTRAINT fk_reviews_product
    FOREIGN KEY (product_id) REFERENCES products (product_id),
  CONSTRAINT ck_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) COMMENT = 'Avis clients : un avis par client et par produit';