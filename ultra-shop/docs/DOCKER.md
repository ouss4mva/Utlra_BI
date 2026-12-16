# Ultra Shop avec Docker

Docker lance tout le projet sans installer XAMPP, PHP ni Node : le site (PHP 8.2 + Apache), la base MariaDB, et sur demande phpMyAdmin et le générateur de données. L'installation XAMPP du README reste valable : les deux coexistent.

## 1. Démarrage

Prérequis : Docker Desktop (Windows, macOS) ou Docker Engine avec Compose v2 (Linux).

Depuis le dossier `ultra-shop` :

```
copy .env.example .env          (Linux / macOS : cp .env.example .env)
```

Dans `.env`, renseigner les deux mots de passe : `MARIADB_ROOT_PASSWORD` et `ULTRA_DB_PASSWORD`. Ils sont obligatoires : `docker compose` refuse de démarrer s'ils sont vides. Le fichier `.env` est ignoré par git.

```
docker compose up -d --build
docker compose exec app php scripts/create_admin.php
```

- Le site est sur http://localhost:8090.
- Au premier démarrage, la base est créée automatiquement : schéma `bd.sql`, puis données de référence. Cela prend environ 30 secondes, et le site attend que la base soit prête.
- Le premier `--build` dure quelques minutes (téléchargement des images, `npm ci`, compilation du frontend). Les suivants utilisent le cache.

Pour remplir la base avec l'historique de ventes (voir [DATA_GENERATOR.md](DATA_GENERATOR.md)) :

```
docker compose run --rm generator --dry-run        # contrôle seulement
docker compose run --rm generator --yes            # vide puis remplit la base (profil moyen)
docker compose run --rm generator --profile small --yes
```

## 2. Les services

| Service | Image | Rôle | Accès |
|---|---|---|---|
| `app` | construite (`Dockerfile`, étape `app`) | PHP 8.2 + Apache, frontend compilé. Racine web : `public/`. | http://localhost:8090 |
| `db` | `mariadb:10.11` | Base `ultra_oltp`, en UTC et en utf8mb4. Compte de l'application : `ultra`, qui n'a de droits que sur `ultra_oltp`. | `localhost:3308` (pour un client SQL ou Pentaho) |
| `generator` | construite (étape `generator`) | Le générateur Python, avec PHP pour la lecture de la configuration et le contrôle final. Profil `tools`. | `docker compose run --rm generator …` |
| `phpmyadmin` | `phpmyadmin:5.2` | Consultation de la base. Profil `tools`. | http://localhost:8091 (compte `ultra` ou `root`) |

Lancer phpMyAdmin : `docker compose --profile tools up -d phpmyadmin`.

**Ports.**
- Tous les ports sont publiés sur `localhost` seulement, en IPv4 (`127.0.0.1`) et en IPv6 (`::1`) : le navigateur peut résoudre « localhost » vers l'une ou l'autre adresse. Rien n'est visible depuis le réseau.
- Les numéros se changent dans `.env` (`APP_PORT`, `DB_PORT`, `PMA_PORT`). Les valeurs par défaut (8090, 3308, 8091) sont peu courantes, pour éviter les conflits : 8080 et 3307 sont souvent pris par un autre projet, et 3306 par le MySQL de XAMPP.
- **Erreur « ports are not available » au démarrage** : un autre programme (souvent un autre conteneur, voir `docker ps`) utilise déjà ce port. Choisir un autre numéro dans `.env`, puis `docker compose down` et `docker compose up -d`.

**Données conservées.** Quatre volumes Docker gardent les données entre deux arrêts et deux reconstructions :
- `db_data` : la base ;
- `app_storage` : `storage/`, c'est-à-dire les journaux, le journal d'audit et les compteurs de tentatives de connexion ;
- `product_images` : `public/assets/products`, c'est-à-dire les photos des produits. Le générateur les écrit et le site les sert ;
- `photo_cache` : le cache des recherches et des photos Pexels du générateur.

## 3. Configuration

- Dans l'image, `config/config.php` est une copie de [`config/config.docker.php`](../config/config.docker.php). Ce fichier, versionné et sans aucun secret, lit les variables d'environnement transmises par `docker-compose.yml` depuis `.env`.
- Le reste de la configuration (frais de port, transporteurs, délai de retour) reprend `config/config.example.php` : une modification de ce fichier s'applique aux deux installations.

| Variable (`.env`) | Rôle |
|---|---|
| `MARIADB_ROOT_PASSWORD`, `ULTRA_DB_PASSWORD` | Mots de passe du compte root et du compte `ultra`. **Obligatoires.** Ils ne sont lus qu'à la création de la base : pour les changer ensuite, voir § 4 (réinitialiser). |
| `APP_PORT`, `DB_PORT`, `PMA_PORT` | Ports sur la machine hôte (8090, 3308, 8091 par défaut). |
| `ULTRA_DEBUG` | `true` = détail des erreurs sur la page 500 (en développement seulement). |
| `ULTRA_APP_URL` | URL de base ; vide = détection automatique. |
| `ULTRA_DEMO_PAYMENTS` | Liste *Simulation result* sur la page de commande (`true` par défaut). |
| `PAYPAL_MODE`, `PAYPAL_CLIENT_ID`, `PAYPAL_SECRET` | Bac à sable PayPal (voir le README, étape 5). Vides = paiements simulés. |
| `PEXELS_API_KEY` | Clé gratuite (https://www.pexels.com/api) : le générateur donne à chaque produit une vraie photo. Vide = pas de photo. Voir [DATA_GENERATOR.md](DATA_GENERATOR.md). |

Après une modification de `.env` : `docker compose up -d`, qui recrée les conteneurs concernés.

**Sécurité de l'image**
- `.dockerignore` exclut `.env` et `config/config.php` : ni ton fichier XAMPP ni les clés PayPal n'entrent dans l'image.
- PHP tourne avec le `php.ini` de production : aucune erreur n'est affichée et la version de PHP n'est pas annoncée.
- Apache n'annonce pas sa version.
- Seul `public/` est servi.

## 4. Commandes utiles

| Besoin | Commande |
|---|---|
| État et santé des services | `docker compose ps` |
| Journaux (Apache, PHP, MariaDB) | `docker compose logs -f app` (ou `db`). Les journaux de l'application sont dans `storage/logs` : `docker compose exec app ls storage/logs` |
| Tests | `docker compose exec app php tests/run.php` |
| Contrôles | `docker compose exec app php scripts/check.php` et `php scripts/check_integrity.php` |
| Console SQL | `docker compose exec db mariadb -u ultra -p ultra_oltp` |
| Après une modification du code ou du frontend | `docker compose up -d --build` |
| **Site vide** (aucun produit) | La base Docker ne contient au départ que les données de référence : lancer `docker compose run --rm generator --yes` (historique complet) ou `docker compose exec app php scripts/seed_demo_catalog.php` (12 produits). |
| Arrêter (données conservées) | `docker compose down` |
| **Réinitialiser** (efface la base, `storage/`, les photos et leur cache) | `docker compose down -v`, puis `docker compose up -d --build` |
| Catalogue de démonstration | `docker compose exec app php scripts/seed_demo_catalog.php` |

**Pentaho et outils SQL externes.** Se connecter à `localhost:3308`, base `ultra_oltp`, avec le compte `ultra` ou `root` et les mots de passe de `.env`.

## 5. Fichiers

| Fichier | Rôle |
|---|---|
| `Dockerfile` | Trois étapes :<ul><li>`frontend` (Node 22) compile React ;</li><li>`app` (PHP 8.2 + Apache) est l'image du site, avec un contrôle de santé sur `/api/v1/health` ;</li><li>`generator` ajoute Python 3.11 et PyMySQL à l'image du site.</li></ul> |
| `docker-compose.yml` | Les quatre services, les volumes, les ports, l'initialisation de la base et les contrôles de santé. |
| `.env.example` | Modèle de `.env`, sans valeur réelle. |
| `.dockerignore` | Ce qui n'entre jamais dans l'image : secrets, `node_modules`, fichiers compilés, journaux. |
| `config/config.docker.php` | Configuration du conteneur, lue dans les variables d'environnement. |
| `docker/apache/000-default.conf`, `docker/php/ultra.ini` | Site Apache (racine `public/`, `.htaccess` autorisés) et réglages PHP (UTC, aucune erreur affichée). |

**Limites**
- Le schéma vient de `../bd.sql`, à la racine du dépôt. Le dossier `ultra-shop` seul ne suffit donc pas pour la base Docker.
- Les scripts d'initialisation ne s'exécutent que si le volume `db_data` est vide. Après une modification de `bd.sql` ou des données de référence, il faut réinitialiser (`down -v`).
- Le rechargement à chaud du frontend (`npm run dev`) n'est pas prévu dans Docker. Pour développer l'interface, utiliser l'installation locale (README) ou reconstruire l'image avec `up -d --build`.
