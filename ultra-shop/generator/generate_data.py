"""
Générateur de données d'Ultra Shop : remplit ultra_oltp avec un historique cohérent
(catalogue, clients, commandes, paiements, expéditions, retours, avis, codes promo)
et une vraie photo par produit, prise dans generator/photo_library (public/assets/products/<slug>.jpg).

    python generator/generate_data.py --dry-run              génère et contrôle, sans rien écrire
    python generator/generate_data.py --yes                  vide puis remplit la base de config/config.php
    python generator/generate_data.py --profile small --yes  petit volume (démo)
    python generator/generate_data.py --photos-only          photos des produits déjà en base, sans toucher à la base

Voir docs/DATA_GENERATOR.md. Prérequis : Python 3.10+, PyMySQL (pip install -r generator/requirements.txt),
PHP (lecture de config/config.php et contrôle final), données de référence chargées.
"""
from __future__ import annotations

import argparse
import gc
import random
import subprocess
import sys
import time as clock
from collections import Counter
from datetime import datetime, timezone
from pathlib import Path
from types import SimpleNamespace

sys.path.insert(0, str(Path(__file__).resolve().parent))

from ultra_data import database, validate  # noqa: E402
from ultra_data.catalog import build_catalog  # noqa: E402
from ultra_data.export import to_tables, unusable_password_hash  # noqa: E402
from ultra_data.photos import write_photos  # noqa: E402
from ultra_data.rules import multiply, to_cents  # noqa: E402
from ultra_data.settings import APP_ROOT, PROFILES, find_php, load_app_config  # noqa: E402
from ultra_data.simulation import Simulation  # noqa: E402
from ultra_data.timeline import build_campaigns  # noqa: E402


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Generate a consistent sales history for Ultra Shop (ultra_oltp).")
    parser.add_argument("--profile", choices=PROFILES, default="medium",
                        help="volume: small (~2k orders), medium (~15k, default), large (~80k)")
    parser.add_argument("--customers", type=int, help="target number of customers (overrides the profile)")
    parser.add_argument("--orders", type=int, help="target number of orders (overrides the profile)")
    parser.add_argument("--products-per-collection", type=int, help="products per collection (overrides the profile)")
    parser.add_argument("--seed", type=int, default=42, help="random seed: same seed + same --end = same data")
    parser.add_argument("--end", help="end of the history, UTC, YYYY-MM-DD or 'YYYY-MM-DD HH:MM' (default: now)")
    parser.add_argument("--database", help="database name (default: db.name of config/config.php)")
    parser.add_argument("--php", help="path to php.exe (default: PATH, then C:\\xampp\\php\\php.exe)")
    parser.add_argument("--dry-run", action="store_true", help="generate and check only, write nothing")
    parser.add_argument("--yes", action="store_true",
                        help="confirm: DELETE customers (except admins), catalogue, coupons, orders and after-sales")
    parser.add_argument("--no-check", action="store_true", help="skip php scripts/check_integrity.php at the end")
    parser.add_argument("--images-dir", help="where to write the product photos <slug>.jpg "
                                             "(default: public/assets/products)")
    parser.add_argument("--no-images", action="store_true",
                        help="leave the product photos folder untouched")
    parser.add_argument("--photos-only", action="store_true",
                        help="only (re)write the photos of the products already in the database; no data change")
    return parser.parse_args(argv)


def write_and_report_photos(products, args: argparse.Namespace) -> None:
    directory = Path(args.images_dir) if args.images_dir else APP_ROOT / "public" / "assets" / "products"
    stats = write_photos(products, directory)
    print(f"Product photos: {stats.written}/{len(products)} written to {directory} "
          f"({stats.written - stats.reused} different photos, credits in credits.json).")
    if stats.kept:
        print(f"Kept {len(stats.kept)} photos placed by hand under a product slug.")
    if stats.missing:
        print(f"No photo for {len(stats.missing)} products (unknown subcategory, or generator/photo_library "
              "missing): they show the interface placeholder.")


def parse_end(value: str | None) -> datetime:
    if not value:
        return datetime.now(timezone.utc).replace(tzinfo=None, second=0, microsecond=0)
    for fmt in ("%Y-%m-%d %H:%M", "%Y-%m-%d"):
        try:
            parsed = datetime.strptime(value, fmt)
            return parsed.replace(hour=23, minute=59) if fmt == "%Y-%m-%d" else parsed
        except ValueError:
            continue
    raise SystemExit(f"--end: expected YYYY-MM-DD or 'YYYY-MM-DD HH:MM', got {value!r}")


def summary(tables: dict[str, list[dict]]) -> str:
    """Chiffres clés de l'historique généré (affichés avant l'écriture)."""
    orders = tables["orders"]
    status = Counter(o["status"] for o in orders)
    revenue = sum(multiply(to_cents(o["total_amount"]) - to_cents(o["shipping_fee"]), o["fx_rate_to_eur"])
                  for o in orders if o["status"] != "cancelled")
    returns = Counter(r["reason"] for r in tables["returns"])
    with_coupon = sum(1 for o in orders if o["coupon_id"])
    with_utm = sum(1 for o in orders if o["utm_source"])
    first, last = min(o["order_datetime"] for o in orders), max(o["order_datetime"] for o in orders)
    lines = [
        "Rows:   " + ", ".join(f"{k} {len(v)}" for k, v in tables.items()),
        f"Period: {first} -> {last} (UTC)",
        "Orders: " + ", ".join(f"{k} {status[k]}" for k in ("pending", "paid", "shipped", "delivered", "cancelled")),
        f"Net item revenue (non-cancelled, EUR): {revenue / 100:,.2f}",
        f"With a coupon: {with_coupon / len(orders):.1%}   with a UTM: {with_utm / len(orders):.1%}",
        f"Returns: {len(tables['returns'])} (" + ", ".join(f"{k} {n}" for k, n in returns.most_common()) + ")",
        "Loyalty: " + ", ".join(f"{k} {n}" for k, n in Counter(c["loyalty_tier"] for c in tables["customers"]).items()),
    ]
    return "\n".join(lines)


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)
    # Traitement par lots : des centaines de milliers d'objets vivants et presque aucun cycle,
    # le ramasse-miettes cyclique ne ferait que reparcourir le graphe (temps divisé par 2 environ)
    gc.disable()
    profile = dict(PROFILES[args.profile])
    for key in ("customers", "orders", "products_per_collection"):
        if getattr(args, key):
            profile[key] = getattr(args, key)
    if min(profile.values()) < 1:
        raise SystemExit("Volumes must be positive.")
    end = parse_end(args.end)

    php = find_php(args.php)
    app = load_app_config(php)
    db_name = args.database or app.db["name"]
    connection = database.connect(app.db, db_name)
    if args.photos_only:
        products = [SimpleNamespace(**row) for row in database.load_products(connection)]
        connection.close()
        write_and_report_photos(products, args)
        return 0
    reference = database.load_reference(connection)
    launched = [c for c in reference["collections"] if c["launch_date"] <= end.date()]
    if not launched:
        raise SystemExit("No collection launched before --end: nothing to sell.")
    start = launched[0]["launch_date"]

    started = clock.perf_counter()
    rng = random.Random(args.seed)
    print(f"Generating {args.profile} profile {profile} from {start} to {end:%Y-%m-%d %H:%M} UTC, seed {args.seed}...")
    campaigns = build_campaigns(launched, start, end.date(), profile["orders"])
    products = build_catalog(rng, reference, campaigns, profile["products_per_collection"], profile["orders"], end)
    first_id = int(reference["max_customer_id"]) + 1
    world = Simulation(rng, app, reference, products, campaigns, start, end, profile["customers"], profile["orders"],
                       first_id).run()
    tables = to_tables(world, products, end, unusable_password_hash(php))
    print(summary(tables))
    print(f"Lost sales (empty basket: out of stock): {world.lost_sales}")

    violations = {k: n for k, n in validate.check(tables, reference, app, end).items() if n}
    if violations:
        print("\nChecks FAILED, nothing written:")
        for label, n in sorted(violations.items()):
            print(f"  FAIL  {label}  {n}")
        return 1
    print(f"All checks passed (schema, check_integrity rules, app rules) in {clock.perf_counter() - started:.1f}s.")

    if args.dry_run:
        print("Dry run: nothing written.")
        return 0
    if not args.yes:
        existing = database.count_rows(connection)
        print(f"\nDatabase '{db_name}' on {app.db.get('host')} currently holds: "
              + ", ".join(f"{k} {n}" for k, n in existing.items()))
        print("Re-run with --yes to DELETE them (admins and reference data are kept) and write the generated data.")
        return 2

    database.insert_all(connection, tables, wipe=True)
    connection.close()
    print(f"Written to '{db_name}' in {clock.perf_counter() - started:.1f}s.")

    if not args.no_images:
        write_and_report_photos(products, args)

    if args.no_check:
        return 0
    if db_name != app.db["name"]:
        print(f"check_integrity.php reads config/config.php ({app.db['name']}), not '{db_name}': skipped.")
        return 0
    result = subprocess.run([php, str(APP_ROOT / "scripts" / "check_integrity.php")], text=True, check=False)
    return result.returncode


if __name__ == "__main__":
    sys.exit(main())
