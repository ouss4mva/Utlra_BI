# Scénario de test : commande, paiement, stock

Ce document suit les critères d'acceptation du prompt 5, un par un. Pour chaque étape : ce qu'on fait, ce qu'on voit à l'écran, et la requête SQL qui le prouve.

## Avant de commencer

- Base `ultra_oltp` avec les données de référence et le catalogue de démonstration (`php scripts/seed_demo_catalog.php`).
- `config/config.php` contient :
  - `shipping` ;
  - `'demo_payments' => true` ;
  - `paypal` avec `client_id` et `secret` vides (paiements simulés). Pour le vrai bac à sable PayPal, voir le §11.
- Frontend compilé, serveur lancé. SQL : phpMyAdmin ou `mysql -u root ultra_oltp`.
- Repères utiles :
  ```sql
  SELECT v.variant_id, p.name, v.color, v.size, v.stock_qty
    FROM product_variants v JOIN products p USING (product_id)
   WHERE p.slug = 'demo-tapered-chino-trousers';
  SELECT code, times_used, max_uses FROM coupons;
  ```

La dernière commande se lit avec :
```sql
SELECT o.order_id, o.status, p.status AS payment, p.paid_at, o.currency_code, o.fx_rate_to_eur, o.device,
       o.utm_source, o.utm_medium, o.utm_campaign, o.shipping_fee, o.total_amount, p.amount
  FROM orders o JOIN payments p USING (order_id)
 ORDER BY o.order_id DESC LIMIT 1;
```

## 1. Client français livré à Paris : commande en EUR

1. S'inscrire avec une ville en France (Paris), ajouter *Tapered Chino Trousers* (59,99 €), ouvrir `/cart`, puis *Checkout*.
   **Écran** : pays *France* et ville *Paris* préremplis. Résumé : *Shipping to France* €4.90, *Total (EUR)* €64.89. Bouton *Place order · €64.89*.
2. Moyen *Card*, *Simulation result* = *Approved*, saisir l'adresse et le code postal, *Place order*.
   **Écran** : page *Thank you for your order*, numéro `ULT-000123`, *Order status: Paid*, *Payment: Card · Paid*, adresse, total (EUR).
   **SQL** (requête ci-dessus) : `paid | paid | <date> | EUR | 1.000000`.

## 2. Livraison à Londres : commande en GBP, même si le panier était en EUR

1. Panier affiché en EUR. Sur `/checkout`, choisir *United Kingdom* puis *London*.
   **Écran** : le résumé passe en £, avec la note « Your order is charged in GBP, the currency of United Kingdom. Your cart was shown in EUR. ».
2. Commander.
   **SQL** :
   ```sql
   SELECT currency_code, fx_rate_to_eur, ship_city_id FROM orders ORDER BY order_id DESC LIMIT 1;  -- GBP | 1.170000 | 13
   SELECT unit_price FROM order_items WHERE order_id = <id>;                                       -- prix GBP (ex. 51.99)
   ```

## 3. Carte approuvée : statuts, stock, code, coût, appareil

Avec le code WELCOME10 dans le panier, noter d'abord le stock de la variante et `times_used`, puis commander en *Card / Approved*.

| Vérification | SQL | Attendu |
|---|---|---|
| Statuts | requête de la dernière commande | `paid`, `paid`, `paid_at` renseigné |
| Stock | `SELECT stock_qty FROM product_variants WHERE variant_id = <id>;` | diminué de la quantité commandée |
| Code | `SELECT times_used FROM coupons WHERE code = 'WELCOME10';` | +1 |
| Coût | `SELECT quantity, unit_price, discount_amount, unit_cost_eur FROM order_items WHERE order_id = <id>;` | `unit_cost_eur` = `products.unit_cost_eur` ; `discount_amount` = remise de la ligne |
| Appareil | colonne `device` | `desktop` depuis un ordinateur ; `mobile` depuis un téléphone (ou F12 → mode appareil iPhone, puis recharger) |
| Total | `SELECT o.total_amount, o.shipping_fee + SUM(oi.quantity*oi.unit_price - oi.discount_amount) FROM orders o JOIN order_items oi USING(order_id) WHERE o.order_id = <id>;` | les deux valeurs égales |

## 4. Attribution UTM

1. Nouvelle session : ouvrir `/?utm_source=tiktok&utm_medium=paid_social&utm_campaign=aw26_launch`, se connecter, commander.
   **SQL** : `utm_source, utm_medium, utm_campaign` = `tiktok | paid_social | aw26_launch`.
2. Nouvelle session **sans** UTM, avec le code AW26LAUNCH. Le code ne vaut que du 2026-10-02 au 2026-10-16 ; pour le tester aujourd'hui :
   ```sql
   UPDATE coupons SET start_date = CURDATE() - INTERVAL 1 DAY, end_date = CURDATE() + INTERVAL 1 DAY WHERE code = 'AW26LAUNCH';
   ```
   Appliquer AW26LAUNCH dans le panier, commander.
   **SQL** : `coupon | promo_code | aw26_launch`.
   Remettre les dates d'origine :
   ```sql
   UPDATE coupons SET start_date = '2026-10-02', end_date = '2026-10-16' WHERE code = 'AW26LAUNCH';
   ```

## 5. Paiement refusé

*Card*, *Simulation result* = *Declined*, *Place order*.
- **Écran** : on reste sur `/checkout`, avec le message « Payment declined, order ULT-000124 was cancelled ». Le badge du panier n'a pas changé : le panier est conservé.
- **SQL** :
  ```sql
  SELECT o.status, p.status, p.paid_at FROM orders o JOIN payments p USING(order_id) WHERE o.order_id = 124;  -- cancelled | failed | NULL
  ```
  Le stock de la variante et `times_used` du code sont revenus à leur valeur d'avant. La commande annulée reste en base.
- Choisir ensuite *Approved* et recommander : la commande passe (un nouveau jeton a été donné).

## 6. Virement ou paiement à la livraison

Moyen *Bank transfer* ou *Cash on delivery*.
- **Écran** : confirmation avec *Order status: Pending*. Pour un virement, la référence à indiquer est le numéro ULT-…
- **SQL** : `pending | pending | NULL` ; le stock est décrémenté ; le panier est vidé.

## 7. Double clic sur *Place order*

Double-cliquer vite, ou cliquer puis recharger.
- **Écran** : une seule page de confirmation.
- **SQL** : `SELECT COUNT(*) FROM orders WHERE customer_id = <id>;` n'augmente que de 1.

Par l'API : renvoyer deux fois le même `checkout_nonce`. La seconde réponse est `200` avec `"duplicate": true` et le même `order_id`.

## 8. Manque de stock

1. Mettre 3 articles d'une variante dans le panier, ouvrir `/checkout`.
2. Dans un autre onglet SQL : `UPDATE product_variants SET stock_qty = 2 WHERE variant_id = <id>;`.
3. *Place order*.
   - **Écran** : « Not enough stock for Pleated Midi Skirt (Black, XS): only 2 left. » ; le résumé liste le problème et le bouton est désactivé.
   - **SQL** : `SELECT COUNT(*) FROM orders;` et `SELECT COUNT(*) FROM order_items;` inchangés ; stock toujours 2.

## 9. Prix modifié entre l'affichage et la validation

1. Ouvrir `/checkout` (total affiché, par exemple €93.90).
2. `UPDATE product_prices SET price = 95.00 WHERE product_id = <id> AND currency_code = 'EUR';`.
3. *Place order*.
   - **Écran** : « Prices have changed. Please review your order and confirm again. ». Le résumé se met à jour avec le nouveau total.
   - **SQL** : aucune nouvelle ligne dans `orders`.
4. Cliquer de nouveau : la commande est créée au nouveau prix.

Remettre le prix d'origine après le test.

## 10. Commande d'un autre client

Connecté en tant que client B, ouvrir `/orders/<id d'une commande de A>/confirmation`.
- **Écran** : *Page not found*.
- Par l'API : `GET /api/v1/orders/<id>` → `404 {"ok":false,"error":"Order not found"}`, exactement comme pour un identifiant inexistant.

## 11. Données de carte et vrai bac à sable PayPal

- Simulation : la page ne contient aucun champ de carte. Seule la liste *Simulation result* apparaît, et seulement si `demo_payments` vaut `true`. Aucune colonne du schéma ne peut recevoir une carte.
- Avec des clés PayPal sandbox dans `config/config.php` :
  - la liste disparaît ;
  - *Card* ou *PayPal* puis *Place order* : la commande est réservée (`pending`, stock décrémenté) et les boutons PayPal apparaissent ;
  - payer avec un compte acheteur sandbox, ou *Debit or Credit Card* avec une carte Visa ou Mastercard de test (developer.paypal.com → *Testing Tools* → *Card Testing*) ;
  - **SQL** : `paid | paid` ; dans le tableau de bord sandbox, la transaction porte la référence `ULT-…`.
  - Fermer la fenêtre PayPal : « Payment declined, order ULT-… was cancelled », stock rendu.

## 12. Outils de contrôle

```bash
php scripts/check_integrity.php
```
Après les commandes ci-dessus, attendu : `OK` sur chaque ligne, « No violation. », code de sortie 0. Pour voir un échec :
```sql
UPDATE orders SET total_amount = total_amount + 1 WHERE order_id = <id>;
```
puis relancer : la ligne « Order total differs… » vaut 1, et le code de sortie est 1. Annuler la modification ensuite.

```bash
php scripts/test_oversell.php
```
Attendu : une commande créée, l'autre processus refusé (« Oversell Test Tee (Black, M) is out of stock. »), stock final 0, « RESULT: no oversell ». Les données de test sont supprimées ensuite ; `--keep` les garde.

## 13. Aucun SQL hors de app/Models

```bash
grep -rnE "\b(SELECT|INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM)\b" app/Services app/Controllers app/Core scripts
```
Attendu : aucune ligne.
