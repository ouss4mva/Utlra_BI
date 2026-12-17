# Architecture d'Ultra Shop

Application e-commerce de la marque fictive **Ultra** (6 pays dont le Maroc, EUR / GBP / USD / MAD).
Ses données (base `ultra_oltp`) alimentent ensuite l'entrepôt de données via l'ETL Pentaho.

- **Backend** : PHP 8.1+, PDO, MVC maison sans framework ni Composer. Il ne sert que deux choses : l'API JSON `/api/v1` et une coquille HTML unique.
- **Frontend** : application React (JavaScript/JSX, React Router), dans `frontend/`, compilée par Vite dans `public/build/`.

## 1. Les couches

```
 Navigateur (React)          client API / curl           script CLI
     │  GET /n'importe-quelle-page        │                    │
     │  fetch /api/v1/...                 │                    │
     ▼                                    ▼                    │
 public/index.php ─── contrôleur frontal unique (web)       scripts/bootstrap.php (CLI)
            │                                                        │
            ▼                                                        │
 Core\App::bootstrap()  Autoloader · Config · ErrorHandler · Logger · View   ◄──┘
            │
            ▼
 Core\Request ──► Core\Router ──► [Middlewares] ──► Controller / Api\Controller
                   routes/api.php  (/api/v1, JSON)         │
                   routes/web.php  (toute autre URL :      ▼
                                    coquille React)
                                              Services (règles métier, transactions)
                                                           │
                                                           ▼
                                              Models (le SEUL endroit avec du SQL)
                                                           │
                                                           ▼
                                              Core\Database (PDO) ──► MySQL ultra_oltp
            ┌──────────────────────────────────────────────┘
            ▼
 Core\Response : json() {"ok":...}  │  html() (coquille spa.php, pages d'erreur)
```

Les exceptions remontent jusqu'à `Core\ErrorHandler`, qui renvoie du JSON pour `/api/...` et une page HTML minimale sinon.

**Qui fait quoi.**
- PHP détient toutes les règles : validation, authentification, rôles, CSRF, UTM, calculs. React n'en duplique aucune ; il affiche les messages renvoyés par l'API.
- React gère l'affichage, la navigation (React Router) et l'état de l'interface. Ses gardes (`RequireAuth`, `RequireGuest`) ne servent qu'à l'affichage : la protection réelle est le middleware PHP de chaque endpoint.

## 2. Rôle de chaque dossier

| Dossier | Rôle |
|---|---|
| `public/` | Seul dossier exposé au web : `index.php`, `.htaccess`, `assets/` (images, `css/error.css` des pages d'erreur PHP), `build/` (frontend compilé, ignoré par git). |
| `frontend/` | Application React (voir § 9). `npm run build` écrit dans `public/build/`. |
| `app/Core/` | Noyau technique, sans règle métier (voir le tableau suivant). |
| `app/Middleware/` | Filtres exécutés avant un contrôleur : `auth`, `guest`, `admin`, `csrf`, `utm` (voir § 6). |
| `app/Models/` | Accès aux données. **Seul endroit où l'on écrit du SQL.** Un modèle par entité ou domaine (`Geo`, `Product`, `Order`). |
| `app/Services/` | Règles métier qui touchent plusieurs tables ou demandent une transaction (`CheckoutService`, `CouponService`...). |
| `app/Controllers/` | `SpaController` : renvoie la coquille HTML de React pour toute URL hors `/api`. |
| `app/Controllers/Api/` | Contrôleurs de l'API JSON `/api/v1`. C'est là que se trouvent tous les contrôleurs métier. |
| `app/Views/` | `spa.php` (coquille React), `layouts/main.php` et `errors/` (404 de fichier, 405, 500). |
| `routes/` | `api.php` (API sous `/api/v1`, chargé en premier) et `web.php` (une seule route : la coquille React). |
| `config/` | `config.example.php` (versionné) ; `config.php` (local, ignoré par git) ; `config.docker.php` (versionné, sans secret : configuration du conteneur Docker, lue dans les variables d'environnement). |
| `database/` | `ultra_reference_data.sql` : données de référence (devises, pays, villes, catégories, collections, coupons), rejouable. La structure reste `ultra_oltp.sql`. |
| `storage/logs/` | Journaux `app-AAAA-MM-JJ.log` (ignorés par git). |
| `storage/throttle/` | Compteurs d'échecs (connexion : un fichier par couple e-mail + IP ; changement de mot de passe : un par client), ignorés par git. |
| `tests/` | `run.php` (tests automatiques, `php tests/run.php`) et scénarios de test manuels (`auth_scenario.md`, `catalog_scenario.md`, `cart_scenario.md`, `checkout_scenario.md`, `account_scenario.md`). |
| `scripts/` | Scripts en ligne de commande ; `bootstrap.php` charge le noyau. |
| `docker/` | Configuration de l'image Docker : site Apache (`apache/000-default.conf`) et réglages PHP (`php/ultra.ini`). À la racine du projet : `Dockerfile`, `docker-compose.yml`, `.env.example`, `.dockerignore`. Voir `docs/DOCKER.md`. |
| `generator/` | Générateur de données en Python (`generate_data.py`, paquet `ultra_data/`, tests) : historique de ventes cohérent pour l'ETL. Voir `docs/DATA_GENERATOR.md`. |
| `docs/` | Documentation. |

Les dossiers `app/`, `config/`, `database/`, `docker/`, `frontend/`, `generator/`, `routes/`, `scripts/`, `storage/` et `tests/` contiennent un `.htaccess` `Require all denied` :
même si le projet est copié tel quel dans `htdocs`, ils ne sont jamais servis.

### Classes du noyau (`app/Core`)

| Classe | Rôle |
|---|---|
| `Autoloader` | `App\Foo\Bar` → `app/Foo/Bar.php`. |
| `App` | `bootstrap()` (commun web et CLI) puis `run()` (cycle web). Donne `rootPath()` et `basePath()`. |
| `Config` | Lit `config/config.php` : `Config::get('db.host')`. |
| `Request` | Méthode (avec `_method` pour PUT/DELETE depuis un formulaire), chemin relatif au dossier de base, query, corps JSON ou formulaire, en-têtes, IP, `isApi()`. |
| `Router` | GET/POST/PUT/PATCH/DELETE, paramètres `{slug}` ou `{id:\d+}`, groupes (préfixe + middlewares), 404 et 405. |
| `Controller` | Base des contrôleurs : `view()`, `json()`, `jsonError()`, `redirect()`, `notFound()`. |
| `View` | Rendu d'une vue PHP (coquille React, pages d'erreur) ; `View::partial()`. |
| `Vite` | Balises du frontend : modules du serveur Vite en développement, sinon fichiers de `public/build` lus dans le manifest. |
| `Response` | `html()`, `json()`, `jsonError()`, `redirect()`, code HTTP, en-têtes de sécurité. |
| `Database` | Connexion PDO unique et paresseuse (session MySQL en UTC), `run($sql, $params)`, `transaction(callable)`, `queryCount()` (en-tête `X-Debug-Queries` en mode debug). |
| `Clock` | Dates UTC : `now()`, `fromDb()`, `iso()` (DATETIME → `2026-12-13T10:05:00Z` pour l'API). |
| `Session` | Session sécurisée démarrée à la demande. |
| `Csrf` | Jeton par session, en-tête `X-CSRF-Token` (ou champ `_csrf`), renouvelé à la connexion. |
| `Validator` | Règles `required|email|max:150|same:x|different:x|min_age:18|raw`... |
| `Auth` | Client connecté : `check()`, `id()`, `user()`, `isAdmin()`, `currency()`, `login()`, `logout()`. |
| `Utm` | Capture et lecture des UTM : `Utm::first()` (cookie), `Utm::last()` (session). |
| `ValidationException`, `AuthException` | Erreurs métier portant un code HTTP (422/409, 401/429) et des messages par champ. |
| `Money` | Calculs d'argent en centimes entiers ; `parsePositive("49.90")` pour les prix saisis par l'admin. |
| `AuditLog` | Journal des actions admin : une ligne JSON par action dans `storage/logs/admin_audit.log`, clés sensibles retirées. |
| `Slug` | `Slug::from(texte)` et `Slug::unique(base, existe)` : slug ASCII, suffixe `-2`, `-3`… si déjà pris. |
| `ErrorHandler` | Erreurs → 404/500 HTML ou JSON, journalisation. |
| `Logger`, `HttpException` | Journal fichier ; exception portant un code HTTP. |
| `helpers.php` | Fonctions globales `e()`, `url()`, `asset()`. |

## 3. Règles

1. **Séparation stricte.**
   - Aucun SQL hors de `app/Models`.
   - Aucune règle métier dans les contrôleurs ni dans les vues.
   - Aucune règle métier dans React : il appelle l'API et affiche ce qu'elle renvoie (données, messages, erreurs par champ).
   - Un contrôleur lit la requête, appelle Services ou Models, puis renvoie du JSON.
2. **Une seule porte d'entrée pour les données : l'API.** React, curl et tout autre client passent par `/api/v1`. Les scripts CLI appellent directement les mêmes Services et Models (ex. `create_admin.php` → `AuthService`).
3. **Requêtes préparées uniquement**, avec paramètres nommés (`:iso`). Jamais de valeur concaténée dans du SQL.
4. **Échappement.** Dans les vues PHP, toute sortie HTML passe par `e()` (seul `$content`, déjà rendu, est affiché brut dans le layout). Dans React, le JSX échappe tout seul ; `dangerouslySetInnerHTML` est interdit.
5. **Enveloppe JSON unique.** `{"ok":true,"data":...}` ou `{"ok":false,"error":"message"}`, avec `"fields":{"champ":"message"}` pour les erreurs de validation (422) et les conflits (409). Toujours via `Response::json()` / `Response::jsonError()`.
6. **Argent en centimes entiers (`int`), jamais en `float`.**
   - Lecture : PDO renvoie les `DECIMAL` en texte, donc `Money::toCents($row['price'])`.
   - Écriture : `Money::fromCents($cents)`.
   - Affichage : `Money::format($cents, 'EUR')`.
   - Taux et remises : `Money::multiply($cents, $row['fx_rate_to_eur'])` et `Money::percent($cents, $coupon['discount_percent'])`.
7. **Transactions** pour toute opération sur plusieurs tables :
   ```php
   $result = Database::instance()->transaction(function (Database $db) { ... });
   ```
   COMMIT si tout passe ; ROLLBACK puis exception relancée sinon. Pas de transaction imbriquée : un appel interne réutilise celle qui est ouverte.
8. **Erreurs.**
   - `display_errors` est toujours désactivé.
   - Les erreurs 5xx sont journalisées dans `storage/logs`.
   - Une URL `/api/...` reçoit du JSON. Une URL de page reçoit la coquille React : avec le code **200** si le chemin est une page connue (`SpaController::PAGES`), sinon **404** (React affiche alors sa page 404). PHP ne rend une page d'erreur HTML (`app/Views/errors/404|403|500.php`) que pour un fichier absent (`/x.css`), une méthode refusée (405) ou une erreur serveur (500).
   - Côté React, `ErrorBoundary` (dans `Layout`) remplace une page qui plante par « Something went wrong », sans détail ; il se réinitialise au changement de page.
   - Le détail technique n'apparaît sur la page que si `app.debug = true`.
   - Le statut est envoyé avec une ligne complète (`HTTP/1.1 419 Page Expired`) : sinon Apache transforme les codes non standard en 500.
9. **Aucun secret dans le dépôt** : tout est dans `config/config.php`, ignoré par git.
10. **CLI.** `scripts/bootstrap.php` charge Autoloader, Config, ErrorHandler et Database (à la première requête), sans requête web.
11. **Nommage.**
    - Namespace = dossier (`App\Controllers\Api\GeoApiController` → `app/Controllers/Api/GeoApiController.php`).
    - Une classe par fichier, en PascalCase.
    - Models au singulier (`Product`, `Order`) ; Services suffixés `Service`.
    - Contrôleurs suffixés `Controller` (`ApiController` pour l'API).
    - `declare(strict_types=1);` en tête de **chaque** fichier PHP.
    - Commentaires en français, interface en anglais, tables et colonnes en anglais (celles de `ultra_oltp.sql`, qui fait référence).
    - React : un composant par fichier `.jsx` en PascalCase (`LoginPage.jsx`), hooks en `useXxx.js`, pages suffixées `Page`.
12. **Fuseau horaire : UTC partout.**
    - PHP : `date_default_timezone_set('UTC')` dans `App::bootstrap()` (imposé, plus de réglage `app.timezone`).
    - MySQL : `SET time_zone = '+00:00'` à chaque connexion (`PDO::MYSQL_ATTR_INIT_COMMAND` dans `Database::connect()`). `NOW()`, `CURRENT_TIMESTAMP` et les colonnes `created_at` / `updated_at` sont donc en UTC, comparables aux dates calculées en PHP (fenêtre de retour).
    - L'API renvoie les dates en ISO 8601 avec `Z` (`Clock::iso()`) ; le navigateur les affiche dans le fuseau du client.
    - `php scripts/check.php` affiche les deux fuseaux et l'écart entre l'heure PHP et `NOW()`.
    - Une requête lancée à la main dans le client `mysql` est dans le fuseau du serveur : commencer par `SET time_zone = '+00:00';` ou utiliser `UTC_TIMESTAMP()`.

## 4. Recettes

### Ajouter un endpoint d'API (route + contrôleur)

1. Dans `routes/api.php`, à l'intérieur du groupe `/api/v1` :
   ```php
   $r->get('/products/{slug}', [ProductApiController::class, 'show']);
   ```
2. Contrôleur `app/Controllers/Api/ProductApiController.php`. Les paramètres de route arrivent en arguments nommés, avec le même nom que dans la route :
   ```php
   final class ProductApiController extends Controller
   {
       public function show(string $slug): Response
       {
           $product = (new Product())->findBySlug($slug) ?? $this->notFound();  // 404 JSON
           return $this->json($product);                                         // {"ok":true,"data":{...}}
       }
   }
   ```

### Ajouter une page React

Aucune route PHP à ajouter : toute URL hors `/api` reçoit déjà la coquille.
1. Composant `frontend/src/pages/ProductPage.jsx`, qui lit ses données avec `useApi` :
   ```jsx
   export default function ProductPage() {
       const { slug } = useParams();
       const { data, error, loading } = useApi(`/products/${encodeURIComponent(slug)}`);
       ...
   }
   ```
2. Route dans `frontend/src/App.jsx` : `<Route path="products/:slug" element={<ProductPage />} />`, à l'intérieur de `RequireAuth` si la page est réservée aux clients connectés.
3. Écriture (POST, PUT, DELETE) : `api('/cart', { method: 'POST', body: {...} })`. Le jeton CSRF est ajouté automatiquement ; une `ApiError` porte `status`, `message` et `fields`.

### Ajouter un modèle

`app/Models/Product.php`, `final class Product extends Model`. Le SQL ne s'écrit qu'ici, avec `fetchAll()`, `fetchOne()`, `fetchValue()`, `execute()` et `$this->db->lastInsertId()`.
Le modèle convertit les types : `(int)` pour les identifiants, `Money::toCents()` pour les montants.

### Ajouter un service

`app/Services/CheckoutService.php`. Il orchestre plusieurs modèles dans une transaction :
```php
final class CheckoutService
{
    public function placeOrder(int $customerId, array $cart, ...): int
    {
        return Database::instance()->transaction(function () use (...) {
            // contrôle et baisse du stock (Variant), devise du pays de livraison (Geo),
            // taux EUR (Currency), coupon (Coupon), insertion Order + OrderItem + Payment, UTM
            return $orderId;
        });
    }
}
```
Les modèles utilisés dans la transaction partagent la même connexion (`Database::instance()`).

### Ajouter un middleware

Classe dans `app/Middleware/` qui implémente `MiddlewareInterface::handle(Request $request, Closure $next): Response`.
On la branche sur une route ou un groupe :
```php
$router->alias('role', RoleMiddleware::class);   // 'role:admin' -> new RoleMiddleware('admin')
$router->group(['prefix' => '/admin', 'middleware' => ['auth', 'role:admin']], function (Router $r) { ... });
```

### Ajouter un script en ligne de commande

```php
<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
// Models et Services utilisables directement
```
Exemple : `php scripts/check.php`.

## 5. Dossier de base (sous-dossier XAMPP)

`Request` déduit le dossier de base de `SCRIPT_NAME`. `url('/x')` et `asset('img/logo.svg')` le préfixent automatiquement.
La coquille le transmet à React (`basePath`) : il sert de `basename` à React Router et de préfixe aux appels `/api/v1`. Vite compile avec des chemins relatifs (`base: './'`), donc le même build marche à la racine et dans un sous-dossier.

| Accès | Dossier de base |
|---|---|
| `php -S localhost:8000 -t public` | `""` |
| `http://localhost/ultra-shop/public/` | `/ultra-shop/public` |
| `http://localhost/ultra-shop/` (via le `.htaccess` racine) | `/ultra-shop` |

`app.url` dans la configuration force une valeur si la détection ne convient pas (proxy, alias Apache).

## 6. Middlewares

Déclarés par alias dans `App::run()` et appliqués dans les fichiers de routes.

| Alias | Classe | Effet |
|---|---|---|
| `utm` | `UtmMiddleware` | Sur la route de la coquille React (GET hors `/api`) : capture les UTM de la page d'arrivée (§ 8). |
| `csrf` | `CsrfMiddleware` | Sur POST, PUT, PATCH, DELETE de l'API : jeton obligatoire, sinon **419** JSON. |
| `guest` | `GuestMiddleware` | `POST /auth/register`, `/auth/login` : **409** « Already authenticated » si déjà connecté. |
| `auth` | `AuthMiddleware` | **401** JSON « Unauthenticated ». |
| `admin` | `AdminMiddleware` | **404** (même réponse qu'une route inconnue) si le rôle n'est pas `admin` : l'espace admin n'est pas révélé. À placer après `auth`. |

Ordre : toute l'API passe par `['csrf']`, la coquille par `['utm']`.
Les middlewares d'une route s'exécutent dans l'ordre de déclaration : groupe extérieur d'abord.

**Jeton CSRF côté client.**
- React : la coquille transmet le jeton (`csrfToken`), et `api()` (`frontend/src/api/client.js`) l'envoie dans `X-CSRF-Token`. Sur un 419 (session expirée), `api()` demande un nouveau jeton à `GET /api/v1/csrf` et refait la requête une seule fois.
- Client API externe : `GET /api/v1/csrf`, puis l'en-tête `X-CSRF-Token` en gardant le cookie de session.
- Le jeton change à la connexion : `/api/v1/auth/login` et `/register` renvoient le nouveau dans `csrf_token`.

## 7. Authentification

```
LoginPage (React) ─ api('/auth/login') ─► POST /api/v1/auth/login
   ─► CsrfMiddleware ─► GuestMiddleware ─► AuthApiController::login ─► AuthService::login(email, mot de passe, ip)
                                                        │  1. LoginThrottleService::lockedFor()  → 429 si bloqué
                                                        │  2. Customer::findByEmail()
                                                        │  3. password_verify() (hash factice si e-mail inconnu)
                                                        │     échec → recordFailure() → 401 "Invalid email or password"
                                                        │              (5e échec consécutif → 429, blocage 15 min)
                                                        │  4. password_needs_rehash() → Customer::updatePasswordHash()
                                                        │  5. Auth::login(id) : session_regenerate_id(true),
                                                        │     session['customer_id'] = id, nouveau jeton CSRF
                                                        ▼
                     {"user":{...profil public...}, "csrf_token":"<nouveau>"}
                                                        ▼
   AuthContext : nouveau jeton + user ; RequireGuest renvoie vers next (chemin interne validé) ou /account
```

**Règles d'authentification**
- **Mêmes services partout.** API (`Api\AuthApiController`) et CLI (`scripts/create_admin.php`) appellent `AuthService`.
- **Côté React.** `AuthContext` garde le profil public du client. Au chargement, il le lit dans la coquille (`user`, rempli par PHP depuis la session) : pas d'appel supplémentaire. Sur un 401 de l'API, il oublie le client.
- **Session.** Elle ne contient que `customer_id`. `Auth::user()` relit le client en base une fois par requête, si bien qu'un changement de rôle s'applique immédiatement.
- **Profil exposé.** Il passe toujours par `Customer::publicProfile()`, qui retire `password_hash`. `findWithGeo()` ajoute la ville, le pays (`country_iso`) et la devise (`currency_code`).
- **Devise.** `Auth::currency()` renvoie la devise du pays du client connecté, ou `EUR` pour un visiteur.
- **Inscription.** `AuthService::register()` :
  - valide (Validator, plus le pays existant et la ville du pays, via `Geo`) ;
  - refuse un e-mail existant (409) ;
  - hache avec `PASSWORD_BCRYPT` ;
  - insère avec `role='customer'`, et `first_utm_*` issus de `Utm::first()`, jamais du formulaire ;
  - connecte le client.
- **Redirection `next`.** `RequireAuth` envoie un visiteur vers `/login?next=<page demandée>`. Après connexion, `next` n'est suivi que si c'est un chemin interne commençant par un seul `/` (`frontend/src/utils/safeNext.js`). Sinon, redirection vers `/account`. Une redirection côté client ne peut de toute façon pas quitter le site (React Router reste sur la même origine).
- **Limitation des tentatives.** `LoginThrottleService` écrit un fichier `storage/throttle/sha1(email|ip).json` (verrou `flock`).
  - Un succès remet le compteur à zéro.
  - Des échecs plus vieux que 15 minutes ne comptent plus.
- **Erreurs.**
  - `ValidationException` et `AuthException` deviennent du JSON dans l'ErrorHandler (422, 409, 401, 429, avec `fields`).
  - React affiche `error` en bandeau et `fields` sous chaque champ ; la saisie est gardée, les mots de passe sont vidés.

## 8. Gestion des UTM

| | Première visite | Dernière visite |
|---|---|---|
| Stockage | cookie `ultra_utm_first` (JSON, 90 jours, httponly, SameSite=Lax) | session `utm_last` |
| Écriture | seulement si le cookie n'existe pas encore | à chaque chargement de la coquille dont l'URL contient au moins un `utm_*` (les trois valeurs sont remplacées) |
| Lecture | `Utm::first()` | `Utm::last()` |
| Usage | `customers.first_utm_source`, `first_utm_campaign` à l'inscription | `orders.utm_source`, `utm_medium`, `utm_campaign` à la commande (prompt suivant) |

Nettoyage de chaque valeur, à l'écriture **et** à la lecture (le cookie vient du client) :
- passage en minuscules ;
- seuls les lettres, chiffres, `.`, `-` et `_` sont gardés ;
- 100 caractères au maximum ;
- une valeur vide devient `null`.

Les UTM sont lus dans l'URL de la page d'arrivée, quand PHP sert la coquille. Une navigation interne de React (sans rechargement) ne passe pas par PHP : un lien interne avec `?utm_source=` n'est donc pas capturé, ce qui est voulu (seule compte la source externe).

## 9. Frontend React (`frontend/`)

| Fichier ou dossier | Rôle |
|---|---|
| `package.json`, `vite.config.js` | Dépendances (React, React Router, Vite) et compilation vers `../public/build` avec manifest. |
| `src/main.jsx` | Point d'entrée : `BrowserRouter` (basename = dossier de base), `AuthProvider`, styles. |
| `src/App.jsx` | Table des routes React, gardes `RequireAuth` / `RequireGuest`. |
| `src/boot.js` | Lit les données injectées par PHP (`<script id="ultra-boot">`) : `appName`, `basePath`, `csrfToken`, `user`, `currency`, `currencies`, `cartCount`, `freeShippingFrom` (seuil de livraison offerte par devise, objets Money, lecture seule). |
| `src/api/client.js` | `api(path, {method, body})` : enveloppe JSON, jeton CSRF, `ApiError` (status, message, fields), nouvel essai sur 419. |
| `src/auth/AuthContext.jsx` | `useAuth()` : `user`, `isAdmin`, `login`, `register`, `logout`, `refresh`. |
| `src/hooks/` | `useApi(path)` (lecture GET avec annulation), `useCached`, `useDialog` (focus piégé, Échap, retour du focus pour `Modal` et `Drawer`), `usePageTitle(title)`. |
| `src/components/` | `Layout`, `Header`, `Footer`, `CartDrawer`, `AuthLayout`, `ProductCard`, `ProductImage` (visuel 4:5 de remplacement), `Field` (libellé + erreur accessibles), `Alert`, `Pagination`, `guards.jsx` ; `components/ui/` : composants du système de design (voir `docs/DESIGN_SYSTEM.md`). |
| `src/pages/` | Une page par route : `HomePage`, `ShopPage`, `ProductPage`, `CartPage`, `CheckoutPage`, `LoginPage`, `RegisterPage`, `NotFoundPage`… ; `pages/account/` : espace client (`AccountLayout` et ses pages, voir § 13). |
| `src/admin/` | Espace admin, chargé à part (`React.lazy`, fichier `AdminApp-*.js`) : `AdminApp` (barre latérale et routes), `useAction` (envoi protégé contre le double clic), une page par écran (voir § 14). |
| `src/styles/` | `index.css` importe dans l'ordre `fonts`, `tokens` (seul fichier de jetons), `base`, `components`, `layout`, `pages` ; `admin.css` est importé par `AdminApp` (fichier à part). Voir `docs/DESIGN_SYSTEM.md`. |

**Chargement d'une page**

```
GET /account ─► routes/web.php ─► [utm] ─► SpaController::show
                  └─► spa.php : <div id="root"> + données de démarrage (JSON) + <script> de Vite::assets()
Navigateur ─► main.jsx ─► React Router ─► RequireAuth ─► AccountLayout ─► OverviewPage ─► api('/account') ─► GET /api/v1/account
```

- **Production** : `npm run build` écrit `public/build/assets/*.js|css` et `public/build/.vite/manifest.json`. `Core\Vite` lit le manifest pour trouver le fichier de l'entrée `src/main.jsx`.
- **Développement** : avec `frontend.dev_server` renseigné, la coquille charge les modules depuis `npm run dev` (`@vite/client`, préambule React Refresh, `src/main.jsx`). On continue d'ouvrir l'URL PHP : même origine pour la session et le CSRF, capture des UTM conservée.
- La coquille est envoyée avec `Cache-Control: no-store`, car elle contient le jeton CSRF et le profil du client.

## 10. Catalogue

```
ShopPage / ProductPage / HomePage (React)
   │  GET /api/v1/products?…&currency=EUR   /products/{slug}   /catalog/filters   /catalog/home
   ▼
Api\CatalogApiController ──► CurrencyContext::resolve(?currency)   (sans ?currency : devise courante)
   │
   ▼
CatalogService  search() · detail() · filters() · home() · normalize()
   │
   ▼
Product · ProductVariant · Price · Category · Collection · Review   (seul endroit avec du SQL)
```

**Devise courante (`Services\CurrencyContext`).**
- `current()` : choix du visiteur en session (`POST /api/v1/currency`, CSRF) s'il est dans la table `currencies` ; sinon la devise du pays du client connecté (`Auth::currency()`) ; sinon EUR.
- `resolve($code)` : devise demandée explicitement par l'API (`?currency=GBP`), sans toucher à la session ; code inconnu → 422.
- La coquille transmet la devise courante et la liste des devises à React (`boot.currency`, `boot.currencies`). React envoie `?currency=` à chaque appel du catalogue, ce qui recharge les prix quand le visiteur change de devise.

**Règle des prix.**
- Un produit n'est visible (liste, fiche, accueil, produits liés) que s'il est actif **et** a un prix dans la devise courante : jointure sur `product_prices` avec cette devise. Aucune conversion à la volée.
- Les montants sortent en centimes avec leur texte : `{"amount":7900,"currency":"EUR","formatted":"€79.00"}`. React affiche `formatted` et ne calcule jamais d'argent.
- `Money::format()` utilise une table fixe de symboles (€, £, $) devant le montant, deux décimales, point décimal. `currencies.symbol` contient le code et n'est pas utilisé pour l'affichage.
- `min_price` / `max_price` sont exprimés dans la devise affichée : `max_price=80` vaut 80 € en EUR et 80 £ en GBP.

**Filtres (`CatalogService::normalize`).** Une valeur invalide n'est jamais une erreur : elle est ignorée ou bornée.

| Paramètre | Règle |
|---|---|
| `category` | slug ; une famille inclut ses sous-catégories (`c.slug = :x OR famille.slug = :x`) |
| `collection` | `collection_id` entier positif |
| `gender` | `women`, `men`, `unisex`, `kids` |
| `size`, `color` | portés par **une même** variante active |
| `min_price`, `max_price` | décimal à 2 chiffres au plus, dans la devise affichée ; inversés si min > max |
| `q` | recherche dans le nom, 100 caractères ; `%`, `_` et `!` échappés (`LIKE … ESCAPE '!'`) |
| `sort` | liste blanche `Product::SORTS` (`newest`, `price_asc`, `price_desc`) ; autre valeur → `newest`. La valeur reçue n'entre jamais dans le SQL. |
| `page`, `per_page` | page ≥ 1 ; `per_page` 12 par défaut, borné à 48 |

**Nombre de requêtes (fixe, quel que soit le nombre de produits).** Mesuré avec `X-Debug-Queries` :

| Appel | Requêtes | Détail |
|---|---|---|
| `GET /api/v1/products` | 3 (2 si aucun résultat) | devises, `COUNT(*)`, page de produits (prix et `in_stock` dans la même requête) |
| `GET /api/v1/products/{slug}` | 6 | devises, produit + prix, variantes, note moyenne et répartition des notes (`rating.distribution`, de 5 à 1), 5 derniers avis, 4 produits liés |
| `GET /api/v1/catalog/home` | 3 | devises, collection courante, 8 produits |
| `GET /api/v1/catalog/filters` | 3 | catégories, collections, tailles et coloris |

Un client connecté ajoute une requête (son profil, `Auth::user()`). Aucune requête n'est exécutée dans une boucle ; les listes d'identifiants passent par `IN (:p0, :p1, …)` (`Model::inList`).

**Stock.** Le stock exact ne quitte jamais les Services :
- liste : `in_stock` (au moins une variante active avec un stock > 0), pastille *Sold out* sinon ;
- fiche : pour chaque coloris et chaque taille, `available` (stock > 0) et `low_stock` (stock de 1 à 3).

**Contrat pour le panier et la commande.** Montants en centimes ; `stock_qty` réservé aux Services.

| Méthode | Renvoie |
|---|---|
| `ProductVariant::findActiveWithPrice(int $variantId, string $currency)` | `{id, product_id, sku, size, color, stock_qty, name, slug, image_url, unit_cost_eur, price}`, ou `null` si la variante ou le produit est inactif, ou sans prix dans cette devise |
| `ProductVariant::findActiveByIds(array $ids, string $currency)` | une requête ; tableau `variant_id => ligne` (même forme). Variante absente = inactive ou supprimée ; `price` = `null` si pas de prix dans cette devise |
| `ProductVariant::listByProduct(int $productId)` | variantes actives `{id, sku, size, color, stock_qty}` |
| `Price::forProducts(array $productIds, string $currency)` | une requête ; `product_id => centimes` (produit absent = pas de prix) |
| `Price::set(int $productId, string $currency, int $cents)` | crée ou remplace un prix |

**Données de démonstration.** `scripts/seed_demo_catalog.php` crée 12 produits `demo-` en passant uniquement par les Models (une transaction par produit) : 8 sous-catégories, 4 collections, tailles XS à XL (S à XXL pour les vestes), 2 à 3 coloris, prix EUR / GBP / USD / MAD, une veste entièrement en rupture, un manteau en stock faible, et quelques tailles en rupture ailleurs. `--purge` supprime prix, variantes et produits `demo-`, sauf ceux qui ont une ligne de commande ou un avis (clé étrangère sans cascade).

## 11. Panier, codes promo, livraison

```
CartPage / ProductPage (React)          badge de l'en-tête : boot.cartCount puis item_count de chaque réponse
   │  GET /api/v1/cart · POST /cart/items · PUT|DELETE /cart/items/{id} · DELETE /cart · POST|DELETE /cart/coupon
   ▼
Api\CartApiController  (lit la requête, renvoie CartService::summary())
   ▼
CartService ──► CouponService ──► Coupon (Model)
   │        ──► DiscountAllocator (fonction pure)
   │        ──► ShippingService (config shipping)
   ▼
ProductVariant::findActiveByIds / findActiveWithPrice   (CurrencyContext : devise courante)
```

**Session.** Le panier ne contient que `[variant_id => quantité]` (clé `cart`). S'y ajoutent le code promo saisi (`cart_coupon`, le code seul) et les horodatages des essais de code (`coupon_attempts`). Aucun prix, nom ni stock n'est gardé : tout est relu à chaque lecture, en une requête, dans la devise courante. Le badge de l'en-tête additionne les quantités de la session (`CartService::count()`), sans SQL.

**Flux d'une lecture (`CartService::get`).**
1. Variantes du panier relues en une requête (`findActiveByIds`).
2. Chaque ligne est vérifiée. Ligne retirée, avec un avertissement : variante ou produit inactif, pas de prix dans la devise courante, stock à 0. Quantité ramenée au stock si elle le dépasse, avec l'avertissement « Only N left of … » : c'est le seul endroit où un stock exact est montré.
3. La session est réécrite si quelque chose a changé ; les avertissements partent dans `warnings`.

**Règles des quantités.**
- Entier de 1 à 10 par ligne (0 retire la ligne avec `PUT`) ; texte de chiffres accepté (`"2"`), tout le reste → 422 sur `quantity`.
- 20 lignes au plus : la 21e variante → 422 sur `variant_id`.
- La même variante ajoutée deux fois cumule les quantités, plafonnées à 10 puis au stock (avertissement, pas d'erreur).
- Variante inconnue, inactive ou sans prix → 422 ; taille épuisée → 422 « This size is sold out. ».

**Codes promo (`CouponService`).**
- `Coupon::findByCode` retire tous les blancs et passe en majuscules (`" welcome 10 "` → `WELCOME10`). Lecture seule : `times_used` n'augmentera qu'à la commande.
- `CouponService::evaluate($coupon, $subtotal, $date)` est une fonction pure. Elle refuse un code inconnu, inactif (`is_active = 0`), pas encore commencé (`date < start_date`), expiré (`date > end_date`) ou épuisé (`max_uses ≤ times_used`). Une date nulle n'est pas vérifiée ; les bornes sont incluses.
- Remise = `Money::percent(sous-total, discount_percent)`, arrondie au centime (demi vers le haut), jamais au-dessus du sous-total.
- Tout refus renvoie le même message neutre, « This code is not valid. » (422 sur `code`) : on ne révèle pas si un code existe.
- Le code est revalidé à chaque lecture du panier. S'il ne vaut plus rien, il est retiré avec l'avertissement « The code X is no longer valid and was removed. ». Il ne dépend pas de la devise : changer de devise le garde.
- 10 essais par session sur une fenêtre glissante de 10 minutes, puis 429 avec `Retry-After`.

**Répartition de la remise (`DiscountAllocator::allocate`).** Fonction pure, en entiers.
- Chaque ligne reçoit `floor(remise × ligne / total)`.
- Les centimes restants, moins nombreux que les lignes, vont aux lignes dont le reste de la division est le plus grand ; à égalité, la ligne la plus chère, puis l'ordre d'origine.
- Garanties : somme = remise exacte, aucune ligne au-dessus de son montant. Exemple : 10 % de [19,99 ; 29,99 ; 0,01] = 5,00 → [2,00 ; 3,00 ; 0].
- La part de chaque ligne est renvoyée dans `lines[].discount`, prête pour `order_items` (prompt 5).

**Livraison (`ShippingService`).**
- Tarifs dans `config/config.php` → `shipping`, en centimes et dans la devise du pays :

  | Pays | Frais | Offerte dès |
  |---|---|---|
  | FR | 4,90 € | 60,00 € |
  | DE, ES | 5,90 € | 60,00 € |
  | GB | 4,99 £ | 55,00 £ |
  | US | 7,99 $ | 70,00 $ |

- `quote($iso, $sousTotalAprèsRemise)` renvoie `{country, currency, fee, free, free_from, remaining}`.
- Le panier n'estime la livraison que si le client est connecté **et** que la devise affichée est celle de son pays. Sinon il affiche « Calculated at checkout » et un total hors livraison (`total_includes_shipping: false`).

**Invariant.** `total = subtotal − discount + shipping`, en centimes entiers (`shipping` vaut 0 quand il n'est pas estimé). Somme des `lines[].discount` = `discount`.

**Contrat de `GET /api/v1/cart`** (toutes les routes du panier renvoient ce même objet) :

```json
{
  "currency": "EUR",
  "lines": [{"variant_id": 96, "product_id": 9, "name": "…", "slug": "…", "size": "M", "color": "Beige",
             "image_url": null, "quantity": 2, "unit_price": {"amount": 5999, "currency": "EUR", "formatted": "€59.99"},
             "line_total": {…}, "discount": {…}}],
  "warnings": ["Only 2 left of …: quantity updated."],
  "item_count": 2,
  "subtotal": {…}, "coupon": {"code": "WELCOME10", "percent": "10"} | null, "discount": {…},
  "shipping": {"status": "estimated" | "at_checkout" | "none", "country": "FR" | null,
               "fee": {…} | null, "free": false, "remaining": {…} | null},
  "total": {…}, "total_includes_shipping": true,
  "limits": {"max_quantity": 10, "max_lines": 20}
}
```

**Connexion et déconnexion.** `Auth::login()` change l'identifiant de session (`session_regenerate_id(true)`) sans vider `$_SESSION` : le panier et le code promo sont conservés. La déconnexion détruit la session, donc le panier.

**Nombre de requêtes.** `GET /api/v1/cart` : 3, quel que soit le nombre de lignes (devises, variantes, coupon). Un ajout en fait 1 de plus (la variante ajoutée) ; un client connecté ajoute son profil.

**Pages.** Le panier est une page React (`/cart`) qui ne parle qu'à l'API ; il n'y a pas de routes de formulaire PHP (`POST /cart/add`…), comme pour le reste du site. Les messages de retour sont l'état React de la page, et non un message flash en session. Le bouton *Checkout* mène à `/checkout` (section 12).

**Tests.** `php tests/run.php` couvre Money, DiscountAllocator, CouponService::evaluate, ShippingService et la validation des quantités. Ces tests sont sans base de données.

## 12. Commande, paiement, stock

```
CheckoutPage (React, /checkout)                         OrderConfirmationPage (/orders/{id}/confirmation)
   │ GET /api/v1/checkout            → jeton à usage unique + estimation
   │ GET /api/v1/checkout/quote?country=GB  (changement de pays)
   │ POST /api/v1/orders             → next : confirmation | declined | paypal
   ▼
Api\CheckoutApiController / Api\OrderApiController  ← SEULS à lire la session (panier, code, UTM, jeton)
   │  paramètres explicites : customer_id, items, coupon_code, adresse, moyen, utm, device
   ▼
CheckoutService::quote / placeOrder ──► PaymentService ──► PaymentSimulator | PayPalGateway
                                         └──────────────► OrderService::cancelUnpaid
   ▼
Order · OrderItem · Payment · ProductVariant · Coupon · Currency · Geo   (tout le SQL)
```

Les services de commande ne lisent jamais la session ni `$_SERVER`. Ils sont appelables en ligne de commande : c'est ce que fait `scripts/test_oversell.php`.

**Règle de devise.**
- La commande est dans la devise du **pays de livraison** (`countries.currency_code`), pas dans la devise affichée dans le panier.
- Les prix sont relus dans `product_prices` dans cette devise. Une ligne sans prix bloque la commande (409, « X is not sold in GBP. »).
- `orders.fx_rate_to_eur` = `currencies.rate_to_eur` de cette devise, relu au moment de la commande.
- La page de commande affiche une note quand la devise diffère de celle du panier.

**Montants (centimes).**
- `unit_price` : prix dans la devise de la commande.
- `discount_amount` : part de la remise de la LIGNE entière (`DiscountAllocator`).
- `unit_cost_eur` : `products.unit_cost_eur` au moment de la vente.
- `shipping_fee` : `ShippingService` (pays de livraison, sous-total après remise).
- Invariant : `total_amount = Σ(quantity × unit_price − discount_amount) + shipping_fee` et `payments.amount = total_amount`.

**`placeOrder` : une seule transaction (`Database::transaction`).**
1. Validation : adresse ≤ 255, code postal ≤ 20 (lettres, chiffres, espace, tiret), pays connu, ville du pays, moyen parmi `card`, `paypal`, `bank_transfer`, `cash_on_delivery` et possible dans la devise du pays (`Payment::methodsFor` : pas de PayPal hors EUR / GBP / USD, ni de carte si PayPal est configuré, puisqu'elle passe par lui), `expected_total` entier. L'estimation renvoie la liste `payment_methods` ; la page de commande n'affiche que ceux-là. Un pays sans frais de port dans `config/config.php` est refusé (422).
2. `ProductVariant::lockForUpdate(ids)` : `SELECT … FROM product_variants … ORDER BY variant_id FOR UPDATE`. Seule cette table est verrouillée, toujours dans l'ordre croissant de `variant_id` : deux commandes prennent leurs verrous dans le même ordre, donc pas de verrou mortel. Variante inactive ou stock insuffisant → 409, avec un message qui nomme l'article (« Not enough stock for X (Black, S): only 2 left. »).
3. Code promo relu et verrouillé (`Coupon::lockById`, `FOR UPDATE`), revalidé par `CouponService::evaluate` (dates, actif, `max_uses`) → 409 s'il ne vaut plus rien.
4. Remise répartie, frais, total. Si le total diffère de `expected_total` (le montant que le client a vu) ou de la devise attendue → 409 « Prices have changed », rien n'est créé, le client reconfirme.
5. `orders` (statut `pending`), `order_items` (une requête), `payments` (`pending`, montant = total).
6. `UPDATE product_variants SET stock_qty = stock_qty - :q WHERE variant_id = :id AND stock_qty >= :q` pour chaque ligne, même ordre ; ligne non modifiée → exception, donc ROLLBACK. `Coupon::incrementUsed` : `… WHERE max_uses IS NULL OR times_used < max_uses`.
7. Contrôle avant COMMIT : `OrderItem::netTotalForOrder` + frais = total. Sinon `Logger::error` et ROLLBACK.

Ordre des verrous dans toute l'application : variantes (croissant), puis coupon. `OrderService::cancelUnpaid` remet le stock dans le même ordre croissant.

**Attribution UTM (`CheckoutService::attribution`).**
1. UTM de la dernière visite (`Utm::last()`, session `utm_last`, posée par `UtmMiddleware`) : `utm_source`, `utm_medium` et `utm_campaign` tels quels.
2. Sinon, si le code promo appliqué a une `utm_campaign` : `utm_source = 'coupon'`, `utm_medium = 'promo_code'`, `utm_campaign` = celle du code (AW26LAUNCH → `aw26_launch`).
3. Sinon NULL.

Le premier contact reste dans `customers.first_utm_*`. **Appareil** : `DeviceDetector::detect(User-Agent)` (tablette, sinon mobile, sinon desktop), calculé par le contrôleur, jamais lu depuis le formulaire.

**Paiement.** Chaque traitement est une nouvelle transaction faite d'UPDATE conditionnels (`… WHERE status = 'pending'`) : traiter deux fois la même commande est sans effet.

| Moyen | Résultat | orders.status | payments.status | Stock / code |
|---|---|---|---|---|
| card, paypal | approuvé | paid | paid, `paid_at = NOW()` | décrémentés |
| card, paypal | refusé | cancelled (gardée en base) | failed | rendus (`cancelUnpaid`) |
| bank_transfer, cash_on_delivery | — | pending | pending | décrémentés |

- **Sans PayPal configuré** : `PaymentSimulator`. Le résultat vient de la liste *Simulation result* (seulement si `demo_payments` vaut `true`), sinon il est approuvé. Aucun numéro de carte n'est demandé.
- **Avec `paypal.client_id` et `paypal.secret`** (bac à sable gratuit), `PayPalGateway` passe par l'API REST v2, en cURL :
  1. `placeOrder` crée la commande, et PHP crée la commande PayPal du montant exact, avec la référence `ULT-000123` (en-tête `PayPal-Request-Id` contre les doublons).
  2. Le navigateur affiche les boutons du SDK PayPal : *PayPal*, ou *Debit or Credit Card* pour Visa / Mastercard.
  3. Après accord, `POST /orders/{id}/paypal/capture`. PHP capture, puis vérifie statut COMPLETED, montant, devise et référence avant d'accepter. Sinon la commande est annulée, de même si la fenêtre est fermée (`/paypal/cancel`) ou si PayPal est injoignable.
  - L'identifiant PayPal est gardé en session seulement : le schéma n'a pas de colonne pour lui, et il n'a pas été modifié. PayPal garde de son côté notre référence `ULT-…` (`reference_id`, `custom_id`).
- Après une commande payée ou en attente, le contrôleur vide le panier et le code promo. Après un refus, le panier reste, et la réponse porte le message « Payment declined, order ULT-xxxxxx was cancelled » et un nouveau jeton.

**Anti double envoi (`Core\CheckoutNonce`).**
- `GET /api/v1/checkout` émet un jeton (session, 10 au plus). `POST /orders` l'associe à la commande créée.
- Le même jeton renvoyé (double clic, rechargement) renvoie cette commande (`duplicate: true`) au lieu d'en créer une.
- Deux envois simultanés de la même session sont sérialisés par le verrou du fichier de session PHP.
- Un jeton inconnu donne 422 : React en redemande un.

**Accès.** Tout est derrière `AuthMiddleware` (401 pour un visiteur ; page React : `/login?next=/checkout`). Une commande d'un autre client répond 404 et non 403, pour ne pas révéler qu'elle existe (`Order::findByIdForCustomer`).

**Contrôles.**
- `scripts/check_integrity.php` (requêtes dans `Models\IntegrityCheck`) compte les violations, avec un code de sortie 1 s'il y en a. Contrôles :
  - total ≠ lignes + frais ;
  - commande payée, expédiée ou livrée sans paiement `paid` ;
  - expédiée ou livrée sans expédition ;
  - devise ≠ devise du pays de livraison ;
  - `fx_rate_to_eur` nul ou absent ;
  - ligne sans `unit_cost_eur` (NULL ou 0) ;
  - en plus : commande sans ligne, sans paiement, montant du paiement ≠ total.
- `scripts/test_oversell.php` : deux processus `proc_open` partent au même instant sur une variante à stock 1. Une seule commande doit réussir, le stock final doit valoir 0, et l'autre processus doit recevoir « … is out of stock. ».

## 13. Espace client : profil, commandes, retours, avis

```
pages React /account/*  (AccountLayout : Overview, Profile, Orders, Returns, Password)
   │ GET  /api/v1/account                       PUT /api/v1/account/profile     PUT /api/v1/account/password
   │ GET  /api/v1/account/orders?status=&page=  GET /api/v1/account/orders/{id} POST /api/v1/account/orders/{id}/cancel
   │ GET  /api/v1/account/returns               POST /api/v1/account/returns    POST /api/v1/account/reviews
   ▼
Api\AccountApiController · AccountOrderApiController · ReturnApiController · ReviewApiController
   │  seuls à lire la session : Auth::id(), Clock::now() passés en paramètres
   ▼
AccountService · OrderService · ReturnService · ReviewService
   ▼
Customer · Order · OrderItem · OrderReturn · Review · Shipment · Payment · Geo      (tout le SQL)
```

Tout est derrière `AuthMiddleware` (401 pour un visiteur, CSRF sur PUT et POST). Les pages sont des pages React qui appellent l'API ; il n'y a pas de formulaire PHP.

**Autorisations : uniquement les données du client connecté.**
- Le client vient toujours de la session (`Auth::id()`), jamais de l'URL ni du corps de la requête.
- Chaque lecture et chaque écriture filtre par `customer_id` dans le SQL : `Order::findForCustomer`, `Order::listByCustomer`, `OrderReturn::lockItemForUpdate` (jointure `orders.customer_id`), `OrderReturn::listByCustomer`, `Review::customerReceivedProduct`.
- Une ressource d'un autre client répond **404, jamais 403** : on ne révèle pas qu'elle existe. Il en va de même d'un produit jamais reçu pour un avis.

**Profil (`AccountService::updateProfile`).**
- Liste blanche : `first_name`, `last_name`, `phone`, `gender`, `birth_date` (18 ans et plus), `marketing_opt_in`, `city_id` (avec `country`, et la ville doit être dans ce pays). Elle est appliquée deux fois : dans le service (seuls ces champs partent vers le modèle) et dans `Customer::updateProfile` (constante `PROFILE_COLUMNS` ; les noms de colonnes ne viennent jamais de l'entrée).
- `role`, `password_hash`, `email`, `loyalty_tier`, `first_utm_source`, `first_utm_campaign` et `created_at` sont ignorés s'ils sont envoyés.
- C'est un remplacement complet, comme un PUT : un champ facultatif absent devient NULL.
- **Changer de ville met à jour `customers.city_id` : le client déménage.** `updated_at` change tout seul (`ON UPDATE CURRENT_TIMESTAMP`), seulement si une valeur change. Les commandes gardent `orders.ship_city_id` : l'historique des livraisons ne bouge pas.
- La devise d'achat suit le nouveau pays (`Auth::forgetCache()` puis relecture).
- L'e-mail n'est pas modifiable (limite assumée).

**Mot de passe (`AccountService::changePassword`).**
- Champs : `current_password` (obligatoire, vérifié), puis `password` (8 caractères minimum, différent de l'e-mail sans tenir compte de la casse, et différent de l'ancien, vérifié par `password_verify`), puis `password_confirmation`.
- Limitation des échecs : 5 échecs sur l'ancien mot de passe entraînent un blocage de 15 minutes (429 avec `Retry-After`). C'est le même `LoginThrottleService` qu'au prompt 2, avec une clé `password-change|<customer_id>` (un fichier JSON). Une erreur de format du nouveau mot de passe ne compte pas comme un échec. La connexion elle-même n'est pas bloquée.
- Après le changement, le contrôleur appelle `Auth::login()` : `session_regenerate_id(true)` et un nouveau jeton CSRF, renvoyé dans `csrf_token`.

**Annulation par le client (`OrderService::cancelByCustomer`).**
- Seulement si `orders.status = 'pending'`, `payments.status = 'pending'` **et** le moyen est `bank_transfer` ou `cash_on_delivery`. C'est un choix validé : une commande carte ou PayPal en attente est une fenêtre PayPal ouverte ou abandonnée, que l'admin traitera.
- L'annulation appelle `OrderService::cancelUnpaid` : commande `cancelled`, paiement `failed`, stock et utilisation du code rendus, avec des UPDATE conditionnels. Si l'admin a encaissé entre-temps, rien n'est annulé (409).
- Refus : 409 avec le motif (« This order has been paid or processed and can no longer be cancelled. »).

**Retours (`ReturnService`).**
- **Éligibilité** (`lineEligibility`, fonction pure, « maintenant » en paramètre) :
  - la commande est `delivered` ;
  - `shipments.delivered_at` existe ;
  - `maintenant <= delivered_at + returns.window_days` (30 par défaut, dans `config.php`). La limite exacte est encore acceptée ; une seconde plus tard, non.
- **Quantité retournable** = `order_items.quantity` − somme des quantités des retours non rejetés (`requested`, `approved`, `received`, `refunded`). La demande porte sur 1 à cette quantité ; le motif est obligatoire parmi les 6 valeurs de l'ENUM.
- **Remboursement** (`computeRefund`, fonction pure, centimes entiers) :
  - net de la ligne = `quantity × unit_price − discount_amount` (remise déjà répartie par `DiscountAllocator` au prompt 4) ;
  - si la demande reprend tout ce qui reste de la ligne : remboursement = net − remboursements déjà demandés (retours non rejetés) ;
  - sinon : `plancher(net × quantité demandée / quantity)` (division entière, sans flottant) ;
  - la somme des remboursements d'une ligne ne dépasse donc jamais son net, et le dernier retour la complète exactement. Exemple : 2 × 49,99 avec une remise de 1,01, soit un net de 98,97 : un premier retour de 49,48, puis un second de 49,49 ;
  - les frais de port ne sont pas remboursés.
- **Création, dans une transaction :**
  1. `OrderReturn::lockItemForUpdate` : `SELECT … FROM order_items JOIN orders … WHERE order_item_id = ? AND customer_id = ? FOR UPDATE`. Une seconde demande simultanée sur la même ligne attend ici.
  2. Relecture verrouillante (`FOR UPDATE`) des quantités et des remboursements déjà demandés : la dernière version validée, pas un instantané ancien.
  3. Contrôles, calcul, puis `INSERT` avec `status = 'requested'` ; `refund_amount` en devise de la commande ; `refunded_at` NULL, `requested_at` et `updated_at` posés par la base.
- Le client ne change jamais le statut d'un retour : c'est l'admin (prompt 7).
- `scripts/test_return_race.php` lance deux processus sur la même ligne de 2 articles : un seul retour est créé. Sans les verrous, les deux passent et 4 articles sont « retournés » (vérifié en retirant les `FOR UPDATE`).

**Avis (`ReviewService`).**
- Autorisé seulement si le client a une commande `delivered` contenant une variante du produit (`Review::customerReceivedProduct`). Sinon, 404.
- Note entière de 1 à 5. Commentaire facultatif, 1000 caractères au plus (comptés en caractères, `mb_strlen`) ; vide, il devient NULL.
- Un avis par client et par produit : `INSERT … ON DUPLICATE KEY UPDATE rating, comment` sur `uq_reviews_customer_product`. Une nouvelle soumission met à jour l'avis existant (201 à la création, 200 à la mise à jour).
- Le commentaire est stocké tel quel et affiché par React, donc échappé (pas de `dangerouslySetInnerHTML`).
- Formulaire : dans le détail d'une commande livrée (un par produit), et sur la fiche produit si `my_review.can_review` (pré-rempli avec l'avis actuel). `my_review` est ajouté à `GET /api/v1/products/{slug}` pour un client connecté, et vaut `null` pour un visiteur.

**Lectures, en un nombre fixe de requêtes.**
- `Order::listByCustomer` : 2 requêtes (total, puis page avec le nombre d'articles en sous-requête). 10 par page, filtre facultatif par statut (statut inconnu : 422).
- `Order::findForCustomer` : 3 requêtes (commande, paiement et expédition en jointures ; lignes avec quantités retournées et montants remboursés en sous-requêtes ; retours de la commande). Le détail ajoute 1 requête pour les avis du client sur ces produits. Le compte est le même pour 1 ou 30 lignes (en-tête `X-Debug-Queries`).
- `OrderReturn::listByCustomer` : 2 requêtes, 20 par page.

**Contrôles ajoutés à `scripts/check_integrity.php`.**
- Ligne avec plus d'articles retournés (retours non rejetés) que commandés.
- Ligne dont les remboursements non rejetés dépassent le net.
- Retour sur une ligne dont la commande n'est pas `delivered`.
- Avis d'un client qui n'a jamais reçu le produit.


## 14. Administration

**Accès.**
- API `/api/v1/admin/*` : middlewares `auth` puis `admin`. Visiteur **401** ; client non admin **404**, corps identique à celui d'une route inconnue (on ne révèle pas que l'espace existe).
- Pages `/admin` et `/admin/...` (`SpaController::admin`, déclarée avant la route générique) : visiteur → **303** vers `/login?next=/admin…` ; client non admin → coquille avec le code **404** (React affiche sa page 404) ; admin → coquille 200.
- React : `RequireAdmin` (dans `guards.jsx`) refait la même chose pour l'affichage ; le lien *Admin* de l'en-tête n'apparaît que pour `role = 'admin'`. L'espace est un fichier JS à part (`React.lazy`) : un client ne le télécharge jamais.
- Le compte admin est créé par `scripts/create_admin.php` (aucun mot de passe par défaut). `Auth::user()` relit le rôle à chaque requête : un rôle retiré s'applique immédiatement.

**Endpoints** (tous en JSON, CSRF sur POST, PUT, PATCH).

| Méthode et chemin | Contrôleur → service | Rôle |
|---|---|---|
| `GET /admin/ping`, `GET /admin/stats` | `AdminApiController` → `AdminDashboardService` | Contrôle d'accès ; tableau de bord |
| `GET /admin/products?collection=&category=&active=&q=&page=` | `AdminProductApiController` → `AdminCatalogService` | Liste (20 par page) |
| `GET /admin/products/options` | idem | Catégories feuilles, collections, genres, devises, motifs de stock |
| `POST /admin/products`, `GET` et `PUT /admin/products/{id}` | idem | Création (inactive), détail, modification |
| `POST /admin/products/{id}/activation` `{active}` | idem | Activer / désactiver |
| `POST /admin/products/{id}/variants` | idem | Ajouter une variante |
| `PATCH /admin/variants/{id}` `{active}` | idem | Activer / désactiver une variante |
| `POST /admin/variants/{id}/stock` `{delta, reason}` | idem | Ajuster le stock |
| `GET /admin/orders?status=&from=&to=&q=&page=`, `GET /admin/orders/{id}` | `AdminOrderApiController` → `AdminOrderService` | Liste (20 par page), détail avec `allowed_actions` |
| `POST /admin/orders/{id}/action` `{action, carrier?, tracking_number?}` | idem | `mark_paid`, `ship`, `deliver`, `cancel` |
| `GET /admin/returns?status=&reason=&q=&page=` | `AdminReturnApiController` → `AdminReturnService` | Liste avec `allowed_transitions` |
| `POST /admin/returns/{id}/transition` `{status}` | idem | `approved`, `rejected`, `received`, `refunded` |
| `GET` et `POST /admin/coupons`, `PUT /admin/coupons/{id}`, `POST /admin/coupons/{id}/activation` | `AdminCouponApiController` → `CouponAdminService` | Codes promo |
| `GET` et `POST /admin/collections`, `PUT /admin/collections/{id}` | `AdminCollectionApiController` → `CollectionAdminService` | Collections |

Les services reçoivent l'identifiant de l'admin en paramètre (`$adminId`), jamais la session.

**Règles communes.**
- **Aucune suppression physique** : produits, variantes et codes promo se désactivent ; les collections ne se suppriment ni ne se désactivent (choix validé).
- **Liste blanche** des colonnes modifiables : `Product::EDITABLE`, `Coupon::EDITABLE`, `Collection::EDITABLE`. Un champ inconnu (`slug`, `times_used`, `is_active` dans un PUT…) est ignoré.
- **Transitions sous verrou** : transaction, `SELECT … FOR UPDATE`, nouvelle vérification de l'état **sous le verrou**, puis `UPDATE … WHERE status = :from`. Une action répétée ou arrivée en même temps qu'une autre répond **409** avec la raison (« This action is not possible on a shipped order. »). L'interface recharge alors la page.
- **Ordre des verrous** (pas d'interblocage avec le tunnel de commande) : commande (avec paiement et expédition) → variantes par `variant_id` croissant → code promo. Retour : la ligne `returns`, puis la variante. Produit : la ligne `products`, puis la variante.
- **Erreurs** : 422 avec `fields` pour la saisie (`prices.EUR`, `tracking_number`…), 409 pour un conflit d'état, 404 pour un identifiant inconnu.
- **Journal d'audit** (`Core\AuditLog`) : après chaque action réussie, une ligne JSON dans `storage/logs/admin_audit.log` :
  ```json
  {"at":"2026-12-14T14:24:06Z","admin_id":5,"action":"order.ship","entity":"order","id":5,"before":{"status":"paid","payment":"paid"},"after":{"status":"shipped","carrier":"Royal Mail","tracking_number":"RM123456789GB"}}
  ```
  Les clés `password`, `password_hash`, `hash`, `token`, `csrf`, `secret`, `email`, `phone`, `address` sont retirées. `admin_id` 0 = script. Le fichier est ignoré par git et inaccessible depuis le web.

**Commandes : `OrderStateMachine`** (fonctions pures, testées dans `tests/run.php`).

| Action | De → vers | Condition | Effets |
|---|---|---|---|
| `mark_paid` | pending → paid | paiement `pending` par `bank_transfer` ou `cash_on_delivery` | paiement `paid`, `paid_at` |
| `ship` | paid → shipped | transporteur de `shipping.carriers`, suivi 6 à 40 lettres ou chiffres (mis en majuscules) | `shipments` : `in_transit`, `shipped_at` |
| `deliver` | shipped → delivered | expédition existante | `delivered`, `delivered_at = GREATEST(maintenant, shipped_at)` |
| `cancel` | pending ou paid → cancelled | | paiement pending → `failed`, paid → `refunded` (`paid_at` conservé) ; stock et utilisation du code rendus |

- Carte et PayPal ne se marquent pas payés à la main : ils sont confirmés en ligne.
- Le paiement à la livraison est marqué payé **avant** l'expédition (choix validé : une seule machine pour tous les moyens).
- L'annulation est **une seule méthode**, `OrderService::cancel($orderId, $from)`, partagée par l'admin (`['pending','paid']`), le client et le paiement refusé (`cancelUnpaid`, `['pending']`).
- PayPal : passer à `refunded` ne rembourse pas chez PayPal (l'identifiant de capture n'est pas stocké) ; l'écran le rappelle. Limite documentée.
- `scripts/test_concurrent_transition.php` lance deux processus qui expédient la même commande : une seule expédition, l'autre reçoit 409.

**Retours : `ReturnStateMachine`.**

| De | Vers possibles | Effets |
|---|---|---|
| requested | approved, rejected | |
| approved | received | stock + quantité, **sauf** motif `defect` (`ReturnStateMachine::restocks`) |
| received | refunded | `refunded_at` posé |
| rejected, refunded | (aucun) | |

`refund_amount` est fixé à la demande du client et n'est jamais modifié ; `payments.status` n'est pas touché par un retour.

**Catalogue : `AdminCatalogService`.**
- Prix saisis en texte (`"49.90"`, point, 2 décimales au plus, > 0) via `Money::parsePositive` ; un nombre flottant JSON est refusé. Les **4 devises** (EUR, GBP, USD, MAD) sont obligatoires.
- `slug` généré une fois depuis le nom (`Slug::unique`), **jamais modifié** ensuite.
- `image_url` : `http(s)://hôte/…` ou chemin `/…` ; `javascript:`, `data:`, espaces, guillemets et `< >` refusés.
- Un produit est créé **inactif**. Il ne s'active qu'avec ses 3 prix et au moins une variante active (`activationProblems`). Désactiver la dernière variante d'un produit actif est permis mais signalé.
- Stock : ajustement par delta (±100 000 au plus), motif obligatoire (`restock`, `inventory_correction`, `damaged`, `other`), sous verrou ; jamais sous 0 (422 avec le stock actuel). Le motif n'existe que dans le journal d'audit (pas de table de mouvements).
- Un produit ou une variante désactivé est refusé à l'estimation de commande et à la commande (« … is no longer available. »). Les commandes passées gardent leurs prix et coûts (copiés dans `order_items`).

**Codes promo : `CouponAdminService`.**
- Code : 4 à 30 caractères `A-Z 0-9 _ -`, unique ; **figé** dès que `times_used > 0`.
- Remise 1 à 100 %, 2 décimales au plus. Dates facultatives, fin ≥ début. `max_uses` vide (illimité) ou ≥ 1 et ≥ `times_used`.
- `utm_campaign` : obligatoire à la création et à chaque modification ; un ancien code à NULL reste modifiable sans la renseigner ; figée dès la première utilisation.
- Seules les colonnes réellement modifiées sont écrites ; l'état affiché (`valid`, `inactive`, `not_started`, `expired`, `exhausted`) vient de `CouponService::evaluate`, la règle du panier.

**Collections : `CollectionAdminService`.**
- Saison + année uniques. Dès qu'un produit est rattaché, `season`, `season_year` et `launch_date` sont **figés** (lecture seule à l'écran, avec la raison) ; nom et description restent modifiables.
- La collection de l'accueil (`Collection::current`) est la plus récente **déjà lancée qui a un produit actif** : créer une collection future ou vide ne vide pas l'accueil.

**Tableau de bord : `AdminDashboardService` / `AdminStats`.**
- Commandes et chiffre d'affaires du jour (UTC) et des 30 derniers jours, en EUR : `SUM(total_amount × fx_rate_to_eur)` hors commandes annulées.
- Travail en attente (paiements hors ligne à encaisser, commandes à expédier, retours à traiter), stock bas (variantes actives ≤ 5), 5 meilleures ventes sur 30 jours.

**Interface (`frontend/src/admin`).**
- Seules les actions de `allowed_actions` / `allowed_transitions` sont affichées ; l'API refait tous les contrôles.
- Expédition : formulaire transporteur + suivi. Annulation : confirmation. Champs figés en lecture seule avec la raison.
- `useAction` : bouton désactivé pendant l'envoi (un double clic n'envoie qu'une requête), message de succès, bandeau d'erreur et erreurs par champ (422), rechargement sur 409.
- `useApi(path, { keepPrevious: true })` garde les données affichées pendant un rechargement (les messages ne disparaissent pas).

**Contrôles ajoutés à `scripts/check_integrity.php`.**
- Commande `shipped` ou `delivered` sans expédition (existait déjà).
- Commande annulée dont le paiement n'est ni `failed` ni `refunded`.
- Commande livrée dont l'expédition n'est pas `delivered`.
- `coupons.times_used` différent du nombre de commandes non annulées qui l'utilisent.
- Produit actif sans ses 3 prix.
- Retour `received` ou `refunded` sur une commande non livrée.
- **Avertissement** (n'influe pas sur le code de sortie) : produit actif sans variante active.
