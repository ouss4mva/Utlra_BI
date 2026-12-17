"""
Simulation chronologique de la boutique, événement par événement (file de priorité sur la date).

Chaque commande suit exactement les transitions de l'application :
  pending -> paid -> shipped -> delivered, ou -> cancelled (paiement failed si non payé, refunded si payé)
et chaque effet de bord est appliqué au bon moment : stock décrémenté à la commande, rendu à
l'annulation et à la réception d'un retour (sauf défaut) ; times_used du code +1 à la commande,
-1 à l'annulation. Un événement postérieur à la fin de la période n'a pas lieu : les commandes
récentes restent donc en cours (pending, paid, shipped), comme dans une vraie base.
"""
from __future__ import annotations

import bisect
import heapq
import itertools
import math
import random
from dataclasses import dataclass, field
from datetime import date, datetime, time, timedelta

from . import rules
from .catalog import LETTERS, ONE_SIZE, Product, Variant
from .people import Customer, address_for, make_customer, maybe_move
from .settings import AppConfig
from .timeline import (Campaign, acquisition_factor, business_time, demand_factor, device_for, fx_paths,
                       local_time, visit_utm)

PAYMENT_MIX = {  # par pays de livraison
    "FR": {"card": 55, "paypal": 25, "bank_transfer": 12, "cash_on_delivery": 8},
    "DE": {"card": 32, "paypal": 42, "bank_transfer": 20, "cash_on_delivery": 6},
    "ES": {"card": 50, "paypal": 25, "bank_transfer": 10, "cash_on_delivery": 15},
    "GB": {"card": 68, "paypal": 27, "bank_transfer": 5, "cash_on_delivery": 0},
    "US": {"card": 72, "paypal": 26, "bank_transfer": 2, "cash_on_delivery": 0},
    # Maroc (MAD) : PayPal n'accepte pas le dirham ; le paiement à la livraison domine
    "MA": {"card": 30, "paypal": 0, "bank_transfer": 12, "cash_on_delivery": 58},
}
CARRIERS = {
    "FR": {"Colissimo": 60, "DHL": 20, "UPS": 20}, "DE": {"DHL": 75, "UPS": 25},
    "ES": {"DHL": 40, "UPS": 35, "FedEx": 25}, "GB": {"Royal Mail": 70, "DHL": 20, "UPS": 10},
    "US": {"UPS": 50, "FedEx": 50}, "MA": {"Amana": 65, "DHL": 35},
}
RETURN_RATE = {"jeans": .14, "trousers": .11, "skirts": .10, "shirts": .08, "knitwear": .08, "t-shirts": .06,
               "jackets": .09, "coats": .10, "sneakers": .12, "bags": .03, "hats": .03}
COUNTRY_RETURNS = {"DE": 1.5, "US": 1.1}
GENDER_AFFINITY = {
    "F": {"women": 1.0, "unisex": .5, "men": .12, "kids": .18},
    "M": {"men": 1.0, "unisex": .5, "women": .1, "kids": .15},
    None: {"women": .6, "men": .6, "unisex": .8, "kids": .15},
}
SILVER_EUR, GOLD_EUR = 60_000, 200_000  # seuils de fidélité, centimes EUR (commandes livrées, hors frais)
COMMENTS = {
    5: ["Perfect fit and lovely fabric.", "Exactly as pictured, I love it.", "Great quality, I already want another colour.",
        "My new favourite. Fast delivery too.", "Beautifully made, worth the price."],
    4: ["Very nice, runs slightly large.", "Good quality for the price.", "Comfortable, the colour is a bit darker than online.",
        "Nice cut, I would buy again.", "Happy with it overall."],
    3: ["Fine, but nothing special.", "The fit is a bit off for me.", "Decent, the fabric is thinner than expected.",
        "OK for everyday wear."],
    2: ["Disappointed with the quality.", "Did not fit as described.", "The seams came loose after two washes."],
    1: ["Arrived damaged.", "Poor quality, I sent it back.", "Not as described at all."],
}


@dataclass
class Line:
    item_id: int
    variant: Variant
    product: Product
    quantity: int
    unit_price: int
    unit_cost: int
    size_offset: int          # taille commandée - taille du client (retours « too small / too large »)
    discount: int = 0
    returned: int = 0         # quantité des retours non rejetés
    refunded: int = 0         # remboursements des retours non rejetés (centimes)


@dataclass
class Order:
    order_id: int
    customer: Customer
    placed_at: datetime
    currency: str
    fx: str
    ship_city_id: int
    ship_iso: str
    address: str
    postal_code: str
    device: str
    utm: dict
    lines: list[Line]
    coupon: dict | None
    shipping_fee: int
    total: int
    method: str
    status: str = "pending"
    updated_at: datetime | None = None
    payment_status: str = "pending"
    paid_at: datetime | None = None
    payment_updated_at: datetime | None = None
    shipment: dict | None = None


@dataclass
class Return:
    return_id: int
    line: Line
    order: Order
    quantity: int
    reason: str
    refund: int
    requested_at: datetime
    status: str = "requested"
    refunded_at: datetime | None = None
    updated_at: datetime | None = None


@dataclass
class Review:
    review_id: int
    customer: Customer
    product: Product
    rating: int
    comment: str | None
    created_at: datetime
    updated_at: datetime


@dataclass
class World:
    customers: list[Customer] = field(default_factory=list)
    orders: list[Order] = field(default_factory=list)
    returns: list[Return] = field(default_factory=list)
    reviews: list[Review] = field(default_factory=list)
    coupons: dict[str, dict] = field(default_factory=dict)
    lost_sales: int = 0


def poisson(rng: random.Random, lam: float) -> int:
    if lam <= 0:
        return 0
    if lam > 30:
        return max(0, round(rng.gauss(lam, math.sqrt(lam))))
    limit, k, p = math.exp(-lam), 0, 1.0
    while True:
        p *= rng.random()
        if p <= limit:
            return k
        k += 1


def tracking_number(rng: random.Random, carrier: str) -> str:
    """Numéro de suivi au format du transporteur (6 à 40 lettres ou chiffres, majuscules)."""
    digits = lambda n: "".join(rng.choice("0123456789") for _ in range(n))
    alnum = lambda n: "".join(rng.choice("ABCDEFGHJKLMNPRSTUVWXYZ0123456789") for _ in range(n))
    return {
        "Colissimo": lambda: "6A" + digits(11),
        "DHL": lambda: digits(10),
        "UPS": lambda: "1Z" + alnum(6) + digits(10),
        "Royal Mail": lambda: alnum(2).replace("0", "A") + digits(9) + "GB",
        "Amana": lambda: "CC" + digits(9) + "MA",
        "FedEx": lambda: digits(12),
    }.get(carrier, lambda: alnum(12))()


class Simulation:
    def __init__(self, rng: random.Random, app: AppConfig, reference: dict, products: list[Product],
                 campaigns: list[Campaign], start: date, end: datetime, customers_target: int, orders_target: int,
                 first_customer_id: int):
        self.rng, self.app, self.reference = rng, app, reference
        self.products, self.campaigns = products, campaigns
        self.start, self.end = start, end
        self.customers_target, self.orders_target = customers_target, orders_target
        self.next_customer_id = first_customer_id
        self.world = World()
        self.events: list = []
        self.seq = itertools.count()
        self.ids = {k: itertools.count(1) for k in ("order", "item", "return", "review")}
        self.countries = {c["country_id"]: c["iso_code"] for c in reference["countries"]}
        self.currency_of = {c["iso_code"]: c["currency_code"] for c in reference["countries"]}
        self.cities = [c for c in reference["cities"] if self.countries[c["country_id"]] in app.shipping_rates]
        self.city_by_id = {c["city_id"]: c for c in reference["cities"]}
        self.fx = fx_paths(rng, reference["currencies"], start, end.date())
        self.variant_index = {(v.product_id, v.size, v.color): v for p in products for v in p.variants}
        self.reviewed: set[tuple[int, int]] = set()
        self.emails: set[str] = set()
        self.first_orders_by_day: dict[date, int] = {}
        self.cum_propensity: list[float] = []
        self.weight_cache: dict = {}
        self._init_coupons()

    # ------------------------------------------------------------ outils

    def push(self, when: datetime, kind: str, *payload) -> None:
        """Programme un événement ; au-delà de la fin de la période, il n'a jamais lieu."""
        if when <= self.end:
            heapq.heappush(self.events, (when, next(self.seq), kind, payload))

    def fx_on(self, currency: str, day: date) -> str:
        """Taux du jour, borné à la période (une commande peut tomber la veille du début en UTC)."""
        day = min(max(day, self.start), self.end.date())
        return self.fx[currency][day]

    def _init_coupons(self) -> None:
        ordered = sorted(self.campaigns, key=lambda c: (c.code != "WELCOME10", c.code != "AW26LAUNCH", c.created_at))
        for coupon_id, c in enumerate(ordered, start=1):
            self.world.coupons[c.code] = {
                "coupon_id": coupon_id, "code": c.code, "discount_percent": c.percent,
                "start_date": c.start.isoformat() if c.start else None,
                "end_date": c.end.isoformat() if c.end else None,
                "max_uses": c.max_uses, "times_used": 0, "utm_campaign": c.name,
                "is_active": True, "updated_at": min(c.created_at, self.end), "campaign": c,
            }
            if c.deactivated_at:
                self.push(c.deactivated_at, "deactivate_coupon", c.code)

    # ------------------------------------------------------------ boucle principale

    def run(self) -> World:
        days = (self.end.date() - self.start).days + 1
        calendar = [self.start + timedelta(days=i) for i in range(days)]
        collections = self.reference["collections"]
        demand = [demand_factor(d, self.start, self.end.date(), collections, self.campaigns) for d in calendar]
        front = [1.5 - 0.7 * i / max(1, days - 1) for i in range(days)]
        acquisition = [demand[i] * front[i] * acquisition_factor(d, self.campaigns) for i, d in enumerate(calendar)]
        orders_per_unit = self.orders_target / sum(demand)
        regs_per_unit = self.customers_target / sum(acquisition)
        backlog = 0.0

        for i, day in enumerate(calendar):
            # Inscriptions du jour (et première commande éventuelle)
            for _ in range(poisson(self.rng, acquisition[i] * regs_per_unit)):
                self.register(day)
            # Clients qui reviennent : la demande du jour moins les premières commandes déjà prévues
            wanted = poisson(self.rng, demand[i] * orders_per_unit) - self.first_orders_by_day.get(day, 0)
            wanted = max(0, wanted) + int(backlog)
            served = 0
            for _ in range(wanted):
                customer = self.pick_returning(day)
                if customer is None:
                    continue
                when = local_time(self.rng, day, customer.iso, customer.city)
                if when <= customer.created_at:
                    continue
                customer.last_order_at = when  # réservé : évite deux commandes le même jour
                self.push(when, "order", customer, False)
                served += 1
            backlog = min(3 * demand[i] * orders_per_unit, max(0.0, wanted - served))
            # Événements jusqu'à la fin du jour
            self.process_until(datetime.combine(day + timedelta(days=1), time(0)))
        self.process_until(self.end + timedelta(seconds=1))
        self.finish()
        return self.world

    def process_until(self, limit: datetime) -> None:
        while self.events and self.events[0][0] < limit:
            when, _, kind, payload = heapq.heappop(self.events)
            getattr(self, f"on_{kind}")(when, *payload)

    # ------------------------------------------------------------ clients

    def register(self, day: date) -> None:
        when = datetime.combine(day, time(0)) + timedelta(seconds=self.rng.randrange(86400))
        if when > self.end:
            return
        utm = visit_utm(self.rng, day, self.start, self.end.date(), self.campaigns, opted_in=False, registration=True)
        customer = make_customer(self.rng, self.next_customer_id, when, self.cities, self.countries, self.emails,
                                 utm, self.end)
        self.next_customer_id += 1
        maybe_move(self.rng, customer, self.cities, self.countries, self.end)
        self.world.customers.append(customer)
        total = self.cum_propensity[-1] if self.cum_propensity else 0.0
        self.cum_propensity.append(total + customer.propensity)

        r = self.rng.random()
        if r < 0.62:      # première commande dans la même visite que l'inscription
            first = when + timedelta(minutes=self.rng.uniform(3, 40))
            same_session = True
        elif r < 0.80:    # première commande quelques jours plus tard
            first = local_time(self.rng, day + timedelta(days=self.rng.randint(1, 14)), customer.iso, customer.city)
            first = max(first, when + timedelta(hours=1))
            same_session = False
        else:             # inscrit qui n'achète jamais
            return
        first = first.replace(microsecond=0)
        if first <= self.end:
            self.first_orders_by_day[first.date()] = self.first_orders_by_day.get(first.date(), 0) + 1
            customer.last_order_at = first
            self.push(first, "order", customer, same_session)

    def pick_returning(self, day: date) -> Customer | None:
        """Client existant, tiré selon son appétence ; ni parti, ni venu commander il y a moins de 3 semaines."""
        start_of_day = datetime.combine(day, time(0))
        k = self._registered_before(start_of_day - timedelta(days=1))
        if k == 0:
            return None
        for _ in range(25):
            idx = bisect.bisect_right(self.cum_propensity, self.rng.random() * self.cum_propensity[k - 1], 0, k)
            c = self.world.customers[min(idx, k - 1)]
            if start_of_day > c.churn_at:
                continue
            since = (start_of_day - c.last_order_at).days if c.last_order_at else 999
            if since < 21 or self.rng.random() > min(1.0, since / 45):
                continue
            return c
        return None

    def _registered_before(self, when: datetime) -> int:
        customers = self.world.customers
        lo, hi = 0, len(customers)
        while lo < hi:
            mid = (lo + hi) // 2
            if customers[mid].created_at < when:
                lo = mid + 1
            else:
                hi = mid
        return lo

    # ------------------------------------------------------------ commande

    def on_order(self, when: datetime, customer: Customer, same_session: bool) -> None:
        rng, day = self.rng, when.date()
        first_order = not customer.orders

        # Destination : le client (à son adresse du moment), parfois un proche dans le pays, rarement à l'étranger
        r = rng.random()
        if r < 0.96:
            city_id, address, postal = customer.ship_to(when)
        else:
            same_country = r < 0.99
            options = [c for c in self.cities
                       if (self.countries[c["country_id"]] == customer.iso) == same_country
                       and c["city_id"] != customer.city_id] or self.cities
            city = rng.choice(options)
            city_id = city["city_id"]
            address, postal = address_for(rng, self.countries[city["country_id"]], city["name"])
        city = self.city_by_id[city_id]
        ship_iso = self.countries[city["country_id"]]
        currency = self.currency_of[ship_iso]

        lines = self.basket(customer, when, currency)
        if not lines:
            self.world.lost_sales += 1
            return

        visit = customer.first_utm if same_session else visit_utm(
            rng, day, self.start, self.end.date(), self.campaigns, opted_in=customer.marketing_opt_in,
            registration=False)
        coupon = self.choose_coupon(visit, day, first_order)

        subtotal = sum(l.quantity * l.unit_price for l in lines)
        discount = rules.coupon_discount(subtotal, coupon["discount_percent"]) if coupon else 0
        for line, share in zip(lines, rules.allocate([l.quantity * l.unit_price for l in lines], discount)):
            line.discount = share
        fee = rules.shipping_fee(self.app.shipping_rates, self.app.free_from, ship_iso, subtotal - discount)
        total = subtotal - discount + fee
        utm = rules.attribution(visit, coupon["utm_campaign"] if coupon else None)
        utm = {k: rules.clean_utm(v) for k, v in utm.items()}

        order = Order(
            order_id=next(self.ids["order"]), customer=customer, placed_at=when, currency=currency,
            fx=self.fx_on(currency, day), ship_city_id=city_id, ship_iso=ship_iso, address=address[:255],
            postal_code=postal.upper()[:20], device=device_for(rng, visit, day, self.start, self.end.date()),
            utm=utm, lines=lines, coupon=coupon, shipping_fee=fee, total=total,
            method=rng.choices(list(PAYMENT_MIX[ship_iso]), weights=list(PAYMENT_MIX[ship_iso].values()))[0],
            updated_at=when, payment_updated_at=when,
        )
        for line in lines:  # stock décrémenté (jamais sous zéro : le panier a vérifié)
            line.variant.stock -= line.quantity
            line.variant.updated_at = when
            if line.variant.stock == 0:
                self.maybe_restock(line.variant, line.product, when)
        if coupon:
            coupon["times_used"] += 1
            coupon["updated_at"] = when
        customer.orders.append(order.order_id)
        customer.last_order_at = when
        self.world.orders.append(order)
        self.schedule_payment(order)

    def basket(self, customer: Customer, when: datetime, currency: str) -> list[Line]:
        rng = self.rng
        products, cumulative = self.weights_for(when.date(), customer.gender if customer.gender in ("F", "M") else None)
        if not products:
            return []
        lines: dict[int, Line] = {}
        wanted = rng.choices([1, 2, 3, 4, 5], weights=[52, 28, 12, 6, 2])[0]
        attempts = 0
        while len(lines) < wanted and attempts < wanted * 3:  # article indisponible : le client en choisit un autre
            attempts += 1
            product = products[bisect.bisect_right(cumulative, rng.random() * cumulative[-1])]
            if not product.is_active_at(when):
                continue
            size, offset = self.pick_size(customer, product)
            colors = sorted({v.color for v in product.variants})
            color = rng.choice(colors)
            quantity = rng.choices([1, 2, 3], weights=[86, 11, 3])[0]
            variant = self.variant_index.get((product.product_id, size, color))
            if not self.sellable(variant, when, quantity):
                color = rng.choice(colors)  # autre coloris dans la même taille
                variant = self.variant_index.get((product.product_id, size, color))
            if not self.sellable(variant, when, 1):
                continue
            quantity = min(quantity, variant.stock)
            if variant.variant_id in lines:  # une ligne par variante : le panier additionne
                line = lines[variant.variant_id]
                line.quantity = min(10, line.quantity + quantity, variant.stock)
                continue
            if len(lines) >= 20:
                break
            lines[variant.variant_id] = Line(
                item_id=0, variant=variant, product=product, quantity=quantity,
                unit_price=product.price_at(when, currency), unit_cost=product.unit_cost, size_offset=offset)
        result = list(lines.values())
        for line in result:
            line.item_id = next(self.ids["item"])
        return result

    @staticmethod
    def sellable(variant: Variant | None, when: datetime, quantity: int) -> bool:
        if variant is None or variant.stock < quantity:
            return False
        return variant.is_active or (variant.deactivated_at is not None and when < variant.deactivated_at)

    def pick_size(self, customer: Customer, product: Product) -> tuple[str, int]:
        """Taille commandée : celle du client le plus souvent, parfois une de moins ou de plus."""
        sizes = sorted({v.size for v in product.variants}, key=lambda s: (LETTERS.index(s) if s in LETTERS else 99, s))
        if sizes == [ONE_SIZE]:
            return ONE_SIZE, 0
        offset = self.rng.choices([0, -1, 1], weights=[82, 9, 9])[0]
        if product.gender == "kids":
            return self.rng.choice(sizes), 0
        if sizes[0] in LETTERS:
            wanted = max(0, min(5, customer.letter_size + offset))
            ranks = [LETTERS.index(s) for s in sizes]
            chosen = min(ranks, key=lambda r: abs(r - wanted))
            return LETTERS[chosen], chosen - customer.letter_size
        numbers = [int(s) for s in sizes]
        wanted = customer.shoe_size + offset
        chosen = min(numbers, key=lambda n: abs(n - wanted))
        return str(chosen), max(-1, min(1, chosen - customer.shoe_size))

    def weights_for(self, day: date, gender: str | None) -> tuple[list[Product], list[float]]:
        """Produits en vente ce jour et poids cumulés (popularité, saison, nouveauté, démarque, genre)."""
        key = (day, gender)
        if key in self.weight_cache:
            return self.weight_cache[key]
        noon = datetime.combine(day, time(12))
        spring = 3 <= day.month <= 8
        affinity = GENDER_AFFINITY[gender]
        products, cumulative, total = [], [], 0.0
        for p in self.products:
            if not p.is_active_at(noon):
                continue
            age = (day - p.launch).days
            newness = 2.0 if age < 30 else 1.5 if age < 90 else 1.0 if age < 180 else 0.7 if age < 365 else 0.45
            season = 1.0 if p.subcategory in ("bags", "hats", "sneakers") else (
                1.3 if (p.season == "SS") == spring else 0.6)
            markdown = 1.0
            if p.markdown_at and p.markdown_at <= noon:
                markdown = 2.0 if (noon - p.markdown_at).days < 60 else 1.2
            total += p.popularity * newness * season * markdown * affinity[p.gender]
            products.append(p)
            cumulative.append(total)
        if len(self.weight_cache) > 4000:
            self.weight_cache.clear()
        self.weight_cache[key] = (products, cumulative)
        return products, cumulative

    def choose_coupon(self, visit: dict | None, day: date, first_order: bool) -> dict | None:
        """Code promo saisi au panier ; refusé (donc absent) s'il n'est pas valable ce jour-là."""
        rng = self.rng
        chosen = None
        running = [c for c in self.world.coupons.values() if c["campaign"].kind != "welcome"
                   and c["campaign"].running(day)]
        matching = [c for c in running if visit and c["utm_campaign"] == visit.get("campaign")]
        if matching and rng.random() < (0.8 if matching[0]["campaign"].kind == "influencer" else 0.7):
            chosen = matching[0]
        elif running and rng.random() < (0.25 if not visit else 0.12):
            chosen = rng.choice(running)
        elif first_order and rng.random() < 0.3:
            chosen = self.world.coupons.get("WELCOME10")
        if chosen and rules.coupon_refusal(chosen, day.isoformat()) is None:
            return chosen
        return None

    # ------------------------------------------------------------ paiement, expédition, livraison

    def schedule_payment(self, order: Order) -> None:
        rng, t = self.rng, order.placed_at
        if order.method in ("card", "paypal"):
            r = rng.random()
            if r < 0.035:
                self.push(t + timedelta(seconds=rng.randint(20, 90)), "cancel", order, "declined")
            elif r < 0.035 + (0.03 if order.method == "paypal" else 0.01):
                # Fenêtre PayPal abandonnée : l'admin annule la commande restée en attente
                self.push(business_time(rng, t, 24, 96), "cancel", order, "admin")
            else:
                self.push(t + timedelta(seconds=rng.randint(15, 120)), "paid", order)
        elif order.method == "bank_transfer":
            if rng.random() < 0.85:
                self.push(business_time(rng, t, 20, 100), "paid", order)
            else:
                self.push(t + timedelta(days=rng.uniform(3, 10)), "cancel", order, "customer")
        else:  # paiement à la livraison : marqué payé par l'admin avant l'expédition
            if rng.random() < 0.06:
                self.push(t + timedelta(hours=rng.uniform(1, 48)), "cancel", order, "customer")
            else:
                self.push(business_time(rng, t, 4, 30), "paid", order)

    def on_paid(self, when: datetime, order: Order) -> None:
        if order.status != "pending":
            return
        order.status, order.payment_status = "paid", "paid"
        order.paid_at = order.updated_at = order.payment_updated_at = when
        rng = self.rng
        if rng.random() < 0.015:
            self.push(business_time(rng, when, 2, 30), "cancel", order, "admin")
            return
        peak = any(c.kind == "black_friday" and c.running(when.date()) for c in self.campaigns) or (
            when.month == 12 and when.day <= 20)
        self.push(business_time(rng, when, 4, 50 + (36 if peak else 0)), "ship", order)

    def on_cancel(self, when: datetime, order: Order, reason: str) -> None:
        if order.status not in ("pending", "paid"):
            return
        order.payment_status = "refunded" if order.status == "paid" else "failed"  # paid_at conservé
        order.status = "cancelled"
        order.updated_at = order.payment_updated_at = when
        for line in sorted(order.lines, key=lambda l: l.variant.variant_id):
            line.variant.stock += line.quantity
            line.variant.updated_at = when
        if order.coupon:
            order.coupon["times_used"] -= 1
            order.coupon["updated_at"] = when

    def on_ship(self, when: datetime, order: Order) -> None:
        if order.status != "paid":
            return
        weights = {k: v for k, v in CARRIERS.get(order.ship_iso, {}).items() if k in self.app.carriers}
        carrier = self.rng.choices(list(weights), weights=list(weights.values()))[0] if weights \
            else self.rng.choice(self.app.carriers)
        order.shipment = {"carrier": carrier, "tracking": tracking_number(self.rng, carrier), "status": "in_transit",
                          "shipped_at": when, "delivered_at": None, "updated_at": when}
        order.status, order.updated_at = "shipped", when
        domestic = order.ship_iso == order.customer.iso
        low, high = (2, 6) if order.ship_iso == "US" else (1, 3)
        days = self.rng.uniform(low, high) + (0 if domestic else 2)
        arrival = datetime.combine((when + timedelta(days=days)).date(), time(self.rng.randint(8, 18),
                                                                                self.rng.randrange(60)))
        self.push(max(arrival, when + timedelta(hours=12)), "deliver", order)

    def on_deliver(self, when: datetime, order: Order) -> None:
        if order.status != "shipped":
            return
        order.status, order.updated_at = "delivered", when
        order.shipment.update(status="delivered", delivered_at=when, updated_at=when)
        self.add_spend(order, when)
        self.plan_after_sales(order, when)

    def add_spend(self, order: Order, when: datetime) -> None:
        """Fidélité : cumul en EUR (net des articles, hors frais) des commandes livrées."""
        customer = order.customer
        net = sum(l.quantity * l.unit_price - l.discount for l in order.lines)
        before = customer.spend_eur_cents
        customer.spend_eur_cents += rules.multiply(net, order.fx)
        for tier, threshold in (("silver", SILVER_EUR), ("gold", GOLD_EUR)):
            if before < threshold <= customer.spend_eur_cents:
                customer.tier, customer.tier_changed_at = tier, when

    # ------------------------------------------------------------ retours et avis

    def plan_after_sales(self, order: Order, delivered: datetime) -> None:
        rng = self.rng
        deadline = delivered + timedelta(days=self.app.return_window_days)
        defects: set[int] = set()
        for line in order.lines:
            p = 0.45 if line.size_offset != 0 else RETURN_RATE[line.product.subcategory]
            p *= COUNTRY_RETURNS.get(order.customer.iso, 1.0)
            if rng.random() >= p:
                continue
            if line.size_offset < 0:
                reason = "size_too_small"
            elif line.size_offset > 0:
                reason = "size_too_large"
            else:
                reason = rng.choices(["defect", "not_as_described", "changed_mind", "other"],
                                     weights=[12, 25, 45, 18])[0]
            if reason == "defect":
                defects.add(line.product.product_id)
            quantity = line.quantity if (line.quantity == 1 or rng.random() < 0.75) else 1
            asked = delivered + timedelta(days=min(self.app.return_window_days - 0.05, 0.5 + rng.expovariate(1 / 6)))
            self.push(min(asked, deadline), "return_request", order, line, quantity, reason)
            if quantity < line.quantity and rng.random() < 0.35:  # second retour du reste, plus tard
                later = asked + timedelta(days=rng.uniform(1, 10))
                if later <= deadline:
                    self.push(later, "return_request", order, line, line.quantity - quantity, reason)

        for product in {l.product.product_id: l.product for l in order.lines}.values():
            key = (order.customer.customer_id, product.product_id)
            if key in self.reviewed:
                continue
            defect = product.product_id in defects
            if rng.random() >= (0.5 if defect else 0.13):
                continue
            self.reviewed.add(key)
            size_issue = any(l.size_offset != 0 for l in order.lines if l.product is product)
            if defect:
                rating = rng.choice([1, 1, 2])
            elif size_issue:
                rating = rng.choice([3, 4])
            else:
                rating = max(1, min(5, round(rng.gauss(product.quality, 0.9))))
            delay = timedelta(days=rng.uniform(10, 40) if defect else rng.uniform(2, 35))
            self.push(delivered + delay, "review", order.customer, product, rating)

    def on_return_request(self, when: datetime, order: Order, line: Line, quantity: int, reason: str) -> None:
        remaining = line.quantity - line.returned
        if order.status != "delivered" or remaining <= 0:
            return
        quantity = min(quantity, remaining)
        net = line.quantity * line.unit_price - line.discount
        refund = rules.compute_refund(net, line.quantity, quantity, line.refunded, line.returned)
        ret = Return(return_id=next(self.ids["return"]), line=line, order=order, quantity=quantity, reason=reason,
                     refund=refund, requested_at=when, updated_at=when)
        line.returned += quantity
        line.refunded += refund
        self.world.returns.append(ret)
        rng = self.rng
        late = (when - order.shipment["delivered_at"]).days > 20
        if rng.random() < (0.15 if late and reason == "changed_mind" else 0.05):
            self.push(business_time(rng, when, 4, 60), "return_reject", ret)
        else:
            self.push(business_time(rng, when, 4, 60), "return_approve", ret)

    def on_return_reject(self, when: datetime, ret: Return) -> None:
        if ret.status != "requested":
            return
        ret.status, ret.updated_at = "rejected", when
        ret.line.returned -= ret.quantity      # un retour rejeté libère la quantité
        ret.line.refunded -= ret.refund

    def on_return_approve(self, when: datetime, ret: Return) -> None:
        if ret.status != "requested":
            return
        ret.status, ret.updated_at = "approved", when
        self.push(business_time(self.rng, when, 72, 240), "return_receive", ret)

    def on_return_receive(self, when: datetime, ret: Return) -> None:
        if ret.status != "approved":
            return
        ret.status, ret.updated_at = "received", when
        if ret.reason != "defect":  # un article défectueux ne revient pas en stock
            ret.line.variant.stock += ret.quantity
            ret.line.variant.updated_at = when
        self.push(business_time(self.rng, when, 2, 40), "return_refund", ret)

    def on_return_refund(self, when: datetime, ret: Return) -> None:
        if ret.status != "received":
            return
        ret.status, ret.refunded_at, ret.updated_at = "refunded", when, when

    def on_review(self, when: datetime, customer: Customer, product: Product, rating: int) -> None:
        rng = self.rng
        comment = rng.choice(COMMENTS[rating]) if rng.random() < 0.6 else None
        review = Review(review_id=next(self.ids["review"]), customer=customer, product=product, rating=rating,
                        comment=comment, created_at=when, updated_at=when)
        self.world.reviews.append(review)
        if rng.random() < 0.05:  # le client revient modifier son avis
            self.push(when + timedelta(days=rng.uniform(5, 90)), "review_update", review)

    def on_review_update(self, when: datetime, review: Review) -> None:
        review.rating = max(1, min(5, review.rating + self.rng.choice([-1, 1])))
        review.comment = self.rng.choice(COMMENTS[review.rating])
        review.updated_at = when

    # ------------------------------------------------------------ stock et codes

    def maybe_restock(self, variant: Variant, product: Product, when: datetime) -> None:
        """Rupture : l'admin réassort 5 à 14 jours plus tard (sauf démarque ou fin de série)."""
        if product.markdown_at and product.markdown_at <= when:
            return
        if product.deactivated_at or not variant.is_active or self.rng.random() >= 0.9:
            return
        self.push(business_time(self.rng, when, 24 * 5, 24 * 14), "restock", variant, product)

    def on_restock(self, when: datetime, variant: Variant, product: Product) -> None:
        if not product.is_active_at(when) or not self.sellable(variant, when, 0):
            return
        variant.stock += max(3, round(variant.initial_stock * self.rng.uniform(0.8, 1.4)))
        variant.updated_at = when

    def on_deactivate_coupon(self, when: datetime, code: str) -> None:
        coupon = self.world.coupons[code]
        coupon["is_active"] = False
        coupon["updated_at"] = max(coupon["updated_at"], when)

    # ------------------------------------------------------------ fin

    def finish(self) -> None:
        """Dates de dernière modification et nettoyage des réservations de last_order_at."""
        for p in self.products:
            for v in p.variants:
                if v.deactivated_at:
                    v.updated_at = max(v.updated_at, v.deactivated_at)
        for c in self.world.customers:
            c.last_order_at = None
