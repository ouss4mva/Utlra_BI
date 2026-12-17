"""
Catalogue généré : produits, prix par devise, variantes (taille × coloris) et stock initial.

Chaque collection de référence reçoit ses produits, rattachés aux sous-catégories (feuilles).
Les prix sont fixés par devise (pas de conversion à la vente) ; une démarque permanente
de 30 % frappe une partie des produits aux premières soldes qui suivent leur saison,
et une partie des anciennes collections est désactivée (fin de série).
"""
from __future__ import annotations

import math
import random
from dataclasses import dataclass, field
from datetime import date, datetime, time, timedelta

from .timeline import Campaign

# ---------------------------------------------------------------- référentiel des articles

BASES = {
    "t-shirts": ["Cotton Tee", "Boxy Tee", "Pocket Tee", "Breton Tee", "Ribbed Tank", "Long-Sleeve Tee", "Henley Tee",
                 "Graphic Tee"],
    "shirts": ["Oxford Shirt", "Linen Shirt", "Denim Shirt", "Flannel Overshirt", "Poplin Shirt", "Camp-Collar Shirt",
               "Corduroy Shirt", "Silk Blouse"],
    "knitwear": ["Merino Crew Sweater", "Cable-Knit Jumper", "Cashmere Blend Cardigan", "Ribbed Turtleneck",
                 "Knitted Polo", "Mohair Blend Sweater", "Zip Knit Jacket"],
    "jeans": ["Slim Selvedge Jeans", "Straight Jeans", "Wide-Leg Jeans", "Relaxed Jeans", "Bootcut Jeans",
              "Tapered Jeans", "Stretch Skinny Jeans"],
    "trousers": ["Tapered Chinos", "Pleated Trousers", "Cargo Trousers", "Linen Trousers", "Wool Trousers",
                 "Drawstring Joggers"],
    "skirts": ["Pleated Midi Skirt", "Denim Mini Skirt", "Satin Slip Skirt", "A-Line Skirt", "Wrap Skirt"],
    "jackets": ["Quilted Puffer Jacket", "Denim Jacket", "Bomber Jacket", "Harrington Jacket", "Field Jacket",
                "Rain Shell", "Suede Trucker Jacket"],
    "coats": ["Wool Blend Overcoat", "Trench Coat", "Double-Breasted Coat", "Hooded Parka", "Teddy Coat", "Car Coat"],
    "sneakers": ["Court Sneakers", "Canvas Low-Tops", "Runner Sneakers", "High-Top Sneakers", "Leather Trainers"],
    "bags": ["Canvas Tote", "Leather Crossbody Bag", "Nylon Backpack", "Weekender Bag", "Belt Bag"],
    "hats": ["Wool Beanie", "Cotton Cap", "Bucket Hat", "Knitted Beret", "Felt Fedora"],
}
MODIFIERS = {
    "apparel": ["Essential", "Organic", "Relaxed", "Heavyweight", "Lightweight", "Garment-Dyed", "Vintage",
                "Cropped", "Oversized", "Classic", "Recycled", "Brushed"],
    "sneakers": ["Classic", "Recycled", "Suede", "Vintage", "Lightweight", "Platform"],
    "bags": ["Classic", "Recycled", "Mini", "Oversized", "Vegan Leather", "Waxed"],
    "hats": ["Classic", "Recycled", "Ribbed", "Washed", "Waxed"],
}
MATERIALS = {
    "t-shirts": ["100% organic cotton", "Cotton jersey", "Recycled cotton blend", "Slub cotton"],
    "shirts": ["Cotton oxford", "100% linen", "Cotton poplin", "Brushed cotton flannel", "Washed silk"],
    "knitwear": ["Extra-fine merino wool", "Lambswool", "Cashmere blend", "Organic cotton knit", "Mohair blend"],
    "jeans": ["Japanese selvedge denim", "Rigid cotton denim", "Stretch denim", "Recycled denim"],
    "trousers": ["Cotton twill", "Linen blend", "Wool flannel", "Ripstop cotton"],
    "skirts": ["Recycled polyester", "Cotton denim", "Viscose satin", "Linen blend"],
    "jackets": ["Recycled nylon, synthetic fill", "Cotton denim", "Waxed cotton", "Suede", "Technical shell"],
    "coats": ["70% wool, 30% polyamide", "Cotton gabardine", "Recycled wool blend", "Teddy fleece"],
    "sneakers": ["Leather", "Organic cotton canvas", "Recycled mesh", "Suede"],
    "bags": ["Organic cotton canvas", "Full-grain leather", "Recycled nylon", "Waxed canvas"],
    "hats": ["Merino wool", "Cotton twill", "Wool felt", "Recycled polyester"],
}
# Matière imposée par un mot du nom (le plus précis d'abord) : pas de « Flannel Overshirt » en soie
FABRIC_HINTS = [
    ("Vegan Leather", ["Polyurethane (vegan leather)"]), ("Selvedge", ["Japanese selvedge denim"]),
    ("Stretch", ["Stretch denim"]), ("Puffer", ["Recycled nylon, synthetic fill"]), ("Rain Shell", ["Technical shell"]),
    ("Trench", ["Cotton gabardine"]), ("Teddy", ["Teddy fleece"]), ("Felt", ["Wool felt"]),
    ("Merino", ["Extra-fine merino wool"]), ("Cashmere", ["Cashmere blend"]), ("Mohair", ["Mohair blend"]),
    ("Flannel", ["Brushed cotton flannel"]), ("Oxford", ["Cotton oxford"]), ("Poplin", ["Cotton poplin"]),
    ("Corduroy", ["Cotton corduroy"]), ("Silk", ["Washed silk"]), ("Satin", ["Viscose satin"]),
    ("Linen", ["100% linen", "Linen blend"]), ("Denim", ["Cotton denim", "Recycled denim"]), ("Suede", ["Suede"]),
    ("Leather", ["Full-grain leather", "Leather"]), ("Canvas", ["Organic cotton canvas"]),
    ("Nylon", ["Recycled nylon"]), ("Waxed", ["Waxed cotton", "Waxed canvas"]),
    ("Wool", ["Merino wool", "70% wool, 30% polyamide", "Recycled wool blend", "Wool flannel"]),
    ("Cotton", ["100% organic cotton", "Cotton jersey", "Cotton twill"]),
]
# Matières trop marquées pour un nom qui ne les annonce pas
NAMED_ONLY = {"Washed silk", "Brushed cotton flannel", "Cotton oxford", "Cotton poplin", "Viscose satin", "Suede",
              "Teddy fleece", "Wool felt", "Japanese selvedge denim", "Mohair blend", "Cashmere blend"}

PRICE_EUR = {  # fourchette de prix en euros
    "t-shirts": (19, 39), "shirts": (39, 79), "knitwear": (59, 149), "jeans": (69, 119), "trousers": (49, 99),
    "skirts": (39, 89), "jackets": (89, 229), "coats": (149, 349), "sneakers": (79, 159), "bags": (39, 149),
    "hats": (19, 45),
}
MIX = {  # part de chaque sous-catégorie dans une collection
    "SS": {"t-shirts": 16, "shirts": 14, "skirts": 9, "trousers": 10, "jeans": 12, "knitwear": 5, "jackets": 7,
           "coats": 2, "sneakers": 10, "bags": 8, "hats": 7},
    "AW": {"knitwear": 16, "coats": 12, "jackets": 13, "jeans": 13, "trousers": 10, "shirts": 9, "t-shirts": 7,
           "skirts": 5, "sneakers": 7, "bags": 5, "hats": 3},
}
PALETTE = {
    "SS": ["White", "Ecru", "Sand", "Light Blue", "Navy", "Sage", "Coral", "Black", "Pink", "Olive"],
    "AW": ["Black", "Charcoal", "Grey", "Navy", "Camel", "Burgundy", "Forest", "Brown", "Cream", "Khaki", "Mustard"],
    "denim": ["Indigo", "Light Blue", "Black", "Ecru"],
    "sneakers": ["White", "Black", "Navy", "Tan", "Grey"],
    "bags": ["Black", "Tan", "Camel", "Navy", "Ecru"],
    "hats": ["Black", "Navy", "Camel", "Grey", "Cream", "Khaki"],
}
COLOR_CODES = {
    "White": "WHT", "Black": "BLK", "Navy": "NVY", "Ecru": "ECR", "Sand": "SND", "Light Blue": "LBL", "Sage": "SGE",
    "Coral": "CRL", "Pink": "PNK", "Olive": "OLV", "Charcoal": "CHR", "Grey": "GRY", "Camel": "CML",
    "Burgundy": "BRG", "Forest": "FRS", "Brown": "BRN", "Cream": "CRM", "Khaki": "KHK", "Mustard": "MST",
    "Indigo": "IND", "Tan": "TAN",
}

LETTERS = ["XS", "S", "M", "L", "XL", "XXL"]
LETTER_SHARE = {"XS": 0.08, "S": 0.2, "M": 0.3, "L": 0.25, "XL": 0.12, "XXL": 0.05}
ONE_SIZE = "One Size"


def size_range(subcategory: str, gender: str) -> list[str]:
    """Tailles proposées : lettres (XS à XXL), âge pour les enfants, pointures, ou taille unique."""
    if subcategory in ("bags", "hats"):
        return [ONE_SIZE]
    if subcategory == "sneakers":
        first, last = {"women": (36, 41), "men": (40, 46), "unisex": (36, 45), "kids": (28, 35)}[gender]
        return [str(n) for n in range(first, last + 1)]
    if gender == "kids":
        return ["4Y", "6Y", "8Y", "10Y", "12Y"]
    return {"women": LETTERS[:5], "men": LETTERS[1:], "unisex": LETTERS}[gender]


def size_share(size: str) -> float:
    """Part des ventes d'une taille : centrée sur M / L et sur les pointures moyennes."""
    if size in LETTER_SHARE:
        return LETTER_SHARE[size]
    if size.isdigit():
        n = int(size)
        center = 31.5 if n < 36 else 41
        return math.exp(-((n - center) ** 2) / 8)
    return 1.0


def round_price(euros: float) -> int:
    """Prix psychologique en centimes : 49,99 sous 100, multiple de 5 au-dessus (149,00)."""
    if euros < 100:
        return max(99, int(round(euros)) * 100 - 1)
    return int(round(euros / 5) * 5) * 100


MAD_PER_EUR = 10.8  # dirhams pour 1 euro (environ 1 / 0,092, le taux de la table currencies)


def round_mad(dirhams: float) -> int:
    """Prix psychologique au Maroc, en centimes : dirhams entiers finissant par 9 (219,00 ; 549,00 ; 1 399,00)."""
    return max(9, int(round(dirhams / 10)) * 10 - 1) * 100


def round_in(currency: str, amount: float) -> int:
    return round_mad(amount) if currency == "MAD" else round_price(amount)


# ---------------------------------------------------------------- modèle


@dataclass
class Variant:
    variant_id: int
    product_id: int
    sku: str
    size: str
    color: str
    stock: int
    initial_stock: int
    created_at: datetime
    updated_at: datetime
    is_active: bool = True
    deactivated_at: datetime | None = None


@dataclass
class Product:
    product_id: int
    category_id: int
    subcategory: str
    collection_id: int
    season: str
    launch: date
    name: str
    slug: str
    description: str
    gender: str
    material: str
    unit_cost: int                   # centimes EUR
    created_at: datetime
    activated_at: datetime
    popularity: float
    quality: float                   # note moyenne visée (avis)
    prices: list[tuple[datetime, dict[str, int]]]  # calendrier des prix (date d'effet, prix par devise)
    variants: list[Variant] = field(default_factory=list)
    deactivated_at: datetime | None = None
    markdown_at: datetime | None = None

    def price_at(self, when: datetime, currency: str) -> int:
        current = self.prices[0][1]
        for effective, prices in self.prices:
            if effective <= when:
                current = prices
        return current[currency]

    def is_active_at(self, when: datetime) -> bool:
        return self.activated_at <= when and (self.deactivated_at is None or when < self.deactivated_at)


def build_catalog(rng: random.Random, reference: dict, campaigns: list[Campaign], per_collection: int,
                  orders_target: int, end: datetime) -> list[Product]:
    """Produits et variantes de chaque collection lancée avant la fin de la période."""
    subcategories = {c["slug"]: c["category_id"] for c in reference["categories"] if c["parent_id"] is not None}
    missing = [s for s in BASES if s not in subcategories]
    if missing:
        raise SystemExit(f"Reference categories missing: {', '.join(missing)}")
    collections = [c for c in reference["collections"] if datetime.combine(c["launch_date"], time(6)) <= end]
    sales = sorted((c for c in campaigns if c.kind == "sale" and c.start), key=lambda c: c.start)

    products: list[Product] = []
    names_used: set[str] = set()
    slugs_used: set[str] = set()
    variant_id = 0
    # Stock initial : environ 70 % des ventes attendues de la variante sur sa vie (le reste vient des réassorts)
    units_per_product = orders_target * 1.55 / max(1, per_collection * len(collections))

    for collection in collections:
        season, launch = collection["season"], collection["launch_date"]
        yy = collection["season_year"] % 100
        mix = MIX[season]
        picks = _spread(rng, mix, per_collection)
        for n, subcategory in enumerate(picks, start=1):
            gender = _gender(rng, subcategory)
            name = _name(rng, subcategory, gender, names_used)
            slug = _unique_slug(name, slugs_used)
            material = _material(rng, subcategory, name)
            low, high = PRICE_EUR[subcategory]
            euros = rng.uniform(low, high) * (0.75 if gender == "kids" else 1.0)
            prices = {"EUR": round_price(euros), "GBP": round_price(euros * 0.87), "USD": round_price(euros * 1.09),
                      "MAD": round_mad(euros * MAD_PER_EUR)}
            cost = round(prices["EUR"] * rng.uniform(0.28, 0.42))
            created = datetime.combine(launch - timedelta(days=rng.randint(3, 14)), time(rng.randint(9, 16),
                                                                                         rng.randrange(60)))
            activated = datetime.combine(launch, time(6, 0))
            product = Product(
                product_id=len(products) + 1, category_id=subcategories[subcategory], subcategory=subcategory,
                collection_id=collection["collection_id"], season=season, launch=launch, name=name, slug=slug,
                description=f"{name} from the {collection['name']} collection. {material}.",
                gender=gender, material=material, unit_cost=cost, created_at=created, activated_at=activated,
                popularity=rng.lognormvariate(0, 0.6), quality=rng.uniform(3.4, 4.7),
                prices=[(created, prices)],
            )
            # Démarque permanente (30 %) aux premières soldes au moins 4 mois après le lancement
            sale = next((s for s in sales if s.start >= launch + timedelta(days=120)), None)
            if sale and rng.random() < 0.6:
                when = datetime.combine(sale.start, time(5, 0))
                if when <= end:
                    product.markdown_at = when
                    product.prices.append((when, {k: round_in(k, v / 100 * 0.7) for k, v in prices.items()}))
            # Fin de série : une partie des collections de plus de 14 mois est désactivée
            retire = datetime.combine(launch + timedelta(days=420), time(9, 30))
            if retire <= end and rng.random() < 0.45:
                product.deactivated_at = retire + timedelta(minutes=rng.randrange(240))

            colors = _colors(rng, subcategory, season)
            sizes = size_range(subcategory, gender)
            shares = {s: size_share(s) for s in sizes}
            total_share = sum(shares.values())
            for color in colors:
                for size in sizes:
                    variant_id += 1
                    sku_size = "OS" if size == ONE_SIZE else size
                    expected = units_per_product * product.popularity / 1.2 / len(colors) * shares[size] / total_share
                    stock = max(3, round(0.7 * expected * rng.uniform(0.7, 1.4)))
                    product.variants.append(Variant(
                        variant_id=variant_id, product_id=product.product_id,
                        sku=f"{season}{yy:02d}-{n:03d}-{sku_size}-{COLOR_CODES[color]}", size=size, color=color,
                        stock=stock, initial_stock=stock, created_at=created, updated_at=created,
                    ))
            # Quelques variantes arrêtées (coloris ou taille), jamais la dernière active
            for v in product.variants:
                if rng.random() < 0.02 and sum(x.is_active for x in product.variants) > 1:
                    when = datetime.combine(launch + timedelta(days=rng.randint(60, 300)), time(10, 0))
                    if when <= end:
                        v.is_active, v.deactivated_at = False, when
            products.append(product)
    return products


def _spread(rng: random.Random, mix: dict[str, int], count: int) -> list[str]:
    """Sous-catégories d'une collection, au prorata du mélange de la saison (au moins une de chaque)."""
    total = sum(mix.values())
    picks = [s for s, share in mix.items() for _ in range(max(1, round(count * share / total)))]
    rng.shuffle(picks)
    while len(picks) > count:
        picks.remove(max(mix, key=picks.count))  # égalités tranchées dans l'ordre du mélange : reproductible
    while len(picks) < count:
        picks.append(rng.choices(list(mix), weights=list(mix.values()))[0])
    return picks


def _gender(rng: random.Random, subcategory: str) -> str:
    if subcategory == "skirts":
        return "kids" if rng.random() < 0.1 else "women"
    if subcategory in ("bags", "hats"):
        return rng.choices(["unisex", "women", "men"], weights=[6, 2, 2])[0]
    return rng.choices(["women", "men", "unisex", "kids"], weights=[38, 34, 18, 10])[0]


def _name(rng: random.Random, subcategory: str, gender: str, used: set[str]) -> str:
    group = subcategory if subcategory in MODIFIERS else "apparel"
    bases = BASES[subcategory][:]
    rng.shuffle(bases)
    prefix = "Kids " if gender == "kids" else ""
    for base in bases:
        if f"{prefix}{base}" not in used:
            used.add(f"{prefix}{base}")
            return f"{prefix}{base}"
    for _ in range(200):
        name = f"{prefix}{rng.choice(MODIFIERS[group])} {rng.choice(bases)}"
        if name not in used:
            used.add(name)
            return name
    name = f"{prefix}{bases[0]} {len(used)}"
    used.add(name)
    return name


def _material(rng: random.Random, subcategory: str, name: str) -> str:
    """Matière cohérente avec le nom : imposée par un mot-clé, sinon une matière neutre de la sous-catégorie."""
    for keyword, options in FABRIC_HINTS:
        if keyword in name:
            return rng.choice(options)
    neutral = [m for m in MATERIALS[subcategory] if m not in NAMED_ONLY]
    return rng.choice(neutral or MATERIALS[subcategory])


def _unique_slug(name: str, used: set[str]) -> str:
    """Slug::unique : base, puis base-2, base-3…"""
    from .rules import slugify
    base = slugify(name)
    slug, n = base, 2
    while slug in used:
        slug, n = f"{base}-{n}", n + 1
    used.add(slug)
    return slug


def _colors(rng: random.Random, subcategory: str, season: str) -> list[str]:
    palette = PALETTE["denim"] if subcategory == "jeans" else PALETTE.get(subcategory, PALETTE[season])
    return rng.sample(palette, k=rng.choices([1, 2, 3, 4], weights=[15, 40, 35, 10])[0])
