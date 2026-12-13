# Scénario de test : panier, codes promo, frais de port

Ce document suit les critères d'acceptation du prompt 4, un par un.

## Avant de commencer

- Base `ultra_oltp` avec les données de référence (`database/ultra_reference_data.sql`) et le catalogue de démonstration (`php scripts/seed_demo_catalog.php`).
- `config/config.php` contient la section `shipping` (copiée de `config.example.php`).
- Frontend compilé, serveur lancé. Remplacer `$B` par l'URL de base (`http://localhost:8000` ou `http://localhost/ultra-shop`).
- Fenêtre de navigation privée pour partir d'une session vide.

Pour les appels curl, garder un fichier de cookies et un jeton CSRF :
```bash
T=$(curl -s -c jar -b jar $B/api/v1/csrf | python -c "import sys,json;print(json.load(sys.stdin)['data']['token'])")
H=(-c jar -b jar -H "X-CSRF-Token: $T" -H "Content-Type: application/json")
```
Les identifiants de variantes se lisent dans la fiche produit (`$B/api/v1/products/demo-tapered-chino-trousers`, champ `variant_id` de chaque taille).

## 0. Tests automatiques

```bash
php tests/run.php        # attendu : "94/94 tests passed", code de sortie 0
```
Ils couvrent :
- Money (aller-retour centimes ↔ texte) ;
- DiscountAllocator : somme exacte sur 500 paniers, 10 % sur [1999, 2999, 1] = [200, 300, 0], remise de 100 %, aucune ligne au-dessus de son montant ;
- codes promo : inactif, expiré, pas encore actif, `max_uses` atteint, dates nulles, fenêtre de AW26LAUNCH ;
- frais de port : juste sous le seuil et au seuil, pour chaque pays ;
- validation des quantités.

## 1. Ajouter au panier

1. Ouvrir `/products/demo-tapered-chino-trousers` et cliquer *Add to cart* sans choisir de taille.
   Attendu : « Please select a colour and a size. ».
2. Choisir une taille, *Qty* 2, *Add to cart*.
   Attendu : « Added to your cart. View cart » ; le badge *Cart* de l'en-tête affiche 2.
3. Ajouter encore 1 de la même taille : une seule ligne, quantité 3 (les quantités se cumulent).
4. `/products/demo-quilted-puffer-jacket` : bouton désactivé (*Sold out*). Par l'API, la variante épuisée est refusée :
   ```bash
   curl -s "${H[@]}" -d '{"variant_id":<id veste>,"quantity":1}' $B/api/v1/cart/items   # 422, "This size is sold out."
   ```

## 2. Quantités invalides → 422, CSRF → 419

```bash
curl -s "${H[@]}" -d '{"variant_id":<id>,"quantity":0}'   $B/api/v1/cart/items -w '\n%{http_code}\n'   # 422, fields.quantity
curl -s "${H[@]}" -d '{"variant_id":<id>,"quantity":11}'  $B/api/v1/cart/items -w '\n%{http_code}\n'   # 422
curl -s "${H[@]}" -d '{"variant_id":<id>,"quantity":1.5}' $B/api/v1/cart/items -w '\n%{http_code}\n'   # 422
curl -s "${H[@]}" -d '{"variant_id":<id>,"quantity":"abc"}' $B/api/v1/cart/items -w '\n%{http_code}\n' # 422
curl -s -c jar -b jar -H "Content-Type: application/json" -d '{"variant_id":<id>,"quantity":1}' \
     $B/api/v1/cart/items -w '\n%{http_code}\n'                                                         # 419 (pas de jeton)
curl -s -c jar -b jar -X DELETE $B/api/v1/cart -w '\n%{http_code}\n'                                    # 419
```
Autres limites :
- `PUT /cart/items/<id>` avec `{"quantity":0}` retire la ligne ;
- `PUT` sur une variante absente du panier → 404 ;
- au-delà de 10 pour une même variante, la quantité est plafonnée à 10 avec un avertissement ;
- une 21e variante différente est refusée (422).

## 3. Stock, variante désactivée, prix manquant

Choisir une taille du manteau (*Wool Blend Overcoat*) qui a 2 pièces en stock (en base : `SELECT variant_id, size, color, stock_qty FROM product_variants WHERE sku LIKE 'DEMO-12-%';`).
1. Ajouter 3 manteaux de cette taille.
   Attendu : quantité 2 et l'avertissement « Only 2 left of Wool Blend Overcoat (…): quantity updated. ».
   C'est le seul endroit où un stock exact apparaît.
2. `UPDATE product_variants SET stock_qty = 1 WHERE variant_id = <id>;` puis recharger `/cart`.
   Attendu : quantité 1 et « Only 1 left… ».
3. `UPDATE product_variants SET is_active = 0 WHERE variant_id = <id>;` puis recharger.
   Attendu : la ligne disparaît, avec « An item in your cart is no longer available and was removed. ».
4. Supprimer le prix GBP d'un produit du panier, puis passer en GBP.
   Attendu : la ligne disparaît, avec « … is not sold in GBP and was removed from your cart. ».

Remettre les valeurs d'origine après le test.

## 4. Codes promo

| Action | Attendu |
|---|---|
| Saisir `welcome10` (ou ` WELCOME 10 `) | Accepté : ligne *Discount (WELCOME10)* à −10 % du sous-total |
| Saisir `NOPE` | Refusé : « This code is not valid. » (même message pour toute erreur, on ne dit pas si le code existe) |
| Saisir `AW26LAUNCH` aujourd'hui | Refusé : sa fenêtre est du 2026-10-02 au 2026-10-16 |
| 11e code essayé en moins de 10 minutes | 429 « Too many codes tried… » avec l'en-tête `Retry-After` |

AW26LAUNCH avant le 2026-10-02 et après le 2026-10-16 : ces bornes sont vérifiées par `php tests/run.php` (dates injectées : 2026-10-01 refusé, 2026-10-02 et 2026-10-16 acceptés, 2026-10-17 refusé). Pour le voir dans l'interface, déplacer temporairement la fenêtre autour d'aujourd'hui :
```sql
UPDATE coupons SET start_date = CURDATE() + INTERVAL 1 DAY, end_date = CURDATE() + INTERVAL 15 DAY WHERE code = 'AW26LAUNCH';  -- refusé (pas encore)
UPDATE coupons SET start_date = CURDATE() - INTERVAL 1 DAY, end_date = CURDATE() + INTERVAL 1 DAY  WHERE code = 'AW26LAUNCH';  -- accepté (-20 %)
UPDATE coupons SET start_date = '2026-10-02', end_date = '2026-10-16' WHERE code = 'AW26LAUNCH';                              -- valeurs d'origine
```

Code devenu invalide :
1. Appliquer WELCOME10, puis `UPDATE coupons SET is_active = 0 WHERE code = 'WELCOME10';`, puis recharger `/cart`.
   Attendu : le code est retiré, avec « The code WELCOME10 is no longer valid and was removed. ».
2. Remettre `is_active = 1`.

## 5. Changement de devise : le code reste

Avec WELCOME10 appliqué, choisir GBP dans l'en-tête.
- Attendu : prix en £ et remise de 10 % recalculée en £ ; la ligne *Code WELCOME10 applied* est toujours là.
- Revenir en EUR : idem.

## 6. Frais de port

Créer (ou utiliser) un client dont la ville est en France, se connecter, garder EUR.

| Panier (après remise) | Attendu |
|---|---|
| 1 × Tapered Chino Trousers (59,99 €) | *Estimated shipping to France* €4.90, « Add €0.01 more for free shipping. », *Estimated total* €64.89 |
| Sous-total à 60,00 € exactement | *Free*, total €60.00 |
| Même client, devise USD | *Shipping: Calculated at checkout*, *Total (excl. shipping)* |
| Visiteur non connecté | *Calculated at checkout* |

Pour obtenir 60,00 € exactement : `UPDATE product_prices SET price = 60.00 WHERE product_id = <chino> AND currency_code = 'EUR';`, puis remettre 59.99.

La remise compte : 60,00 € − 10 % = 54,00 € → la livraison redevient payante (4,90 €).

Autres pays (même règle, client du pays et devise du pays) :
- DE et ES : 5,90 €, offerte dès 60 € ;
- GB : 4,99 £, offerte dès 55 £ ;
- US : 7,99 $, offerte dès 70 $.

Contrôle de l'invariant dans `GET /api/v1/cart` :
- `total = subtotal − discount + fee` (fee = 0 quand `shipping.status` vaut `at_checkout`) ;
- la somme des `lines[].discount` est égale à `discount`.

## 7. Le panier survit au rechargement et à la connexion

1. En visiteur, ajouter un article : le badge affiche 1.
2. Recharger la page (F5) : le badge affiche toujours 1. Le nombre vient de la session, sans requête SQL.
3. Se connecter : le badge affiche toujours 1, et `/cart` montre la même ligne. Le code promo saisi avant la connexion est aussi conservé.
4. Se déconnecter : la session est détruite, le panier est vide (badge masqué).

## 8. Panier vide, Checkout

- Retirer la dernière ligne (*Remove*) ou *Clear cart* : « Your cart is empty. » et le bouton *Continue shopping* vers `/shop`.
- Avec des articles, le bouton *Checkout* est visible mais désactivé (« Checkout opens soon. »), car la commande arrive au prompt 5.

## 9. Contenu de la session

Le fichier de session PHP (dossier `session.save_path`, par exemple `C:\xampp\tmp\sess_<id>`) contient uniquement :
- `_csrf_token`, et `customer_id` si le client est connecté ;
- `currency`, si une devise a été choisie ;
- `cart|a:N:{i:<variant_id>;i:<quantité>;…}` ;
- `cart_coupon` : le code seul ;
- `coupon_attempts` : les horodatages des essais.

Aucun prix, nom ni stock.
