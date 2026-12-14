# Scénario de test : espace administrateur

Ce document suit les critères d'acceptation du prompt 7, un par un. Pour chaque étape : ce qu'on fait, ce qu'on voit à l'écran, et la requête SQL qui le prouve.

## Avant de commencer

- Base `ultra_oltp` avec les données de référence et le catalogue de démonstration (`php scripts/seed_demo_catalog.php`).
- `config/config.php` contient la section `shipping` avec `carriers` (copiée de `config.example.php`).
- Frontend compilé (`npm run build`), serveur lancé. SQL : phpMyAdmin ou `mysql -u root ultra_oltp`, en commençant par `SET time_zone = '+00:00';`.
- Un compte administrateur : `php scripts/create_admin.php` (aucun mot de passe par défaut).
- Un compte client ordinaire (inscription sur `/register`) et au moins une commande par virement (`bank_transfer`).
- Le journal d'audit : `storage/logs/admin_audit.log` (une ligne JSON par action). Pour le suivre :
  ```
  powershell Get-Content storage\logs\admin_audit.log -Wait -Tail 5
  ```

## 1. Accès

1. **Visiteur** (navigation privée) : ouvrir `/admin`.
   **Écran** : page de connexion, l'URL devient `/login?next=%2Fadmin`. Après connexion avec le compte admin, retour sur `/admin`.
2. **Visiteur**, API : `curl -i http://localhost:8000/api/v1/admin/orders`.
   **Réponse** : `401 {"ok":false,"error":"Unauthenticated"}`.
3. **Client connecté** (non admin) : ouvrir `/admin` puis `/admin/orders`.
   **Écran** : la page 404 habituelle (même texte que `/page-inconnue`), code HTTP 404 (onglet *Réseau*). Aucun lien *Admin* dans l'en-tête.
4. **Client connecté**, API (console F12) : `fetch('/api/v1/admin/orders').then(r => r.status)` → `404`, corps identique à celui de `/api/v1/inconnu`.
5. **Admin connecté** : le lien *Admin* apparaît dans l'en-tête. La barre latérale montre Dashboard, Products, Orders, Returns, Coupons, Collections.

```sql
SELECT customer_id, email, role FROM customers WHERE role = 'admin';
```

## 2. Tableau de bord

1. Ouvrir `/admin`.
   **Écran** : commandes et chiffre d'affaires du jour et des 30 derniers jours (en EUR), travail en attente (paiements à encaisser, commandes à expédier, retours à traiter), stock bas (≤ 5), meilleures ventes.
2. Comparer avec la base :
   ```sql
   -- Chiffre d'affaires 30 jours en EUR (commandes annulées exclues)
   SELECT COUNT(*) AS orders,
          ROUND(SUM(CASE WHEN status <> 'cancelled' THEN total_amount * fx_rate_to_eur END), 2) AS revenue_eur
   FROM orders WHERE order_datetime >= UTC_TIMESTAMP() - INTERVAL 30 DAY;
   -- Stock bas
   SELECT sku, stock_qty FROM product_variants WHERE is_active = 1 AND stock_qty <= 5 ORDER BY stock_qty, sku;
   ```

## 3. Produits

1. **Products → New product** : nom « Linen Shirt », catégorie feuille, collection, genre, coût `12.50`, prix EUR `49.90`, GBP `42.00`, USD `54.90`, image `https://example.com/a.jpg`. Enregistrer.
   **Écran** : « Product created », le produit est **inactif** ; le slug `linen-shirt` est affiché en lecture seule.
2. Saisir un prix `49,90` ou `-5` ou `49.999`.
   **Écran** : erreur sous le champ (« Enter a EUR price above 0, like 49.90 »), la saisie est gardée.
3. Saisir l'image `javascript:alert(1)` ou `data:image/png;base64,...`.
   **Écran** : « Use an http(s):// address or a path starting with "/" ».
4. Cliquer **Activate** sans variante.
   **Écran** : refus « Add or activate at least one variant first. » (422).
5. **Add variant** : SKU `LS-M-WHT`, taille `M`, coloris `White`, stock `3`. Puis réessayer le même SKU.
   **Écran** : « This SKU is already used. »
6. **Activate**. **Écran** : le produit est actif, il apparaît dans la boutique.
7. Changer le nom en « Linen Shirt Pro » et enregistrer.
   **Écran** : « Saved » ; le slug ne change pas.
   ```sql
   SELECT product_id, name, slug, is_active, updated_at FROM products WHERE slug = 'linen-shirt';
   SELECT currency_code, price FROM product_prices WHERE product_id = <id>;
   ```
8. **Stock** de la variante : `+10`, motif *restock*. Puis `-100`, motif *damaged*.
   **Écran** : stock 13, puis « Stock cannot go below 0 (current stock: 13). »
   ```sql
   SELECT sku, stock_qty FROM product_variants WHERE sku = 'LS-M-WHT';
   ```
   Le motif est dans le journal d'audit (`"action":"variant.stock"`, `"reason":"restock"`).
9. **Deactivate** le produit. Il disparaît de la boutique ; un panier qui le contenait est refusé à l'estimation de commande (« … is no longer available. »). Aucune ligne n'est supprimée :
   ```sql
   SELECT is_active FROM products WHERE slug = 'linen-shirt';  -- 0
   ```

## 4. Commandes

1. **Orders** : liste 20 par page, filtres statut et dates, recherche `ULT-000012`, `12` ou une partie d'e-mail.
2. Ouvrir une commande `pending` payée par **virement**.
   **Écran** : seules les actions possibles sont proposées : *Mark as paid* et *Cancel*. Une commande carte ou PayPal en attente ne propose pas *Mark as paid*.
3. **Mark as paid**.
   ```sql
   SELECT o.status, p.status AS payment, p.paid_at FROM orders o JOIN payments p USING (order_id) WHERE o.order_id = <id>;
   -- paid | paid | date du clic
   ```
4. **Ship** : transporteur dans la liste, numéro `ab12` puis `AB12345678`.
   **Écran** : `ab12` est refusé (« Tracking number: 6 to 40 letters or digits, no spaces. ») ; le second passe, en majuscules.
   ```sql
   SELECT carrier, tracking_number, status, shipped_at FROM shipments WHERE order_id = <id>;
   -- in_transit, shipped_at renseigné
   ```
5. **Mark as delivered**.
   ```sql
   SELECT o.status, s.status, s.shipped_at, s.delivered_at, s.delivered_at >= s.shipped_at AS ok
   FROM orders o JOIN shipments s USING (order_id) WHERE o.order_id = <id>;
   ```
6. **Double action** : ouvrir la même commande `paid` dans deux onglets, cliquer *Ship* dans le premier, puis dans le second.
   **Écran** (second onglet) : « This action is not possible on a shipped order. » (409), la page se recharge avec le vrai statut.
7. **Annulation** d'une commande `paid` : une confirmation est demandée.
   ```sql
   SELECT o.status, p.status, p.paid_at FROM orders o JOIN payments p USING (order_id) WHERE o.order_id = <id>;
   -- cancelled | refunded | paid_at conservé
   SELECT v.sku, v.stock_qty FROM order_items i JOIN product_variants v USING (variant_id) WHERE i.order_id = <id>;
   -- stock rendu
   SELECT times_used FROM coupons WHERE coupon_id = (SELECT coupon_id FROM orders WHERE order_id = <id>);
   -- diminué de 1 si un code était utilisé
   ```
   Commande PayPal : un avertissement rappelle de rembourser aussi dans le tableau de bord PayPal (Ultra ne fait que changer le statut).
8. **Concurrence** : `php scripts/test_concurrent_transition.php`.
   **Console** : deux processus expédient la même commande, un seul réussit, l'autre reçoit 409 ; `PASS`.

## 5. Retours

1. Créer un retour côté client (commande livrée, motif *size_too_small*), puis **Returns** côté admin.
2. **Approve**, puis **Mark as received**.
   ```sql
   SELECT r.status, r.refund_amount, v.stock_qty
   FROM returns r JOIN order_items i USING (order_item_id) JOIN product_variants v USING (variant_id)
   WHERE r.return_id = <id>;
   -- received ; stock augmenté de la quantité retournée
   ```
3. **Mark as refunded**.
   ```sql
   SELECT status, refund_amount, refunded_at FROM returns WHERE return_id = <id>;
   -- refunded ; même refund_amount qu'à la demande ; refunded_at renseigné
   SELECT p.status FROM payments p JOIN order_items i USING (order_id) JOIN returns r USING (order_item_id) WHERE r.return_id = <id>;
   -- inchangé (paid)
   ```
4. Refaire avec le motif **defect** : la liste affiche « not restocked » ; à la réception, le stock **ne change pas** (« Defective item: not put back in stock. »).
5. Un retour `requested` peut être **rejeté** ; un retour `rejected` ou `refunded` ne propose plus aucune action.

## 6. Codes promo

1. **Coupons → New** : code `SPRING27`, 15 %, sans campagne.
   **Écran** : « The UTM campaign is required (e.g. aw26_launch). » (obligatoire à la création).
2. Avec `utm_campaign` = `spring_27`, dates facultatives, `max_uses` 100. Créé.
3. Utiliser le code dans une commande, puis revenir : le **code** et la **campagne** sont en lecture seule (« Locked: used N time(s). »).
4. Mettre `max_uses` à 0, ou une date de fin avant la date de début : erreur sous le champ.
5. **Deactivate** : le code est refusé au panier (« This code is not valid. »).
   ```sql
   SELECT code, discount_percent, times_used, max_uses, utm_campaign, is_active FROM coupons WHERE code = 'SPRING27';
   SELECT COUNT(*) FROM orders WHERE coupon_id = <id> AND status <> 'cancelled';  -- = times_used
   ```

## 7. Collections

1. **Collections → New** : `Spring Summer 2027`, saison `SS`, année `2027`, lancement `2027-02-01`. Une seconde `SS 2027` est refusée.
2. Sur une collection qui a des produits : saison, année et date de lancement sont en lecture seule, avec la raison (« Locked: N product(s) belong to this collection. »). Nom et description restent modifiables.
3. La colonne *Current* montre la collection de l'accueil : la plus récente déjà lancée qui a un produit actif.
   ```sql
   SELECT c.collection_id, c.season, c.season_year, c.launch_date
   FROM collections c
   WHERE c.launch_date <= UTC_DATE()
     AND EXISTS (SELECT 1 FROM products p WHERE p.collection_id = c.collection_id AND p.is_active = 1)
   ORDER BY c.launch_date DESC LIMIT 1;
   ```
4. Il n'y a ni suppression ni désactivation de collection (choix validé).

## 8. Interface

- Chaque bouton se désactive pendant l'envoi (un double clic n'envoie qu'une requête).
- Chargement : « Loading… » ; erreurs en bandeau rouge, champs en erreur soulignés ; succès en bandeau vert.
- Une erreur JavaScript dans une page affiche « Something went wrong » sans détail ; changer de page la fait disparaître.

## 9. Journal d'audit

```
type storage\logs\admin_audit.log
```
Une ligne par action : `{"at":"…Z","admin_id":5,"action":"order.ship","entity":"order","id":12,"before":{"status":"paid"},"after":{"status":"shipped","carrier":"DHL",…}}`.
Aucun mot de passe, hash, jeton, e-mail, téléphone ni adresse. `admin_id` 0 = action d'un script.

## 10. Intégrité

```
php scripts/check_integrity.php
```
**Console** : `OK` pour chaque contrôle, dont les 7 ajoutés au prompt 7 ; `WARN` (sans effet sur le code de sortie) pour un produit actif sans variante active.
