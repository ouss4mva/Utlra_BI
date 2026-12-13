# Ultra Shop

Application e-commerce de la marque fictive **Ultra** (vêtements, 5 pays, EUR / GBP / USD).
C'est un projet universitaire de Business Intelligence : la base transactionnelle `ultra_oltp` alimente ensuite l'entrepôt de données (ETL Pentaho).

- **Backend** : PHP 8.1+ avec PDO, MVC maison, sans framework ni Composer. Il expose une API JSON (`/api/v1`).
- **Frontend** : React 19 + React Router (JavaScript/JSX), compilé avec Vite, dans `frontend/`.
- **Base** : MySQL 8 ou MariaDB 10.4+.
- Architecture et conventions : [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

Prérequis : XAMPP (ou PHP 8.1+ et MySQL) et **Node.js 20.19+** avec npm, uniquement pour compiler le frontend.

## Installation sous XAMPP / WAMP

1. **Copier le projet** dans `htdocs`, par exemple `C:\xampp\htdocs\ultra-shop`.
2. **Démarrer** Apache et MySQL depuis le panneau XAMPP.
3. **Créer la base** depuis le fichier `ultra_oltp.sql` (structure seule, 16 tables). Deux possibilités :
   - phpMyAdmin → onglet *Importer* → choisir `ultra_oltp.sql` (le script crée lui-même la base `ultra_oltp`) ;
   - ou en ligne de commande :
     ```
     C:\xampp\mysql\bin\mysql.exe -u root < ultra_oltp.sql
     ```
4. **Charger les données de référence** : `database/ultra_reference_data.sql` (3 devises, 5 pays, 20 villes, 5 familles et 11 sous-catégories, 4 collections SS25 à AW26, codes promo). Le script est rejouable.
   ```
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\ultra_reference_data.sql
   ```
   Ou phpMyAdmin → *Importer*. Sans ces données, l'inscription est impossible (aucun pays ni ville).
5. **Configurer** :
   ```
   copy config\config.example.php config\config.php
   ```
   puis renseigner `db.user` et `db.password` (XAMPP par défaut : `root` sans mot de passe).
   La section `shipping` (frais de port par pays et seuils de livraison offerte, en centimes) est déjà remplie.
   **Installation existante** : copier cette section de `config.example.php` dans votre `config/config.php`, sinon la page panier répond 500 (« Missing 'shipping' settings »). Copier aussi `demo_payments` et `paypal` (prompt 5).
   - `demo_payments` (`true` par défaut) : affiche la liste *Simulation result* (approved / declined) sur la page de commande. Mettre `false` hors démonstration.
   - `paypal` : vide = paiements simulés. Pour le **bac à sable PayPal gratuit**, créer un compte sur https://developer.paypal.com, puis *Apps & Credentials* → onglet *Sandbox* → *Create App*, et copier le *Client ID* et le *Secret* dans `paypal.client_id` / `paypal.secret` (jamais dans le dépôt). Les moyens *Card* et *PayPal* passent alors par PayPal : payer avec un compte acheteur de test (*Testing Tools → Sandbox Accounts*) ou une carte Visa / Mastercard de test (*Testing Tools → Card Testing*). Le numéro de carte est saisi chez PayPal, jamais sur Ultra.
6. **Compiler le frontend** (une fois, puis après chaque modification de `frontend/`) :
   ```
   cd C:\xampp\htdocs\ultra-shop\frontend
   npm install
   npm run build
   ```
   Les fichiers compilés vont dans `public/build/` (ignoré par git). Sans cette étape, le site affiche « Frontend not built ».
7. **Créer l'administrateur** (une seule fois) :
   ```
   cd C:\xampp\htdocs\ultra-shop
   C:\xampp\php\php.exe scripts\create_admin.php
   ```
   - Le script demande l'e-mail, le prénom, le nom, le mot de passe (8 caractères minimum, saisi deux fois) et la ville (Paris par défaut).
   - La saisie du mot de passe est masquée quand la console le permet : PowerShell `Read-Host` sous Windows (cmd ou PowerShell), `stty` sous Linux/macOS. Sinon, par exemple dans Git Bash (mintty) ou avec une entrée redirigée, elle reste visible.
   - Un e-mail déjà utilisé est refusé. Aucun mot de passe par défaut n'existe.
8. **Catalogue de démonstration** (facultatif, en attendant le générateur de données) :
   ```
   C:\xampp\php\php.exe scripts\seed_demo_catalog.php            # 12 produits demo-, rejouable
   C:\xampp\php\php.exe scripts\seed_demo_catalog.php --purge    # les retire (sauf s'ils sont déjà commandés ou notés)
   ```
9. **Ouvrir** http://localhost/ultra-shop/
   - Le `.htaccess` racine redirige vers `public/`.
   - http://localhost/ultra-shop/public/ fonctionne aussi.
   - `mod_rewrite` et `AllowOverride All` doivent être actifs (c'est le cas par défaut dans XAMPP).

## Lancement avec le serveur PHP intégré

```
cd ultra-shop
php -S localhost:8000 -t public
```
Puis ouvrir http://localhost:8000/ (le frontend doit être compilé, étape 6).

## Développer le frontend (rechargement à chaud)

Le HTML est toujours servi par PHP : on ouvre l'URL PHP habituelle, pas celle de Vite.

1. Dans `config/config.php`, ajouter :
   ```php
   'frontend' => ['dev_server' => 'http://localhost:5173'],
   ```
2. Lancer Vite et laisser la fenêtre ouverte :
   ```
   cd frontend
   npm run dev
   ```
3. Ouvrir http://localhost:8000/ ou http://localhost/ultra-shop/. Toute modification de `frontend/src` s'affiche sans recharger la page.

Pour revenir aux fichiers compilés : remettre `'dev_server' => ''` puis `npm run build`.
`npm run watch` recompile automatiquement à chaque modification, sans serveur Vite.

## Vérifier l'installation

| URL | Résultat attendu |
|---|---|
| `/` | Accueil : collection courante et 8 de ses produits en stock |
| `/shop`, `/shop?category=jeans&size=M&max_price=80` | Boutique : filtres, tri, pagination (l'URL reflète les filtres) |
| `/products/demo-slim-selvedge-jeans` | Fiche produit : coloris, tailles (rupture grisée), avis, produits liés, ajout au panier |
| `/cart` | Panier : quantités, code promo, estimation de livraison, total |
| `/checkout`, `/orders/{id}/confirmation` | Commande (connexion obligatoire) et confirmation (propriétaire seulement, 404 sinon) |
| `/register`, `/login`, `/account` | Inscription, connexion, espace client (pages React) |
| `/page-inconnue` | Page 404 React |
| `/api/v1/health` | `{"ok":true,"data":{"db":"up"}}` (503 `{"ok":false,...}` si la base est arrêtée) |
| `/api/v1/countries` | `{"ok":true,"data":[...]}` (liste vide tant que les données de référence ne sont pas chargées) |
| `/api/v1/countries/FR/cities` | Villes du pays (liste vide si aucune) |
| `/api/v1/products?category=jeans&currency=GBP` | Liste paginée : `{"ok":true,"data":[...],"meta":{"page","per_page","total","pages",...}}` |
| `/api/v1/products/{slug}`, `/api/v1/catalog/filters`, `/api/v1/catalog/home` | Fiche produit, valeurs des filtres, accueil |
| `/api/v1/currencies` ; `POST /api/v1/currency` | Devises vendues ; choix de la devise (CSRF) |
| `/api/v1/checkout`, `/api/v1/checkout/quote?country=GB` | Jeton de commande et estimation dans la devise du pays de livraison (401 si non connecté) |
| `POST /api/v1/orders`, `/api/v1/orders/{id}` | Passer commande (CSRF) ; détail d'une commande du client connecté (404 pour celle d'un autre) |
| `/api/v1/cart` | Récapitulatif du panier. Modifications (CSRF) : `POST /cart/items`, `PUT` et `DELETE /cart/items/{variantId}`, `DELETE /cart`, `POST` et `DELETE /cart/coupon` |
| `/api/v1/csrf` | Jeton CSRF à envoyer dans l'en-tête `X-CSRF-Token` de tout POST/PUT/DELETE |
| `/api/v1/account` | Profil, devise et UTM du client connecté (401 sinon) |
| `/api/v1/admin/ping` | `{"ok":true,"data":{"status":"ok"}}` pour l'administrateur, 403 pour un client, 401 sinon |
| `/api/v1/inconnu` | `{"ok":false,"error":"Not Found"}` avec le code 404 |

En ligne de commande :
```
php scripts/check.php
```
Le script affiche l'état de la base, puis les pays et le nombre de villes de chacun.

## Tests

Tests automatiques des règles d'argent (Money, répartition des remises, codes promo, frais de port, quantités), en PHP pur, sans base de données :
```
php tests/run.php
```
Le script affiche `N/N tests passed` et se termine avec le code 1 si un test échoue.

Commandes :
```
php scripts/test_oversell.php      # deux processus achètent le dernier article : une seule commande réussit
php scripts/check_integrity.php    # cohérence des commandes pour l'ETL ; code 1 s'il y a une violation
```

Scénarios de test manuels : [authentification](tests/auth_scenario.md), [catalogue](tests/catalog_scenario.md), [panier](tests/cart_scenario.md), [commande](tests/checkout_scenario.md).

## Débogage

- Les erreurs PHP sont écrites dans `storage/logs/app-AAAA-MM-JJ.log`.
- Rien n'est affiché dans le navigateur, sauf si `'debug' => true` dans `config/config.php`. Ce réglage est réservé au développement : il affiche le détail de l'erreur sur la page 500.
- En mode debug, chaque réponse porte l'en-tête `X-Debug-Queries` : le nombre de requêtes SQL exécutées (onglet *Réseau*, ou `curl -I`).
- Côté React : console du navigateur (F12) et onglet *Réseau* pour les appels `/api/v1`.

## Sécurité

- `config/config.php` (identifiants de la base), `storage/logs/`, `storage/throttle/`, `frontend/node_modules/` et `public/build/` sont ignorés par git.
- Les dossiers `app/`, `config/`, `database/`, `frontend/`, `routes/`, `scripts/`, `storage/` et `tests/` refusent tout accès web (`Require all denied`).
- Mots de passe : bcrypt. Jeton CSRF sur tout POST/PUT/DELETE. Blocage de 15 minutes après 5 échecs de connexion (même e-mail, même IP).
- Paiement : aucun numéro de carte n'est demandé, transmis ni enregistré par Ultra (simulation, ou formulaire hébergé par PayPal). Les clés PayPal restent dans `config/config.php`.
- Commande : verrous `SELECT … FOR UPDATE` et décrément conditionnel du stock (pas de survente), jeton à usage unique contre le double envoi.
- Panier : la session ne garde que les identifiants de variantes, les quantités et le code promo saisi ; prix, noms et stock sont relus en base. 10 codes promo essayés au plus par session et par 10 minutes.
- Les pages React se protègent pour l'affichage seulement : les vrais contrôles (connexion, rôle admin) sont faits par l'API PHP.
