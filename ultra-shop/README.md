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
4. **Configurer** :
   ```
   copy config\config.example.php config\config.php
   ```
   puis renseigner `db.user` et `db.password` (XAMPP par défaut : `root` sans mot de passe).
5. **Ouvrir** http://localhost/ultra-shop/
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
| `/page-inconnue` | Page 404 HTML |
| `/api/v1/inconnu` | `{"ok":false,"error":"Not Found"}` avec le code 404 |

En ligne de commande :
```
php scripts/check.php
```
Le script affiche l'état de la base, puis les pays et le nombre de villes de chacun.

## Débogage

- Les erreurs sont écrites dans `storage/logs/app-AAAA-MM-JJ.log`.
- Rien n'est affiché dans le navigateur, sauf si `'debug' => true` dans `config/config.php`. Ce réglage est réservé au développement : il affiche le détail de l'erreur sur la page 500.

## Sécurité

- `config/config.php` (identifiants de la base) et `storage/logs/` sont ignorés par git.
- Les dossiers `app/`, `config/`, `routes/`, `scripts/` et `storage/` refusent tout accès web (`Require all denied`).
