# Scénario de test : espace client (profil, commandes, retours, avis)

Ce document suit les critères d'acceptation du prompt 6, un par un. Pour chaque étape : ce qu'on fait, ce qu'on voit à l'écran, et la requête SQL qui le prouve.

## Avant de commencer

- Base `ultra_oltp` avec les données de référence et le catalogue de démonstration (`php scripts/seed_demo_catalog.php`).
- `config/config.php` contient `'returns' => ['window_days' => 30]` (copié de `config.example.php`), `'demo_payments' => true` et `paypal` vide.
- Frontend compilé (`npm run build`), serveur lancé. SQL : phpMyAdmin ou `mysql -u root ultra_oltp`.
- **Fuseau.** L'application travaille en UTC. Dans le client SQL, commencer chaque session par :
  ```sql
  SET time_zone = '+00:00';
  ```
  Les requêtes ci-dessous utilisent `UTC_TIMESTAMP()`, juste dans tous les cas.
- **Code promo de test à 33 %.** Avec les prix en ,99 et le code à 10 %, le net d'une ligne de 2 articles tombe toujours sur un nombre pair de centimes. Ce code donne un net impair :
  ```sql
  INSERT INTO coupons (code, discount_percent, is_active) VALUES ('ODD33', 33.00, 1);
  ```
- **Livraison simulée.** L'admin (expédition, livraison) arrive au prompt 7. En attendant, on marque une commande livrée « il y a N jours » ainsi (remplacer `<id>` et `N`) :
  ```sql
  SET @o = <id>, @days = N;
  UPDATE payments SET status = 'paid', paid_at = UTC_TIMESTAMP() - INTERVAL (@days + 3) DAY WHERE order_id = @o AND status = 'pending';
  UPDATE orders SET status = 'delivered' WHERE order_id = @o;
  INSERT INTO shipments (order_id, carrier, tracking_number, status, shipped_at, delivered_at)
  VALUES (@o, 'Colissimo', CONCAT('TRK', @o), 'delivered', UTC_TIMESTAMP() - INTERVAL (@days + 2) DAY, UTC_TIMESTAMP() - INTERVAL @days DAY);
  ```
- **Appels d'API à la main** (pour envoyer des champs que l'interface n'envoie pas). Ouvrir la console du navigateur (F12) sur une page du site, connecté, puis :
  ```js
  const base = '';  // '/ultra-shop' sous XAMPP
  const call = async (method, path, body) => {
      const t = (await (await fetch(base + '/api/v1/csrf')).json()).data.token;
      const r = await fetch(base + '/api/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': t }, body: body && JSON.stringify(body) });
      return [r.status, await r.json()];
  };
  ```

## 0. Préparation

1. `php scripts/check.php`.
   **Écran** : `Timezone : PHP UTC, MySQL session +00:00, drift 0s`.
2. Créer le client **Ann** (ville *Paris*), puis passer 4 commandes, avec *Shipping to France* :
   - **A** : 2 × *Essential Cotton Tee* (19,99 €, Black, L) avec le code `ODD33`, *Bank transfer*. Total 31,69 € = 39,98 − 13,19 + 4,90.
   - **B** : 1 × *Striped Breton Tee*, *Bank transfer*.
   - **C** : 1 × *Oxford Button-Down Shirt*, *Card*, *Approved*.
   - **D** : 1 × *Merino Crew Sweater*, *Bank transfer*.
3. Marquer **A** livrée il y a 1 jour, et **D** livrée il y a 31 jours (bloc SQL ci-dessus).
4. Dans une autre fenêtre de navigation privée, créer le client **Bob** (ville *London*) et passer une commande **E** (1 tee, virement), marquée livrée il y a 1 jour.

Repères :
```sql
SELECT o.order_id, cu.first_name, o.status, p.method, p.status AS payment, o.ship_city_id, o.total_amount
  FROM orders o JOIN customers cu USING (customer_id) JOIN payments p USING (order_id)
 ORDER BY o.order_id DESC LIMIT 6;
```

## 1. Vue d'ensemble et menu (`/account`)

**Écran** :
- menu latéral *Overview, Profile, Orders, Returns, Password* ;
- « Hello, Ann », *Membership: Standard*, *Returns in progress: 0* ;
- tableau des 3 dernières commandes : numéro `ULT-000123`, date, pastille colorée, nombre d'articles, total avec devise.

## 2. Je ne vois que mes données : 404 sinon

1. Ann ouvre `/account/orders/<id de E>` (commande de Bob).
   **Écran** : *Page not found*.
2. Console : `await call('GET', '/account/orders/<id de E>')` → `[404, {ok:false, error:"Order not found"}]`. Même réponse pour `GET /orders/<id de E>` (confirmation).
3. Console :
   - `await call('POST', '/account/orders/<id de E>/cancel')` → 404 ;
   - `await call('POST', '/account/returns', {order_item_id: <ligne de E>, quantity: 1, reason: 'defect'})` → 404.
   ```sql
   SELECT order_item_id FROM order_items WHERE order_id = <id de E>;              -- <ligne de E>
   SELECT status FROM orders WHERE order_id = <id de E>;                          -- delivered (inchangée)
   SELECT COUNT(*) FROM returns WHERE order_item_id = <ligne de E>;               -- 0
   ```
4. Avis sur un produit jamais reçu : `await call('POST', '/account/reviews', {product_id: <id du Breton>, rating: 5})` → 404 (B n'est pas livrée).

## 3. Profil : liste blanche

1. Console, en tant qu'Ann :
   ```js
   await call('PUT', '/account/profile', { role: 'admin' })
   ```
   → 422 (prénom, nom, pays, ville obligatoires) : rien n'est enregistré.
2. Puis :
   ```js
   await call('PUT', '/account/profile', { first_name: 'Ann', last_name: 'Test', country: 'FR', city_id: <Paris>,
       role: 'admin', email: 'hacker@example.com', loyalty_tier: 'gold', password_hash: 'x',
       first_utm_source: 'forged', first_utm_campaign: 'forged', created_at: '2000-01-01 00:00:00' })
   ```
   → 200 ; la réponse ne contient pas `password_hash`.
   ```sql
   SELECT role, email, loyalty_tier, first_utm_source, first_utm_campaign, created_at, LEFT(password_hash, 7)
     FROM customers WHERE first_name = 'Ann' ORDER BY customer_id DESC LIMIT 1;
   -- customer | l'e-mail d'inscription | standard | valeurs d'inscription | date d'inscription | $2y$10$
   SELECT COUNT(*) FROM customers WHERE email = 'hacker@example.com';   -- 0
   ```

## 4. Déménagement : la ville change, pas l'historique

1. Noter l'état avant :
   ```sql
   SELECT city_id, updated_at FROM customers WHERE customer_id = <Ann>;            -- 1 (Paris) | t0
   SELECT order_id, ship_city_id FROM orders WHERE customer_id = <Ann>;            -- toutes 1
   ```
2. `/account/profile` : *Country* France, *City* **Lyon**, *Save profile*.
   **Écran** : « Your profile has been saved. ».
   ```sql
   SELECT city_id, updated_at FROM customers WHERE customer_id = <Ann>;            -- 2 (Lyon) | t1 > t0, en UTC
   SELECT order_id, ship_city_id FROM orders WHERE customer_id = <Ann>;            -- toujours 1 (Paris)
   ```
3. `/account/orders/<A>` : adresse de livraison toujours *Paris*.
4. Enregistrer de nouveau sans rien changer : `updated_at` ne bouge pas (aucune valeur modifiée).

## 5. Liste des commandes : filtre et pagination

1. `/account/orders` : 4 commandes. *Status* = *Delivered* : l'URL devient `?status=delivered`, et seules A et D restent.
2. Pagination à 10 par page : avec 11 commandes, *Next →* mène à `?page=2` (1 commande). L'API `GET /api/v1/account/orders?page=2` renvoie `meta: {page: 2, per_page: 10, total: 11, pages: 2}`.
3. `GET /api/v1/account/orders?status=bogus` → 422 `fields.status`.

## 6. Détail d'une commande

`/account/orders/<A>`.

**Écran** :
- pastille *Delivered* ;
- *Payment* : *Bank transfer · Paid*, avec la date ;
- adresse, et *Shipment* : *Colissimo*, numéro de suivi, dates ;
- ligne : *Essential Cotton Tee | L | Black | 2 | €19.99 | −€13.19 | €26.79 | 0*, bouton *Return* ;
- totaux : *Subtotal* €39.98, *Discount (ODD33)* −€13.19, *Shipping* €4.90, *Total (EUR)* €31.69 ;
- *Review your items* : un formulaire par produit.

Nombre de requêtes fixe : en mode debug, l'en-tête `X-Debug-Queries` de `GET /api/v1/account/orders/<id>` est le même pour une commande d'une ligne et une commande de trois lignes.

## 7. Annulation

1. `/account/orders/<B>` (virement en attente) : encadré « This order is not paid yet. *Cancel order* » → *Yes, cancel*.
   **Écran** : « Order ULT-… has been cancelled. », pastille *Cancelled*.
   ```sql
   SELECT o.status, p.status FROM orders o JOIN payments p USING (order_id) WHERE order_id = <B>;   -- cancelled | failed
   SELECT stock_qty FROM product_variants WHERE variant_id = <variante du Breton>;                  -- +1
   ```
2. `/account/orders/<C>` (carte payée) : pas de bouton. Console : `await call('POST', '/account/orders/<C>/cancel')` → 409 « This order has been paid or processed and can no longer be cancelled. ».
   ```sql
   SELECT status FROM orders WHERE order_id = <C>;   -- paid
   ```
3. Annuler B une seconde fois → 409 « This order is already cancelled. ».
4. Une commande carte ou PayPal encore `pending` (fenêtre PayPal abandonnée) n'est pas annulable par le client : 409 « Card and PayPal orders cannot be cancelled here… ».

## 8. Retours : refus

1. **Commande non livrée** : B, C : pas de bouton *Return*. Console avec une ligne de C → 422 « Returns are possible once the order has been delivered. ».
2. **Après 30 jours** : D (livrée il y a 31 jours). Pas de bouton ; la ligne affiche « The return period ended on <date>. ». L'API → 422, même message.
3. **Sans motif** : sur A, *Return*, laisser *Choose a reason*, *Request return* → « Please choose a reason for the return. » (422 `fields.reason`).
4. **Quantité supérieure au restant** : console `await call('POST', '/account/returns', {order_item_id: <ligne de A>, quantity: 3, reason: 'defect'})` → 422 « You can return at most 2 units of this item. ».
   ```sql
   SELECT COUNT(*) FROM returns WHERE order_item_id = <ligne de A>;   -- 0
   ```

## 9. Retours : net impair remboursé exactement

Ligne A : 2 × 19,99 − 13,19 = **26,79 €** (impair).

1. *Return*, quantité 1, motif *Size too small*. La page affiche « Return possible until <livraison + 30 jours> ».
   **Écran** : « Return requested for 1 × Essential Cotton Tee. Refund: €13.39 … » ; colonne *Returned* = 1.
2. *Return* de nouveau : la liste *Quantity* ne propose plus que 1. Motif *Defective item*.
   **Écran** : « Refund: €13.40 » ; plus de bouton, « All units of this item have already been returned. ».
   ```sql
   SELECT r.return_id, r.quantity, r.reason, r.status, r.refund_amount, r.requested_at, r.refunded_at
     FROM returns r WHERE r.order_item_id = <ligne de A>;
   -- 13.39 puis 13.40, status requested, refunded_at NULL
   SELECT SUM(r.refund_amount) AS rembourse, oi.quantity * oi.unit_price - oi.discount_amount AS net
     FROM returns r JOIN order_items oi USING (order_item_id)
    WHERE r.order_item_id = <ligne de A> AND r.status <> 'rejected';
   -- 26.79 | 26.79
   ```
3. `/account/returns` : 2 lignes (produit, quantité, motif, montant, *Requested*, dates). `/account` : *Returns in progress: 2*.
4. Les frais de port (4,90 €) ne sont jamais remboursés.

## 10. Retours : limite exacte des 30 jours

Sur une nouvelle commande livrée **F** (1 article) :
```sql
UPDATE shipments SET delivered_at = UTC_TIMESTAMP() - INTERVAL 30 DAY + INTERVAL 2 MINUTE WHERE order_id = <F>;
```
Dans les 2 minutes : *Return* possible (201).

Sur une commande **G** :
```sql
UPDATE shipments SET delivered_at = UTC_TIMESTAMP() - INTERVAL 30 DAY - INTERVAL 1 MINUTE WHERE order_id = <G>;
```
Refusé (422 « The return period ended on … »).

La limite à la seconde près est testée dans `php tests/run.php` (« Window open at the exact 30-day limit », « Window closed 1 second after the limit »).

## 11. Retours : deux demandes simultanées

```
php scripts/test_return_race.php
```
**Écran** :
```
Process 1: return 12 created
Process 2: refused (All units of this item have already been returned.)
PASS exactly one return succeeded
PASS returned quantity is 2 (never more than the line)
PASS refund equals the line net exactly
PASS the other request was refused (422)
RESULT: the lock holds, no over-return
```
Le script crée une commande livrée avec une ligne de 2 articles, lance deux processus qui demandent les 2 articles au même instant, puis supprime ses données (`--keep` pour les garder). L'un ou l'autre processus peut gagner.

## 12. Avis

1. **Produit reçu** : fiche `/products/demo-essential-cotton-tee`, connectée en Ann. Au-dessus des avis : formulaire *Rate*, 4 étoiles, commentaire `<b>Soft</b> <script>alert(1)</script>`, *Publish review*.
   **Écran** : « Thank you, your review is published. » ; après rechargement, le commentaire s'affiche en texte brut, avec les balises visibles et aucune alerte.
2. **Seconde soumission** : le formulaire est pré-rempli (4 étoiles, commentaire). Passer à 2 étoiles, *Update review*.
   **Écran** : « Your review has been updated. ».
   ```sql
   SELECT COUNT(*), MAX(rating), MAX(comment), MAX(created_at), MAX(updated_at)
     FROM reviews WHERE customer_id = <Ann> AND product_id = <id du tee>;   -- 1 | 2 | le nouveau commentaire | création | mise à jour
   ```
3. **Produit non reçu** : fiche *Oxford Button-Down Shirt* (C payée, pas livrée) : pas de formulaire. API → 404.
4. **Limites** : note 0 ou 6 → 422 « Please choose a rating from 1 to 5. » ; commentaire de 1001 caractères → 422 (1000 acceptés, accents compris).
5. Les formulaires *Review your items* du détail de commande font la même chose (un par produit livré).

## 13. Mot de passe

1. `/account/password` : ancien mot de passe faux → « Your current password is incorrect. ».
2. Nouveau mot de passe = e-mail, ou = ancien, ou de 7 caractères → 422 avec le message du champ (ces erreurs ne comptent pas comme des échecs).
3. **Changement réussi** : noter la valeur du cookie `ultra_session` (F12 → *Application* → *Cookies*), changer le mot de passe.
   **Écran** : « Your password has been changed. » ; la valeur du cookie a changé (nouvelle session) et on reste connecté.
   L'ancien mot de passe ne permet plus de se connecter, le nouveau oui.
4. **Limitation** : 5 essais avec un ancien mot de passe faux. Le 5ᵉ donne « Too many failed attempts. Please try again in 15 minutes. » (429, `Retry-After: 900`), et le bon mot de passe est lui aussi refusé pendant 15 minutes. Un fichier JSON apparaît dans `storage/throttle/`. La connexion normale n'est pas bloquée.

## 14. Contrôles automatiques

```
php tests/run.php                 # 140/140 tests passed
php scripts/check_integrity.php   # tous OK, « No violation. », code 0
php scripts/test_return_race.php  # RESULT: the lock holds, no over-return
php scripts/test_oversell.php     # RESULT: no oversell
```
`check_integrity.php` compte en plus :
- les lignes avec plus d'articles retournés que commandés ;
- les remboursements au-dessus du net ;
- les retours sur une commande non livrée ;
- les avis sans produit reçu.

Preuve par l'absurde :
```sql
UPDATE orders SET status = 'shipped' WHERE order_id = <A>;
```
`check_integrity.php` signale alors « Return on a line whose order is not delivered » (code 1). Remettre ensuite `delivered`.

**Aucun SQL hors de `app/Models`.** Rechercher `SELECT|INSERT INTO|UPDATE .* SET|DELETE FROM` dans `app/` et `scripts/` hors `app/Models` : seuls des commentaires ressortent. Le `SET time_zone` de `Database::connect()` est le réglage de connexion demandé pour le noyau.
