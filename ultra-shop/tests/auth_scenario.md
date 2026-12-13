# Scénario de test manuel : authentification, rôles, CSRF, UTM

Ce document suit les critères d'acceptation du prompt 2, un par un, avec le frontend React et l'API PHP.

## Avant de commencer

- La base `ultra_oltp` contient les données de référence (currencies, countries, cities), dont Paris et au moins une ville hors de France.
- Le frontend est compilé (`cd frontend && npm install && npm run build`).
- Le serveur est lancé : `php -S localhost:8000 -t public`, ou XAMPP avec `http://localhost/ultra-shop`. Dans les commandes ci-dessous, remplacer `$B` par l'URL de base.
- Utiliser une **fenêtre de navigation privée** pour partir sans cookie.
- Les outils de développement du navigateur (F12) servent à voir les cookies (onglet *Application* / *Stockage*) et les appels à l'API (onglet *Réseau*, filtre `api/v1`).
- Les requêtes SQL de contrôle se lancent dans phpMyAdmin ou dans `mysql -u root ultra_oltp`.

Pour les tests d'API avec curl, garder un fichier de cookies et récupérer un jeton CSRF :
```bash
curl -s -c jar -b jar $B/api/v1/csrf            # {"ok":true,"data":{"token":"<TOKEN>",...}}
```
Ensuite, chaque POST envoie `-c jar -b jar -H "X-CSRF-Token: <TOKEN>" -H "Content-Type: application/json"`.
Après une inscription ou une connexion, utiliser le nouveau jeton renvoyé dans `csrf_token`.

---

## 1. Inscription : hash bcrypt, rôle, ville

1. Ouvrir `/register`, remplir le formulaire (pays France, puis une ville) et valider.
   - Attendu : la liste des villes se remplit dès qu'on choisit un pays ; en changeant de pays, seules les villes du nouveau pays apparaissent.
   - Attendu : arrivée sur `/account` (« Hello, … ») et « Hi, … » dans l'en-tête.
   - Onglet *Réseau* : `POST /api/v1/auth/register` → `201`.
2. Contrôle en base :
   ```sql
   SELECT LEFT(password_hash, 4) AS algo, role, city_id, loyalty_tier FROM customers WHERE email = '<e-mail>';
   ```
   Attendu : `$2y$`, `customer`, l'identifiant de la ville choisie, `standard`.
3. Formulaire vide puis *Create account* : bandeau « Please correct the highlighted fields. » et un message sous chaque champ requis (réponse `422` avec `fields`).

## 2. UTM de première et de dernière visite

1. Nouvelle fenêtre privée. Ouvrir `/?utm_source=tiktok&utm_campaign=aw26_launch`.
   - Attendu : le cookie `ultra_utm_first` existe (HttpOnly, SameSite=Lax, expiration à 90 jours).
2. S'inscrire avec un nouvel e-mail.
   ```sql
   SELECT first_utm_source, first_utm_campaign FROM customers WHERE email = '<e-mail>';
   ```
   Attendu : `tiktok`, `aw26_launch`. Un champ `first_utm_source` ajouté au JSON d'inscription est ignoré.
3. Taper `/?utm_source=meta` dans la barre d'adresse (chargement complet), puis aller sur `/account`, panneau *Visit attribution* :
   - First visit : `tiktok / - / aw26_launch`. Le cookie n'a pas changé.
   - Last visit : `meta / - / -`. C'est `Utm::last()` (même donnée dans `GET /api/v1/account` → `attribution`).
4. Vérifier que `first_utm_source` vaut toujours `tiktok` en base.
5. Nettoyage : `/?utm_source=Google Ads!!` donne `googleads` en *Last visit*.

## 3. E-mail déjà utilisé

- **Interface** : se déconnecter, puis s'inscrire de nouveau avec le même e-mail, en changeant la casse.
  - Attendu : « An account already exists with this email address. » sous le champ e-mail.
  - Attendu : les autres valeurs sont conservées, les mots de passe sont vidés.
- **API** :
  ```bash
  curl -i -c jar -b jar -X POST $B/api/v1/auth/register -H "X-CSRF-Token: <TOKEN>" -H "Content-Type: application/json" \
    -d '{"first_name":"Bob","last_name":"X","email":"<e-mail existant>","password":"Secret123!","password_confirmation":"Secret123!","country":"FR","city":<id ville FR>}'
  ```
  Attendu : `409` et `{"ok":false,"error":"Email already in use","fields":{"email":"..."}}`.
- Déjà connecté, `POST /api/v1/auth/register` ou `/auth/login` renvoie `409` « Already authenticated ».

## 4. Ville hors du pays

Même requête qu'au point 3, avec un nouvel e-mail, `"country":"GB"` et une ville française.

Attendu : `422` et `{"ok":false,"error":"Validation failed","fields":{"city":"This city is not in the selected country."}}`.

Autres contrôles de validation, tous en 422 avec le champ concerné :
- mot de passe de moins de 8 caractères ;
- mot de passe identique à l'e-mail ;
- confirmation différente ;
- genre hors de F, M, X ;
- moins de 18 ans ;
- pays inconnu.

## 5. Mauvais mot de passe et blocage

1. Sur `/login`, essayer un e-mail **inconnu**, puis un e-mail **existant** avec un mauvais mot de passe.
   - Attendu : exactement le même message, « Invalid email or password » (API : 401 avec le même JSON). Le champ mot de passe est vidé.
2. Recommencer avec le même e-mail jusqu'au **5e échec consécutif**.
   - Attendu : « Too many failed attempts. Please try again in 15 minutes. » (API : `429` avec l'en-tête `Retry-After: 900`).
3. Pendant 15 minutes, même le **bon** mot de passe est refusé pour ce couple e-mail + IP.
4. Pour annuler le blocage pendant les tests, supprimer les fichiers de `storage/throttle/`.

## 6. Identifiant de session après connexion

1. Ouvrir `/login` et noter la valeur du cookie `ultra_session` (F12).
2. Se connecter.
3. Attendu : la valeur de `ultra_session` a changé.

## 7. POST sans jeton CSRF : 419

```bash
curl -i -X POST $B/api/v1/auth/login -H "Content-Type: application/json" -d '{"email":"a@b.c","password":"x"}'
curl -i -X POST $B/api/v1/auth/login -H "X-CSRF-Token: forged" -H "Content-Type: application/json" -d '{}'
```
Attendu : `419` et `{"ok":false,"error":"CSRF token mismatch"}`, avec PHP intégré **et** avec Apache.

Dans l'interface : connecté, supprimer le cookie `ultra_session` (F12), puis cliquer **Logout**. Le premier appel reçoit 419, React redemande un jeton et refait l'appel : la déconnexion aboutit sans erreur affichée.

## 8. Accès sans être connecté

- `/account` affiche la page de connexion avec l'URL `/login?next=/account`. Après connexion, on revient sur `/account`.
- `curl -i $B/api/v1/auth/me` et `curl -i $B/api/v1/account` renvoient `401` et `{"ok":false,"error":"Unauthenticated"}`.

## 9. Paramètre next externe ignoré

1. Déconnecté, ouvrir `/login?next=https://evil.example` et se connecter.
2. Attendu : arrivée sur `/account`, pas sur evil.example.
3. Même résultat avec `next=//evil.example` et `next=/\evil.example`.
4. `next=/account?tab=2` est respecté.

## 10. Rôle admin

1. Créer l'admin :
   ```bash
   php scripts/create_admin.php
   ```
   Saisir l'e-mail, le prénom, le nom, le mot de passe deux fois, puis Entrée pour Paris.
2. Relancer le script avec le même e-mail : il doit le refuser.
3. Connecté comme **client** : `GET /api/v1/admin/ping` (ouvrir l'URL dans le navigateur) renvoie `403` en JSON.
4. Connecté comme **admin** : `GET /api/v1/admin/ping` renvoie `200` et `{"ok":true,"data":{"status":"ok"}}`. *Membership* affiche « · administrator » sur `/account`.
5. Visiteur : `401`.
6. Bonus : passer l'admin en `customer` dans la base (`UPDATE customers SET role='customer' WHERE email=...`). À l'appel suivant, `/api/v1/admin/ping` renvoie 403 sans reconnexion.

## 11. password_hash jamais exposé

- Afficher le code source (Ctrl+U) de `/account` connecté : les données de démarrage (`<script id="ultra-boot">`) contiennent le profil, sans `password_hash` ni `$2y$`.
- Même vérification sur les réponses de `/api/v1/auth/me`, `/api/v1/auth/login`, `/api/v1/auth/register` et `/api/v1/account` (onglet *Réseau*).

## 12. Pas de SQL hors des modèles

```bash
grep -rnE "\b(SELECT\b.*\bFROM|INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM)\b" --include=*.php --include=*.js --include=*.jsx app routes scripts public/index.php frontend/src | grep -v "^app/Models/"
```
Attendu : aucune ligne (la même commande sur `app/Models` trouve bien les requêtes).

## 13. Déconnexion

- Bouton **Logout** de l'en-tête : retour à l'accueil, liens *Login* / *Register* de nouveau visibles ; `/account` renvoie vers `/login`.
- API : `POST /api/v1/auth/logout` avec le jeton renvoyé par la connexion (`csrf_token`) renvoie `{"ok":true,"data":{"logged_out":true}}`. Ensuite, `/api/v1/auth/me` renvoie 401.
