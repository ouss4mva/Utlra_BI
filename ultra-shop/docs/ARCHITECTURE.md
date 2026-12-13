# Architecture d'Ultra Shop

Application e-commerce de la marque fictive **Ultra** (5 pays, EUR / GBP / USD).
Ses données (base `ultra_oltp`) alimentent ensuite l'entrepôt de données via l'ETL Pentaho.

PHP 8.1+, PDO, MVC maison sans framework ni Composer.

## 1. Les couches

```
 Navigateur / client API / script CLI
            │
            ▼
 public/index.php ─── contrôleur frontal unique (web)       scripts/bootstrap.php (CLI)
            │                                                        │
            ▼                                                        │
 Core\App::bootstrap()  Autoloader · Config · ErrorHandler · Logger · View   ◄──┘
            │
            ▼
 Core\Request ──► Core\Router ──► [Middlewares] ──► Controller / Api\Controller
                   routes/web.php                          │
                   routes/api.php                          ▼
                                              Services (règles métier, transactions)
                                                           │
                                                           ▼
                                              Models (le SEUL endroit avec du SQL)
                                                           │
                                                           ▼
                                              Core\Database (PDO) ──► MySQL ultra_oltp
            ┌──────────────────────────────────────────────┘
            ▼
 Core\Response : html() via View + layout  │  json() {"ok":...}  │  redirect()
```

Les exceptions remontent jusqu'à `Core\ErrorHandler`, qui renvoie une page 404/500 ou du JSON selon l'URL.

## 2. Rôle de chaque dossier

| Dossier | Rôle |
|---|---|
| `public/` | Seul dossier exposé au web : `index.php`, `.htaccess`, `assets/` (css, js, img). |
| `app/Core/` | Noyau technique, sans règle métier (voir le tableau suivant). |
| `app/Middleware/` | Filtres exécutés avant un contrôleur (auth, rôle, CSRF...). Contient `MiddlewareInterface`. |
| `app/Models/` | Accès aux données. **Seul endroit où l'on écrit du SQL.** Un modèle par entité ou domaine (`Geo`, `Product`, `Order`). |
| `app/Services/` | Règles métier qui touchent plusieurs tables ou demandent une transaction (`CheckoutService`, `CouponService`...). |
| `app/Controllers/` | Contrôleurs des pages HTML. |
| `app/Controllers/Api/` | Contrôleurs de l'API JSON `/api/v1`. |
| `app/Views/` | Gabarits PHP : `layouts/`, `partials/`, pages, `errors/`. |
| `routes/` | `web.php` (pages) et `api.php` (API sous `/api/v1`). |
| `config/` | `config.example.php` (versionné) ; `config.php` (local, ignoré par git). |
| `storage/logs/` | Journaux `app-AAAA-MM-JJ.log` (ignorés par git). |
| `scripts/` | Scripts en ligne de commande ; `bootstrap.php` charge le noyau. |
| `docs/` | Documentation. |

Les dossiers `app/`, `config/`, `routes/`, `scripts/` et `storage/` contiennent un `.htaccess` `Require all denied` :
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
| `View` | Rendu d'une vue dans un layout ; `View::partial()`. |
| `Response` | `html()`, `json()`, `jsonError()`, `redirect()`, code HTTP, en-têtes de sécurité. |
| `Database` | Connexion PDO unique et paresseuse, `run($sql, $params)`, `transaction(callable)`. |
| `Session` | Session sécurisée démarrée à la demande, messages flash. |
| `Csrf` | Jeton par session, champ `_csrf` ou en-tête `X-CSRF-Token`. |
| `Validator` | Règles `required|email|max:150`... |
| `Money` | Calculs d'argent en centimes entiers. |
| `ErrorHandler` | Erreurs → 404/500 HTML ou JSON, journalisation. |
| `Logger`, `HttpException` | Journal fichier ; exception portant un code HTTP. |
| `helpers.php` | Fonctions globales `e()`, `url()`, `asset()`, `csrf_field()`. |

## 3. Règles

1. **Séparation stricte.**
   - Aucun SQL hors de `app/Models`.
   - Aucune règle métier dans les contrôleurs ni dans les vues.
   - Un contrôleur lit la requête, appelle Services ou Models, puis renvoie une vue ou du JSON.
   - Une vue n'affiche que les variables qu'on lui passe.
2. **Même code pour les pages et l'API.** Les deux familles de contrôleurs appellent les mêmes Models et Services. Exemple : `HomeController` et `GeoApiController` utilisent tous deux `Geo::countries()`.
3. **Requêtes préparées uniquement**, avec paramètres nommés (`:iso`). Jamais de valeur concaténée dans du SQL.
4. **Échappement.** Toute sortie HTML passe par `e()`. Seul `$content` (déjà rendu) est affiché brut dans le layout.
5. **Enveloppe JSON unique.** `{"ok":true,"data":...}` ou `{"ok":false,"error":"message"}`, éventuellement avec `"details"` pour les erreurs de validation. Toujours via `Response::json()` / `Response::jsonError()`.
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
   - Une URL de page reçoit une page HTML, une URL `/api/...` reçoit du JSON.
   - Le détail technique n'apparaît sur la page que si `app.debug = true`.
9. **Aucun secret dans le dépôt** : tout est dans `config/config.php`, ignoré par git.
10. **CLI.** `scripts/bootstrap.php` charge Autoloader, Config, ErrorHandler et Database (à la première requête), sans requête web.
11. **Nommage.**
    - Namespace = dossier (`App\Controllers\Api\GeoApiController` → `app/Controllers/Api/GeoApiController.php`).
    - Une classe par fichier, en PascalCase.
    - Models au singulier (`Product`, `Order`) ; Services suffixés `Service`.
    - Contrôleurs suffixés `Controller` (`ApiController` pour l'API).
    - `declare(strict_types=1);` en tête de **chaque** fichier PHP.
    - Commentaires en français, interface en anglais, tables et colonnes en anglais (celles de `ultra_oltp.sql`, qui fait référence).

## 4. Recettes

### Ajouter une page HTML (route + contrôleur + vue)

1. Route dans `routes/web.php` :
   ```php
   $router->get('/products/{slug}', [ProductController::class, 'show']);
   ```
2. Contrôleur `app/Controllers/ProductController.php`. Les paramètres de route arrivent en arguments nommés, avec le même nom que dans la route :
   ```php
   final class ProductController extends Controller
   {
       public function show(string $slug): Response
       {
           $product = (new Product())->findBySlug($slug) ?? $this->notFound();
           return $this->view('products/show', ['title' => $product['name'], 'product' => $product]);
       }
   }
   ```
3. Vue `app/Views/products/show.php`. Elle commence par `declare(strict_types=1);` et affiche tout avec `e()`.

### Ajouter un endpoint d'API (route + contrôleur)

1. Dans `routes/api.php`, à l'intérieur du groupe `/api/v1` :
   ```php
   $r->get('/products/{slug}', [ProductApiController::class, 'show']);
   ```
2. Contrôleur `app/Controllers/Api/ProductApiController.php`, qui appelle le même modèle que la page :
   ```php
   return $this->json($product);                         // {"ok":true,"data":{...}}
   return $this->jsonError('Product not found', 404);    // {"ok":false,"error":"..."}
   ```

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

`Request` déduit le dossier de base de `SCRIPT_NAME`. `url('/x')` et `asset('css/app.css')` le préfixent automatiquement.

| Accès | Dossier de base |
|---|---|
| `php -S localhost:8000 -t public` | `""` |
| `http://localhost/ultra-shop/public/` | `/ultra-shop/public` |
| `http://localhost/ultra-shop/` (via le `.htaccess` racine) | `/ultra-shop` |

`app.url` dans la configuration force une valeur si la détection ne convient pas (proxy, alias Apache).
