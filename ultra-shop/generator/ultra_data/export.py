"""
Passage du monde simulé aux lignes des tables de ultra_oltp (colonnes exactes du schéma).

Montants : texte décimal ("49.99") tiré des centimes ; dates : "AAAA-MM-JJ HH:MM:SS" en UTC.
updated_at reçoit la date de la dernière modification simulée : le filigrane de l'ETL a un sens
dès le premier chargement (created_at <= updated_at <= fin de la période).
"""
from __future__ import annotations

import subprocess
from datetime import date, datetime

from .catalog import Product
from .rules import from_cents
from .simulation import World


def dt(value: datetime | None) -> str | None:
    return value.strftime("%Y-%m-%d %H:%M:%S") if value else None


def d(value: date | None) -> str | None:
    return value.isoformat() if value else None


def unusable_password_hash(php: str) -> str:
    """
    Hash bcrypt d'un secret aléatoire aussitôt oublié : aucun client généré n'a de mot de passe connu
    (pas de mot de passe par défaut). Calculé par password_hash de PHP, comme à l'inscription.
    """
    code = "echo password_hash(bin2hex(random_bytes(32)), PASSWORD_BCRYPT);"
    result = subprocess.run([php, "-r", code], capture_output=True, text=True, check=True)
    value = result.stdout.strip()
    if not value.startswith("$2y$"):
        raise SystemExit("PHP did not return a bcrypt hash.")
    return value


def to_tables(world: World, products: list[Product], end: datetime, password_hash: str) -> dict[str, list[dict]]:
    tables: dict[str, list[dict]] = {name: [] for name in (
        "products", "product_prices", "product_variants", "coupons", "customers", "orders", "order_items",
        "payments", "shipments", "returns", "reviews")}

    for p in products:
        changed = max(x for x in (p.created_at, p.activated_at, p.deactivated_at) if x and x <= end)
        tables["products"].append({
            "product_id": p.product_id, "category_id": p.category_id, "collection_id": p.collection_id,
            "name": p.name, "slug": p.slug, "description": p.description, "gender": p.gender,
            "material": p.material, "unit_cost_eur": from_cents(p.unit_cost), "image_url": None,
            "is_active": 0 if p.deactivated_at else 1, "created_at": dt(p.created_at), "updated_at": dt(changed),
        })
        current = [prices for effective, prices in p.prices if effective <= end][-1]
        for currency in ("EUR", "GBP", "USD", "MAD"):
            tables["product_prices"].append({"product_id": p.product_id, "currency_code": currency,
                                             "price": from_cents(current[currency])})
        for v in p.variants:
            tables["product_variants"].append({
                "variant_id": v.variant_id, "product_id": v.product_id, "sku": v.sku, "size": v.size,
                "color": v.color, "stock_qty": v.stock, "is_active": 1 if v.is_active else 0,
                "created_at": dt(v.created_at), "updated_at": dt(v.updated_at),
            })

    for c in sorted(world.coupons.values(), key=lambda c: c["coupon_id"]):
        tables["coupons"].append({
            "coupon_id": c["coupon_id"], "code": c["code"], "discount_percent": c["discount_percent"],
            "start_date": c["start_date"], "end_date": c["end_date"], "max_uses": c["max_uses"],
            "times_used": c["times_used"], "utm_campaign": c["utm_campaign"], "is_active": 1 if c["is_active"] else 0,
            "updated_at": dt(c["updated_at"]),
        })

    for c in world.customers:
        changed = max(x for x in (c.created_at, c.moved_at, c.tier_changed_at) if x)
        tables["customers"].append({
            "customer_id": c.customer_id, "city_id": c.city_id, "first_name": c.first_name, "last_name": c.last_name,
            "email": c.email, "password_hash": password_hash, "role": "customer", "phone": c.phone,
            "gender": c.gender, "birth_date": d(c.birth_date), "loyalty_tier": c.tier,
            "marketing_opt_in": 1 if c.marketing_opt_in else 0,
            "first_utm_source": (c.first_utm or {}).get("source"),
            "first_utm_campaign": (c.first_utm or {}).get("campaign"),
            "created_at": dt(c.created_at), "updated_at": dt(changed),
        })

    shipment_id = 0
    for o in world.orders:
        tables["orders"].append({
            "order_id": o.order_id, "customer_id": o.customer.customer_id,
            "coupon_id": o.coupon["coupon_id"] if o.coupon else None, "ship_city_id": o.ship_city_id,
            "currency_code": o.currency, "order_datetime": dt(o.placed_at), "status": o.status,
            "fx_rate_to_eur": o.fx, "device": o.device, "utm_source": o.utm["source"],
            "utm_medium": o.utm["medium"], "utm_campaign": o.utm["campaign"], "ship_address": o.address,
            "ship_postal_code": o.postal_code, "shipping_fee": from_cents(o.shipping_fee),
            "total_amount": from_cents(o.total), "created_at": dt(o.placed_at), "updated_at": dt(o.updated_at),
        })
        for line in o.lines:
            tables["order_items"].append({
                "order_item_id": line.item_id, "order_id": o.order_id, "variant_id": line.variant.variant_id,
                "quantity": line.quantity, "unit_price": from_cents(line.unit_price),
                "discount_amount": from_cents(line.discount), "unit_cost_eur": from_cents(line.unit_cost),
                "created_at": dt(o.placed_at), "updated_at": dt(o.placed_at),
            })
        tables["payments"].append({
            "payment_id": o.order_id, "order_id": o.order_id, "method": o.method, "status": o.payment_status,
            "amount": from_cents(o.total), "paid_at": dt(o.paid_at), "created_at": dt(o.placed_at),
            "updated_at": dt(o.payment_updated_at),
        })
        if o.shipment:
            shipment_id += 1
            s = o.shipment
            tables["shipments"].append({
                "shipment_id": shipment_id, "order_id": o.order_id, "carrier": s["carrier"],
                "tracking_number": s["tracking"], "status": s["status"], "shipped_at": dt(s["shipped_at"]),
                "delivered_at": dt(s["delivered_at"]), "updated_at": dt(s["updated_at"]),
            })

    for r in world.returns:
        tables["returns"].append({
            "return_id": r.return_id, "order_item_id": r.line.item_id, "quantity": r.quantity, "reason": r.reason,
            "status": r.status, "refund_amount": from_cents(r.refund), "requested_at": dt(r.requested_at),
            "refunded_at": dt(r.refunded_at), "updated_at": dt(r.updated_at),
        })
    for rv in world.reviews:
        tables["reviews"].append({
            "review_id": rv.review_id, "customer_id": rv.customer.customer_id, "product_id": rv.product.product_id,
            "rating": rv.rating, "comment": rv.comment, "created_at": dt(rv.created_at),
            "updated_at": dt(rv.updated_at),
        })
    return tables
