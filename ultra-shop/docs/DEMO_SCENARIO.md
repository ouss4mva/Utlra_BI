# Scénario de démonstration : d'une campagne marketing à l'entrepôt

Dix étapes, environ 15 minutes. On suit **une** cliente, arrivée par une campagne, jusqu'au remboursement d'un retour, et on montre à chaque étape la trace laissée dans `ultra_oltp`, celle que l'ETL chargera.

## Préparation (avant la séance)

1. Base créée, données de référence et catalogue de démonstration chargés (voir le [README](../README.md)), frontend compilé, serveur lancé.
2. Un administrateur : `php scripts/create_admin.php`.
3. Deux fenêtres de navigateur : une **normale** (la cliente) et une **privée** (l'admin).
4. Un client SQL ouvert sur `ultra_oltp`, avec :
   ```sql
   SET time_zone = '+00:00';
   SET @t0 = UTC_TIMESTAMP();   -- début de la démo : sert de « dernier chargement » à l'étape 10
   ```
5. Dans la fenêtre admin, **Coupons → New** : code `DEMO15`, 15 %, campagne `demo_launch`.

Dans les requêtes, remplacer `<o>` par le numéro de la commande créée à l'étape 4 (sans `ULT-` ni zéros).

---

## 1. Arrivée par une campagne

Fenêtre cliente : ouvrir
```
http://localhost:8000/?utm_source=instagram&utm_medium=social&utm_campaign=demo_launch
```
**À montrer** : l'accueil présente la collection courante. Rien n'est écrit en base à ce stade : les UTM sont gardés dans un cookie (première visite, 90 jours) et dans la session (dernière visite).

## 2. Inscription

**Create account** : pays *United Kingdom*, ville *London*.
```sql
SELECT customer_id, email, role, city_id, first_utm_source, first_utm_campaign, created_at
FROM customers ORDER BY customer_id DESC LIMIT 1;
-- role = customer ; first_utm_source = instagram ; first_utm_campaign = demo_launch
```
**À montrer** : la source d'acquisition est enregistrée une fois pour toutes. `password_hash` est un hash bcrypt (`$2y$…`), jamais affiché ailleurs.

## 3. Catalogue et panier

Boutique → filtre *Jeans*, taille *M* → fiche produit → ajouter 2 articles. Panier : code `DEMO15`.
**À montrer** : les prix sont en **£** (devise du pays de la cliente), la remise de 15 % est appliquée aux articles, pas aux frais de port.
```sql
SELECT p.name, pp.currency_code, pp.price FROM products p JOIN product_prices pp USING (product_id)
WHERE p.slug = 'demo-slim-selvedge-jeans';
-- 3 prix fixés par devise : pas de conversion à la volée
```

## 4. Commande par virement

**Checkout** → adresse de livraison → *Bank transfer* → **Place order**.
```sql
SELECT order_id, status, currency_code, fx_rate_to_eur, device, utm_source, utm_campaign,
       shipping_fee, total_amount, coupon_id
FROM orders ORDER BY order_id DESC LIMIT 1;
-- pending ; GBP ; taux figé ; utm_campaign = demo_launch ; coupon_id = DEMO15

SELECT variant_id, quantity, unit_price, discount_amount, unit_cost_eur FROM order_items WHERE order_id = <o>;
SELECT method, status, amount, paid_at FROM payments WHERE order_id = <o>;   -- bank_transfer | pending | NULL
SELECT times_used FROM coupons WHERE code = 'DEMO15';                       -- 1
```
**À montrer** : tout ce qu'il faut pour l'analyse est figé dans la commande (prix, remise par ligne, coût de revient, taux de change, appareil, campagne). Le stock a baissé de 2.

## 5. L'admin encaisse le virement

Fenêtre admin → **Orders** → la commande. Seules *Mark as paid* et *Cancel* sont proposées. **Mark as paid**.
```sql
SELECT o.status, p.status, p.paid_at FROM orders o JOIN payments p USING (order_id) WHERE o.order_id = <o>;
-- paid | paid | maintenant
```
**À montrer** : une commande carte ou PayPal ne propose pas *Mark as paid* (le paiement est confirmé en ligne).

## 6. Expédition

**Ship** : transporteur *Royal Mail*, suivi `RM123456789GB`.
```sql
SELECT carrier, tracking_number, status, shipped_at FROM shipments WHERE order_id = <o>;
-- Royal Mail | RM123456789GB | in_transit | maintenant
```
**À montrer** : refaire *Ship* depuis un autre onglet resté ouvert → refus 409 « This action is not possible on a shipped order. ». Une seule expédition existe (`UNIQUE order_id`, et verrou `FOR UPDATE`).

## 7. Livraison

**Mark as delivered**.
```sql
SELECT o.status, s.status, s.shipped_at, s.delivered_at,
       TIMESTAMPDIFF(SECOND, s.shipped_at, s.delivered_at) AS delai_s
FROM orders o JOIN shipments s USING (order_id) WHERE o.order_id = <o>;
-- delivered | delivered | délai ≥ 0
```

## 8. Retour et avis côté cliente

Fenêtre cliente → **My orders** → la commande → **Return** 1 article, motif *Size too small*. Puis un **avis** 4 étoiles.
```sql
SELECT return_id, quantity, reason, status, refund_amount, requested_at FROM returns ORDER BY return_id DESC LIMIT 1;
-- requested ; refund_amount = net de la ligne / 2 (au centime, sans flottant)
SELECT rating, comment FROM reviews ORDER BY review_id DESC LIMIT 1;
```
**À montrer** : le remboursement est calculé et figé à la demande ; les frais de port ne sont pas remboursés.

## 9. Traitement du retour par l'admin

**Returns** → *Approve* → *Mark as received* → *Mark as refunded*.
```sql
SELECT r.status, r.refund_amount, r.refunded_at, v.stock_qty, p.status AS paiement
FROM returns r
JOIN order_items i USING (order_item_id)
JOIN product_variants v USING (variant_id)
JOIN payments p ON p.order_id = i.order_id
WHERE r.return_id = <r>;
-- refunded | montant inchangé | refunded_at renseigné | stock +1 | paiement toujours paid
```
**À montrer** : l'article revient en stock (il ne serait pas revenu avec le motif *defect*). Chaque action est tracée :
```
type storage\logs\admin_audit.log
```
une ligne JSON par action (admin, avant, après), sans aucune donnée personnelle.

## 10. Ce que l'ETL voit

Le chargement incrémental lit `updated_at > dernier chargement`. Depuis le début de la démo :
```sql
SELECT 'customers' t, COUNT(*) n FROM customers WHERE updated_at > @t0
UNION ALL SELECT 'orders',      COUNT(*) FROM orders      WHERE updated_at > @t0
UNION ALL SELECT 'order_items', COUNT(*) FROM order_items WHERE updated_at > @t0
UNION ALL SELECT 'payments',    COUNT(*) FROM payments    WHERE updated_at > @t0
UNION ALL SELECT 'shipments',   COUNT(*) FROM shipments   WHERE updated_at > @t0
UNION ALL SELECT 'returns',     COUNT(*) FROM returns     WHERE updated_at > @t0
UNION ALL SELECT 'reviews',     COUNT(*) FROM reviews     WHERE updated_at > @t0
UNION ALL SELECT 'variants',    COUNT(*) FROM product_variants WHERE updated_at > @t0
UNION ALL SELECT 'coupons',     COUNT(*) FROM coupons     WHERE updated_at > @t0;
```
La vente telle que l'entrepôt la calculera, en EUR :
```sql
SELECT o.order_id, o.utm_campaign, co.code,
       ROUND(SUM(i.quantity * i.unit_price - i.discount_amount) * o.fx_rate_to_eur, 2) AS ca_net_eur,
       ROUND(SUM(i.quantity * i.unit_cost_eur), 2)                                     AS cout_eur,
       (SELECT ROUND(SUM(r.refund_amount) * o.fx_rate_to_eur, 2)
          FROM returns r JOIN order_items ri USING (order_item_id)
         WHERE ri.order_id = o.order_id AND r.status = 'refunded')                     AS rembourse_eur
FROM orders o JOIN order_items i USING (order_id) LEFT JOIN coupons co USING (coupon_id)
WHERE o.order_id = <o>
GROUP BY o.order_id;
```
Et la cohérence avant chargement :
```
php scripts/check_integrity.php
```
**À montrer** : `No violation`. Code de sortie 0 : l'ETL peut charger.

---

**Message de fin** : chaque clic de la démo a laissé une trace datée, en UTC, dans la bonne devise avec son taux vers l'EUR, reliée à sa campagne. C'est ce qui permettra de comparer les lancements de collection, l'efficacité des campagnes et le coût des retours dans l'entrepôt.
