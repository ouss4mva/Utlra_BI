# Bibliothèque de photos des produits

Vraies photos d'articles de mode, utilisées par le générateur de données pour illustrer les produits fictifs du catalogue (voir `docs/DATA_GENERATOR.md`, « Photos des produits »).

- **Source :** [Wikimedia Commons](https://commons.wikimedia.org), photos sous licence libre uniquement : domaine public, CC0, CC BY ou CC BY-SA.
- **Traitement :** chaque photo est recadrée (ou complétée par la couleur de son fond) au format 640 × 800, le ratio 4:5 des fiches produit. Aucune autre retouche.
- **Crédits :** `library.json` donne, pour chaque fichier, le titre d'origine, l'auteur, la licence, le lien vers la licence et la page Commons. Les licences CC BY et CC BY-SA demandent de citer l'auteur et la licence ; une photo CC BY-SA recadrée reste sous CC BY-SA.
- **Modèles :** le champ `models` de `library.json` liste les modèles du catalogue (`BASES` dans `ultra_data/catalog.py`) que la photo peut illustrer.

Pour ajouter une photo : déposer un JPEG 640 × 800 dans le dossier de sa sous-catégorie, puis l'ajouter dans `library.json` avec toutes ces informations.
