# Scénario de test : refonte de l'interface

Ce document suit les critères d'acceptation du prompt 8, un par un. Pour chaque étape : ce qu'on fait et ce qu'on doit voir.
Le système de design est décrit dans [docs/DESIGN_SYSTEM.md](../docs/DESIGN_SYSTEM.md).

## Avant de commencer

- Base `ultra_oltp` avec le catalogue de démonstration (`php scripts/seed_demo_catalog.php`).
- Pour l'étape 3, il faut une taille épuisée. Le catalogue de démonstration en contient déjà (Pleated Midi Skirt, Black, M). Sinon, mettre le stock d'une variante à 0 :
  ```sql
  UPDATE product_variants SET stock_qty = 0 WHERE sku = 'DEMO-10-M-BLA';
  ```
- Frontend compilé (`npm run build`), serveur lancé.
- Un compte client avec au moins une commande, et un compte administrateur (`php scripts/create_admin.php`).
- Navigateur Chrome ou Edge, outils de développement ouverts (F12). La barre d'appareils (Ctrl+Maj+M) permet de choisir la largeur.

## 1. Plus aucun ancien style

1. Parcourir chaque écran :
   - accueil, boutique, fiche produit, panier (tiroir et page), paiement, confirmation ;
   - connexion, inscription ;
   - espace client (aperçu, profil, commandes, détail, retours, mot de passe) ;
   - administration (tableau de bord, produits, fiche produit, commandes, détail, retours, coupons, collections) ;
   - `/page-inconnue`.

   **Écran** : fond papier, titres en Instrument Serif, texte en Inter, angles droits, accent bleu-violet sur les seules actions principales. Comparer avec `docs/screens/before` et `docs/screens/after`.
2. Le fichier `frontend/src/styles/app.css` n'existe plus. Toutes les couleurs viennent de `styles/tokens.css`.

## 2. Mobile : 375, 768 et 1280 px

1. Pour chaque écran de l'étape 1, à 375, 768 puis 1280 px, saisir dans la console :
   ```js
   document.documentElement.scrollWidth <= innerWidth
   ```
   **Réponse** : `true`. La page ne défile jamais de côté ; seuls les grands tableaux défilent dans leur cadre.
2. À 375 px :
   - ouvrir le menu (icône en haut à gauche) ;
   - ouvrir les filtres de la boutique (bouton « Filters ») ;
   - ouvrir le panier (icône sac).

   **Écran** : chaque panneau s'ouvre au toucher, se ferme par la croix ou en touchant le fond. Les boutons et liens mesurent au moins 44 px de haut (outil d'inspection).
3. Dans les filtres en mobile, choisir une catégorie.
   **Écran** : le panneau se ferme, la liste se met à jour, le bouton affiche « Filters 1 ».

## 3. Tailles épuisées

1. Ouvrir la fiche « Pleated Midi Skirt », coloris Black.
   **Écran** : la taille M est affichée, barrée et grisée. Un clic ne la sélectionne pas. La note sous les tailles explique les tailles barrées.
2. Au clavier, la tabulation saute la taille épuisée.
3. Avec un lecteur d'écran (Narrateur : Ctrl+Win+Entrée), le bouton est annoncé « M, sold out ».

## 4. Total du panier venant du serveur

1. Ajouter deux articles, ouvrir le tiroir panier puis la page `/cart`.
2. Dans la console :
   ```js
   fetch('/api/v1/cart').then(r => r.json()).then(r => r.data.total)
   ```
   **Réponse** : le même `formatted` que le total affiché.
3. Changer la devise (GBP) : le total affiché change et correspond à nouveau à l'API.

   Le code React ne fait aucun calcul de montant. Pour le vérifier, chercher `amount` dans `frontend/src`. Il n'est lu que pour comparer (afficher une remise si elle est positive, trier une colonne d'administration) ou pour mettre en forme dans `utils/format.js`. Ce fichier le divise par 100 pour le passer à `Intl.NumberFormat`. Aucune addition, multiplication ni remise n'est calculée dans le navigateur.

## 5. Clavier

1. Sur l'accueil, appuyer sur Tab.
   **Écran** : le lien « Skip to content » apparaît. Entrée place le focus au début du contenu.
2. Continuer à tabuler : chaque élément atteint a un contour bleu-violet visible.
3. À 375 px :
   - aller sur le bouton Menu, Entrée : le focus entre dans le menu ;
   - Tab et Maj+Tab restent dans le menu ;
   - Échap ferme le menu et rend le focus au bouton.
4. Sur une fiche produit, sans souris :
   - choisir un coloris puis une taille (Espace) ;
   - régler la quantité avec − et + ;
   - Tab jusqu'à « Add to cart », Entrée.

   **Écran** : le tiroir panier s'ouvre avec le focus dedans. Échap le ferme et le focus revient sur « Add to cart ».
5. Paiement entièrement au clavier : champs, choix du moyen de paiement (flèches), « Place order ».

## 6. Lighthouse : accessibilité ≥ 90

1. F12, onglet *Lighthouse*, catégorie *Accessibility*, appareil *Mobile* puis *Desktop*.
2. Lancer sur `/`, sur une fiche produit et sur `/checkout` (connecté, avec un article au panier).

**Résultat attendu** : au moins 90. Résultat obtenu lors de la refonte : 100 sur les trois pages, en mobile et en bureau.

## 7. Mouvement réduit

1. Dans les outils de développement : *Rendering* > *Emulate CSS media feature prefers-reduced-motion: reduce*.
2. Ouvrir le panier et le menu.

**Écran** : aucun glissement ni fondu.

## 8. Visuels produits

1. Copier une photo JPEG en `public/assets/products/demo-slim-selvedge-jeans.jpg`, puis recharger la boutique.
   **Écran** : la photo remplace le visuel de remplacement de ce produit, au même format 4:5, sans décalage.
2. Supprimer le fichier : le visuel de remplacement revient. Il n'y a jamais d'icône d'image cassée.

## 9. Tests automatiques

```
php tests/run.php
```

**Réponse** : `N/N tests passed`. Le test inclut la synthèse des avis (répartition des notes de 5 à 1).
