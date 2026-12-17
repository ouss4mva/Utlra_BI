# Ultra Shop

Application e-commerce de la marque fictive **Ultra** (vêtements, 6 pays dont le Maroc, EUR / GBP / USD / MAD).
C'est un projet universitaire de Business Intelligence : la base transactionnelle `ultra_oltp` alimente ensuite l'entrepôt de données (ETL Pentaho).

- **Backend** : PHP 8.1+ avec PDO, MVC maison, sans framework ni Composer. Il expose une API JSON (`/api/v1`).
- **Frontend** : React 19 + React Router (JavaScript/JSX), compilé avec Vite, dans `frontend/`.
- **Base** : MySQL 8 ou MariaDB 10.4+.
- Architecture et conventions : [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).
- Dictionnaire de données (pour l'ETL) : [docs/data_dictionary.md](docs/data_dictionary.md).
- Démonstration en 10 étapes avec preuves SQL : [docs/DEMO_SCENARIO.md](docs/DEMO_SCENARIO.md).
- Système de design (jetons, composants, règles d'usage, captures avant/après) : [docs/DESIGN_SYSTEM.md](docs/DESIGN_SYSTEM.md).

Prérequis : XAMPP (ou PHP 8.1+ et MySQL) et **Node.js 20.19+** avec npm, uniquement pour compiler le frontend. Ou seulement **Docker** (section suivante).

## Installation avec Docker (recommandée)

Tout le projet (site PHP + Apache, MariaDB, et sur demande phpMyAdmin et le générateur de données) démarre sans rien installer d'autre que Docker. Depuis le dossier `ultra-shop` :
```
copy .env.example .env                                  # puis renseigner les deux mots de passe
docker compose up -d --build                            # site sur http://localhost:8090
docker compose exec app php scripts/create_admin.php    # administrateur
docker compose run --rm generator --yes                 # données : sans cette étape, la boutique est vide
```
La base est créée au premier démarrage (`bd.sql` puis les données de référence) et conservée dans un volume. Services, variables, commandes utiles et accès pour Pentaho (`localhost:3308`) : [docs/DOCKER.md](docs/DOCKER.md).

## Installation sous XAMPP / WAMP

1. **Copier le projet** dans `htdocs`, par exemple `C:\xampp\htdocs\ultra-shop`.
2. **Démarrer** Apache et MySQL depuis le panneau XAMPP.
3. **Créer la base** depuis le fichier `ultra_oltp.sql` (structure seule, 16 tables). Deux possibilités :
   - phpMyAdmin → onglet *Importer* → choisir `ultra_oltp.sql` (le script crée lui-même la base `ultra_oltp`) ;
   - ou en ligne de commande :
     ```
     C:\xampp\mysql\bin\mysql.exe -u root < ultra_oltp.sql
     ```
4. **Charger les données de référence** : `database/ultra_reference_data.sql` (4 devises, 6 pays, 24 villes, 5 familles et 11 sous-catégories, 4 collections SS25 à AW26, codes promo). Le script est rejouable.
   ```
   C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < database\ultra_reference_data.sql
   ```
   Ou phpMyAdmin → *Importer*. Sans ces données, l'inscription est impossible (aucun pays ni ville).
5. **Configurer** :
   ```
   copy config\config.example.php config\config.php
   ```
   puis renseigner `db.user` et `db.password` (XAMPP par défaut : `root` sans mot de passe).
   La section `shipping` (frais de port par pays, seuils de livraison offerte en centimes, liste des transporteurs `carriers`) est déjà remplie.
   **Installation existante** : copier cette section de `config.example.php` dans votre `config/config.php`, sinon la page panier répond 500 (« Missing 'shipping' settings »). Copier aussi `demo_payments` et `paypal` (prompt 5), `returns` (prompt 6), puis `shipping.carriers` (prompt 7 ; sans elle, la liste par défaut est utilisée). La ligne `'timezone'` de la section `app` peut être supprimée : l'application est désormais toujours en UTC.
   **Ajout du Maroc** (installation existante) :
   1. Rejouer `database/ultra_reference_data.sql` (étape 4) : il ajoute le dirham `MAD`, le Maroc et 4 villes.
   2. Dans `config/config.php`, section `shipping`, ajouter `'MA' => ['fee' => 4900, 'currency' => 'MAD']` dans `rates`, `'MAD' => 65000` dans `free_from` et `'Amana'` dans `carriers`. Tant que ce n'est pas fait, le Maroc est refusé à la commande (« We do not deliver to Morocco yet »).
   3. Chaque produit actif doit avoir un prix en MAD : relancer le générateur de données (étape 8), ou saisir les prix MAD dans l'administration. `scripts/check_integrity.php` signale les produits qui n'en ont pas.
   - `returns.window_days` (30 par défaut) : délai de retour en jours après la livraison.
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
   - Une fois connecté avec ce compte, le lien **Admin** apparaît dans l'en-tête (espace `/admin`).
8. **Données** (facultatif) :
   - **Historique de ventes complet** (catalogue, clients, commandes, retours, avis, de février 2025 à aujourd'hui), pour l'ETL. Ce script vide d'abord les données existantes, sauf les administrateurs et les données de référence :
     ```
     pip install -r generator\requirements.txt
     python generator\generate_data.py --dry-run    # génère et contrôle, n'écrit rien
     python generator\generate_data.py --yes        # vide puis remplit ultra_oltp (~15 000 commandes)
     ```
     Options, contenu et règles : [docs/DATA_GENERATOR.md](docs/DATA_GENERATOR.md).
   - **Catalogue de démonstration** (12 produits `demo-`, utilisés par `DEMO_SCENARIO.md`). À relancer après le générateur, qui les efface :
     ```
     C:\xampp\php\php.exe scripts\seed_demo_catalog.php            # rejouable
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
| `/register`, `/login` | Inscription, connexion (pages React) |
| `/account`, `/account/profile`, `/account/password`, `/account/orders`, `/account/orders/{id}`, `/account/returns` | Espace client : vue d'ensemble, profil (pays puis ville), mot de passe, commandes (filtre, 10 par page), détail avec annulation, retour par ligne et avis, retours |
| `/admin`, `/admin/products`, `/admin/orders`, `/admin/returns`, `/admin/coupons`, `/admin/collections` | Espace admin. Visiteur : redirection vers `/login?next=` ; client non admin : page 404 (code HTTP 404) |
| `/page-inconnue` | Page 404 React, avec le code HTTP 404 |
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
| `/api/v1/account` | Vue d'ensemble : profil, 3 dernières commandes, retours en cours, devise, UTM (401 si non connecté) |
| `PUT /api/v1/account/profile`, `PUT /api/v1/account/password` | Profil (liste blanche : role, email, palier… ignorés) ; mot de passe (ancien obligatoire, 5 échecs → 15 min) |
| `/api/v1/account/orders?status=delivered&page=2`, `/api/v1/account/orders/{id}`, `POST …/{id}/cancel` | Commandes du client ; détail ; annulation d'un virement ou paiement à la livraison non réglé. Commande d'un autre client : 404 |
| `/api/v1/account/returns`, `POST /api/v1/account/returns`, `POST /api/v1/account/reviews` | Retours (`order_item_id`, `quantity`, `reason`) ; avis (`product_id`, `rating`, `comment`) |
| `/api/v1/admin/ping` | `{"ok":true,"data":{"status":"ok"}}` pour l'administrateur, **404** pour un client (l'espace admin n'est pas révélé), 401 sinon |
| `/api/v1/admin/stats`, `/admin/products`, `/admin/orders`, `/admin/returns`, `/admin/coupons`, `/admin/collections` | API d'administration (liste complète : [docs/ARCHITECTURE.md § 14](docs/ARCHITECTURE.md)) |
| `/api/v1/inconnu` | `{"ok":false,"error":"Not Found"}` avec le code 404 |

En ligne de commande :
```
php scripts/check.php
```
Le script affiche l'état de la base, le fuseau de PHP et de la session MySQL (tous deux UTC), puis les pays et le nombre de villes de chacun.

## Tests

Tests automatiques en PHP pur, sans base de données : règles d'argent (Money, répartition des remises, codes promo, frais de port, quantités, remboursements des retours), fenêtre de retour de 30 jours, machines à états des commandes et des retours, et validations de l'admin (prix, slug, image, stock, variante, expédition, codes promo, collections) :
```
php tests/run.php
```
Le script affiche `N/N tests passed` et se termine avec le code 1 si un test échoue.

Tests du générateur de données (règles reprises de l'application, en Python) :
```
python -m unittest discover -s generator/tests
```

Commandes :
```
php scripts/test_oversell.php      # deux processus achètent le dernier article : une seule commande réussit
php scripts/test_return_race.php   # deux demandes de retour simultanées sur la même ligne : une seule passe
php scripts/test_concurrent_transition.php  # deux admins expédient la même commande en même temps : une seule expédition, l'autre reçoit 409
php scripts/check_integrity.php    # cohérence des commandes, paiements, expéditions, retours, codes promo et avis pour l'ETL ; code 1 s'il y a une violation (les WARN n'en sont pas)
```

Scénarios de test manuels : [authentification](tests/auth_scenario.md), [catalogue](tests/catalog_scenario.md), [panier](tests/cart_scenario.md), [commande](tests/checkout_scenario.md), [espace client](tests/account_scenario.md), [administration](tests/admin_scenario.md), [interface](tests/design_scenario.md).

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
- Espace client : toute lecture et écriture est filtrée par le client connecté (`customer_id` de la session) ; la ressource d'un autre client répond 404. Profil en liste blanche. Retours créés sous verrou (`SELECT … FOR UPDATE` sur la ligne de commande). Changement de mot de passe : ancien mot de passe exigé, 5 échecs → blocage 15 minutes, nouvelle session.
- Dates : PHP et la session MySQL sont en UTC ; l'API renvoie des dates ISO 8601 (`…Z`).
- Panier : la session ne garde que les identifiants de variantes, les quantités et le code promo saisi ; prix, noms et stock sont relus en base. 10 codes promo essayés au plus par session et par 10 minutes.
- Les pages React se protègent pour l'affichage seulement : les vrais contrôles (connexion, rôle admin) sont faits par l'API PHP.
- Administration : visiteur 401 (page : connexion), client non admin **404** (l'espace n'est pas révélé). Champs modifiables en liste blanche, aucune suppression (désactivation), chaque changement de statut sous verrou `SELECT … FOR UPDATE` avec revérification (une action répétée ou concurrente répond 409).
- Journal d'audit `storage/logs/admin_audit.log` : une ligne JSON par action admin (qui, quoi, avant, après), sans mot de passe, jeton, e-mail, téléphone ni adresse.
- En-têtes : `Content-Security-Policy` (`frame-ancestors 'none'`, `object-src 'none'`…), `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` ; `Strict-Transport-Security` en HTTPS seulement. Cookie de session `HttpOnly`, `SameSite=Lax`.
- Erreurs : pages 404, 403 et 500 sans détail technique (sauf `debug`) ; côté React, une erreur d'affichage montre « Something went wrong » au lieu d'une page blanche.

## Administration

Espace `/admin` (compte créé par `scripts/create_admin.php`) :

| Page | Contenu |
|---|---|
| Dashboard | Commandes et chiffre d'affaires (EUR) du jour et des 30 jours, travail en attente, stock bas, meilleures ventes |
| Products | Création (inactive), modification, 3 prix obligatoires, variantes, ajustement de stock avec motif, activation / désactivation |
| Orders | Liste filtrée (20 par page), détail, actions *Mark as paid* (virement, paiement à la livraison), *Ship*, *Mark as delivered*, *Cancel* |
| Returns | *Approve* / *Reject*, *Mark as received* (remise en stock sauf défaut), *Mark as refunded* |
| Coupons | Création, modification (code et campagne figés après la première utilisation), activation |
| Collections | Création, modification (saison, année, lancement figés dès qu'un produit est rattaché) |

L'interface ne propose que les actions possibles ; l'API refait tous les contrôles.

## Limites connues

- **Remboursement PayPal** : annuler une commande payée par PayPal passe le paiement à `refunded` dans Ultra, mais n'envoie **pas** l'argent : l'identifiant de capture PayPal n'est pas stocké (pas de colonne prévue). Le remboursement se fait dans le tableau de bord PayPal ; l'écran le rappelle. Idem pour le remboursement d'un retour, enregistré par statut seulement.
- **Maroc et PayPal** : PayPal n'accepte pas le dirham (MAD). Une commande livrée au Maroc ne propose donc pas PayPal. Quand PayPal est configuré, la carte passe aussi par PayPal : elle est retirée aussi, et il reste le virement et le paiement à la livraison. En mode simulé, la carte reste proposée.
- **Paiement à la livraison** : il est marqué payé par l'admin **avant** l'expédition (une seule machine à états pour tous les moyens hors ligne).
- **Motif d'ajustement de stock** : gardé dans le journal d'audit uniquement (pas de table de mouvements de stock dans le schéma).
- **Collections** : ni suppression ni désactivation ; pas de colonne `updated_at`, donc rechargement complet côté ETL (comme `countries`, `cities`, `categories`, `product_prices`).
- **Statuts d'expédition** `preparing` et `lost` : présents dans le schéma, non utilisés par les écrans.
- `admin_id` 0 dans le journal d'audit = action d'un script en ligne de commande.
- **Visuels produits** : les produits n'ont pas de photo. L'interface affiche un visuel de remplacement teinté par le coloris. Une photo déposée en `public/assets/products/<slug>.jpg` le remplace sans modifier le code.
- **Tri des tableaux d'administration** : il porte sur la page affichée (20 lignes pour les produits, commandes et retours), pas sur l'ensemble des résultats : l'API d'administration ne propose pas de paramètre de tri. Les coupons et collections, listés en entier, sont triés en totalité.
- **Générateur de données** : les clients générés ne peuvent pas se connecter (mot de passe inutilisable) ; il efface le catalogue de démonstration (voir [docs/DATA_GENERATOR.md](docs/DATA_GENERATOR.md), § 6).
- **Polices des pages d'erreur PHP** : copiées dans `public/assets/fonts/`, car ces pages n'utilisent pas Vite. Pour changer de police, il faut aussi les remplacer là (voir `docs/DESIGN_SYSTEM.md`, § 8).
