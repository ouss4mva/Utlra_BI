"""
Visuels des produits générés : un packshot « à plat » par produit, dessiné avec Pillow.

- Silhouette propre à l'article (t-shirt, chemise, jean, manteau, sneaker, sac, chapeau...) et à son modèle,
  déduit du nom (« Wide-Leg Jeans », « Trench Coat », « High-Top Sneakers »...).
- Couleur = premier coloris du produit, avec les mêmes teintes que les pastilles de l'interface
  (frontend/src/utils/colors.js).
- Fichier public/assets/products/<slug>.jpg : l'emplacement que ProductImage.jsx cherche déjà, valable sous
  XAMPP (sous-dossier) comme sous Docker ; products.image_url reste libre pour une vraie photo.
- Reproductible : tirage propre à chaque produit (dérivé du slug), sans effet sur les données générées.
"""
from __future__ import annotations

import hashlib
import math
import random
from pathlib import Path

from PIL import Image, ImageChops, ImageDraw, ImageFilter

W, H = 800, 1000          # taille finale, ratio 4:5 des visuels de l'interface
SS = 2                    # sur-échantillonnage (bords lissés après réduction)
GX, GY = 100.0, 125.0     # repère de dessin : 100 x 125 unités
MANIFEST = ".generated-images"

# Teintes de frontend/src/utils/colors.js (mêmes noms que product_variants.color)
COLORS = {
    "Black": "#24221f", "White": "#efebe3", "Cream": "#ebe2cf", "Ecru": "#e4dac4", "Grey": "#9b968d",
    "Charcoal": "#3b3935", "Navy": "#25304a", "Indigo": "#2f3a63", "Light Blue": "#a9bfd4", "Olive": "#6b6a44",
    "Khaki": "#a39770", "Sage": "#9aa58b", "Forest": "#2f4536", "Sand": "#d9c9a8", "Camel": "#b68d5e",
    "Tan": "#b99a72", "Brown": "#6a4a35", "Burgundy": "#5f2230", "Pink": "#e2bfc0", "Mustard": "#c39a33",
    "Coral": "#e08a6f",
}
COPPER = (196, 132, 70)    # surpiqûres et rivets des jeans
METAL = (176, 170, 158)    # boutons, boucles, fermetures
SOLE = (241, 237, 229)     # semelles

RGB = tuple[int, int, int]


def hex_rgb(value: str) -> RGB:
    value = value.lstrip("#")
    return tuple(int(value[i:i + 2], 16) for i in (0, 2, 4))  # type: ignore[return-value]


def mix(a: RGB, b: RGB, t: float) -> RGB:
    return tuple(round(x + (y - x) * t) for x, y in zip(a, b))  # type: ignore[return-value]


def luminance(c: RGB) -> float:
    return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) / 255


def darker(c: RGB, t: float = 0.3) -> RGB:
    return mix(c, (18, 16, 14), t)


def lighter(c: RGB, t: float = 0.3) -> RGB:
    return mix(c, (250, 248, 244), t)


def mirror(points: list[tuple[float, float]]) -> list[tuple[float, float]]:
    """Moitié gauche d'une silhouette -> moitié droite (symétrie autour de x = 50), dans l'ordre du tracé."""
    return [(100 - x, y) for x, y in reversed(points)]


def bezier(p0, p1, p2, n: int = 20) -> list[tuple[float, float]]:
    """Courbe quadratique (points de contrôle dans le repère 100 x 125)."""
    return [((1 - t) ** 2 * p0[0] + 2 * (1 - t) * t * p1[0] + t * t * p2[0],
             (1 - t) ** 2 * p0[1] + 2 * (1 - t) * t * p1[1] + t * t * p2[1])
            for t in (i / n for i in range(n + 1))]


class Sketch:
    """
    Trois calques : body (silhouette pleine, colorée), print (motif du tissu, ombré avec le corps),
    marks (coutures, boutons, plis, posés après l'ombrage). Tout est limité à la silhouette, sauf l'ombre.
    """

    def __init__(self, color: RGB, scale: float = 1.0, angle: float = 0.0):
        self.color = color
        # Légère rotation (vêtement posé à la main) appliquée aux points : bien plus rapide que de tourner les calques
        self.cos, self.sin = math.cos(math.radians(angle)), math.sin(math.radians(angle))
        self.ink = lighter(color, 0.32) if luminance(color) < 0.16 else darker(color, 0.38)
        self.scale = scale
        size = (W * SS, H * SS)
        self.body = Image.new("RGBA", size, (0, 0, 0, 0))
        self.print = Image.new("RGBA", size, (0, 0, 0, 0))
        self.marks = Image.new("RGBA", size, (0, 0, 0, 0))
        self.b, self.p, self.m = ImageDraw.Draw(self.body), ImageDraw.Draw(self.print), ImageDraw.Draw(self.marks)

    # ------------------------------------------------ repère
    def pt(self, x: float, y: float) -> tuple[float, float]:
        k = self.scale
        dx, dy = (x - 50) * k, (y - 64) * k
        x, y = 50 + dx * self.cos - dy * self.sin, 64 + dx * self.sin + dy * self.cos
        return x * W * SS / GX, y * H * SS / GY  # unités carrées : 16 px par unité dans les deux sens

    def pts(self, points) -> list[tuple[float, float]]:
        return [self.pt(x, y) for x, y in points]

    def box(self, x0, y0, x1, y1) -> list[float]:
        """Boîte englobante des 4 coins après rotation (ellipses et arrondis restent droits : écart invisible à 2,5°)."""
        (a, b), (c, d) = self.pt(x0, y0), self.pt(x1, y1)
        cx, cy, hw, hh = (a + c) / 2, (b + d) / 2, abs(self.u(x1 - x0)) / 2, abs(self.u(y1 - y0)) / 2
        return [cx - hw, cy - hh, cx + hw, cy + hh]

    def u(self, v: float) -> int:
        return max(1, round(v * W * SS / GX * self.scale))

    def draw(self, layer: str) -> ImageDraw.ImageDraw:
        return {"body": self.b, "print": self.p, "marks": self.m}[layer]

    # ------------------------------------------------ formes pleines
    def poly(self, points, color: RGB | None = None, layer: str = "body", alpha: int = 255) -> None:
        self.draw(layer).polygon(self.pts(points), fill=(*(color or self.color), alpha))

    def ellipse(self, x0, y0, x1, y1, color: RGB | None = None, layer: str = "body", alpha: int = 255) -> None:
        self.draw(layer).ellipse(self.box(x0, y0, x1, y1), fill=(*(color or self.color), alpha))

    def rrect(self, x0, y0, x1, y1, r: float, color: RGB | None = None, layer: str = "body", alpha: int = 255) -> None:
        if r <= 0:  # rectangle droit : vrai polygone, qui tourne avec le vêtement (rayures, carreaux)
            self.poly([(x0, y0), (x1, y0), (x1, y1), (x0, y1)], color, layer, alpha)
            return
        self.draw(layer).rounded_rectangle(self.box(x0, y0, x1, y1), radius=self.u(r), fill=(*(color or self.color), alpha))

    def chord(self, x0, y0, x1, y1, start: float, end: float, color: RGB | None = None, layer: str = "body") -> None:
        self.draw(layer).chord(self.box(x0, y0, x1, y1), start, end, fill=(*(color or self.color), 255))

    # ------------------------------------------------ traits
    def line(self, points, width: float = 0.45, color: RGB | None = None, alpha: int = 170, layer: str = "marks") -> None:
        self.draw(layer).line(self.pts(points), fill=(*(color or self.ink), alpha), width=self.u(width), joint="curve")

    def arc(self, x0, y0, x1, y1, start, end, width: float = 2.0, color: RGB | None = None, layer: str = "body",
            alpha: int = 255) -> None:
        self.draw(layer).arc(self.box(x0, y0, x1, y1), start, end, fill=(*(color or self.color), alpha), width=self.u(width))

    def stitch(self, points, color: RGB | None = None, dash: float = 1.3, gap: float = 0.9, width: float = 0.32,
               alpha: int = 200) -> None:
        """Surpiqûre : pointillés le long d'une ligne brisée."""
        color = color or self.ink
        on, travelled = True, 0.0
        for (x0, y0), (x1, y1) in zip(points, points[1:]):
            length = math.hypot(x1 - x0, y1 - y0)
            pos = 0.0
            while pos < length:
                step = min((dash if on else gap) - travelled, length - pos)
                if on:
                    a, b = pos / length, (pos + step) / length
                    self.line([(x0 + (x1 - x0) * a, y0 + (y1 - y0) * a), (x0 + (x1 - x0) * b, y0 + (y1 - y0) * b)],
                              width, color, alpha)
                pos += step
                travelled += step
                if travelled >= (dash if on else gap) - 1e-9:
                    on, travelled = not on, 0.0

    def dot(self, x, y, r: float, color: RGB | None = None, alpha: int = 255, layer: str = "marks") -> None:
        self.ellipse(x - r, y - r * 0.8, x + r, y + r * 0.8, color or self.ink, layer, alpha)

    def button(self, x, y, r: float = 1.1, color: RGB | None = None) -> None:
        c = color or mix(self.color, (236, 230, 218), 0.55)
        self.dot(x, y, r, darker(c, 0.25))
        self.dot(x, y, r * 0.78, c)

    # ------------------------------------------------ rendu
    def render(self) -> Image.Image:
        size = self.body.size
        body, prnt, marks = self.body, self.print, self.marks
        alpha = body.getchannel("A")

        # Fond papier, léger dégradé vertical
        canvas = _backdrop().copy()

        # Ombre portée douce (vêtement posé à plat)
        shadow = ImageChops.offset(alpha, self.u(1.2), self.u(2.0)).filter(ImageFilter.GaussianBlur(self.u(2.4)))
        canvas.paste((70, 58, 44), (0, 0), shadow.point(lambda a: int(a * 0.30)))

        # Tissu : couleur + motif, puis relief (plus clair en haut à gauche)
        fabric = body.convert("RGB")
        fabric.paste(prnt.convert("RGB"), (0, 0), ImageChops.multiply(prnt.getchannel("A"), alpha))
        fabric = ImageChops.multiply(fabric, _light())
        canvas.paste(fabric, (0, 0), alpha)

        # Détails, limités à la silhouette
        canvas.paste(marks.convert("RGB"), (0, 0), ImageChops.multiply(marks.getchannel("A"), alpha))
        canvas = canvas.resize((W, H), Image.Resampling.LANCZOS)

        # Contour fin, calculé à la taille finale (indispensable pour les blancs et écrus sur le fond clair)
        small = alpha.resize((W, H), Image.Resampling.LANCZOS)
        edge = ImageChops.subtract(small, small.filter(ImageFilter.MinFilter(3)))
        canvas.paste(darker(self.color, 0.45), (0, 0), edge.point(lambda a: int(a * 0.55)))
        return canvas


_CACHE: dict[str, Image.Image] = {}


def _backdrop() -> Image.Image:
    """Fond papier (dégradé vertical), calculé une fois."""
    if "backdrop" not in _CACHE:
        size = (W * SS, H * SS)
        grad = Image.linear_gradient("L").resize(size)
        _CACHE["backdrop"] = Image.composite(Image.new("RGB", size, (233, 229, 221)),
                                             Image.new("RGB", size, (247, 245, 240)), grad)
    return _CACHE["backdrop"]


def _light() -> Image.Image:
    """Relief du tissu : plus clair en haut à gauche, calculé une fois."""
    if "light" not in _CACHE:
        size = (W * SS, H * SS)
        light = ImageChops.multiply(
            Image.linear_gradient("L").resize(size).point(lambda v: 255 - int(v * 40 / 255)),
            Image.linear_gradient("L").rotate(90).resize(size).point(lambda v: 236 + int(v * 19 / 255)),
        )
        _CACHE["light"] = Image.merge("RGB", (light, light, light))
    return _CACHE["light"]


# ====================================================================== hauts

def _top(s: Sketch, sleeve: str, hem: float = 104, width: float = 27, shoulder: float = 20, neck: float = 40,
         cuff: float = 0.0, flare: float = 0.0) -> None:
    """Haut à plat (moitié gauche puis symétrie) : manches courtes, longues ou sans."""
    if sleeve == "none":  # débardeur : bretelle intérieure, extérieure, emmanchure, côté
        half = [(43, 13), (37, 13), (34, 27), (width, 38), (width - flare, hem)]
    elif sleeve == "short":
        half = [(neck, 16), (24, shoulder), (8, 38), (17, 46), (width, 38), (width - flare, hem)]
    else:
        half = [(neck, 16), (24, shoulder), (12, 48), (5, 86), (15, 88), (20, 58), (width, 42), (width - flare, hem)]
    s.poly(half + mirror(half))
    if cuff and sleeve == "long":
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            s.line([(x(5.6), 86 - cuff), (x(15.4), 88 - cuff)], 0.35)


def _neck_crew(s: Sketch, depth: float = 23, band: float = 1.6) -> None:
    inside = bezier((40, 16), (50, depth + 5), (60, 16))
    s.poly(inside + [(60, 16), (40, 16)], darker(s.color, 0.22))
    s.line(bezier((39.5, 16.2), (50, depth + 6.5), (60.5, 16.2)), band, s.color, 255)
    s.line(bezier((38.8, 16.8), (50, depth + 8.0), (61.2, 16.8)), 0.3)


def _rib(s: Sketch, x0, y0, x1, y1, step: float = 1.2, vertical: bool = True) -> None:
    """Côtes d'un bord-côte (traits fins réguliers)."""
    if vertical:
        x = x0 + step / 2
        while x < x1:
            s.line([(x, y0), (x, y1)], 0.22, alpha=120)
            x += step
    else:
        y = y0 + step / 2
        while y < y1:
            s.line([(x0, y), (x1, y)], 0.22, alpha=120)
            y += step


def _hem_band(s: Sketch, x0: float, x1: float, y0: float, y1: float) -> None:
    s.line([(x0, y0), (x1, y0)], 0.35)
    _rib(s, x0, y0, x1, y1)


def _collar(s: Sketch, spread: float = 7, length: float = 11, color: RGB | None = None) -> None:
    c = color or s.color
    for side in (1, -1):
        x = lambda v: 50 + side * v  # noqa: E731
        pts = [(x(0), 22), (x(10), 14.5), (x(12.5), 16.5), (x(spread), 14 + length)]
        s.poly(pts, c, "marks")
        s.line(pts + [pts[0]], 0.3)


def _placket(s: Sketch, y0: float, y1: float, buttons: int, x: float = 50, width: float = 1.4) -> None:
    s.line([(x - width, y0), (x - width, y1)], 0.3)
    s.line([(x + width, y0), (x + width, y1)], 0.3)
    for i in range(buttons):
        s.button(x, y0 + 3 + i * (y1 - y0 - 6) / max(1, buttons - 1))


def _pocket(s: Sketch, x0: float, y0: float, w: float = 10, h: float = 11, point: bool = True, flap: bool = False,
            stitch: RGB | None = None) -> None:
    pts = [(x0, y0), (x0 + w, y0), (x0 + w, y0 + h - 2), (x0 + w / 2, y0 + h), (x0, y0 + h - 2)] if point else \
        [(x0, y0), (x0 + w, y0), (x0 + w, y0 + h), (x0, y0 + h)]
    s.line(pts + [pts[0]], 0.32)
    if stitch:
        s.stitch([(x0 + 0.8, y0 + 0.8), (x0 + 0.8, y0 + h - 2.5), (x0 + w / 2, y0 + h - 0.8), (x0 + w - 0.8, y0 + h - 2.5),
                  (x0 + w - 0.8, y0 + 0.8)], stitch)
    if flap:
        fl = [(x0 - 0.4, y0 - 0.6), (x0 + w + 0.4, y0 - 0.6), (x0 + w + 0.4, y0 + 3.4), (x0 + w / 2, y0 + 5),
              (x0 - 0.4, y0 + 3.4)]
        s.poly(fl, s.color, "marks")
        s.line(fl + [fl[0]], 0.32)
        s.button(x0 + w / 2, y0 + 3.4, 0.8)


def tshirt(s: Sketch, name: str, rng: random.Random) -> None:
    sleeve = "long" if "Long-Sleeve" in name else "none" if "Tank" in name else "short"
    boxy = "Boxy" in name or "Oversized" in name
    _top(s, sleeve, hem=98 if boxy else 104, width=25 if boxy else 27, shoulder=21 if boxy else 20)
    if "Breton" in name:
        stripe = (37, 48, 74) if luminance(s.color) > 0.5 else (236, 230, 218)
        y = 34.0
        while y < 104:
            s.rrect(0, y, 100, y + 2.2, 0, stripe, "print")
            y += 6.0
    if sleeve == "none":
        s.poly(bezier((43, 13), (50, 34), (57, 13)), darker(s.color, 0.22))
        s.line(bezier((42.6, 13), (50, 35.5), (57.4, 13)), 1.4, s.color, 255)
        s.line(bezier((37.4, 13.5), (34, 30), (27.6, 38.5)), 0.35)
        s.line(bezier((62.6, 13.5), (66, 30), (72.4, 38.5)), 0.35)
    else:
        _neck_crew(s, 22 if "Henley" not in name else 21)
    if "Henley" in name:
        s.line([(48.6, 25), (48.6, 42), (51.4, 42), (51.4, 25)], 0.3)
        for y in (29, 34, 39):
            s.button(50, y, 0.85)
    if "Pocket" in name:
        _pocket(s, 57, 34, 9, 10, point=False)
    if "Graphic" in name:
        ink = (240, 236, 228) if luminance(s.color) < 0.45 else (40, 38, 34)
        s.ellipse(40, 42, 60, 62, ink, "print", 230)
        s.ellipse(43.5, 45.5, 56.5, 58.5, s.color, "print")
        s.rrect(36, 66, 64, 69, 1.2, ink, "print", 230)
    hem = 98 if boxy else 104
    s.stitch([(27.5 if not boxy else 25.5, hem - 2), (72.5 if not boxy else 74.5, hem - 2)])
    if sleeve == "short":
        s.stitch([(9.5, 39.8), (17.4, 44.2)])
        s.stitch([(90.5, 39.8), (82.6, 44.2)])
    if "Ribbed" in name:
        _rib(s, 28, 30, 72, hem - 3, 2.2)


def shirt(s: Sketch, name: str, rng: random.Random) -> None:
    short = "Camp-Collar" in name
    _top(s, "short" if short else "long", hem=106, width=28, cuff=4)
    hem_curve = bezier((28, 103), (50, 112), (72, 103))
    s.poly([(28, 100)] + hem_curve + [(72, 100)])
    if "Flannel" in name:
        dark = darker(s.color, 0.28)
        for x in range(4, 100, 9):
            s.rrect(x, 0, x + 2.6, 125, 0, dark, "print", 150)
        for y in range(10, 125, 9):
            s.rrect(0, y, 100, y + 2.6, 0, dark, "print", 150)
        for x in range(8, 100, 9):
            s.line([(x, 10), (x, 112)], 0.18, lighter(s.color, 0.45), 120, "print")
    if "Corduroy" in name:
        x = 1.0
        while x < 100:
            s.line([(x, 0), (x, 125)], 0.25, darker(s.color, 0.18), 140, "print")
            x += 1.6
    if "Silk" in name:
        for x0 in (36, 58):
            s.line(bezier((x0, 30), (x0 + 4, 68), (x0 - 2, 104)), 2.6, lighter(s.color, 0.35), 90, "print")
    s.poly(bezier((40, 16), (50, 21), (60, 16)) + [(60, 16), (40, 16)], darker(s.color, 0.25))
    if "Silk" in name:
        s.line(bezier((40, 16.5), (50, 28), (60, 16.5)), 0.4)
        _placket(s, 26, 104, 6, width=0.9)
    else:
        _collar(s, spread=6.5 if not short else 9, length=12 if not short else 9)
        _placket(s, 23, 106, 7)
    stitch = COPPER if "Denim" in name else None
    if "Flannel" in name or "Denim" in name or "Overshirt" in name:
        _pocket(s, 31, 34, 11, 12, flap=True, stitch=stitch)
        _pocket(s, 58, 34, 11, 12, flap=True, stitch=stitch)
    elif "Silk" not in name and not short:
        _pocket(s, 58, 35, 9.5, 11)
    if not short:
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            s.button(x(10.5), 84.5, 0.7)
    if stitch:
        s.stitch([(29, 101), (50, 108.5), (71, 101)], stitch)


def knit(s: Sketch, name: str, rng: random.Random) -> None:
    _top(s, "long", hem=102, width=27, cuff=6)
    _hem_band(s, 27, 73, 94, 102)
    for side in (1, -1):
        x = lambda v: v if side == 1 else 100 - v  # noqa: E731
        _rib(s, min(x(5.3), x(14.7)), 81, max(x(5.3), x(14.7)), 87.5)
    if "Cable" in name:
        for cx in (34, 44, 56, 66):
            pts = [(cx + (1.8 if i % 2 else -1.8), 22 + i * 3.5) for i in range(21)]
            s.line(pts, 0.9, darker(s.color, 0.2), 170, "print")
            s.line([(cx - 3.2, 22), (cx - 3.2, 93)], 0.35, darker(s.color, 0.25), 140, "print")
    elif "Mohair" in name:
        for _ in range(900):
            x, y = rng.uniform(5, 95), rng.uniform(12, 104)
            s.line([(x, y), (x + rng.uniform(-1, 1), y + rng.uniform(-1, 1))], 0.15, lighter(s.color, 0.3), 90, "print")
    if "Turtleneck" in name:
        s.rrect(41, 6, 59, 19, 2, s.color, "body")
        _rib(s, 41.5, 6.5, 58.5, 18.5)
        s.line([(41, 12.5), (59, 12.5)], 0.35)
    elif "Cardigan" in name or "Zip" in name:
        if "Zip" in name:
            s.rrect(42, 9, 58, 17, 2)
            _rib(s, 42.5, 9.5, 57.5, 16.5)
            s.line([(50, 10), (50, 102)], 0.55, METAL, 230)
            s.rrect(49.2, 18, 50.8, 22, 0.4, METAL, "marks")
        else:
            s.poly([(40, 16), (50, 44), (60, 16)], darker(s.color, 0.22))
            s.line([(40, 16), (50, 45), (50, 102)], 1.6, s.color, 255)
            s.line([(60, 16), (50, 45)], 1.6, s.color, 255)
            for i in range(5):
                s.button(50, 50 + i * 10.5, 0.95)
    elif "Polo" in name:
        _neck_crew(s, 20)
        _collar(s, spread=8, length=9)
        _placket(s, 24, 38, 3)
    else:
        _neck_crew(s, 22, band=2.2)


# ====================================================================== bas

LEG_FITS = {  # (ourlet extérieur, ourlet intérieur, largeur à la hanche, évasement)
    "Skinny": (31, 45.5, 28, 0), "Slim": (29.5, 46.5, 28, 0), "Tapered": (30, 46, 27, 0),
    "Straight": (26.5, 47, 28, 0), "Relaxed": (24, 47.5, 26.5, 0), "Wide-Leg": (17, 48.5, 27, 0),
    "Bootcut": (24.5, 47, 28, 3), "Pleated": (24.5, 47.5, 27, 0), "Cargo": (24, 47.5, 26.5, 0),
    "Linen": (22, 48, 27, 0), "Wool": (25.5, 47.5, 28, 0), "Chinos": (27.5, 47, 28, 0), "Joggers": (30, 46, 27, 0),
}


def bottoms(s: Sketch, name: str, rng: random.Random, denim: bool) -> None:
    fit = next((k for k in LEG_FITS if k in name), "Straight")
    outer, inner, hip, flare = LEG_FITS[fit]
    hem = 117
    half = [(hip, 12), (hip - 1.5, 50), (outer + flare * 0.3, 92), (outer - flare, hem), (inner, hem), (50, 44)]
    s.poly(half + mirror(half))
    s.rrect(hip - 0.4, 10, 100 - hip + 0.4, 17, 0.6)
    s.line([(hip, 17), (100 - hip, 17)], 0.35)
    thread = COPPER if denim else None
    if fit == "Joggers":
        _rib(s, hip, 10.5, 100 - hip, 16.5, 1.4, vertical=False)
        for x in (48, 52):
            s.line([(x, 15), (x + (x - 50) * 0.6, 26)], 0.45, lighter(s.color, 0.5), 220)
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            _rib(s, min(x(outer), x(inner)), hem - 6, max(x(outer), x(inner)), hem - 0.5)
            s.line([(x(outer), hem - 6), (x(inner), hem - 6)], 0.35)
        s.line(bezier((hip + 2, 19), (hip + 6, 25), (hip + 1, 31)), 0.35)
        s.line(bezier((100 - hip - 2, 19), (100 - hip - 6, 25), (100 - hip - 1, 31)), 0.35)
        return
    # Passants de ceinture, bouton, braguette
    for x in (hip + 2, 40, 60, 100 - hip - 2):
        s.rrect(x - 0.7, 9.3, x + 0.7, 17.8, 0.3, darker(s.color, 0.12), "marks")
    s.button(50, 13.5, 1.0, METAL if denim else None)
    fly = [(53.5, 17), (53.5, 34), (51.5, 37.5), (50, 38)]
    if thread:
        s.stitch(fly, thread)
    else:
        s.line(fly, 0.35)
    # Poches avant
    for side in (1, -1):
        x = lambda v: v if side == 1 else 100 - v  # noqa: E731
        if fit in ("Chinos", "Pleated", "Wool", "Linen"):
            s.line([(x(hip + 7), 17), (x(hip - 0.8), 30)], 0.4)
        else:
            s.line(bezier((x(hip + 9), 17), (x(hip + 7.5), 27), (x(hip - 1), 28)), 0.4)
            if thread:
                s.stitch(bezier((x(hip + 10), 17), (x(hip + 8.4), 28.4), (x(hip - 1.2), 29.4)), thread)
                s.dot(x(hip + 8.8), 18.5, 0.55, COPPER)
        if fit == "Pleated":
            s.line([(x(41), 17), (x(40), 34)], 0.35)
            s.line([(x(37), 17), (x(36.5), 30)], 0.3)
        if fit in ("Chinos", "Pleated", "Wool", "Linen"):  # pli marqué
            s.line([(x(38), 30), (x((outer + inner) / 2), hem - 1)], 0.25, alpha=110)
        if fit == "Cargo":
            px = x(hip - 1.8) if side == 1 else x(hip - 1.8) - 11
            _pocket(s, px, 52, 11, 15, point=False, flap=True)
        # Ourlet
        if thread:
            s.stitch([(x(outer - flare + 0.6), hem - 1.6), (x(inner - 0.4), hem - 1.6)], thread)
        else:
            s.line([(x(outer - flare + 0.4), hem - 2), (x(inner - 0.3), hem - 2)], 0.3)


def skirt(s: Sketch, name: str, rng: random.Random) -> None:
    length = 64 if "Mini" in name else 104 if ("Midi" in name or "Slip" in name) else 86
    spread = 12 if "Pleated" in name else 8 if "A-Line" in name or "Wrap" in name else 4 if "Slip" in name else 6
    left = [(32, 18), (32 - spread, length), (32 - spread + 2, length + 1.5)]
    s.poly(left + [(50, length + 2)] + mirror(left))
    s.rrect(31.6, 12, 68.4, 18.5, 0.6)
    s.line([(32, 18.5), (68, 18.5)], 0.35)
    if "Pleated" in name:
        for i in range(1, 12):
            t = i / 12
            s.line([(32 + 36 * t, 19), (32 - spread + (36 + 2 * spread) * t, length)], 0.35)
    elif "Denim" in name:
        s.button(50, 15.2, 0.9, METAL)
        s.stitch([(53, 18.5), (53, 32), (50, 35)], COPPER)
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            s.stitch(bezier((x(40), 18.5), (x(39), 26), (x(31.8), 27)), COPPER)
        s.stitch([(32 - spread + 1, length - 1), (68 + spread - 1, length - 1)], COPPER)
    elif "Slip" in name:
        for x0 in (40, 55):
            s.line(bezier((x0, 24), (x0 + 3, 62), (x0 - 2, length - 4)), 3.0, lighter(s.color, 0.4), 80, "print")
    elif "Wrap" in name:
        s.line(bezier((62, 18.5), (52, 60), (40, length + 1)), 0.45)
        s.line([(68, 16), (75, 30)], 1.0, s.color, 255, "body")
        s.line([(68, 16), (71, 32)], 1.0, s.color, 255, "body")
    s.line([(32 - spread + 2.5, length - 1.4), (68 + spread - 2.5, length - 1.4)], 0.25, alpha=110)


# ====================================================================== vestes et manteaux

def outer(s: Sketch, name: str, rng: random.Random, coat: bool) -> None:
    hem = 117 if coat and "Car Coat" not in name else 106 if coat else 96
    width = 25 if coat else 26.5
    _top(s, "long", hem=hem, width=width, cuff=5, flare=3 if coat else 0)
    s.poly([(38.5, 15.5), (50, 18.5), (61.5, 15.5), (61.5, 14), (38.5, 14)], darker(s.color, 0.25))
    puffer, parka, trench = "Puffer" in name, "Parka" in name, "Trench" in name
    denim = "Denim" in name
    thread = COPPER if denim else None

    if puffer:
        y = 24.0
        while y < hem - 2:
            s.line([(4, y), (96, y)], 0.45, darker(s.color, 0.3), 160, "print")
            s.line([(4, y + 1.2), (96, y + 1.2)], 1.6, lighter(s.color, 0.18), 110, "print")
            y += 9
        s.rrect(41, 8, 59, 17, 3)
        s.line([(50, 9), (50, hem)], 0.6, METAL, 230)
        return
    if "Teddy" in name:
        for _ in range(1400):
            x, y = rng.uniform(3, 97), rng.uniform(12, hem)
            s.ellipse(x - 0.55, y - 0.45, x + 0.55, y + 0.45, lighter(s.color, rng.uniform(0.08, 0.22)), "print", 200)
    if parka or "Rain" in name:  # capuche posée derrière l'encolure
        s.ellipse(37, 1.5, 63, 22, darker(s.color, 0.08))
        s.ellipse(40, 4, 60, 19.5, darker(s.color, 0.3), "marks")
        if parka:
            s.arc(37, 1.5, 63, 22, 180, 360, 1.6, darker(s.color, 0.45), "marks", 220)
    if "Bomber" in name or "Harrington" in name:
        _hem_band(s, width, 100 - width, hem - 6, hem)
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            _rib(s, min(x(5.3), x(14.7)), 81, max(x(5.3), x(14.7)), 87.5)
        if "Bomber" in name:
            s.rrect(41, 10.5, 59, 17.5, 3)
            _rib(s, 41.5, 11, 58.5, 17)
            s.rrect(12, 36, 17, 44, 0.8, darker(s.color, 0.12), "marks")
        else:
            _collar(s, spread=8, length=10)
        s.line([(50, 17), (50, hem)], 0.55, METAL, 230)
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            s.line([(x(31), 72), (x(37), 64)], 0.5)
        return
    if denim or "Trucker" in name or "Field" in name:
        _collar(s, spread=8.5, length=11)
        _placket(s, 22, hem - 1, 6)
        chest = 31 if "Field" in name else 32
        _pocket(s, chest, 33, 10, 11, flap=True, stitch=thread)
        _pocket(s, 100 - chest - 10, 33, 10, 11, flap=True, stitch=thread)
        if "Field" in name:
            _pocket(s, 30, 70, 12, 14, point=False, flap=True)
            _pocket(s, 58, 70, 12, 14, point=False, flap=True)
        else:
            s.line([(width, hem - 7), (100 - width, hem - 7)], 0.4)
            for xs in (38, 62):  # coutures verticales du devant
                if thread:
                    s.stitch([(xs, 47), (xs, hem - 7)], thread)
                else:
                    s.line([(xs, 47), (xs, hem - 7)], 0.35)
        return
    if "Rain" in name:
        s.line([(50, 17), (50, hem)], 0.6, METAL, 230)
        s.line([(57, 34), (66, 30)], 0.55, METAL, 220)
        s.line([(width, hem - 2.5), (100 - width, hem - 2.5)], 0.3)
        for x in (46, 54):
            s.line([(x, hem - 2.5), (x + (x - 50) * 0.3, hem + 4)], 0.4, alpha=200, layer="marks")
        return
    if parka:
        s.line([(50, 17), (50, hem)], 0.6, METAL, 230)
        s.rrect(48, 17, 52, hem, 0.4, darker(s.color, 0.06), "marks")
        _pocket(s, 30, 36, 10, 11, flap=True)
        _pocket(s, 60, 36, 10, 11, flap=True)
        _pocket(s, 29, 76, 13, 15, point=False, flap=True)
        _pocket(s, 58, 76, 13, 15, point=False, flap=True)
        s.line([(width + 1, 63), (100 - width - 1, 63)], 0.35)
        return

    # Manteau ou veste à revers (pardessus, trench, croisé, caban, car coat)
    double = trench or "Double-Breasted" in name
    lap = [(40, 16), (44.5, 23), (43, 26), (47, 34), (50, 52), (52, 52), (60, 16)]
    s.poly(lap, darker(s.color, 0.06), "marks")
    for side in (1, -1):
        x = lambda v: 50 + side * v  # noqa: E731
        s.line([(x(-10), 16), (x(-5.5), 23), (x(-7), 26.5), (x(-3), 34), (x(0), 52)], 0.45)
    s.line([(56 if double else 50, 52), (56 if double else 50, hem)], 0.4)
    if double:
        for y in (56, 68, 80):
            s.button(44, y, 1.15)
            s.button(56, y, 1.15)
    else:
        for y in (58, 72, 86):
            s.button(50, y, 1.15)
    if trench:
        s.rrect(width - 1, 62, 100 - width + 1, 66, 0.4, darker(s.color, 0.1), "marks")
        s.line([(width - 1, 62), (100 - width + 1, 62)], 0.3)
        s.rrect(55, 61.5, 59, 66.5, 0.4, METAL, "marks")
        for side in (1, -1):
            x = lambda v: v if side == 1 else 100 - v  # noqa: E731
            s.line([(x(25), 20.5), (x(33), 19)], 1.1, darker(s.color, 0.12), 255)
    for side in (1, -1):
        x = lambda v: v if side == 1 else 100 - v  # noqa: E731
        if "Teddy" in name:
            _pocket(s, x(29) if side == 1 else x(29) - 13, 74, 13, 14, point=False)
        else:
            s.rrect(min(x(30), x(41)), 78, max(x(30), x(41)), 81.5, 0.3, darker(s.color, 0.08), "marks")
            s.line([(x(30), 78), (x(41), 78)], 0.3)


# ====================================================================== chaussures

def sneaker(s: Sketch, name: str, rng: random.Random) -> None:
    high = "High-Top" in name
    runner = "Runner" in name
    canvas = "Canvas" in name
    sole_top, sole_bottom = (84, 97) if runner else (87, 95)
    sole = SOLE if luminance(s.color) < 0.85 else (226, 219, 205)
    collar = 46 if high else 62
    upper = [(14.5, sole_top + 1), (13.5, collar + 10), (16, collar + 1), (24, collar - 1), (33, collar + 3),
             (42, 58 if not high else 50), (49, 57 if not high else 48), (57, 66), (70, 72), (82, 77), (88.5, 82),
             (89.5, sole_top + 1)]
    s.poly(upper)
    s.rrect(12.5, sole_top, 91, sole_bottom, 4.2 if not runner else 5.5, sole)
    s.line([(14, sole_top + 0.4), (90, sole_top + 0.4)], 0.35, darker(sole, 0.3), 220)
    if runner:
        s.poly([(13, sole_top + 5), (55, sole_top + 3.5), (91, sole_top + 6), (91, sole_top + 7.5), (13, sole_top + 7.5)],
               lighter(s.color, 0.55), "marks", 255)
        for _ in range(260):
            x, y = rng.uniform(40, 86), rng.uniform(66, sole_top - 1)
            s.dot(x, y, 0.22, darker(s.color, 0.2), 140)
    else:
        s.line([(13.5, sole_bottom - 2.6), (90, sole_bottom - 2.6)], 0.3, darker(sole, 0.3), 200)
    if canvas:  # bout caoutchouc
        s.poly(bezier((76, sole_top), (78, 76), (91, sole_top)), sole)
        s.line(bezier((76, sole_top), (78, 76), (91, sole_top)), 0.35, darker(sole, 0.3), 220)
    # Talon, languette, lacets, œillets, empiècement latéral
    s.poly([(13.6, collar + 9), (16, collar + 1.5), (20, collar + 1.2), (19.5, sole_top - 1), (14.4, sole_top - 1)],
           darker(s.color, 0.12) if not canvas else s.color, "marks")
    s.poly([(41.5, 58 if not high else 50), (44, 53 if not high else 45), (50, 52 if not high else 44),
            (51, 57 if not high else 48)], lighter(s.color, 0.06) if luminance(s.color) < 0.5 else darker(s.color, 0.06))
    eyelets = 6 if not high else 8
    start = (44, 60) if not high else (42.5, 52)
    for i in range(eyelets):
        t = i / (eyelets - 1)
        x, y = start[0] + (60 - start[0]) * t, start[1] + (70 - start[1]) * t
        s.dot(x - 1.6, y + 1.8, 0.45, darker(s.color, 0.45))
        s.line([(x - 1.6, y + 1.8), (x + 1.2, y - 0.6)], 0.9, lighter(s.color, 0.55) if luminance(s.color) < 0.6
               else (250, 248, 244), 255)
    if not canvas:
        s.line(bezier((24, sole_top - 1), (40, 70), (62, sole_top - 1)), 0.45)
        s.line(bezier((62, sole_top - 1), (66, 76), (74, 73)), 0.4)
    if "Leather" in name or "Court" in name:
        for i in range(5):
            s.dot(80 - i * 1.6, 80 + (i % 2) * 1.2, 0.3, darker(s.color, 0.35), 200)
    s.stitch([(16, collar + 6), (24, collar + 1.5), (33, collar + 5)], darker(s.color, 0.35))


# ====================================================================== accessoires

def bag(s: Sketch, name: str, rng: random.Random) -> None:
    metal = METAL
    if "Tote" in name:
        s.arc(31, 16, 47, 62, 180, 360, 2.2)
        s.arc(53, 16, 69, 62, 180, 360, 2.2)
        s.poly([(24, 44), (76, 44), (80, 108), (20, 108)])
        s.line([(24, 47.5), (76, 47.5)], 0.35)
        s.stitch([(24.5, 46), (75.5, 46)])
        for x in (35, 65):
            s.line([(x, 44), (x + (x - 50) * 0.06, 54)], 0.3)
    elif "Crossbody" in name:
        s.arc(26, 14, 74, 110, 200, 340, 1.4)
        s.rrect(24, 56, 76, 100, 6)
        flap = [(24, 62), (24, 58), (28, 56), (72, 56), (76, 58), (76, 62)] + bezier((76, 62), (50, 92), (24, 62))[1:]
        s.poly(flap, darker(s.color, 0.04), "marks")
        s.line(bezier((76, 62), (50, 92), (24, 62)), 0.4)
        s.rrect(47, 73.5, 53, 79, 0.8, metal, "marks")
        s.stitch(bezier((73.5, 63), (50, 88.5), (26.5, 63)))
    elif "Backpack" in name:
        s.arc(42, 18, 58, 34, 180, 360, 1.8)
        s.rrect(27, 26, 73, 114, 14)
        s.rrect(33, 72, 67, 108, 7, darker(s.color, 0.05), "marks")
        s.line(bezier((33, 80), (50, 74), (67, 80)), 0.5, metal, 220)
        s.line(bezier((29, 40), (50, 27), (71, 40)), 0.5, metal, 220)
        s.rrect(48.8, 76.2, 51.2, 81, 0.4, metal, "marks")
        s.line([(27.5, 60), (72.5, 60)], 0.3, alpha=120)
    elif "Weekender" in name:
        s.arc(32, 34, 48, 70, 180, 360, 2.0)
        s.arc(52, 34, 68, 70, 180, 360, 2.0)
        s.rrect(10, 52, 90, 104, 16)
        s.line(bezier((16, 57), (50, 52), (84, 57)), 0.5, metal, 220)
        for x in (24, 76):
            s.line(bezier((x, 54), (x + (6 if x < 50 else -6), 78), (x, 103)), 0.4)
        s.rrect(46, 70, 54, 76, 0.6, darker(s.color, 0.2), "marks")
    else:  # sac banane : poche bombée, sangle de part et d'autre
        strap = darker(s.color, 0.2)
        s.line(bezier((4, 56), (10, 66), (20, 72)), 1.6, strap, 255, "body")
        s.line(bezier((96, 56), (90, 66), (80, 72)), 1.6, strap, 255, "body")
        s.rrect(84, 54, 92, 60, 0.8, metal, "body")
        s.poly(bezier((18, 66), (50, 50), (82, 66)) + bezier((82, 84), (50, 96), (18, 84)))
        s.ellipse(14, 66, 24, 84)
        s.ellipse(76, 66, 86, 84)
        s.line(bezier((22, 68), (50, 55), (78, 68)), 0.55, metal, 230)
        s.rrect(64, 59, 66.5, 64.5, 0.4, metal, "marks")
        s.stitch(bezier((21, 80), (50, 90), (79, 80)))
    if "Leather" in name or "Vegan" in name:
        for _ in range(500):
            x, y = rng.uniform(5, 95), rng.uniform(15, 115)
            s.dot(x, y, 0.18, darker(s.color, 0.12), 90, "print")


def hat(s: Sketch, name: str, rng: random.Random) -> None:
    if "Beanie" in name:
        s.chord(26, 26, 74, 120, 180, 360)
        s.rrect(25, 70, 75, 96, 3)
        _rib(s, 25.5, 70.5, 74.5, 95.5, 1.4)
        _rib(s, 27, 30, 73, 69, 1.6)
        s.line([(25, 72.5), (75, 72.5)], 0.4)
    elif "Cap" in name:
        s.chord(24, 38, 76, 112, 180, 360)
        s.poly([(70, 72), (93, 74), (94, 78), (88, 82), (70, 80)], darker(s.color, 0.06))
        s.rrect(24, 72, 76, 79, 0.6)
        for x in (37, 50, 63):
            s.line(bezier((50, 38.5), (x - (50 - x) * 0.4, 50), (x, 72)), 0.35)
        s.dot(50, 39.5, 1.0, darker(s.color, 0.12))
        s.stitch([(71, 76), (92, 77)])
    elif "Bucket" in name:
        s.poly([(20, 74), (80, 74), (89, 90), (11, 90)])
        s.poly([(33, 46), (67, 46), (71, 76), (29, 76)])
        s.chord(33, 40, 67, 52, 180, 360)
        for i in range(3):
            s.stitch([(19 - i * 2.4 + 1.2, 78 + i * 3.6), (81 + i * 2.4 - 1.2, 78 + i * 3.6)])
        s.line([(29.5, 74.5), (70.5, 74.5)], 0.35)
    elif "Beret" in name:
        s.ellipse(16, 50, 84, 88)
        s.rrect(48.6, 45, 51.4, 51, 0.8)
        s.line(bezier((22, 80), (50, 90), (78, 80)), 0.5)
    else:  # feutre (fedora)
        s.ellipse(10, 70, 90, 92)
        s.poly([(31, 79), (33, 46), (41, 39), (50, 44), (59, 39), (67, 46), (69, 79)])
        s.rrect(31, 66, 69, 75, 0.5, darker(s.color, 0.5), "marks")
        s.line(bezier((41, 40), (50, 52), (59, 40)), 0.5)


# ====================================================================== entrée

DRAWERS = {
    "t-shirts": tshirt, "shirts": shirt, "knitwear": knit,
    "jeans": lambda s, n, r: bottoms(s, n, r, denim=True),
    "trousers": lambda s, n, r: bottoms(s, n, r, denim=False),
    "skirts": skirt,
    "jackets": lambda s, n, r: outer(s, n, r, coat=False),
    "coats": lambda s, n, r: outer(s, n, r, coat=True),
    "sneakers": sneaker, "bags": bag, "hats": hat,
}


def render_product(name: str, subcategory: str, color: str, gender: str, slug: str) -> Image.Image:
    """Visuel d'un produit (RGB, 800 x 1000). Même entrée = même image."""
    rng = random.Random(int(hashlib.sha256(slug.encode()).hexdigest()[:12], 16))
    angle = 0.0 if subcategory in ("sneakers", "bags", "hats") else rng.uniform(-2.5, 2.5)
    sketch = Sketch(hex_rgb(COLORS.get(color, "#9b968d")), scale=0.86 if gender == "kids" else 1.0, angle=angle)
    DRAWERS[subcategory](sketch, name, rng)
    return sketch.render()


def _is_plain_name(name: str) -> bool:
    return name.endswith(".jpg") and "/" not in name and "\\" not in name and not name.startswith(".")


def write_images(products, directory: Path) -> int:
    """
    Écrit <slug>.jpg pour chaque produit dans directory (public/assets/products).
    Les images d'un lancement précédent, listées dans .generated-images, sont d'abord supprimées :
    une photo déposée à la main n'est jamais touchée (sauf si elle porte le slug d'un produit généré).
    """
    directory.mkdir(parents=True, exist_ok=True)
    manifest = directory / MANIFEST
    if manifest.is_file():
        for name in manifest.read_text(encoding="utf-8").split():
            if _is_plain_name(name):
                (directory / name).unlink(missing_ok=True)
    written = []
    for p in products:
        color = p.variants[0].color if p.variants else "Grey"
        image = render_product(p.name, p.subcategory, color, p.gender, p.slug)
        image.save(directory / f"{p.slug}.jpg", "JPEG", quality=86, optimize=True, progressive=True)
        written.append(f"{p.slug}.jpg")
    manifest.write_text("\n".join(written) + "\n", encoding="utf-8")
    return len(written)
