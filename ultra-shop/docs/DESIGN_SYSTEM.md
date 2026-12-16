# Système de design d'Ultra Shop

Ce document décrit l'interface d'Ultra : direction artistique, jetons, composants, règles d'usage, accessibilité, et captures avant/après de chaque écran.
Il s'adresse à qui modifie le frontend React (`frontend/src`) ou les pages d'erreur PHP.

L'interface est en anglais ; le code et ce document sont commentés en français.

## 1. Direction artistique

- **Mode éditoriale.** Fond papier chaud, texte encre presque noire, gris pierre pour les filets et surfaces secondaires.
- **Un seul accent**, bleu-violet `#3d2bff`. Il est réservé aux actions importantes : ajout au panier, paiement, passage en caisse, lien « New in », focus clavier. Le reste de l'interface est en encre et pierre.
- **Deux polices**, chargées en local (paquets `@fontsource`, aucun CDN) :
  - *Instrument Serif* pour les titres, le logo et les chiffres d'affichage ;
  - *Inter Variable* pour tout le reste.
- **Chiffres tabulaires** (`font-variant-numeric: tabular-nums`) pour les prix, quantités et tableaux : les colonnes restent alignées.
- **Angles droits et filets fins** (1 px). Pas d'ombre, sauf sous les tiroirs et fenêtres.
- **Mouvement discret.** Transitions de 150 à 250 ms, mises à zéro quand le système demande `prefers-reduced-motion: reduce`.

## 2. Fichiers

| Fichier | Contenu |
|---|---|
| `frontend/src/styles/index.css` | Point d'entrée, importé par `main.jsx`. Ordre : `fonts`, `tokens`, `base`, `components`, `layout`, `pages`. |
| `styles/fonts.css` | `@font-face` d'Inter Variable (latin, latin étendu) et d'Instrument Serif. |
| `styles/tokens.css` | **Seul fichier de jetons** : couleurs, typographie, espacements, formes, mise en page, mouvement, focus, couches. |
| `styles/base.css` | Remise à zéro, typographie de base, liens, focus visible, conteneur, tableaux (`.table-wrap`, `.data-table`, `.table-stack`), utilitaires (`.visually-hidden`, `.eyebrow`, `.muted`). |
| `styles/components.css` | Styles des composants de la section 4. |
| `styles/layout.css` | En-tête, bandeau, menu mobile, pied de page. |
| `styles/pages.css` | Styles propres à un écran : accueil, boutique, fiche produit, panier, paiement, confirmation, connexion, espace client, pages d'erreur. |
| `styles/admin.css` | Administration. Importé par `admin/AdminApp.jsx`, donc livré dans le fichier à part `AdminApp-*.css` : les clients ne le téléchargent pas. |
| `public/assets/css/error.css` | Pages d'erreur PHP (403, 404, 500), servies sans React. Elles reprennent les valeurs des jetons et les polices copiées dans `public/assets/fonts/` (licences OFL jointes). |

Règle : aucune couleur, taille, marge ou durée « en dur » dans les feuilles d'écran. On passe par une variable de `tokens.css`. Seule exception : `error.css`, autonome, qui recopie les quelques valeurs dont il a besoin.

## 3. Jetons (`tokens.css`)

### Couleurs

| Jeton | Valeur | Usage | Contraste |
|---|---|---|---|
| `--color-paper` | `#f7f4ee` | Fond de page | |
| `--color-surface` | `#fffdf9` | Cartes, champs, tiroirs | |
| `--color-stone-50` à `-300` | `#f1ede6` … `#cfc7b9` | Surfaces secondaires, squelettes, filets (`--color-line` = stone-300) | |
| `--color-stone-500` | `#8f887c` | Bordure des champs | 3,2:1 sur papier (≥ 3:1 exigé pour un contour de contrôle) |
| `--color-ink` | `#16140f` | Texte, boutons sombres | 16,8:1 sur papier |
| `--color-ink-2` | `#4f4a42` | Texte secondaire | 8,0:1 |
| `--color-muted` | `#6b655b` | Légendes, aides | 5,3:1 sur papier, 4,9:1 sur stone-50 |
| `--color-on-ink` | `#f7f4ee` | Texte sur fond encre (pied de page, panneau de connexion) | 16,8:1 |
| `--color-accent` | `#3d2bff` | Actions importantes, focus | 6,4:1 sur papier ; texte blanc dessus 7,0:1 |
| `--color-accent-hover`, `--color-accent-soft` | `#2a1ad8`, `#e7e5fb` | Survol, fond léger (badge accent) | |
| `--color-success` / `-bg` | `#1e6b45` / `#e3efe6` | Livré, payé, en stock | 5,5:1 |
| `--color-warning` / `-bg` | `#7a5200` / `#f5ead2` | En attente, dernières pièces | 5,8:1 |
| `--color-error` / `-bg` | `#a2261e` / `#f6e1dd` | Erreurs, annulé, rupture | 5,9:1 |
| `--color-info` / `-bg` | `#2d2a8c` / `#e7e5fb` | Expédié, informations | 9,3:1 |

Tous les couples texte/fond passent le niveau WCAG AA (4,5:1 pour le texte courant).

### Typographie

| Jeton | Valeur | Usage |
|---|---|---|
| `--font-display` | Instrument Serif, puis Iowan Old Style, Times New Roman | Titres (`h1`, `h2`), logo, gros chiffres |
| `--font-sans` | Inter Variable, puis system-ui | Texte, interface |
| `--text-2xs` … `--text-lg` | 11, 12, 14, 16, 18, 22 px | Surtitres en capitales, légendes, interface dense, texte, chapeau, titre de carte |
| `--text-xl`, `--text-2xl`, `--text-display` | `clamp()` fluides | Titre de section, titre de page, titre d'accueil |
| `--tracking-caps` | 0,14 em | Surtitres (`.eyebrow`) et navigation en capitales |
| `--tracking-wordmark` | 0,32 em | Logo « ULTRA » |

### Espacements, formes, mise en page

- **Espacements** : échelle de 4 px, de `--space-1` (4 px) à `--space-32` (128 px).
- **Rayons** : `--radius-0` partout. `--radius-pill` est réservé aux pastilles de statut et aux pastilles de coloris.
- **Filet** : `--border-hairline` (1 px, stone-300).
- **Conteneurs** : `--container` 1320 px ; `--container-text` 720 px pour les textes longs et formulaires ; `--container-form` 480 px pour la connexion.
- **Gouttière** : `--gutter`, fluide de 16 à 40 px.
- **Cible tactile minimale** : `--tap-min` (44 px).
- **Points de rupture** (repris tels quels dans les `@media`) :
  - 600 px : deux colonnes ;
  - 900 px : menu complet, filtres et barres latérales en colonne ;
  - 1200 px : grille large.

  On écrit en *mobile first* : styles de base pour 375 px, puis `@media (min-width: …)`.

### Mouvement, focus, couches

- **Durées** : `--duration-fast` (150 ms), `--duration-base` (200 ms), `--duration-slow` (250 ms), courbe `--ease-out`. Les trois passent à 0 ms avec `prefers-reduced-motion: reduce`.
- **Focus** : `--focus-ring` (contour de 2 px en accent, décalé de 2 px), sur `:focus-visible` uniquement. Sur fond encre, le contour passe en couleur papier.
- **Couches** : en-tête 30, tiroirs 50, fenêtres 60, toasts 70.

## 4. Composants

Ils sont exportés par `frontend/src/components/ui/index.js` : `import { Button, Field, Input } from '../components/ui'`. Aucune bibliothèque d'interface n'est utilisée : React et du CSS.

### Actions

| Composant | Rôle et usage |
|---|---|
| `Button`, `ButtonLink`, `buttonClass()` | Bouton, lien d'apparence bouton (React Router), ou classes à poser sur un autre élément. Options : `variant`, `size` (`sm`, `md`, `lg`), `block`, `loading`. |

Les variantes de `variant` :
- `primary` (accent) : une seule action principale par écran, ou par bloc ;
- `dark` (encre) : action forte mais secondaire ;
- `secondary` (contour) ;
- `ghost` ;
- `link` ;
- `danger`.

`loading` affiche un indicateur et pose `aria-busy` ; le bouton est désactivé le temps de l'envoi.

### Formulaires

| Composant | Rôle et usage |
|---|---|
| `Field` | Libellé, aide et erreur reliés au champ (`aria-describedby`, `aria-invalid`). Tout champ passe par lui ou porte un `<label>`. |
| `Input`, `Select`, `Textarea` | Champs à la hauteur de 44 px, bordure stone-500, focus accent. |
| `Checkbox`, `Radio` | Cases et boutons radio avec libellé cliquable de 44 px. Les moyens de paiement sont des cartes radio (`.pay-option`). |

### Affichage

| Composant | Rôle et usage |
|---|---|
| `Badge` | Étiquette courte, `tone` : `neutral`, `ink`, `accent`, `success`, `warning`, `error`, `info`. |
| `StatusPill` | Statut de commande, paiement, retour ou expédition. Libellé anglais et couleur tirés du statut de l'API (`kind`, `status`). Un point coloré précède le texte : l'information ne repose jamais sur la seule couleur. |
| `Card` | Surface blanche à filet. `.card-title` pour son titre. |
| `PriceTag` | Prix déjà formaté par l'API (objet Money : `amount` en centimes, `currency`, `formatted`), chiffres tabulaires, ancien prix barré si fourni. **Aucun calcul de montant dans l'interface** : totaux, remises et frais viennent du serveur. Le seul formatage local (`utils/format.js`) passe par `Intl.NumberFormat`. |
| `RatingStars` | Note sur 5 en étoiles, avec texte équivalent pour les lecteurs d'écran. |

### Produits

| Composant | Rôle et usage |
|---|---|
| `ProductCard`, `ProductGrid`, `ProductCardSkeleton` | Carte produit (visuel 4:5, nom, catégorie, prix, badge « Sold out »), grille de 2 à 4 colonnes, carte en attente. |
| `ProductImage` | Visuel produit 4:5 (voir section 6). |
| `SizeSelector` | Tailles en boutons `aria-pressed`. Une taille épuisée reste **visible**, barrée et désactivée : elle n'est pas sélectionnable et son nom accessible dit « M, sold out ». |
| `ColorSwatches` | Pastilles de coloris, nom du coloris en texte masqué (« Black », « Black, sold out »). |
| `QuantityStepper` | Boutons − / + de 44 px autour d'une quantité (max 10). Libellés « Decrease quantity » et « Increase quantity ». |

### Navigation

| Composant | Rôle et usage |
|---|---|
| `Breadcrumbs` | Fil d'Ariane, `aria-current="page"` sur le dernier élément. |
| `Pagination` | Pages précédente et suivante, numéros. Liens d'URL, ce qui garde l'historique. |

### Fenêtres et messages

| Composant | Rôle et usage |
|---|---|
| `Modal`, `Drawer` | Fenêtre centrée ou panneau latéral, rendus dans `<body>`. Hook `useDialog` : focus piégé, Échap ferme, défilement de la page bloqué, focus rendu à l'élément qui a ouvert. Exemples : panier rapide, menu mobile, filtres en mobile. |
| `Toast` (`ToastProvider`, `useToast`) | Message éphémère annoncé par `aria-live`. Jamais pour une erreur de formulaire. |
| `Alert` | Message dans la page (succès, erreur, info), `role="alert"` ou `status`. |

### États de chargement

| Composant | Rôle et usage |
|---|---|
| `Skeleton`, `SkeletonText`, `LoadingRegion` | Place réservée pendant le chargement, sans décalage à l'arrivée du contenu. La zone est annoncée une seule fois (« Loading… »). |
| `EmptyState` | Rien à afficher : titre, texte, action (ex. « Your cart is empty. » + « Continue shopping »). |
| `ErrorState` | Échec de chargement : message de l'API et bouton « Try again ». |
| `Spinner` | Indicateur de bouton ou de zone. |

Composants de mise en page : `Header`, `Footer`, `Layout`, `CartDrawer`, `AuthLayout` (connexion et inscription en deux zones), `AccountLayout` (espace client), `AdminLayout` (dans `AdminApp.jsx`).

## 5. Règles d'usage

1. **L'accent est rare.** Un seul bouton `primary` visible par zone : « Add to cart », « Checkout », « Place order », « Back to home ». Les autres actions sont `dark`, `secondary` ou `link`.
2. **Les montants viennent du serveur.**
   - On affiche `price.formatted` ou les totaux du panier tels quels.
   - Le total du tiroir panier est celui de `GET /api/v1/cart`.
   - On ne multiplie, n'additionne ni n'arrondit aucun montant en JavaScript.
3. **Titres en Instrument Serif, tout le reste en Inter.** Surtitres en capitales espacées (`.eyebrow`). Pas de gras sur la police d'affichage.
4. **Statuts.** On utilise toujours `StatusPill`, jamais une couleur seule.
5. **Cibles tactiles.** Tout élément cliquable mesure au moins 44 × 44 px sous 900 px de large (`--tap-min`). Les petits boutons (`button-sm`) remontent à 44 px en mobile.
6. **Focus.** On ne supprime jamais le contour de focus. Un composant qui le remplace (champs, cartes radio) doit rester visible au clavier.
7. **Tableaux.**
   - Toujours dans `.table-wrap`, qui défile horizontalement si besoin : la page elle-même ne défile jamais de côté.
   - Côté client, on ajoute `.table-stack` et un `data-label` par cellule : sous 600 px, chaque ligne devient une carte.
   - En administration, les en-têtes passent par `useSort` :
     - bouton dans le `th`, `aria-sort` ;
     - tri de la page affichée, qui garde sinon l'ordre de l'API ;
     - trois clics : croissant, décroissant, ordre d'origine.
8. **Chargement, vide, erreur.** Chaque écran qui lit l'API prévoit les trois cas : squelette de même gabarit que le contenu, `EmptyState` avec une action utile, `ErrorState` avec « Try again ».
9. **Pas de nouvelle couleur.** Une nuance manque ? On l'ajoute dans `tokens.css` avec un commentaire d'usage, après vérification de son contraste.
10. **Les sélecteurs et textes vérifiés par les tests restent stables.** Parmi eux : `.chip-size`, `.qty`, `.summary`, `.order-facts`, `.status-pill`, `.admin-panel`, `.data-table`, `.country-list`, `.nav-hello`, `.empty-state strong`. Une modification de structure qui casse un test se corrige dans le test, sans affaiblir ce qu'il vérifie.

## 6. Visuels produits

`ProductImage` affiche un visuel au ratio 4:5 qui n'est **jamais** une image cassée.

1. Il essaie `image_url` (si l'API en donne une), puis `public/assets/products/<slug>.jpg`.
2. Tant qu'aucune image n'est chargée, il montre un **visuel de remplacement** :
   - aplat teinté par le coloris choisi (`utils/colors.js`) ;
   - trame fine ;
   - initiales du produit en Instrument Serif ;
   - le nom du coloris en légende.
3. L'image réelle se superpose une fois chargée. La place est réservée par `aspect-ratio`, donc rien ne bouge.
4. Une adresse en erreur n'est plus redemandée.
5. Les images sont chargées en différé (`loading="lazy"`), sauf celle du haut de la fiche produit (`priority`).

Pour ajouter une photo, on dépose `public/assets/products/demo-slim-selvedge-jeans.jpg` (le slug du produit), de préférence en 1200 × 1500 px. Aucune modification de code n'est nécessaire.

## 7. Accessibilité

### Structure et lecteurs d'écran

- **Structure.**
  - `header`, `nav` nommés (« Main », « Mobile », « Account »), `main#main`, `footer` ;
  - un seul `h1` par page ;
  - lien « Skip to content » en première tabulation.
- **Formulaires.** Chaque champ a un libellé. Les erreurs sont reliées par `aria-describedby` et annoncées (`role="alert"`).
- **Annonces.** Ajout au panier, changement de devise et chargements passent par `aria-live`.
- **Bouton panier.** Son nom accessible reprend le texte visible (« Cart 2 items ») pour la commande vocale.

### Clavier

- Tout se fait au clavier : menu, filtres, choix de taille (Espace), ajout au panier, tiroir panier, paiement.
- Dans les tiroirs et fenêtres :
  - le focus est piégé ;
  - Échap ferme ;
  - le focus revient au bouton d'ouverture, même si ce bouton était désactivé pendant l'envoi.

### Résultats et contrôles

**Lighthouse (accessibilité)** : 100 sur l'accueil, la fiche produit et le paiement, en mobile et en bureau.

**Contrôles à refaire après une modification** :

1. Lighthouse, onglet Accessibilité, sur `/`, `/products/<slug>` et `/checkout`, connecté avec un article au panier.
2. Clavier seul : Tab depuis le haut de la page. Vérifier le lien d'évitement, puis ouvrir le menu (Entrée), fermer (Échap), choisir une taille (Espace) et ajouter au panier.
3. Largeurs 375, 768 et 1280 px dans les outils du navigateur : aucun défilement horizontal.
4. Système en « réduire les animations » : plus aucune transition.

## 8. Changer l'accent ou les polices

- **Accent** : modifier `--color-accent`, `--color-accent-hover` et `--color-accent-soft` dans `tokens.css`. Garder au moins 4,5:1 contre le papier et contre le blanc. Pour les pages d'erreur PHP, reporter la valeur dans `--accent` de `public/assets/css/error.css`.
- **Polices** :
  1. installer le paquet `@fontsource` voulu ;
  2. remplacer les `@font-face` de `fonts.css` ;
  3. changer `--font-display` et `--font-sans` dans `tokens.css` ;
  4. pour les pages d'erreur PHP, copier les fichiers `.woff2` dans `public/assets/fonts/` et adapter `error.css`.
- **Fond, encre et gris** : les jetons `--color-paper`, `--color-ink` et `--color-stone-*`.

## 9. Captures avant / après

Chaque écran est capturé en pleine page à 375 px (mobile) et 1280 px (bureau, réduit à 720 px de large pour le dépôt).
- **Avant** : branche `main` avant la refonte.
- **Après** : branche `frontend`, mêmes données de démonstration.

Fichiers : `docs/screens/before/` et `docs/screens/after/`.

| Accueil, mobile | Fiche produit, mobile | Paiement, mobile |
|---|---|---|
| <img src="screens/before/home-375.jpg" width="180" alt="Accueil avant"> <img src="screens/after/home-375.jpg" width="180" alt="Accueil après"> | <img src="screens/before/product-375.jpg" width="180" alt="Fiche produit avant"> <img src="screens/after/product-375.jpg" width="180" alt="Fiche produit après"> | <img src="screens/before/checkout-375.jpg" width="180" alt="Paiement avant"> <img src="screens/after/checkout-375.jpg" width="180" alt="Paiement après"> |

Avant la refonte, l'en-tête débordait de l'écran à 375 px (« Login » coupé). Les visuels de remplacement étaient des aplats sans lien avec le coloris. Les quantités se choisissaient dans une liste.

| Écran | 375 px | 1280 px |
|---|---|---|
| Accueil | [avant](screens/before/home-375.jpg) · [après](screens/after/home-375.jpg) | [avant](screens/before/home-1280.jpg) · [après](screens/after/home-1280.jpg) |
| Boutique | [avant](screens/before/shop-375.jpg) · [après](screens/after/shop-375.jpg) | [avant](screens/before/shop-1280.jpg) · [après](screens/after/shop-1280.jpg) |
| Fiche produit | [avant](screens/before/product-375.jpg) · [après](screens/after/product-375.jpg) | [avant](screens/before/product-1280.jpg) · [après](screens/after/product-1280.jpg) |
| Panier (page) | [avant](screens/before/cart-375.jpg) · [après](screens/after/cart-375.jpg) | [avant](screens/before/cart-1280.jpg) · [après](screens/after/cart-1280.jpg) |
| Paiement | [avant](screens/before/checkout-375.jpg) · [après](screens/after/checkout-375.jpg) | [avant](screens/before/checkout-1280.jpg) · [après](screens/after/checkout-1280.jpg) |
| Confirmation de commande | [avant](screens/before/confirmation-375.jpg) · [après](screens/after/confirmation-375.jpg) | [avant](screens/before/confirmation-1280.jpg) · [après](screens/after/confirmation-1280.jpg) |
| Connexion | [avant](screens/before/login-375.jpg) · [après](screens/after/login-375.jpg) | [avant](screens/before/login-1280.jpg) · [après](screens/after/login-1280.jpg) |
| Inscription | [avant](screens/before/register-375.jpg) · [après](screens/after/register-375.jpg) | [avant](screens/before/register-1280.jpg) · [après](screens/after/register-1280.jpg) |
| Espace client : aperçu | [avant](screens/before/account-375.jpg) · [après](screens/after/account-375.jpg) | [avant](screens/before/account-1280.jpg) · [après](screens/after/account-1280.jpg) |
| Espace client : profil | [avant](screens/before/account-profile-375.jpg) · [après](screens/after/account-profile-375.jpg) | [avant](screens/before/account-profile-1280.jpg) · [après](screens/after/account-profile-1280.jpg) |
| Espace client : commandes | [avant](screens/before/account-orders-375.jpg) · [après](screens/after/account-orders-375.jpg) | [avant](screens/before/account-orders-1280.jpg) · [après](screens/after/account-orders-1280.jpg) |
| Espace client : détail de commande | [avant](screens/before/account-order-375.jpg) · [après](screens/after/account-order-375.jpg) | [avant](screens/before/account-order-1280.jpg) · [après](screens/after/account-order-1280.jpg) |
| Espace client : retours | [avant](screens/before/account-returns-375.jpg) · [après](screens/after/account-returns-375.jpg) | [avant](screens/before/account-returns-1280.jpg) · [après](screens/after/account-returns-1280.jpg) |
| Espace client : mot de passe | [avant](screens/before/account-password-375.jpg) · [après](screens/after/account-password-375.jpg) | [avant](screens/before/account-password-1280.jpg) · [après](screens/after/account-password-1280.jpg) |
| Admin : tableau de bord | [avant](screens/before/admin-dashboard-375.jpg) · [après](screens/after/admin-dashboard-375.jpg) | [avant](screens/before/admin-dashboard-1280.jpg) · [après](screens/after/admin-dashboard-1280.jpg) |
| Admin : produits | [avant](screens/before/admin-products-375.jpg) · [après](screens/after/admin-products-375.jpg) | [avant](screens/before/admin-products-1280.jpg) · [après](screens/after/admin-products-1280.jpg) |
| Admin : fiche produit | [avant](screens/before/admin-product-375.jpg) · [après](screens/after/admin-product-375.jpg) | [avant](screens/before/admin-product-1280.jpg) · [après](screens/after/admin-product-1280.jpg) |
| Admin : commandes | [avant](screens/before/admin-orders-375.jpg) · [après](screens/after/admin-orders-375.jpg) | [avant](screens/before/admin-orders-1280.jpg) · [après](screens/after/admin-orders-1280.jpg) |
| Admin : détail de commande | [avant](screens/before/admin-order-375.jpg) · [après](screens/after/admin-order-375.jpg) | [avant](screens/before/admin-order-1280.jpg) · [après](screens/after/admin-order-1280.jpg) |
| Admin : retours | [avant](screens/before/admin-returns-375.jpg) · [après](screens/after/admin-returns-375.jpg) | [avant](screens/before/admin-returns-1280.jpg) · [après](screens/after/admin-returns-1280.jpg) |
| Admin : coupons | [avant](screens/before/admin-coupons-375.jpg) · [après](screens/after/admin-coupons-375.jpg) | [avant](screens/before/admin-coupons-1280.jpg) · [après](screens/after/admin-coupons-1280.jpg) |
| Admin : collections | [avant](screens/before/admin-collections-375.jpg) · [après](screens/after/admin-collections-375.jpg) | [avant](screens/before/admin-collections-1280.jpg) · [après](screens/after/admin-collections-1280.jpg) |
| Page introuvable (React) | [avant](screens/before/not-found-375.jpg) · [après](screens/after/not-found-375.jpg) | [avant](screens/before/not-found-1280.jpg) · [après](screens/after/not-found-1280.jpg) |
| Tiroir panier (nouveau) | [après](screens/after/cart-drawer-375.jpg) | [après](screens/after/cart-drawer-1280.jpg) |
| Menu mobile (nouveau) | [après](screens/after/menu-drawer-375.jpg) | — |
| Erreur 404 (PHP) (nouveau) | [après](screens/after/php-404-375.jpg) | [après](screens/after/php-404-1280.jpg) |
| Erreur 500 (PHP) (nouveau) | [après](screens/after/php-500-375.jpg) | — |
