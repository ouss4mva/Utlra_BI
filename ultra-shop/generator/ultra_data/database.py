"""
Accès MySQL / MariaDB (PyMySQL) : lecture des données de référence, effacement et insertion.

Toutes les requêtes sont préparées (paramètres %s) ; la session est en UTC comme celle de l'application.
"""
from __future__ import annotations

from collections.abc import Iterable, Sequence

import pymysql

# Tables vidées avant la génération, dans l'ordre des clés étrangères (enfants d'abord).
# Restent intactes : currencies, countries, cities, categories, collections et les comptes admin.
WIPE_STATEMENTS = [
    "DELETE FROM reviews",
    "DELETE FROM returns",
    "DELETE FROM shipments",
    "DELETE FROM payments",
    "DELETE FROM order_items",
    "DELETE FROM orders",
    "DELETE FROM coupons",
    "DELETE FROM product_variants",
    "DELETE FROM product_prices",
    "DELETE FROM products",
    "DELETE FROM customers WHERE role <> 'admin'",
]

# Ordre d'insertion : chaque table ne référence que des tables déjà remplies.
INSERT_ORDER = [
    "products", "product_prices", "product_variants", "coupons", "customers",
    "orders", "order_items", "payments", "shipments", "returns", "reviews",
]

AUTO_INCREMENT_TABLES = [
    "products", "product_variants", "coupons", "customers", "orders",
    "order_items", "payments", "shipments", "returns", "reviews",
]


def connect(db: dict, database: str | None = None) -> pymysql.connections.Connection:
    connection = pymysql.connect(
        host=db.get("host", "127.0.0.1"),
        port=int(db.get("port", 3306)),
        user=db.get("user", "root"),
        password=db.get("password", "") or "",
        database=database or db["name"],
        charset="utf8mb4",
        autocommit=False,
    )
    with connection.cursor() as cursor:
        cursor.execute("SET time_zone = '+00:00'")
    return connection


def _rows(connection, sql: str, params: Sequence = ()) -> list[dict]:
    with connection.cursor(pymysql.cursors.DictCursor) as cursor:
        cursor.execute(sql, params)
        return list(cursor.fetchall())


def load_reference(connection) -> dict:
    """Données de référence (database/ultra_reference_data.sql), indispensables au générateur."""
    reference = {
        "currencies": _rows(connection, "SELECT currency_code, rate_to_eur FROM currencies"),
        "countries": _rows(connection, "SELECT country_id, iso_code, name, currency_code FROM countries"),
        "cities": _rows(connection, "SELECT city_id, country_id, name FROM cities ORDER BY city_id"),
        "categories": _rows(connection, "SELECT category_id, parent_id, name, slug FROM categories"),
        "collections": _rows(connection,
                             "SELECT collection_id, name, season, season_year, launch_date FROM collections "
                             "ORDER BY launch_date"),
        "admin_ids": [r["customer_id"] for r in _rows(connection,
                                                      "SELECT customer_id FROM customers WHERE role = 'admin'")],
        "max_customer_id": _rows(connection, "SELECT COALESCE(MAX(customer_id), 0) AS m FROM customers "
                                             "WHERE role = 'admin'")[0]["m"],
    }
    missing = [name for name in ("currencies", "countries", "cities", "categories", "collections") if not reference[name]]
    if missing:
        raise SystemExit("Reference data missing (" + ", ".join(missing) + "): "
                         "load database/ultra_reference_data.sql first.")
    return reference


def load_products(connection) -> list[dict]:
    """Produits déjà en base, avec le slug de leur sous-catégorie (pour --photos-only)."""
    return _rows(connection, "SELECT p.slug, p.name, c.slug AS subcategory FROM products p "
                             "JOIN categories c ON c.category_id = p.category_id ORDER BY p.product_id")


def count_rows(connection) -> dict[str, int]:
    """Nombre de lignes de chaque table qui sera vidée (affiché avant confirmation)."""
    counts = {}
    for table in ["customers", "products", "orders", "returns", "reviews", "coupons"]:
        where = " WHERE role <> 'admin'" if table == "customers" else ""
        counts[table] = _rows(connection, f"SELECT COUNT(*) AS n FROM {table}{where}")[0]["n"]
    return counts


def insert_all(connection, tables: dict[str, list[dict]], wipe: bool, batch_size: int = 1000) -> None:
    """Efface (si demandé) puis insère toutes les tables, dans UNE transaction : tout ou rien."""
    try:
        with connection.cursor() as cursor:
            if wipe:
                for statement in WIPE_STATEMENTS:
                    cursor.execute(statement)
            for table in INSERT_ORDER:
                rows = tables.get(table) or []
                if not rows:
                    continue
                columns = list(rows[0].keys())
                sql = (f"INSERT INTO {table} ({', '.join(columns)}) "
                       f"VALUES ({', '.join(['%s'] * len(columns))})")
                for start in range(0, len(rows), batch_size):
                    chunk: Iterable = (tuple(r[c] for c in columns) for r in rows[start:start + batch_size])
                    cursor.executemany(sql, list(chunk))
        connection.commit()
    except Exception:
        connection.rollback()
        raise
    # Compteurs AUTO_INCREMENT ramenés juste après le plus grand identifiant (hors transaction : DDL)
    with connection.cursor() as cursor:
        for table in AUTO_INCREMENT_TABLES:
            cursor.execute(f"ALTER TABLE {table} AUTO_INCREMENT = 1")
    connection.commit()
