"""
Photos des produits générés : une vraie photo par produit, cherchée sur Pexels (licence libre).

Les produits sont fictifs : la photo montre un article réel du même modèle (« trench coat », « wide leg jeans »...),
dans le coloris du produit quand Pexels en trouve une (recherche par mot et par couleur dominante).
Chaque produit reçoit une photo différente.

- Clé API : pexels.api_key de config/config.php, ou variable d'environnement PEXELS_API_KEY (Docker : .env).
  Jamais écrite dans le code ni affichée.
- Cache (generator/.cache/pexels) : réponses de recherche et photos téléchargées. Un nouveau lancement ne refait
  aucune requête pour ce qui est déjà connu (limite Pexels : 200 requêtes par heure) et donne les mêmes photos.
- Fichiers : public/assets/products/<slug>.jpg (l'emplacement lu par l'interface) et credits.json
  (photographe et page Pexels de chaque photo). Les fichiers du lancement précédent, listés dans
  .generated-images, sont supprimés d'abord ; une photo déposée à la main n'est jamais touchée.
"""
from __future__ import annotations

import hashlib
import json
import shutil
import urllib.error
import urllib.parse
import urllib.request
from dataclasses import dataclass, field
from pathlib import Path

API = "https://api.pexels.com/v1/search"
USER_AGENT = "ultra-shop-data-generator/1.0"
MANIFEST = ".generated-images"
CREDITS = "credits.json"
SIZE = "?auto=compress&cs=tinysrgb&fit=crop&w=800&h=1000"   # 800 x 1000 : ratio 4:5 des visuels de l'interface

# Modèle (nom de base du catalogue) -> termes de recherche
MODEL_QUERIES = {
    "Cotton Tee": "t-shirt", "Boxy Tee": "oversized t-shirt", "Pocket Tee": "pocket t-shirt",
    "Breton Tee": "striped breton shirt", "Ribbed Tank": "ribbed tank top", "Long-Sleeve Tee": "long sleeve t-shirt",
    "Henley Tee": "henley shirt", "Graphic Tee": "graphic t-shirt",
    "Oxford Shirt": "oxford shirt", "Linen Shirt": "linen shirt", "Denim Shirt": "denim shirt",
    "Flannel Overshirt": "flannel shirt", "Poplin Shirt": "button up shirt", "Camp-Collar Shirt": "short sleeve shirt",
    "Corduroy Shirt": "corduroy shirt", "Silk Blouse": "silk blouse",
    "Merino Crew Sweater": "crew neck sweater", "Cable-Knit Jumper": "cable knit sweater",
    "Cashmere Blend Cardigan": "cardigan", "Ribbed Turtleneck": "turtleneck sweater", "Knitted Polo": "knit polo",
    "Mohair Blend Sweater": "mohair sweater", "Zip Knit Jacket": "zip sweater",
    "Slim Selvedge Jeans": "slim jeans", "Straight Jeans": "straight jeans", "Wide-Leg Jeans": "wide leg jeans",
    "Relaxed Jeans": "relaxed jeans", "Bootcut Jeans": "bootcut jeans", "Tapered Jeans": "tapered jeans",
    "Stretch Skinny Jeans": "skinny jeans",
    "Tapered Chinos": "chinos", "Pleated Trousers": "pleated trousers", "Cargo Trousers": "cargo pants",
    "Linen Trousers": "linen trousers", "Wool Trousers": "wool trousers", "Drawstring Joggers": "joggers",
    "Pleated Midi Skirt": "pleated midi skirt", "Denim Mini Skirt": "denim mini skirt", "Satin Slip Skirt": "satin skirt",
    "A-Line Skirt": "a-line skirt", "Wrap Skirt": "wrap skirt",
    "Quilted Puffer Jacket": "puffer jacket", "Denim Jacket": "denim jacket", "Bomber Jacket": "bomber jacket",
    "Harrington Jacket": "harrington jacket", "Field Jacket": "field jacket", "Rain Shell": "rain jacket",
    "Suede Trucker Jacket": "suede jacket",
    "Wool Blend Overcoat": "wool overcoat", "Trench Coat": "trench coat", "Double-Breasted Coat": "double breasted coat",
    "Hooded Parka": "parka", "Teddy Coat": "teddy coat", "Car Coat": "wool coat",
    "Court Sneakers": "sneakers", "Canvas Low-Tops": "canvas sneakers", "Runner Sneakers": "running shoes",
    "High-Top Sneakers": "high top sneakers", "Leather Trainers": "leather sneakers",
    "Canvas Tote": "canvas tote bag", "Leather Crossbody Bag": "leather crossbody bag", "Nylon Backpack": "backpack",
    "Weekender Bag": "weekender bag", "Belt Bag": "belt bag",
    "Wool Beanie": "beanie", "Cotton Cap": "baseball cap", "Bucket Hat": "bucket hat", "Knitted Beret": "beret",
    "Felt Fedora": "fedora hat",
}
SUBCATEGORY_QUERIES = {
    "t-shirts": "t-shirt", "shirts": "shirt", "knitwear": "sweater", "jeans": "jeans", "trousers": "trousers",
    "skirts": "skirt", "jackets": "jacket", "coats": "coat", "sneakers": "sneakers", "bags": "bag", "hats": "hat",
}
# Coloris -> (mot de la recherche, couleur Pexels : red orange yellow green turquoise blue violet pink brown black gray white)
COLOR_TERMS = {
    "Black": ("black", "black"), "White": ("white", "white"), "Cream": ("cream", "white"), "Ecru": ("beige", "white"),
    "Grey": ("grey", "gray"), "Charcoal": ("charcoal", "gray"), "Navy": ("navy", "blue"), "Indigo": ("dark blue", "blue"),
    "Light Blue": ("light blue", "blue"), "Olive": ("olive", "green"), "Khaki": ("khaki", "green"),
    "Sage": ("sage green", "green"), "Forest": ("dark green", "green"), "Sand": ("beige", "brown"),
    "Camel": ("camel", "brown"), "Tan": ("tan", "brown"), "Brown": ("brown", "brown"), "Burgundy": ("burgundy", "red"),
    "Pink": ("pink", "pink"), "Mustard": ("mustard", "yellow"), "Coral": ("coral", "orange"),
}
GENDER_TERMS = {"women": "women", "men": "men", "kids": "kids", "unisex": ""}


class PhotoError(Exception):
    """Pexels injoignable ou clé refusée : on arrête les requêtes, les produits restants gardent le visuel de l'interface."""


class RateLimited(PhotoError):
    """Limite horaire de Pexels atteinte : relancer plus tard (le cache garde ce qui est déjà obtenu)."""


@dataclass
class Stats:
    searches: int = 0
    cached_searches: int = 0
    downloads: int = 0
    cached_photos: int = 0
    missing: list[str] = field(default_factory=list)
    stopped: str | None = None


def model_of(name: str, subcategory: str) -> str:
    """Termes de recherche du modèle : le nom de base le plus long contenu dans le nom du produit."""
    matches = [base for base in MODEL_QUERIES if base in name]
    return MODEL_QUERIES[max(matches, key=len)] if matches else SUBCATEGORY_QUERIES[subcategory]


def queries_for(name: str, subcategory: str, color: str, gender: str) -> list[tuple[str, str | None]]:
    """Recherches à essayer dans l'ordre : coloris + modèle (avec filtre couleur), sans filtre, puis modèle seul."""
    model = model_of(name, subcategory)
    who = "" if subcategory in ("bags", "hats", "sneakers") else GENDER_TERMS.get(gender, "")
    word, pexels_color = COLOR_TERMS.get(color, (color.lower(), None))
    with_color = " ".join(part for part in (word, who, model) if part)
    plain = " ".join(part for part in (who, model) if part)
    return [(with_color, pexels_color), (with_color, None), (plain, None)]


class Pexels:
    """Client minimal de l'API Pexels, avec cache disque des recherches et des photos."""

    def __init__(self, api_key: str, cache: Path, timeout: float = 20.0):
        self.api_key = clean_key(api_key)
        self.cache = cache
        self.timeout = timeout
        self.stats = Stats()
        (cache / "search").mkdir(parents=True, exist_ok=True)
        (cache / "photos").mkdir(parents=True, exist_ok=True)

    def _get(self, url: str, authorised: bool) -> bytes:
        headers = {"User-Agent": USER_AGENT}
        if authorised:
            headers["Authorization"] = self.api_key
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=self.timeout) as response:
                return response.read()
        except urllib.error.HTTPError as error:
            if error.code == 401:
                raise PhotoError(f"Pexels: HTTP 401, API key not recognised ({len(self.api_key)} characters "
                                 "received). Copy it again from https://www.pexels.com/api, without quotes "
                                 "or spaces.") from None
            if error.code == 403:
                raise PhotoError("Pexels: HTTP 403, access forbidden (key disabled, or request blocked by "
                                 "Pexels from this network). Check the key on https://www.pexels.com/api.") from None
            if error.code == 429:
                raise RateLimited("Pexels hourly limit reached: run the generator again later "
                                  "(photos already found are cached).") from None
            raise PhotoError(f"Pexels answered HTTP {error.code}.") from None
        except (urllib.error.URLError, TimeoutError, OSError) as error:
            raise PhotoError(f"Pexels unreachable ({getattr(error, 'reason', error)}).") from None

    def search(self, query: str, color: str | None) -> list[dict]:
        """Photos en format portrait pour une recherche (réponse gardée en cache)."""
        params = {"query": query, "orientation": "portrait", "per_page": "40", "locale": "en-US"}
        if color:
            params["color"] = color
        key = hashlib.sha1(json.dumps(params, sort_keys=True).encode()).hexdigest()
        cached = self.cache / "search" / f"{key}.json"
        if cached.is_file():
            self.stats.cached_searches += 1
            return json.loads(cached.read_text(encoding="utf-8"))
        body = self._get(f"{API}?{urllib.parse.urlencode(params)}", authorised=True)
        photos = [
            {"id": p["id"], "src": p["src"]["original"], "page": p["url"], "photographer": p["photographer"],
             "photographer_url": p["photographer_url"], "alt": p.get("alt") or ""}
            for p in json.loads(body).get("photos", [])
        ]
        cached.write_text(json.dumps(photos), encoding="utf-8")
        self.stats.searches += 1
        return photos

    def download(self, photo: dict) -> Path:
        """Photo recadrée en 800 x 1000 (service d'images de Pexels), gardée en cache."""
        target = self.cache / "photos" / f"{int(photo['id'])}.jpg"
        if target.is_file():
            self.stats.cached_photos += 1
            return target
        if not str(photo["src"]).startswith("https://images.pexels.com/"):
            raise PhotoError("Unexpected photo address from Pexels.")
        data = self._get(photo["src"] + SIZE, authorised=False)
        if not data.startswith(b"\xff\xd8"):
            raise PhotoError("Pexels did not return a JPEG image.")
        partial = target.with_suffix(".part")
        partial.write_bytes(data)
        partial.replace(target)
        self.stats.downloads += 1
        return target


def clean_key(value: str) -> str:
    """Clé telle qu'on la colle souvent dans un .env : espaces, retour chariot ou guillemets autour retirés."""
    return value.strip().strip("\"'").strip()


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


def write_photos(products, directory: Path, client: Pexels | None) -> Stats:
    """
    Une photo différente par produit dans directory/<slug>.jpg, plus credits.json.
    Sans client (pas de clé) ou si Pexels s'arrête en route : les produits restants n'ont pas de fichier,
    et l'interface affiche son visuel de remplacement.
    """
    directory.mkdir(parents=True, exist_ok=True)
    clean_previous(directory)
    stats = client.stats if client else Stats()
    written: list[str] = []
    credits: dict[str, dict] = {}
    used: set[int] = set()
    for p in products:
        if client is None or stats.stopped:
            stats.missing.append(p.slug)
            continue
        color = p.variants[0].color if p.variants else ""
        try:
            chosen = None
            for query, pexels_color in queries_for(p.name, p.subcategory, color, p.gender):
                chosen = next((photo for photo in client.search(query, pexels_color) if photo["id"] not in used), None)
                if chosen:
                    break
            if chosen is None:
                stats.missing.append(p.slug)
                continue
            shutil.copyfile(client.download(chosen), directory / f"{p.slug}.jpg")
        except PhotoError as error:
            stats.stopped = str(error)
            stats.missing.append(p.slug)
            continue
        used.add(chosen["id"])
        written.append(f"{p.slug}.jpg")
        credits[p.slug] = {"photo": chosen["page"], "photographer": chosen["photographer"],
                           "photographer_url": chosen["photographer_url"], "alt": chosen["alt"]}
    if credits:
        (directory / CREDITS).write_text(json.dumps({"source": "Photos from Pexels (https://www.pexels.com), "
                                                               "Pexels license", "products": credits},
                                                    indent=1, ensure_ascii=False), encoding="utf-8")
        written.append(CREDITS)
    (directory / MANIFEST).write_text("\n".join(written) + "\n", encoding="utf-8")
    return stats
