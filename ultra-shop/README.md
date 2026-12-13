# Ultra Shop

Application e-commerce de la marque fictive **Ultra** (vêtements, 5 pays, EUR / GBP / USD).
C'est un projet universitaire de Business Intelligence : la base transactionnelle `ultra_oltp` alimente ensuite l'entrepôt de données (ETL Pentaho).

- PHP 8.1+ avec PDO, MVC maison, sans framework ni Composer.
- MySQL 8 ou MariaDB 10.4+.
- Architecture et conventions : [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).

## Installation sous XAMPP / WAMP

1. **Copier le projet** dans `htdocs`, par exemple `C:\xampp\htdocs\ultra-shop`.
2. **Démarrer** Apache et MySQL depuis le panneau XAMPP.
3. **Créer la base** depuis le fichier `ultra_oltp.sql` (structure seule, 16 tables). Deux possibilités :
   - phpMyAdmin → onglet *Importer* → choisir `ultra_oltp.sql` (le script crée lui-même la base `ultra_oltp`) ;
   - ou en ligne de commande :
     ```
     C:\xampp\mysql\bin\mysql.exe -u root < ultra_oltp.sql
     ```
4. **Charger les données de référence** (`currencies`, `countries`, `cities`) avec `ultra_reference_data.sql`, de la même façon (phpMyAdmin ou `mysql -u root ultra_oltp < ultra_reference_data.sql`). Sans elles, l'inscription est impossible (aucun pays ni ville).
5. **Configurer** :
   ```
   copy config\config.example.php config\config.php
   ```
   puis renseigner `db.user` et `db.password` (XAMPP par défaut : `root` sans mot de passe).
6. **Créer l'administrateur** (une seule fois) :
   ```
   cd C:\xampp\htdocs\ultra-shop
   C:\xampp\php\php.exe scripts\create_admin.php
   ```
   - Le script demande l'e-mail, le prénom, le nom, le mot de passe (8 caractères minimum, saisi deux fois) et la ville (Paris par défaut).
   - La saisie du mot de passe est masquée quand la console le permet : PowerShell `Read-Host` sous Windows (cmd ou PowerShell), `stty` sous Linux/macOS. Sinon, par exemple dans Git Bash (mintty) ou avec une entrée redirigée, elle reste visible.
   - Un e-mail déjà utilisé est refusé. Aucun mot de passe par défaut n'existe.
7. **Ouvrir** http://localhost/ultra-shop/
   - Le `.htaccess` racine redirige vers `public/`.
   - http://localhost/ultra-shop/public/ fonctionne aussi.
   - `mod_rewrite` et `AllowOverride All` doivent être actifs (c'est le cas par défaut dans XAMPP).

## Lancement avec le serveur PHP intégré

```
cd ultra-shop
php -S localhost:8000 -t public
```
Puis ouvrir http://localhost:8000/

## Vérifier l'installation

| URL | Résultat attendu |
|---|---|
| `/` | Page d'accueil (liste des pays livrés, état de l'API) |
| `/api/v1/health` | `{"ok":true,"data":{"db":"up"}}` (503 `{"ok":false,...}` si la base est arrêtée) |
| `/api/v1/countries` | `{"ok":true,"data":[...]}` (liste vide tant que les données de référence ne sont pas chargées) |
| `/api/v1/countries/FR/cities` | Villes du pays (liste vide si aucune) |
| `/register`, `/login`, `/account` | Inscription, connexion, espace client |
| `/admin/ping` | `ok` pour l'administrateur, 403 pour un client |
| `/api/v1/csrf` | Jeton CSRF à envoyer dans l'en-tête `X-CSRF-Token` de tout POST/PUT/DELETE |
| `/page-inconnue` | Page 404 HTML |
| `/api/v1/inconnu` | `{"ok":false,"error":"Not Found"}` avec le code 404 |

En ligne de commande :
```
php scripts/check.php
```
Le script affiche l'état de la base, puis les pays et le nombre de villes de chacun.

Scénario de test manuel de l'authentification : [tests/auth_scenario.md](tests/auth_scenario.md).

## Débogage

- Les erreurs sont écrites dans `storage/logs/app-AAAA-MM-JJ.log`.
- Rien n'est affiché dans le navigateur, sauf si `'debug' => true` dans `config/config.php`. Ce réglage est réservé au développement : il affiche le détail de l'erreur sur la page 500.

## Sécurité

- `config/config.php` (identifiants de la base), `storage/logs/` et `storage/throttle/` sont ignorés par git.
- Les dossiers `app/`, `config/`, `routes/`, `scripts/`, `storage/` et `tests/` refusent tout accès web (`Require all denied`).
- Mots de passe : bcrypt. Jeton CSRF sur tout POST/PUT/DELETE. Blocage de 15 minutes après 5 échecs de connexion (même e-mail, même IP).
