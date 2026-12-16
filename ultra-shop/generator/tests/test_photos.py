"""Photos Pexels : recherches par modèle et coloris, une photo différente par produit, cache, nettoyage, arrêts."""
import json
import sys
import tempfile
import unittest
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from ultra_data.catalog import BASES  # noqa: E402
from ultra_data.photos import (CREDITS, MANIFEST, MODEL_QUERIES, Pexels, RateLimited, clean_key,  # noqa: E402
                               model_of, queries_for, write_photos)

JPEG = b"\xff\xd8\xff\xe0fake-jpeg"


def product(slug, name="Trench Coat", subcategory="coats", gender="women", color="Camel"):
    return SimpleNamespace(slug=slug, name=name, subcategory=subcategory, gender=gender,
                           variants=[SimpleNamespace(color=color)])


class FakePexels(Pexels):
    """Pexels sans réseau : chaque recherche renvoie les mêmes 3 photos ; peut simuler la limite horaire."""

    def __init__(self, cache, fail_after=None):
        super().__init__("test-key", cache)
        self.calls, self.fail_after = 0, fail_after

    def _get(self, url, authorised):
        self.calls += 1
        if self.fail_after is not None and self.calls > self.fail_after:
            raise RateLimited("limit")
        if authorised:
            return json.dumps({"photos": [
                {"id": i, "url": f"https://www.pexels.com/photo/{i}/", "photographer": f"P{i}",
                 "photographer_url": f"https://www.pexels.com/@p{i}", "alt": "coat",
                 "src": {"original": f"https://images.pexels.com/photos/{i}/pexels-photo-{i}.jpeg"}}
                for i in (11, 12, 13)]}).encode()
        return JPEG


class QueryTest(unittest.TestCase):
    def test_every_catalogue_model_has_search_terms(self):
        for bases in BASES.values():
            for base in bases:
                self.assertIn(base, MODEL_QUERIES)

    def test_longest_model_wins(self):
        self.assertEqual(model_of("Essential Straight Jeans", "jeans"), "straight jeans")
        self.assertEqual(model_of("Recycled Nylon Backpack", "bags"), "backpack")
        self.assertEqual(model_of("Vegan Leather Belt Bag", "bags"), "belt bag")
        self.assertEqual(model_of("Unknown Thing", "coats"), "coat")

    def test_colour_and_gender_in_the_query(self):
        self.assertEqual(queries_for("Kids Wide-Leg Jeans", "jeans", "Navy", "kids"),
                         [("navy kids wide leg jeans", "blue"), ("navy kids wide leg jeans", None),
                          ("kids wide leg jeans", None)])
        self.assertEqual(queries_for("Bucket Hat", "hats", "Camel", "unisex")[0], ("camel bucket hat", "brown"))


class KeyTest(unittest.TestCase):
    def test_quotes_and_spaces_around_the_key_are_removed(self):
        for raw in ('abc123', ' abc123 ', '"abc123"', "'abc123'\r", ' "abc123" '):
            self.assertEqual(clean_key(raw), "abc123")


class WriteTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        root = Path(self.tmp.name)
        self.folder, self.cache = root / "products", root / "cache"
        self.folder.mkdir()

    def tearDown(self):
        self.tmp.cleanup()

    def test_one_different_photo_per_product_with_credits(self):
        client = FakePexels(self.cache)
        stats = write_photos([product("a"), product("b"), product("c")], self.folder, client)
        self.assertEqual(stats.missing, [])
        self.assertEqual((self.folder / "a.jpg").read_bytes(), JPEG)
        credits = json.loads((self.folder / CREDITS).read_text(encoding="utf-8"))["products"]
        self.assertEqual(len({c["photo"] for c in credits.values()}), 3)
        # 4e produit : plus de photo inédite pour cette recherche -> pas de fichier, l'interface garde son visuel
        stats = write_photos([product(s) for s in "abcd"], self.folder, FakePexels(self.cache))
        self.assertEqual(stats.missing, ["d"])

    def test_second_run_uses_the_cache(self):
        write_photos([product("a")], self.folder, FakePexels(self.cache))
        again = FakePexels(self.cache)
        write_photos([product("a")], self.folder, again)
        self.assertEqual(again.calls, 0)

    def test_previous_files_removed_manual_photos_kept(self):
        (self.folder / "old-drawing.jpg").write_bytes(b"drawn")
        (self.folder / "manual.jpg").write_bytes(b"real")
        (self.folder / MANIFEST).write_text("old-drawing.jpg\n../outside.jpg\n", encoding="utf-8")
        outside = Path(self.tmp.name) / "outside.jpg"
        outside.write_bytes(b"x")
        write_photos([product("a")], self.folder, None)  # sans clé : nettoyage quand même
        self.assertFalse((self.folder / "old-drawing.jpg").exists())
        self.assertTrue((self.folder / "manual.jpg").exists())
        self.assertTrue(outside.exists())
        self.assertFalse((self.folder / "a.jpg").exists())

    def test_rate_limit_stops_cleanly(self):
        client = FakePexels(self.cache, fail_after=2)  # 1 recherche + 1 téléchargement, puis limite
        stats = write_photos([product("a"), product("b", name="Parka"), product("c", name="Beanie", subcategory="hats")],
                             self.folder, client)
        self.assertTrue((self.folder / "a.jpg").exists())
        self.assertEqual(stats.missing, ["b", "c"])
        self.assertIn("limit", stats.stopped)
        self.assertEqual((self.folder / MANIFEST).read_text(encoding="utf-8").split(), ["a.jpg", CREDITS])


if __name__ == "__main__":
    unittest.main()
