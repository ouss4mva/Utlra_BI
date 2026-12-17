"""
Photos des produits générés : de vraies photos d'articles du même type, prises dans la bibliothèque livrée
avec le générateur (generator/photo_library). Aucun réseau, aucune clé.

- Bibliothèque : photos de Wikimedia Commons sous licence libre (domaine public, CC0, CC BY, CC BY-SA),
  recadrées en 640 x 800 (ratio 4:5 des visuels de l'interface). library.json donne pour chaque photo
  sa sous-catégorie, les modèles du catalogue qu'elle montre (« Trench Coat », « Wide-Leg Jeans »...),
  son auteur, sa licence et sa page d'origine.
- Choix : les produits sont fictifs, la photo montre un article réel du même modèle (à défaut, de la même
  sous-catégorie). Parmi les photos possibles, la moins utilisée jusque-là : les produits voisins ne se
  ressemblent pas. Même catalogue = mêmes photos (aucun hasard).
- Fichiers : public/assets/products/<slug>.jpg (l'emplacement lu par l'interface) et credits.json
  (auteur, licence et source de la photo de chaque produit). Les fichiers du lancement précédent, listés
  dans .generated-images, sont supprimés d'abord ; une photo déposée à la main n'est jamais touchée, même
  si elle porte le slug d'un produit généré.
"""
from __future__ import annotations

import hashlib
import json
import shutil
from collections import Counter
from dataclasses import dataclass, field
from pathlib import Path

from .catalog import BASES

LIBRARY = Path(__file__).resolve().parent.parent / "photo_library"
MANIFEST = ".generated-images"
CREDITS = "credits.json"


@dataclass(frozen=True)
class Photo:
    file: str                # chemin relatif à la bibliothèque, ex. coats/trench-coat.jpg
    subcategory: str
    models: tuple[str, ...]  # noms de base du catalogue (catalog.BASES) ; vide = toute la sous-catégorie
    title: str
    author: str
    license: str
    license_url: str
    source: str              # page Wikimedia Commons de la photo


@dataclass
class Stats:
    written: int = 0
    reused: int = 0          # produits qui partagent une photo avec un produit précédent
    kept: list[str] = field(default_factory=list)     # photo déposée à la main sous ce slug : conservée
    missing: list[str] = field(default_factory=list)


def load_library(root: Path = LIBRARY) -> list[Photo]:
    """Photos décrites dans library.json ; une entrée dont le fichier manque ou sort du dossier est ignorée."""
    index = root / "library.json"
    if not index.is_file():
        return []
    photos = []
    base = root.resolve()
    for entry in json.loads(index.read_text(encoding="utf-8")).get("photos", []):
        path = (root / entry["file"]).resolve()
        if base not in path.parents or not path.is_file():
            continue
        photos.append(Photo(file=entry["file"], subcategory=entry["subcategory"], models=tuple(entry.get("models", [])),
                            title=entry.get("title", ""), author=entry.get("author", ""),
                            license=entry.get("license", ""), license_url=entry.get("license_url", ""),
                            source=entry.get("source", "")))
    return photos


def model_of(name: str, bases: list[str]) -> str | None:
    """Modèle du produit : le nom de base le plus long contenu dans son nom (« Vegan Leather Belt Bag » -> Belt Bag)."""
    matches = [base for base in bases if base in name]
    return max(matches, key=len) if matches else None


def _order(slug: str, photo: Photo) -> str:
    """Départage stable entre photos aussi peu utilisées (indépendant de PYTHONHASHSEED)."""
    return hashlib.sha1(f"{slug}|{photo.file}".encode()).hexdigest()


def choose(products, library: list[Photo]) -> dict[str, Photo]:
    """Photo de chaque produit (par slug) : modèle identique si possible, sinon même sous-catégorie, la moins utilisée."""
    by_subcategory: dict[str, list[Photo]] = {}
    for photo in library:
        by_subcategory.setdefault(photo.subcategory, []).append(photo)
    uses: Counter[str] = Counter()
    chosen: dict[str, Photo] = {}
    for p in products:
        pool = by_subcategory.get(p.subcategory, [])
        model = model_of(p.name, BASES.get(p.subcategory, []))
        candidates = [photo for photo in pool if model in photo.models] or pool
        if not candidates:
            continue
        photo = min(candidates, key=lambda ph: (uses[ph.file], _order(p.slug, ph)))
        uses[photo.file] += 1
        chosen[p.slug] = photo
    return chosen


def _is_plain_name(name: str) -> bool:
    return (name.endswith(".jpg") or name == CREDITS) and "/" not in name and "\\" not in name \
        and not name.startswith(".")


def clean_previous(directory: Path) -> int:
    """Supprime les fichiers du lancement précédent (listés dans .generated-images), et seulement eux."""
    manifest = directory / MANIFEST
    removed = 0
    if manifest.is_file():
        for name in manifest.read_text(encoding="utf-8").split():
            if _is_plain_name(name) and (directory / name).is_file():
                (directory / name).unlink()
                removed += 1
        manifest.unlink()
    return removed


def write_photos(products, directory: Path, root: Path = LIBRARY) -> Stats:
    """Copie la photo choisie de chaque produit dans directory/<slug>.jpg, puis écrit credits.json et le manifeste."""
    directory.mkdir(parents=True, exist_ok=True)
    clean_previous(directory)
    stats = Stats()
    chosen = choose(products, load_library(root))
    written: list[str] = []
    credits: dict[str, dict] = {}
    seen: set[str] = set()
    for p in products:
        photo = chosen.get(p.slug)
        if photo is None:
            stats.missing.append(p.slug)
            continue
        if (directory / f"{p.slug}.jpg").exists():  # pas dans le manifeste, donc posée à la main
            stats.kept.append(p.slug)
            continue
        shutil.copyfile(root / photo.file, directory / f"{p.slug}.jpg")
        written.append(f"{p.slug}.jpg")
        stats.written += 1
        stats.reused += photo.file in seen
        seen.add(photo.file)
        credits[p.slug] = {"title": photo.title, "author": photo.author, "license": photo.license,
                           "license_url": photo.license_url, "source": photo.source}
    if credits:
        (directory / CREDITS).write_text(json.dumps(
            {"note": "Real photos of the same kind of item (the products are fictional), from Wikimedia Commons, "
                     "cropped to 4:5. Each photo keeps its own licence: see license and source.",
             "products": credits}, indent=1, ensure_ascii=False) + "\n", encoding="utf-8")
        written.append(CREDITS)
    (directory / MANIFEST).write_text("\n".join(written) + "\n", encoding="utf-8")
    return stats
