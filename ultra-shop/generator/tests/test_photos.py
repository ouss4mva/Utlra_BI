"""Photos des produits : bibliothèque livrée, choix par modèle puis sous-catégorie, répartition, crédits, nettoyage."""
import json
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from ultra_data.catalog import BASES  # noqa: E402
from ultra_data.photos import CREDITS, LIBRARY, MANIFEST, choose, load_library, model_of, write_photos  # noqa: E402


def product(slug, name="Trench Coat", subcategory="coats"):
    return SimpleNamespace(slug=slug, name=name, subcategory=subcategory)


def make_library(root: Path, entries: list[tuple[str, str, list[str]]]) -> None:
    """Petite bibliothèque de test : (fichier, sous-catégorie, modèles), contenu = nom du fichier."""
    photos = []
    for file, subcategory, models in entries:
        (root / file).parent.mkdir(parents=True, exist_ok=True)
        (root / file).write_bytes(b"\xff\xd8" + file.encode())
        photos.append({"file": file, "subcategory": subcategory, "models": models, "title": file,
                       "author": "A", "license": "CC0", "license_url": "", "source": f"https://x/{file}"})
    (root / "library.json").write_text(json.dumps({"photos": photos}), encoding="utf-8")


class LibraryTest(unittest.TestCase):
    """La bibliothèque versionnée couvre tout le catalogue."""

    def test_every_model_has_a_real_photo(self):
        library = load_library(LIBRARY)
        self.assertGreater(len(library), 50)
        for subcategory, bases in BASES.items():
            for base in bases:
                with self.subTest(model=base):
                    self.assertTrue(any(p.subcategory == subcategory and base in p.models for p in library))

    def test_every_photo_is_credited_with_a_free_licence(self):
        for photo in load_library(LIBRARY):
            with self.subTest(photo=photo.file):
                self.assertTrue(photo.source.startswith("https://commons.wikimedia.org/"))
                self.assertRegex(photo.license, r"^(CC0|Public domain|CC BY(-SA)? \d\.\d)")
                self.assertTrue(photo.author)
                self.assertEqual((LIBRARY / photo.file).read_bytes()[:2], b"\xff\xd8")


class ChoiceTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.root = Path(self.tmp.name) / "library"
        make_library(self.root, [("coats/trench-1.jpg", "coats", ["Trench Coat"]),
                                 ("coats/trench-2.jpg", "coats", ["Trench Coat"]),
                                 ("coats/parka.jpg", "coats", ["Hooded Parka"]),
                                 ("hats/cap.jpg", "hats", ["Cotton Cap"])])

    def tearDown(self):
        self.tmp.cleanup()

    def test_longest_model_wins(self):
        self.assertEqual(model_of("Recycled Straight Jeans", BASES["jeans"]), "Straight Jeans")
        self.assertEqual(model_of("Vegan Leather Belt Bag", BASES["bags"]), "Belt Bag")
        self.assertIsNone(model_of("Unknown Thing", BASES["coats"]))

    def test_same_model_first_then_least_used(self):
        chosen = choose([product("a"), product("b"), product("c"), product("d", "Teddy Coat"),
                         product("e", "Wool Beanie", "hats"), product("f", "Belt Bag", "bags")], load_library(self.root))
        trench = {chosen[s].file for s in "ab"}
        self.assertEqual(trench, {"coats/trench-1.jpg", "coats/trench-2.jpg"})  # deux trenchs différents
        self.assertIn(chosen["c"].file, trench)                                  # puis réutilisation, jamais la parka
        self.assertEqual(chosen["d"].subcategory, "coats")                       # modèle sans photo : même sous-catégorie
        self.assertEqual(chosen["e"].file, "hats/cap.jpg")
        self.assertNotIn("f", chosen)                                            # aucune photo de sac

    def test_same_catalogue_same_photos(self):
        products = [product(f"p{i}") for i in range(6)]
        first = {s: p.file for s, p in choose(products, load_library(self.root)).items()}
        again = {s: p.file for s, p in choose(products, load_library(self.root)).items()}
        self.assertEqual(first, again)

    def test_entry_outside_the_library_is_ignored(self):
        index = json.loads((self.root / "library.json").read_text(encoding="utf-8"))
        index["photos"].append({"file": "../outside.jpg", "subcategory": "coats", "models": ["Trench Coat"]})
        (Path(self.tmp.name) / "outside.jpg").write_bytes(b"\xff\xd8")
        (self.root / "library.json").write_text(json.dumps(index), encoding="utf-8")
        self.assertNotIn("../outside.jpg", {p.file for p in load_library(self.root)})


class WriteTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        base = Path(self.tmp.name)
        self.root, self.folder = base / "library", base / "products"
        make_library(self.root, [("coats/trench.jpg", "coats", ["Trench Coat"])])
        self.folder.mkdir()

    def tearDown(self):
        self.tmp.cleanup()

    def test_files_credits_and_manifest(self):
        stats = write_photos([product("a"), product("b"), product("c", "Cap", "hats")], self.folder, self.root)
        self.assertEqual((stats.written, stats.reused, stats.missing), (2, 1, ["c"]))
        self.assertEqual((self.folder / "a.jpg").read_bytes(), (self.root / "coats/trench.jpg").read_bytes())
        credits = json.loads((self.folder / CREDITS).read_text(encoding="utf-8"))["products"]
        self.assertEqual(credits["a"]["source"], "https://x/coats/trench.jpg")
        self.assertEqual((self.folder / MANIFEST).read_text(encoding="utf-8").split(), ["a.jpg", "b.jpg", CREDITS])

    def test_previous_files_removed_manual_photos_kept(self):
        (self.folder / "old.jpg").write_bytes(b"old")
        (self.folder / "manual.jpg").write_bytes(b"real")
        (self.folder / MANIFEST).write_text("old.jpg\n../outside.jpg\n", encoding="utf-8")
        outside = Path(self.tmp.name) / "outside.jpg"
        outside.write_bytes(b"x")
        write_photos([product("a")], self.folder, self.root)
        self.assertFalse((self.folder / "old.jpg").exists())
        self.assertTrue((self.folder / "manual.jpg").exists())
        self.assertTrue(outside.exists())
        self.assertTrue((self.folder / "a.jpg").exists())

    def test_photo_placed_by_hand_under_a_product_slug_is_kept(self):
        write_photos([product("a"), product("b")], self.folder, self.root)
        (self.folder / "b.jpg").write_bytes(b"generated, replaced by hand")
        (self.folder / "c.jpg").write_bytes(b"real photo of c")
        stats = write_photos([product("a"), product("b"), product("c")], self.folder, self.root)
        self.assertEqual(stats.kept, ["c"])  # b.jpg figurait dans le manifeste : régénérée
        self.assertEqual((self.folder / "c.jpg").read_bytes(), b"real photo of c")
        self.assertNotIn("c.jpg", (self.folder / MANIFEST).read_text(encoding="utf-8").split())


if __name__ == "__main__":
    unittest.main()
