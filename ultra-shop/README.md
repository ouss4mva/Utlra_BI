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
4. **Charger les données de référence** (`currencies`, `countries`, `cities`) avec `ultra_reference_data.sql`, de la même façon (phpMyAdmin ou `mysql -u root ultra_oltp < ultra_reference_data.sql`). Sans elles, l'inscription est impossible (aucun pays ni ville).
5. **Configurer** :
   ```
   copy config\config.example.php config\config.php
   ```
   puis renseigner `db.user` et `db.password` (XAMPP par défaut : `root` sans mot de passe).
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
8. **Ouvrir** http://localhost/ultra-shop/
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
| `/` | Page d'accueil React (liste des pays livrés, état de l'API) |
| `/register`, `/login`, `/account` | Inscription, connexion, espace client (pages React) |
| `/page-inconnue` | Page 404 React |
| `/api/v1/health` | `{"ok":true,"data":{"db":"up"}}` (503 `{"ok":false,...}` si la base est arrêtée) |
| `/api/v1/countries` | `{"ok":true,"data":[...]}` (liste vide tant que les données de référence ne sont pas chargées) |
| `/api/v1/countries/FR/cities` | Villes du pays (liste vide si aucune) |
| `/api/v1/csrf` | Jeton CSRF à envoyer dans l'en-tête `X-CSRF-Token` de tout POST/PUT/DELETE |
| `/api/v1/account` | Profil, devise et UTM du client connecté (401 sinon) |
| `/api/v1/admin/ping` | `{"ok":true,"data":{"status":"ok"}}` pour l'administrateur, 403 pour un client, 401 sinon |
| `/api/v1/inconnu` | `{"ok":false,"error":"Not Found"}` avec le code 404 |

En ligne de commande :
```
php scripts/check.php
```
Le script affiche l'état de la base, puis les pays et le nombre de villes de chacun.

Scénario de test manuel de l'authentification : [tests/auth_scenario.md](tests/auth_scenario.md).

## Débogage

- Les erreurs PHP sont écrites dans `storage/logs/app-AAAA-MM-JJ.log`.
- Rien n'est affiché dans le navigateur, sauf si `'debug' => true` dans `config/config.php`. Ce réglage est réservé au développement : il affiche le détail de l'erreur sur la page 500.
- Côté React : console du navigateur (F12) et onglet *Réseau* pour les appels `/api/v1`.

## Sécurité

- `config/config.php` (identifiants de la base), `storage/logs/`, `storage/throttle/`, `frontend/node_modules/` et `public/build/` sont ignorés par git.
- Les dossiers `app/`, `config/`, `frontend/`, `routes/`, `scripts/`, `storage/` et `tests/` refusent tout accès web (`Require all denied`).
- Mots de passe : bcrypt. Jeton CSRF sur tout POST/PUT/DELETE. Blocage de 15 minutes après 5 échecs de connexion (même e-mail, même IP).
- Les pages React se protègent pour l'affichage seulement : les vrais contrôles (connexion, rôle admin) sont faits par l'API PHP.
