# syntax=docker/dockerfile:1
#
# Image d'Ultra Shop, en trois étapes :
#   frontend  : compile l'interface React (Vite) dans public/build
#   app       : PHP 8.2 + Apache, avec le frontend compilé (image du site)
#   generator : app + Python, pour lancer le générateur de données (docker compose run --rm generator ...)
#
# La configuration vient des variables d'environnement (config/config.docker.php, fichier .env) :
# aucun secret n'est copié dans l'image (.dockerignore exclut config/config.php et .env).

# ---------------------------------------------------------------- 1. frontend
FROM node:22-alpine AS frontend
WORKDIR /src/frontend
# Dépendances d'abord : cette couche reste en cache tant que package*.json ne change pas
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# vite.config.js écrit dans ../public/build, soit /src/public/build
RUN npm run build

# ---------------------------------------------------------------- 2. app
FROM php:8.2-apache AS app

# Extension PDO MySQL (mbstring et curl sont déjà dans l'image officielle) ; php.ini de production
RUN docker-php-ext-install pdo_mysql \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && a2enmod rewrite headers
COPY docker/php/ultra.ini "$PHP_INI_DIR/conf.d/zz-ultra.ini"
# Site Apache : racine sur public/, .htaccess autorisés (réécriture vers index.php)
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
# Seuls les dossiers utiles à l'exécution (pas de frontend/ source, docs/, generator/)
COPY app/ app/
COPY config/ config/
COPY database/ database/
COPY public/ public/
COPY routes/ routes/
COPY scripts/ scripts/
COPY storage/ storage/
COPY tests/ tests/
COPY --from=frontend /src/public/build/ public/build/

# config.php du conteneur = lecture des variables d'environnement ; storage/ inscriptible par Apache ;
# public/assets/products inscriptible par le générateur (photos des produits, volume partagé)
RUN cp config/config.docker.php config/config.php \
    && mkdir -p public/assets/products \
    && chown -R www-data:www-data storage public/assets/products

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS http://localhost/api/v1/health || exit 1

# ---------------------------------------------------------------- 3. generator
FROM app AS generator

# Python 3.11 (Debian) dans un environnement virtuel ; PHP reste disponible (lecture de la config, contrôle final)
RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv \
    && rm -rf /var/lib/apt/lists/*
COPY generator/requirements.txt generator/requirements.txt
RUN python3 -m venv /opt/venv \
    && /opt/venv/bin/pip install --no-cache-dir -r generator/requirements.txt
ENV PATH="/opt/venv/bin:$PATH" \
    PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1
COPY generator/ generator/
# Cache des photos Pexels (volume photo_cache), inscriptible par le générateur
RUN mkdir -p generator/.cache && chown www-data:www-data generator/.cache

USER www-data
HEALTHCHECK NONE
ENTRYPOINT ["python", "generator/generate_data.py"]
CMD ["--help"]
