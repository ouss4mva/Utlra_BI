"""
Contrôle des lignes générées AVANT toute écriture en base, indépendamment de la simulation.

Trois familles de contrôles, chacun compte ses violations (0 partout = données acceptées) :
1. le schéma : clés uniques et étrangères, CHECK, longueurs, valeurs des ENUM ;
2. les 19 contrôles de scripts/check_integrity.php (Models/IntegrityCheck.php), recalculés ici ;
3. les règles de l'application : remise répartie au centime, frais de port, attribution UTM,
   fenêtre de retour, âge minimal, chronologie des dates, codes promo valables le jour de la commande.
"""
from __future__ import annotations

import re
from collections import Counter, defaultdict
from datetime import datetime, timedelta

from . import rules

UTM = re.compile(r"^[a-z0-9._-]{1,100}$")
POSTAL = re.compile(r"^[A-Za-z0-9][A-Za-z0-9 -]*$")
TRACKING = re.compile(r"^[A-Z0-9]{6,40}$")
ENUMS = {
    ("products", "gender"): {"women", "men", "unisex", "kids"},
    ("customers", "gender"): {"F", "M", "X", None},
    ("customers", "loyalty_tier"): {"standard", "silver", "gold"},
    ("orders", "status"): {"pending", "paid", "shipped", "delivered", "cancelled"},
    ("orders", "device"): {"desktop", "mobile", "tablet"},
    ("payments", "method"): {"card", "paypal", "bank_transfer", "cash_on_delivery"},
    ("payments", "status"): {"pending", "paid", "failed", "refunded"},
    ("shipments", "status"): {"preparing", "in_transit", "delivered", "lost"},
    ("returns", "reason"): {"size_too_small", "size_too_large", "defect", "not_as_described", "changed_mind", "other"},
    ("returns", "status"): {"requested", "approved", "received", "refunded", "rejected"},
}
LENGTHS = {
    ("products", "name"): 150, ("products", "slug"): 180, ("products", "material"): 100,
    ("product_variants", "sku"): 40, ("product_variants", "size"): 10, ("product_variants", "color"): 40,
    ("coupons", "code"): 30, ("customers", "first_name"): 60, ("customers", "last_name"): 60,
    ("customers", "email"): 150, ("customers", "phone"): 30, ("orders", "ship_address"): 255,
    ("orders", "ship_postal_code"): 20, ("shipments", "carrier"): 50, ("reviews", "comment"): 1000,
}


def check(tables: dict[str, list[dict]], reference: dict, app, end: datetime) -> dict[str, int]:
    v: Counter = Counter()


    def c(label: str, ok: bool) -> None:
        v[label] += not ok  # le libellé est enregistré même à 0, pour lister les contrôles passés

    def when(s: str | None) -> datetime | None:
        return datetime.fromisoformat(s) if s else None  # format "YYYY-MM-DD HH:MM:SS"
    cents = rules.to_cents
    T = tables
    by = lambda table, key: {r[key]: r for r in T[table]}  # noqa: E731
    products, variants, coupons = by("products", "product_id"), by("product_variants", "variant_id"), by("coupons", "coupon_id")
    customers, orders = by("customers", "customer_id"), by("orders", "order_id")
    items = by("order_items", "order_item_id")
    payments = {r["order_id"]: r for r in T["payments"]}
    shipments = {r["order_id"]: r for r in T["shipments"]}
    lines_of = defaultdict(list)
    for it in T["order_items"]:
        lines_of[it["order_id"]].append(it)
    countries = {r["country_id"]: r for r in reference["countries"]}
    cities = {r["city_id"]: r for r in reference["cities"]}
    currency_of_city = {cid: countries[city["country_id"]]["currency_code"] for cid, city in cities.items()}
    iso_of_city = {cid: countries[city["country_id"]]["iso_code"] for cid, city in cities.items()}
    category_ids = {r["category_id"] for r in reference["categories"] if r["parent_id"] is not None}
    collection_ids = {r["collection_id"] for r in reference["collections"]}
    prices = defaultdict(dict)
    for p in T["product_prices"]:
        prices[p["product_id"]][p["currency_code"]] = cents(p["price"])

    # ------------------------------------------------ 1. schéma
    for (table, column), allowed in ENUMS.items():
        for r in T[table]:
            c(f"schema: {table}.{column} outside its ENUM", r[column] in allowed)
    for (table, column), size in LENGTHS.items():
        for r in T[table]:
            c(f"schema: {table}.{column} longer than {size}", r[column] is None or len(r[column]) <= size)
    for table, key in (("products", "slug"), ("product_variants", "sku"), ("coupons", "code"), ("customers", "email")):
        dup = sum(n - 1 for n in Counter(r[key].lower() for r in T[table]).values())
        v[f"schema: duplicate {table}.{key}"] += dup
    v["schema: duplicate variant (product, size, colour)"] += sum(
        n - 1 for n in Counter((r["product_id"], r["size"], r["color"]) for r in T["product_variants"]).values())
    v["schema: duplicate review (customer, product)"] += sum(
        n - 1 for n in Counter((r["customer_id"], r["product_id"]) for r in T["reviews"]).values())
    v["schema: more than one payment or shipment per order"] += (len(T["payments"]) - len(payments)) + (
        len(T["shipments"]) - len(shipments))

    for r in T["products"]:
        c("fk: product category is not a sub-category", r["category_id"] in category_ids)
        c("fk: product collection unknown", r["collection_id"] in collection_ids)
        c("check: products.unit_cost_eur >= 0", cents(r["unit_cost_eur"]) >= 0)
    for r in T["product_prices"]:
        c("check: product_prices.price > 0", cents(r["price"]) > 0)
    for r in T["product_variants"]:
        c("fk: variant product unknown", r["product_id"] in products)
        c("check: stock_qty >= 0", r["stock_qty"] >= 0)
        c("rule: SKU in upper case", r["sku"] == r["sku"].upper())
    for r in T["coupons"]:
        pct = rules.to_cents(r["discount_percent"])
        c("check: coupon percent in ]0, 100]", 0 < pct <= 10000)
        c("check: coupon end_date >= start_date", not (r["start_date"] and r["end_date"]) or r["end_date"] >= r["start_date"])
        c("check: coupon max_uses > 0 and >= times_used",
          r["times_used"] >= 0 and (r["max_uses"] is None or r["max_uses"] >= max(1, r["times_used"])))
        c("rule: coupon code in upper case", r["code"] == r["code"].upper())
    for r in T["customers"]:
        c("fk: customer city unknown", r["city_id"] in cities)
        c("rule: generated customers have role 'customer'", r["role"] == "customer")
        c("rule: password hash is bcrypt", r["password_hash"].startswith("$2y$"))
        for k in ("first_utm_source", "first_utm_campaign"):
            c("rule: UTM cleaned (a-z 0-9 . - _)", r[k] is None or bool(UTM.match(r[k])))
        if r["birth_date"]:
            created, born = when(r["created_at"]).date(), datetime.strptime(r["birth_date"], "%Y-%m-%d").date()
            age = created.year - born.year - ((created.month, created.day) < (born.month, born.day))
            c("rule: customer at least 18 at registration", age >= 18)
    for r in T["orders"]:
        c("fk: order customer unknown", r["customer_id"] in customers)
        c("fk: order coupon unknown", r["coupon_id"] is None or r["coupon_id"] in coupons)
        c("fk: order city unknown", r["ship_city_id"] in cities)
        c("check: shipping_fee >= 0 and total >= 0", cents(r["shipping_fee"]) >= 0 and cents(r["total_amount"]) >= 0)
        c("check: postal code format", bool(POSTAL.match(r["ship_postal_code"])))
        for k in ("utm_source", "utm_medium", "utm_campaign"):
            c("rule: UTM cleaned (a-z 0-9 . - _)", r[k] is None or bool(UTM.match(r[k])))
    for r in T["order_items"]:
        c("fk: order line order unknown", r["order_id"] in orders)
        c("fk: order line variant unknown", r["variant_id"] in variants)
        q, up, disc = r["quantity"], cents(r["unit_price"]), cents(r["discount_amount"])
        c("check: quantity between 1 and 10", 1 <= q <= 10)
        c("check: 0 <= discount_amount <= quantity x unit_price", 0 <= disc <= q * up and up >= 0)
    for r in T["payments"]:
        c("check: paid_at only when paid or refunded", r["paid_at"] is None or r["status"] in ("paid", "refunded"))
        c("rule: paid or refunded payment has paid_at", r["status"] not in ("paid", "refunded") or r["paid_at"] is not None)
        c("rule: no PayPal outside its currencies (EUR, GBP, USD)",
          r["method"] != "paypal" or orders[r["order_id"]]["currency_code"] in ("EUR", "GBP", "USD"))
    for r in T["shipments"]:
        c("fk: shipment order unknown", r["order_id"] in orders)
        c("check: delivered_at >= shipped_at", r["delivered_at"] is None or (
            r["shipped_at"] is not None and r["delivered_at"] >= r["shipped_at"]))
        c("check: delivered_at only when delivered", r["delivered_at"] is None or r["status"] == "delivered")
        c("rule: tracking number 6 to 40 upper-case letters or digits", bool(TRACKING.match(r["tracking_number"] or "")))
        c("rule: carrier from shipping.carriers", r["carrier"] in app.carriers)
    for r in T["returns"]:
        c("fk: return line unknown", r["order_item_id"] in items)
        c("check: return quantity > 0 and refund >= 0", r["quantity"] > 0 and cents(r["refund_amount"]) >= 0)
        c("check: refunded_at only when refunded", r["refunded_at"] is None or r["status"] == "refunded")
        c("rule: refunded return has refunded_at", r["status"] != "refunded" or r["refunded_at"] is not None)
    for r in T["reviews"]:
        c("fk: review customer or product unknown", r["customer_id"] in customers and r["product_id"] in products)
        c("check: rating between 1 and 5", 1 <= r["rating"] <= 5)

    # ------------------------------------------------ 2. check_integrity.php
    for o in T["orders"]:
        oid, status = o["order_id"], o["status"]
        lines = lines_of[oid]
        net = sum(l["quantity"] * cents(l["unit_price"]) - cents(l["discount_amount"]) for l in lines)
        pay, ship = payments.get(oid), shipments.get(oid)
        c("Order total differs from its lines + shipping fee", cents(o["total_amount"]) == net + cents(o["shipping_fee"]))
        c("Paid, shipped or delivered order without a 'paid' payment",
          status not in ("paid", "shipped", "delivered") or (pay is not None and pay["status"] == "paid"))
        c("Shipped or delivered order without a shipment", status not in ("shipped", "delivered") or ship is not None)
        c("Order currency differs from the shipping country currency", o["currency_code"] == currency_of_city[o["ship_city_id"]])
        c("Order with a missing or zero fx_rate_to_eur", o["fx_rate_to_eur"] is not None and float(o["fx_rate_to_eur"]) > 0)
        c("Order without any line", bool(lines))
        c("Order without a payment", pay is not None)
        c("Payment amount differs from the order total", pay is None or pay["amount"] == o["total_amount"])
        c("Cancelled order whose payment is neither 'failed' nor 'refunded'",
          status != "cancelled" or (pay is not None and pay["status"] in ("failed", "refunded")))
        c("Delivered order whose shipment is not 'delivered'",
          status != "delivered" or (ship is not None and ship["status"] == "delivered" and ship["delivered_at"]))
    for it in T["order_items"]:
        c("Order line without unit_cost_eur (null or zero)", cents(it["unit_cost_eur"]) > 0)

    kept = [r for r in T["returns"] if r["status"] != "rejected"]
    qty_back, refund_back = Counter(), Counter()
    for r in kept:
        qty_back[r["order_item_id"]] += r["quantity"]
        refund_back[r["order_item_id"]] += cents(r["refund_amount"])
    for item_id, it in items.items():
        c("Order line with more returned (non-rejected) units than ordered", qty_back[item_id] <= it["quantity"])
        c("Order line with non-rejected refunds above its net amount",
          refund_back[item_id] <= it["quantity"] * cents(it["unit_price"]) - cents(it["discount_amount"]))
    for r in T["returns"]:
        order = orders[items[r["order_item_id"]]["order_id"]]
        c("Return on a line whose order is not delivered", order["status"] == "delivered")
        c("Received or refunded return on an order that is not delivered",
          r["status"] not in ("received", "refunded") or order["status"] == "delivered")
    used = Counter(o["coupon_id"] for o in T["orders"] if o["coupon_id"] and o["status"] != "cancelled")
    for cp in T["coupons"]:
        c("coupons.times_used differs from its non-cancelled orders", cp["times_used"] == used[cp["coupon_id"]])
    for p in T["products"]:
        c("Active product without its 4 prices (EUR, GBP, USD, MAD)",
          not p["is_active"] or all(prices[p["product_id"]].get(k, 0) > 0 for k in ("EUR", "GBP", "USD", "MAD")))
    received = defaultdict(list)  # (client, produit) -> dates de livraison
    for o in T["orders"]:
        if o["status"] == "delivered":
            for l in lines_of[o["order_id"]]:
                received[(o["customer_id"], variants[l["variant_id"]]["product_id"])].append(
                    when(shipments[o["order_id"]]["delivered_at"]))
    for rv in T["reviews"]:
        got = received.get((rv["customer_id"], rv["product_id"]), [])
        c("Review by a customer who never received the product", bool(got))
        c("rule: review written after the delivery", bool(got) and min(got) <= when(rv["created_at"]))

    # ------------------------------------------------ 3. règles de l'application
    for o in T["orders"]:
        lines = lines_of[o["order_id"]]
        totals = [l["quantity"] * cents(l["unit_price"]) for l in lines]
        subtotal, discounts = sum(totals), [cents(l["discount_amount"]) for l in lines]
        coupon = coupons.get(o["coupon_id"]) if o["coupon_id"] else None
        expected = rules.coupon_discount(subtotal, coupon["discount_percent"]) if coupon else 0
        c("rule: coupon discount = Money::percent of the subtotal", sum(discounts) == expected)
        c("rule: discount split by DiscountAllocator", discounts == rules.allocate(totals, expected))
        c("rule: shipping fee from ShippingService", cents(o["shipping_fee"]) == rules.shipping_fee(
            app.shipping_rates, app.free_from, iso_of_city[o["ship_city_id"]], subtotal - expected))
        c("rule: at most 20 lines per order", len(lines) <= 20)
        c("rule: one line per variant", len({l["variant_id"] for l in lines}) == len(lines))
        placed = when(o["order_datetime"])
        if coupon:
            day = placed.date().isoformat()
            c("rule: coupon valid on the order date", (coupon["start_date"] is None or coupon["start_date"] <= day)
              and (coupon["end_date"] is None or day <= coupon["end_date"]))
            c("rule: order with a campaign coupon keeps a UTM (CheckoutService::attribution)",
              not coupon["utm_campaign"] or o["utm_source"] is not None)
        customer = customers[o["customer_id"]]
        c("rule: order placed after the customer registered", placed >= when(customer["created_at"]))
        pay, ship = payments[o["order_id"]], shipments.get(o["order_id"])
        if pay["paid_at"]:
            c("rule: paid after the order was placed", when(pay["paid_at"]) >= placed)
        if ship:
            c("rule: shipped after payment (cash on delivery included)",
              pay["paid_at"] is not None and when(ship["shipped_at"]) >= when(pay["paid_at"]))
        for l in lines:
            variant = variants[l["variant_id"]]
            c("rule: product created before it was sold",
              when(products[variant["product_id"]]["created_at"]) <= placed)
    window = timedelta(days=app.return_window_days)
    for r in T["returns"]:
        order = orders[items[r["order_item_id"]]["order_id"]]
        delivered = when(shipments[order["order_id"]]["delivered_at"])
        asked = when(r["requested_at"])
        c("rule: return asked within the return window", delivered <= asked <= delivered + window)
    for table, rows in T.items():
        for r in rows:
            for k, value in r.items():
                if k.endswith("_at") or k == "order_datetime":
                    c("rule: no date after the end of the period", value is None or when(value) <= end)
            if "created_at" in r and "updated_at" in r:
                c("rule: updated_at >= created_at", when(r["updated_at"]) >= when(r["created_at"]))
    return dict(v)
