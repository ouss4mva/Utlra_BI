# Scénario de test manuel : authentification, rôles, CSRF, UTM

Ce document suit les critères d'acceptation du prompt 2, un par un.

## Avant de commencer

- La base `ultra_oltp` contient les données de référence (currencies, countries, cities), dont Paris et au moins une ville hors de France.
- Le serveur est lancé : `php -S localhost:8000 -t public`, ou XAMPP avec `http://localhost/ultra-shop`. Dans les commandes ci-dessous, remplacer `$B` par l'URL de base.
- Utiliser une **fenêtre de navigation privée** pour partir sans cookie.
- Les outils de développement du navigateur (F12) servent à voir les cookies (onglet *Application* / *Stockage*) et les réponses (onglet *Réseau*).
- Les requêtes SQL de contrôle se lancent dans phpMyAdmin ou dans `mysql -u root ultra_oltp`.

Pour les tests d'API avec curl, garder un fichier de cookies et récupérer un jeton CSRF :
```bash
curl -s -c jar -b jar $B/api/v1/csrf            # {"ok":true,"data":{"token":"<TOKEN>",...}}
```
Ensuite, chaque POST envoie `-c jar -b jar -H "X-CSRF-Token: <TOKEN>" -H "Content-Type: application/json"`.

---

## 1. Inscription : hash bcrypt, rôle, ville

1. Ouvrir `/register`, remplir le formulaire (pays France, puis une ville) et valider.
   - Attendu : la liste des villes se remplit dès qu'on choisit un pays.
   - Attendu : redirection vers `/account` avec « Welcome to Ultra, … ».
2. Contrôle en base :
   ```sql
   SELECT LEFT(password_hash, 4) AS algo, role, city_id, loyalty_tier FROM customers WHERE email = '<e-mail>';
   ```
   Attendu : `$2y$`, `customer`, l'identifiant de la ville choisie, `standard`.

## 2. UTM de première et de dernière visite

1. Nouvelle fenêtre privée. Ouvrir `/?utm_source=tiktok&utm_campaign=aw26_launch`.
   - Attendu : le cookie `ultra_utm_first` existe (HttpOnly, SameSite=Lax, expiration à 90 jours).
2. S'inscrire avec un nouvel e-mail.
   ```sql
   SELECT first_utm_source, first_utm_campaign FROM customers WHERE email = '<e-mail>';
   ```
   Attendu : `tiktok`, `aw26_launch`.
3. Ouvrir `/?utm_source=meta`, puis `/account`, panneau *Visit attribution* :
   - First visit : `tiktok / - / aw26_launch`. Le cookie n'a pas changé.
   - Last visit : `meta / - / -`. C'est `Utm::last()`.
4. Vérifier que `first_utm_source` vaut toujours `tiktok` en base.
5. Nettoyage : `/?utm_source=Google Ads!!` donne `googleads` en *Last visit*.

## 3. E-mail déjà utilisé

- **Page** : se déconnecter, puis s'inscrire de nouveau avec le même e-mail, en changeant la casse.
  - Attendu : formulaire réaffiché avec « An account already exists with this email address. » sous le champ e-mail.
  - Attendu : les autres valeurs sont conservées, les mots de passe sont vides.
- **API** :
  ```bash
  curl -i -c jar -b jar -X POST $B/api/v1/auth/register -H "X-CSRF-Token: <TOKEN>" -H "Content-Type: application/json" \
    -d '{"first_name":"Bob","last_name":"X","email":"<e-mail existant>","password":"Secret123!","password_confirmation":"Secret123!","country":"FR","city":<id ville FR>}'
  ```
  Attendu : `409` et `{"ok":false,"error":"Email already in use","fields":{"email":"..."}}`.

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
   - Attendu : exactement le même message, « Invalid email or password » (API : 401 avec le même JSON).
2. Recommencer avec le même e-mail jusqu'au **5e échec consécutif**.
   - Attendu : « Too many failed attempts. Please try again in 15 minutes. » (API : `429` avec l'en-tête `Retry-After: 900`).
3. Pendant 15 minutes, même le **bon** mot de passe est refusé pour ce couple e-mail + IP.
4. Pour annuler le blocage pendant les tests, supprimer les fichiers de `storage/throttle/`.

## 6. Identifiant de session après connexion

1. Ouvrir `/login` et noter la valeur du cookie `ultra_session` (F12).
2. Se connecter.
3. Attendu : la valeur de `ultra_session` a changé.

## 7. POST sans jeton CSRF : 419

- **Page** : dans F12, supprimer le champ caché `_csrf` du formulaire de connexion, puis valider. Ou bien :
  ```bash
  curl -i -X POST $B/login -d email=a@b.c -d password=x
  ```
  Attendu : `419` et la page « Page expired ».
- **API** :
  ```bash
  curl -i -X POST $B/api/v1/auth/login -H "Content-Type: application/json" -d '{"email":"a@b.c","password":"x"}'
  ```
  Attendu : `419` et `{"ok":false,"error":"CSRF token mismatch"}`.

## 8. Accès sans être connecté

- `/account` redirige vers `/login?next=/account`. Après connexion, on revient sur `/account`.
- `curl -i $B/api/v1/auth/me` renvoie `401` et `{"ok":false,"error":"Unauthenticated"}`.

## 9. Paramètre next externe ignoré

1. Déconnecté, ouvrir `/login?next=https://evil.example` et se connecter.
2. Attendu : redirection vers `/account`, pas vers evil.example.
3. Même résultat avec `next=//evil.example`.

## 10. Rôle admin

1. Créer l'admin :
   ```bash
   php scripts/create_admin.php
   ```
   Saisir l'e-mail, le prénom, le nom, le mot de passe deux fois, puis Entrée pour Paris.
2. Relancer le script avec le même e-mail : il doit le refuser.
3. Connecté comme **client** : `/admin/ping` renvoie `403` (page « Access denied »).
4. Connecté comme **admin** : `/admin/ping` renvoie `200` et `ok`.
5. Bonus : passer l'admin en `customer` dans la base (`UPDATE customers SET role='customer' WHERE email=...`). Au rechargement, `/admin/ping` renvoie 403 sans reconnexion.

## 11. password_hash jamais exposé

- Afficher le code source (Ctrl+U) de `/account`, `/register` (après une erreur) et `/login` : rien ne contient `password_hash` ni `$2y$`.
- Même vérification sur les réponses de `/api/v1/auth/me`, `/api/v1/auth/login` et `/api/v1/auth/register`.

## 12. Pas de SQL hors des modèles

```bash
grep -rniE "\b(SELECT|INSERT INTO|UPDATE [a-z_]+ SET|DELETE FROM)\b" --include=*.php . | grep -v "^./app/Models/"
```
Attendu : seulement des balises HTML `<select>` dans les vues, aucune requête.

## 13. Déconnexion

- Bouton **Logout** de la barre de navigation : retour à l'accueil, puis `/account` redirige vers `/login`.
- API : `POST /api/v1/auth/logout` avec le jeton renvoyé par la connexion (`csrf_token`) renvoie `{"ok":true,"data":{"logged_out":true}}`. Ensuite, `/api/v1/auth/me` renvoie 401.
