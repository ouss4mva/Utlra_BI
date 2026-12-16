"""Visuels des produits : un dessin par sous-catégorie, couleur du coloris, écriture et nettoyage des fichiers."""
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from ultra_data.catalog import BASES  # noqa: E402
from ultra_data.images import COLORS, H, MANIFEST, W, hex_rgb, render_product, write_images  # noqa: E402


def distance(a, b) -> float:
    return sum((x - y) ** 2 for x, y in zip(a, b)) ** 0.5


class RenderTest(unittest.TestCase):
    def test_every_model_is_drawn_in_its_colour(self):
        for subcategory, bases in BASES.items():
            for base in bases:
                with self.subTest(base=base):
                    image = render_product(base, subcategory, "Burgundy", "women", base.lower())
                    self.assertEqual(image.size, (W, H))
                    # La couleur du produit domine l'image, hors fond clair
                    target = hex_rgb(COLORS["Burgundy"])
                    pixels = image.resize((80, 100)).getdata()
                    close = sum(1 for p in pixels if distance(p, target) < 60)
                    self.assertGreater(close, 300, f"{base}: too few pixels in the product colour")

    def test_same_input_same_image(self):
        a = render_product("Trench Coat", "coats", "Camel", "women", "trench-coat")
        b = render_product("Trench Coat", "coats", "Camel", "women", "trench-coat")
        self.assertEqual(a.tobytes(), b.tobytes())

    def test_unknown_colour_falls_back_to_grey(self):
        image = render_product("Cotton Tee", "t-shirts", "Unknown", "men", "cotton-tee")
        self.assertEqual(image.size, (W, H))


class WriteTest(unittest.TestCase):
    def product(self, slug):
        return SimpleNamespace(name="Cotton Tee", subcategory="t-shirts", gender="men", slug=slug,
                               variants=[SimpleNamespace(color="Navy")])

    def test_previous_run_is_cleaned_but_manual_photos_are_kept(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            (folder / "manual-photo.jpg").write_bytes(b"real photo")
            self.assertEqual(write_images([self.product("old-tee")], folder), 1)
            self.assertEqual(write_images([self.product("new-tee")], folder), 1)
            self.assertFalse((folder / "old-tee.jpg").exists())
            self.assertTrue((folder / "new-tee.jpg").exists())
            self.assertEqual((folder / "manual-photo.jpg").read_bytes(), b"real photo")
            self.assertEqual((folder / MANIFEST).read_text(encoding="utf-8").split(), ["new-tee.jpg"])

    def test_manifest_cannot_delete_outside_the_folder(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp) / "products"
            folder.mkdir()
            outside = Path(tmp) / "keep.jpg"
            outside.write_bytes(b"x")
            (folder / MANIFEST).write_text("../keep.jpg\n", encoding="utf-8")
            write_images([self.product("tee")], folder)
            self.assertTrue(outside.exists())


if __name__ == "__main__":
    unittest.main()
