# Scénario de test manuel : catalogue, filtres, fiche produit, devises

Ce document suit les critères d'acceptation du prompt 3, un par un, avec le frontend React et l'API PHP.

## Avant de commencer

- La base `ultra_oltp` contient les données de référence : `mysql -u root < database/ultra_reference_data.sql`.
- Le catalogue de démonstration est chargé : `php scripts/seed_demo_catalog.php` (12 produits `demo-`).
- Le frontend est compilé (`cd frontend && npm run build`) et le serveur lancé (`php -S localhost:8000 -t public`). Remplacer `$B` par l'URL de base.
- Pour compter les requêtes SQL, passer `'debug' => true` dans `config/config.php` : chaque réponse porte alors l'en-tête `X-Debug-Queries`. Penser à remettre `false` après les tests.

```bash
curl -s -D - -o /dev/null "$B/api/v1/products" | grep -i x-debug-queries
```

---

## 1. Liste, grille et pagination

1. Ouvrir `/shop`.
   - Attendu : grille de cartes (image ou pastille de couleur avec initiales, nom, prix `€xx.xx`), « 12 products ».
   - La veste *Quilted Puffer Jacket* porte la pastille *Sold out*.
2. `$B/api/v1/products?per_page=5&page=2` → 5 produits, `meta.page = 2`, `meta.pages = 3`, `meta.total = 12`.
3. Dans l'interface, `/shop?per_page=5` affiche la pagination ; *Next →* ajoute `page=2` à l'URL.

## 2. Filtres dans l'URL

Chaque filtre modifie l'URL, et l'URL recharge les mêmes filtres (copier-coller dans un autre onglet).

| URL | Attendu |
|---|---|
| `/shop?category=bottoms` | jeans, pantalon, jupe : une famille inclut ses sous-catégories |
| `/shop?category=jeans&size=M&max_price=80` | *Slim Selvedge Jeans* et *Kids Stretch Jeans* |
| `/shop?gender=kids&color=Indigo` | *Kids Stretch Jeans* |
| `/shop?collection=4&min_price=100` | produits AW26 à 100 € ou plus |
| `/shop?q=linen` | *Relaxed Linen Shirt* |
| `/shop?q=%25` et `/shop?q=_` | « No products found » : `%` et `_` sont cherchés comme caractères |
| `/shop?sort=price_asc` puis `price_desc` | prix croissants puis décroissants |

*Reset filters* revient à `/shop` sans paramètre.

## 3. Valeurs invalides : jamais d'erreur

```bash
curl -s "$B/api/v1/products?sort=prix_inexistant&min_price=abc&max_price=-5&page=0&per_page=500"
```
Attendu : `200`, tri `newest`, prix ignorés, `meta.page = 1`, `meta.per_page = 48`.
`?currency=XXX` → `422` avec `fields.currency` (c'est la seule valeur refusée, car elle est explicite).

## 4. Prix dans la devise courante

1. Dans l'en-tête, choisir **GBP**.
   - Attendu : tous les prix passent en `£`, sans recharger la page ; la liste ne garde que les produits qui ont un prix en GBP.
2. `/shop?max_price=80` en GBP liste aussi *Wide-Leg Jeans* (£77.00) : le filtre de prix est exprimé dans la devise affichée.
3. `$B/api/v1/products?currency=USD` renvoie des prix `$…` mais **ne change pas** la devise de la session : recharger `/shop`, l'en-tête affiche toujours GBP.
4. Sans choix explicite, un client connecté voit la devise de son pays (client américain → USD), un visiteur voit EUR.
5. Contrôle : un produit sans prix dans la devise courante n'apparaît nulle part.
   ```sql
   DELETE FROM product_prices WHERE currency_code = 'USD'
     AND product_id = (SELECT product_id FROM products WHERE slug = 'demo-oxford-shirt');
   ```
   En USD, *Oxford Shirt* disparaît de la liste et `/products/demo-oxford-shirt` répond « Product not found ». Relancer `php scripts/seed_demo_catalog.php` ne recrée pas ce prix (le produit existe déjà) : le remettre avec `INSERT INTO product_prices …` ou par `--purge` puis un nouveau seed.
6. Changement de devise sans jeton CSRF :
   ```bash
   curl -s -X POST -H "Content-Type: application/json" -d '{"currency":"GBP"}' $B/api/v1/currency   # 419
   ```
   Avec un jeton valide : `JPY` → `422`, `gbp` → accepté (`GBP`).

## 5. Fiche produit

Ouvrir `/products/demo-slim-selvedge-jeans`.
- Fil d'Ariane *Shop › Jeans › Slim Selvedge Jeans* (le lien de la catégorie ouvre `/shop?category=jeans`).
- Choisir un coloris, puis une taille : les tailles épuisées dans ce coloris sont grisées et barrées, et ne se sélectionnent pas.
- Disponibilité : *In stock*, ou *Low stock* pour une taille à 3 pièces ou moins. Le chiffre exact du stock n'apparaît jamais.
- Note moyenne et 5 derniers avis au plus (« Prénom N. »), ou « No reviews yet ».
- *You may also like* : 4 produits en stock de la même catégorie au plus, sans le produit courant.
- Le bouton *Add to cart* est présent mais désactivé (prévu pour le prompt 4).

Cas particuliers :
- `/products/demo-quilted-puffer-jacket` : *Sold out*, toutes les tailles grisées.
- `/products/demo-wool-blend-overcoat` : *Low stock* sur chaque taille.
- `/products/inexistant` : message d'erreur « Product not found » ; `$B/api/v1/products/inexistant` → `404`.

## 6. Accueil

Ouvrir `/`.
- Bandeau de la collection courante (la plus récente dont la date de lancement est passée) et jusqu'à 8 de ses produits en stock.
- Si cette collection n'a aucun produit en stock, les 8 produits en stock les plus récents (`fallback: true` dans `/api/v1/catalog/home`).

## 7. Nombre de requêtes fixe

Avec `debug` à `true` :

| Appel | `X-Debug-Queries` |
|---|---|
| `/api/v1/products` (avec ou sans filtres) | 3 |
| `/api/v1/products/demo-slim-selvedge-jeans` | 6 |
| `/api/v1/catalog/home` | 3 |
| `/api/v1/catalog/filters` | 3 |

Ajouter 600 produits (même sans variante ni prix) ne change aucun de ces nombres : aucune requête n'est faite dans une boucle. Un client connecté ajoute 1 requête (son profil).

## 8. Aucune fuite de données internes

```bash
for u in products products/demo-wool-blend-overcoat catalog/home catalog/filters; do curl -s "$B/api/v1/$u"; done \
  | grep -Eo 'stock_qty|unit_cost|password_hash' | sort -u
```
Attendu : aucune ligne.

## 9. Script de démonstration

1. `php scripts/seed_demo_catalog.php` deux fois : la seconde exécution indique « Created 0, 12 already present ».
2. `php scripts/seed_demo_catalog.php --purge` : supprime les produits `demo-` sans commande ni avis, et liste ceux qu'il garde (« already ordered », « has reviews »). Aucun produit sans préfixe `demo-` n'est touché.
