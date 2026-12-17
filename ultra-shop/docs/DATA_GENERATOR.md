# Générateur de données

`generator/generate_data.py` remplit `ultra_oltp` avec un historique de ventes cohérent, de la première collection (SS25, 20 février 2025) jusqu'à aujourd'hui. L'historique comprend le catalogue, les clients, les commandes, les paiements, les expéditions, les retours, les avis et les codes promo. Il sert de source à l'ETL Pentaho.

Le générateur ne modifie pas le schéma (`bd.sql`) et n'ajoute aucune donnée de référence. Il reproduit les règles de l'application (prompts 1 à 7). Les données ne sont écrites que si **tous** les contrôles passent, et `scripts/check_integrity.php` est lancé à la fin.

## 1. Prérequis

- Python 3.10 ou plus récent, avec PyMySQL :
  ```
  pip install -r generator/requirements.txt
  ```
- PHP (celui de XAMPP convient). Le générateur s'en sert pour lire `config/config.php` (base de données, frais de port, transporteurs, fenêtre de retour), pour hacher un mot de passe inutilisable et pour le contrôle final.
  - Ordre de recherche : `--php`, puis la variable d'environnement `ULTRA_PHP`, puis le `PATH`, puis `C:\xampp\php\php.exe`.
- La base créée avec `bd.sql`, et les données de référence chargées (`database/ultra_reference_data.sql`) : devises, pays, villes, catégories et collections.

## 2. Utilisation

Avec Docker, rien à installer : `docker compose run --rm generator --yes` (mêmes options ; voir [DOCKER.md](DOCKER.md)).

Depuis le dossier `ultra-shop` :

```
python generator/generate_data.py --dry-run               # génère et contrôle, n'écrit rien
python generator/generate_data.py                         # affiche ce qui serait supprimé, puis s'arrête
python generator/generate_data.py --yes                   # vide puis remplit la base de config/config.php
python generator/generate_data.py --profile small --yes   # petit volume, pour une démo
```

| Option | Rôle |
|---|---|
| `--profile small\|medium\|large` | Volume (voir le tableau suivant). Par défaut : `medium`. |
| `--customers N`, `--orders N`, `--products-per-collection N` | Remplacent les valeurs du profil. Ce sont des **cibles** : les volumes obtenus sont proches mais pas exacts (voir § 5). |
| `--seed N` | Graine aléatoire. Par défaut : 42. |
| `--end "AAAA-MM-JJ HH:MM"` | Fin de l'historique, en UTC. Par défaut : maintenant. |
| `--database NOM` | Base cible. Par défaut : `db.name` de `config/config.php`. |
| `--php CHEMIN` | Chemin de `php.exe`. |
| `--dry-run` | Génère et contrôle sans rien écrire. |
| `--yes` | Confirme la suppression des données existantes, puis écrit. |
| `--no-check` | Ne lance pas `scripts/check_integrity.php` à la fin. |
| `--images-dir DOSSIER` | Où écrire les photos des produits. Par défaut : `public/assets/products`. |
| `--no-images` | Ne touche pas aux photos des produits. |
| `--photos-only` | Écrit seulement les photos des produits déjà en base, sans générer ni modifier de données. |

| Profil | Clients | Commandes | Produits par collection | Durée mesurée* |
|---|---|---|---|---|
| `small` | ~500 | ~2 000 | 12 | quelques secondes |
| `medium` | ~3 000 | ~15 000 | 30 | ~30 s, plus ~2 min d'écriture |
| `large` | ~15 000 | ~80 000 | 50 | ~3 min, plus l'écriture |

\* Mesurée sur le poste de développement (MariaDB 10.4 sous XAMPP).

**Codes de sortie**

| Code | Signification |
|---|---|
| 0 | Succès. |
| 1 | Un contrôle a échoué. Rien n'est écrit et les violations sont listées. Avec `--yes`, `check_integrity.php` a aussi pu signaler une violation. |
| 2 | Données valides, mais `--yes` est absent. |

**Ce qui est supprimé avec `--yes`.** Les avis, retours, expéditions, paiements, lignes de commande, commandes, codes promo, variantes, prix, produits et clients, **sauf les administrateurs**.

**Ce qui est conservé.** Les devises, pays, villes, catégories, collections et comptes administrateurs.

**Une seule transaction.** La suppression et l'écriture forment une seule transaction : en cas d'erreur, la base reste dans son état d'avant.

**Reproductibilité.** La même graine avec la même `--end` produit exactement les mêmes données. La seule exception est le hachage du mot de passe, qui est salé. Sans `--end`, la fin de l'historique est l'heure du lancement : les données changent donc d'un jour à l'autre.

## 3. Ce qui est généré

| Table | Contenu |
|---|---|
| `products`, `product_prices`, `product_variants` | Pour chaque collection lancée :<ul><li>des produits répartis par saison (manteaux et maille en hiver, t-shirts et lin en été), avec nom, matière cohérente avec le nom et genre ;</li><li>les prix EUR / GBP / USD et le coût d'achat ;</li><li>les tailles adaptées à l'article (lettres, pointures, « One Size », tailles enfant) et 1 à 4 coloris ;</li><li>SKU au format `AW26-007-M-NVY`.</li></ul> |
| `customers` | Clients des 5 pays, avec la ville, le genre, la date de naissance (âge ≥ 18 ans, absente pour 15 %), l'opt-in newsletter, l'UTM de première visite et le palier de fidélité. Environ 6 % ont déménagé, d'où une adresse de livraison différente sur leurs anciennes commandes. |
| `coupons` | WELCOME10 et AW26LAUNCH (identifiants 1 et 2, comme le fichier de référence), plus les codes des campagnes de la période (voir § 4). |
| `orders`, `order_items` | Commandes avec les lignes, la remise répartie, les frais de port, la devise, le taux de change du jour, l'appareil, l'UTM et l'adresse. |
| `payments` | Un paiement par commande (carte, PayPal, virement, paiement à la livraison), avec le statut final. |
| `shipments` | Transporteur selon le pays, numéro de suivi, dates d'expédition et de livraison. |
| `returns` | Demandes de retour, avec le motif, la quantité, le statut et le remboursement. |
| `reviews` | Avis après livraison, au plus un par client et par produit. Certains sont modifiés plus tard. |
| Photos (fichiers) | Une vraie photo par produit, prise dans `generator/photo_library` : `public/assets/products/<slug>.jpg`, plus `credits.json` (voir ci-dessous). |

**Simulation.** Les données viennent d'une simulation à événements, jour après jour, qui joue les mêmes transitions que l'application.

- **Inscription et première commande.**
  - 62 % des inscrits commandent pendant la même visite et 18 % dans les deux semaines.
  - Les autres ne commandent jamais.
- **Retour des clients.** Les clients reviennent selon leur appétence : au moins 3 semaines entre deux commandes, et certains finissent par partir.
- **Paiement.**
  - Carte ou PayPal : environ 3,5 % sont refusés, et quelques paniers sont abandonnés puis annulés par l'admin.
  - Virement : marqué payé en quelques jours ouvrés, sinon annulé par le client.
  - Paiement à la livraison : marqué payé **avant** l'expédition, comme dans l'application.
- **Expédition et livraison.** Les délais s'allongent en période de pointe (Black Friday, Noël). Les actions de l'admin ont lieu du lundi au vendredi, de 8 h à 18 h UTC.
- **Après livraison.**
  - Les demandes de retour arrivent dans la fenêtre de 30 jours. Le stock est remis à la réception, sauf pour le motif `defect`.
  - Les avis sont écrits après la livraison.
- **Stock.** Il baisse à la commande et remonte à l'annulation. Quand une variante est en rupture, l'admin la réassortit 5 à 14 jours plus tard, sauf si le produit est démarqué ou en fin de série. Un client qui ne trouve pas sa taille choisit un autre coloris ou un autre article ; s'il ne trouve rien, la vente est perdue.

**Photos des produits.** Après l'écriture en base, le générateur donne à chaque produit une vraie photo (`generator/ultra_data/photos.py`), sans réseau ni clé.
- **Bibliothèque :** `generator/photo_library/` contient une centaine de vraies photos d'articles, rangées par sous-catégorie (t-shirts, chemises, maille, jeans, pantalons, jupes, vestes, manteaux, sneakers, sacs, chapeaux). Elles viennent de [Wikimedia Commons](https://commons.wikimedia.org), sous licence libre (domaine public, CC0, CC BY ou CC BY-SA), et sont recadrées en 640 × 800 (le ratio 4:5 des fiches). Les photos montrant surtout une personne ou une marque bien visible ont été écartées.
- **Ce que montre la photo :** les produits sont fictifs, donc la photo montre un article réel du même modèle. Par exemple, un vrai trench pour le « Trench Coat », un béret pour le « Knitted Beret ». `library.json` indique, pour chaque photo, les modèles du catalogue qu'elle montre ; chaque modèle en a au moins une. Un modèle sans photo prendrait une photo de la même sous-catégorie.
- **Répartition :** parmi les photos du modèle, le générateur prend la moins utilisée jusque-là, pour que des produits voisins ne se ressemblent pas. Deux produits du même modèle peuvent partager une photo quand le catalogue en compte plus que la bibliothèque. Le choix ne dépend d'aucun hasard : même catalogue, mêmes photos.
- **Emplacement :** les fichiers sont copiés dans `public/assets/products/<slug>.jpg`, l'emplacement que l'interface cherche déjà (XAMPP et Docker). `products.image_url` reste libre.
- **Crédits :** `public/assets/products/credits.json` donne, pour chaque produit, le titre, l'auteur, la licence et la page Commons de sa photo ; `generator/photo_library/library.json` donne les mêmes informations pour toute la bibliothèque. Les licences CC BY et CC BY-SA demandent de citer l'auteur et la licence : c'est le rôle de ces fichiers. Une photo CC BY-SA recadrée reste sous CC BY-SA.
- **Ajouter une photo :** déposer un JPEG 4:5 dans `generator/photo_library/<sous-catégorie>/`, puis l'ajouter dans `library.json` avec ses modèles, son auteur, sa licence et sa source.
- **Nettoyage :** les fichiers du lancement précédent, listés dans `public/assets/products/.generated-images`, sont supprimés d'abord. Une photo déposée à la main n'est jamais touchée, même si elle porte le slug d'un produit : elle est gardée à la place de la photo de la bibliothèque.
- **`--no-images` :** laisse le dossier tel quel.
- **`--photos-only` :** donne leurs photos aux produits déjà en base (par exemple après une mise à jour de la bibliothèque), sans rien changer aux données.

## 4. Tendances intégrées pour l'analyse BI

| Thème | Ce que les données montrent |
|---|---|
| Croissance | Le volume augmente sur la période. Il y a moins de nouveaux clients en fin de période, et la part des clients fidèles augmente. |
| Saisonnalité | Pics le soir et le week-end, creux en août, pic à Noël, pic à chaque lancement de collection (il décroît sur 3 semaines). |
| Campagnes | Lancement de chaque collection (`SS25LAUNCH`…, 15 %, et `AW26LAUNCH`, 20 %, pendant 14 jours), soldes d'hiver (`WINTER26`, 25 %) et d'été (`SUMMER25`, 20 %), Black Friday (`BLACKFRIDAY25`, 30 %, du vendredi au lundi), influenceurs (`LEA15` avec un plafond d'utilisations, `SAM12` sans date de fin), vente flash `FLASH25` désactivée le lendemain. Les commandes de campagne gardent l'UTM de la campagne. |
| Canaux | google / cpc, meta et tiktok / paid_social (la part de tiktok augmente), instagram et pinterest / social, newsletter / email (uniquement pour les clients inscrits à la newsletter), affiliés / referral, accès direct (~36 % des visites sans UTM). Un code promo sans visite UTM donne la source `coupon` (règle de `CheckoutService::attribution`). |
| Appareils | La part du mobile augmente au fil du temps. |
| Pays et devises | FR 28 %, DE 20 %, GB 20 %, US 20 %, ES 12 % des clients. Le taux de change suit une marche aléatoire qui finit exactement sur le taux actuel de la table `currencies`. Quelques commandes sont livrées dans une autre ville ou à l'étranger. |
| Tailles et retours | Environ 18 % des articles sont commandés dans la mauvaise taille, et près de la moitié d'entre eux sont retournés (`size_too_small` / `size_too_large` selon le sens de l'erreur). Le taux de retour varie selon la catégorie (plus fort pour les jeans et les chaussures) et le pays (DE ×1,5, US ×1,1). |
| Prix et cycle de vie | Démarque permanente de −30 % aux premières soldes, au moins 4 mois après le lancement (60 % des produits). Fin de série 14 mois après le lancement (45 %). Les anciennes saisons s'épuisent, la collection en cours est bien en stock. |
| Fidélité | `loyalty_tier` dépend du montant net des commandes livrées, converti en EUR, frais de port exclus : `silver` à partir de 600 €, `gold` à partir de 2 000 €. |
| Avis | La note dépend de l'expérience : une erreur de taille ou un défaut donne des notes plus basses. |

## 5. Respect des critères

**Avant toute écriture**, `generator/ultra_data/validate.py` recontrôle les lignes produites, indépendamment de la simulation. Une seule violation empêche l'écriture.

- **Schéma.** Valeurs des ENUM, longueurs des colonnes, clés uniques (SKU, slug, e-mail, code promo, variante, avis), clés étrangères et contraintes CHECK.
- **Les 19 contrôles de `check_integrity.php`, recalculés.** Total de commande, paiement, remboursements, statuts, `times_used` des codes promo, prix actifs, avis après réception, etc.
- **Règles de l'application.**
  - Remise = `Money::percent` du sous-total, répartie au centime comme `DiscountAllocator`.
  - Frais de port de `ShippingService` (gratuits à partir du seuil, calculés après remise).
  - Code promo valable à la date de la commande, et UTM conservée pour un code de campagne.
  - Au plus 20 lignes par commande et une ligne par variante.
  - Retour demandé dans la fenêtre de 30 jours.
  - Âge minimal de 18 ans.
  - Chronologie : inscription ≤ commande ≤ paiement ≤ expédition ≤ livraison ≤ retour ou avis, aucune date après `--end`, `updated_at` ≥ `created_at`.

**Après écriture**, `php scripts/check_integrity.php` est lancé sur la base. Il doit afficher « No violation ». Ce contrôle n'est lancé que si la base cible est celle de `config/config.php`.

**Règles de l'application reprises à l'identique**, dans `generator/ultra_data/rules.py`, avec les mêmes cas de test que `tests/run.php` :
- arrondi demi-supérieur de `Money` ;
- `DiscountAllocator` ;
- `ShippingService::quote` ;
- `CouponService` ;
- `ReturnService::computeRefund` ;
- `CheckoutService::attribution` ;
- `Utm::clean` ;
- `Slug`.

**Tests.**
```
python -m unittest discover -s generator/tests
```

**Autres choix.**
- **Volumes approchés.** Les volumes obtenus restent proches des cibles sans être exacts. Les ruptures de stock, les clients partis et le délai minimal entre deux commandes en réduisent une partie, comme dans la réalité.
- **Argent.** Calculs en centimes entiers ; dates en UTC.
- **Données fictives.** Les e-mails sont en `@example.com/.net/.org`. Les téléphones sont pris dans les plages réservées à la fiction (+44 7700 900…, 555-01xx aux États-Unis…).

## 6. Limites

- **Pas de connexion possible.** Les clients générés partagent un mot de passe inutilisable : c'est le hachage bcrypt d'une valeur aléatoire que personne ne connaît. Pour tester l'espace client, créer un compte avec `/register`. Les comptes administrateurs sont conservés.
- **Catalogue de démonstration supprimé.** Les produits `demo-…` de `scripts/seed_demo_catalog.php` sont effacés. Le relancer après le générateur si la démo (`DEMO_SCENARIO.md`) en a besoin.
- **Campagnes prédéfinies.** Elles sont décrites année par année dans `generator/ultra_data/timeline.py` (soldes, Black Friday, influenceurs). Une campagne hors de la période est ignorée.
- **Paiements.** Ni identifiant de transaction ni capture PayPal ne sont stockés, comme dans l'application.
- **Paniers abandonnés.** Ils ne sont pas enregistrés, car il n'y a pas de table pour eux. Seules les commandes passées existent.
- **Statuts d'expédition.** `preparing` et `lost` ne sont pas utilisés, comme dans les écrans.
- **Photos.** Elles montrent un article réel du même modèle, pas le produit fictif lui-même : le coloris de la photo n'est pas toujours celui du produit, et le style varie (photo de musée, de boutique ou prise chez soi). Certains produits du même modèle partagent une photo. Il y a une seule photo par produit, car le schéma ne prévoit pas d'image par coloris. Les copies dans `public/assets/products` sont ignorées par git ; la bibliothèque, elle, est versionnée.
