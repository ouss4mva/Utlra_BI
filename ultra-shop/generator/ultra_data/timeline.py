"""
Le temps du générateur : demande saisonnière, campagnes marketing (et leurs codes promo),
canaux d'acquisition (UTM), taux de change historiques et horaires de l'administrateur.

Toutes les dates sont en UTC, sans fuseau attaché (comme les colonnes DATETIME de la base).
"""
from __future__ import annotations

import math
import random
from dataclasses import dataclass, field
from datetime import date, datetime, time, timedelta

# ---------------------------------------------------------------- campagnes et codes promo


@dataclass
class Campaign:
    """Une campagne marketing ; code = son code promo (None = campagne sans code)."""
    name: str | None                 # utm_campaign (None pour WELCOME10, code historique)
    kind: str                        # welcome | launch | sale | black_friday | influencer | flash
    start: date | None
    end: date | None
    code: str | None = None
    percent: str = "10.00"
    max_uses: int | None = None
    is_active: bool = True
    deactivated_at: datetime | None = None
    traffic: float = 1.0             # poids dans le trafic pendant la campagne
    demand: float = 1.0              # multiplicateur de la demande pendant la campagne
    channels: list[tuple[str, str]] = field(default_factory=list)

    def running(self, day: date) -> bool:
        return (self.start is None or self.start <= day) and (self.end is None or day <= self.end)

    def is_active_on(self, day: date) -> bool:
        """is_active ce jour-là : un code désactivé l'était encore avant sa désactivation."""
        return self.is_active or (self.deactivated_at is not None and day < self.deactivated_at.date())

    @property
    def created_at(self) -> datetime:
        """Création du code par l'admin : une semaine avant son ouverture, à 10 h."""
        base = self.start - timedelta(days=7) if self.start else None
        return datetime.combine(base, time(10, 0)) if base else datetime(2025, 1, 6, 10, 0)


SOCIAL = [("instagram", "social"), ("meta", "paid_social"), ("tiktok", "paid_social"), ("newsletter", "email")]
SALES = [("newsletter", "email"), ("google", "cpc"), ("meta", "paid_social")]
BLACK_FRIDAY = [("newsletter", "email"), ("google", "cpc"), ("meta", "paid_social"), ("tiktok", "paid_social"),
                ("instagram", "social")]


def black_friday(year: int) -> date:
    """Vendredi qui suit le quatrième jeudi de novembre."""
    first = date(year, 11, 1)
    thursday = first + timedelta(days=(3 - first.weekday()) % 7 + 21)
    return thursday + timedelta(days=1)


def build_campaigns(collections: list[dict], start: date, end: date, orders_target: int) -> list[Campaign]:
    """
    Campagnes de la période. Les codes WELCOME10 et AW26LAUNCH reprennent exactement les données
    de référence (database/ultra_reference_data.sql) ; les autres sont des codes créés par l'admin,
    donc toujours avec une utm_campaign.
    """
    campaigns = [Campaign(name=None, kind="welcome", start=None, end=None, code="WELCOME10", percent="10.00")]

    for c in collections:
        launch: date = c["launch_date"]
        yy = c["season_year"] % 100
        code = f"{c['season']}{yy:02d}LAUNCH"
        percent = "20.00" if code == "AW26LAUNCH" else "15.00"
        campaigns.append(Campaign(name=f"{c['season'].lower()}{yy:02d}_launch", kind="launch", start=launch,
                                  end=launch + timedelta(days=14), code=code, percent=percent,
                                  traffic=1.6, demand=1.0, channels=SOCIAL))

    for year in range(start.year, end.year + 1):
        yy = year % 100
        campaigns.append(Campaign(name=f"winter_sale_{year}", kind="sale", start=date(year, 1, 7),
                                  end=date(year, 1, 31), code=f"WINTER{yy:02d}", percent="25.00",
                                  traffic=1.2, demand=1.35, channels=SALES))
        campaigns.append(Campaign(name=f"summer_sale_{year}", kind="sale", start=date(year, 6, 25),
                                  end=date(year, 7, 20), code=f"SUMMER{yy:02d}", percent="20.00",
                                  traffic=1.2, demand=1.35, channels=SALES))
        friday = black_friday(year)
        campaigns.append(Campaign(name=f"black_friday_{year}", kind="black_friday", start=friday,
                                  end=friday + timedelta(days=3), code=f"BLACKFRIDAY{yy:02d}", percent="30.00",
                                  traffic=2.5, demand=2.8, channels=BLACK_FRIDAY))

    # Influenceurs : codes à usage limité ou sans date de fin
    campaigns.append(Campaign(name="influencer_lea", kind="influencer", start=date(2025, 4, 1),
                              end=date(2025, 12, 31), code="LEA15", percent="15.00",
                              max_uses=max(25, round(orders_target * 0.004)),
                              traffic=0.5, channels=[("instagram", "influencer")]))
    campaigns.append(Campaign(name="influencer_sam", kind="influencer", start=date(2026, 3, 1), end=None,
                              code="SAM12", percent="12.00", traffic=0.4, channels=[("tiktok", "influencer")]))
    # Vente flash d'un week-end, désactivée par l'admin le lundi
    campaigns.append(Campaign(name="flash_may_2025", kind="flash", start=date(2025, 5, 16), end=date(2025, 5, 18),
                              code="FLASH25", percent="25.00", is_active=False,
                              deactivated_at=datetime(2025, 5, 19, 9, 30), traffic=1.5, demand=1.6,
                              channels=[("newsletter", "email"), ("instagram", "social")]))

    now = datetime.combine(end, time(23, 59))
    kept = []
    for c in campaigns:
        if c.code not in ("WELCOME10",) and c.start is not None and (c.created_at > now or (c.end and c.end < start)):
            continue  # campagne entièrement hors de la période
        if c.deactivated_at and c.deactivated_at > now:
            c.is_active, c.deactivated_at = True, None
        kept.append(c)
    return kept


# ---------------------------------------------------------------- demande quotidienne

WEEKDAY = [1.05, 1.0, 0.98, 1.0, 0.95, 0.9, 1.12]                       # lundi … dimanche
MONTH = [0.9, 0.85, 1.0, 1.0, 1.0, 0.95, 0.92, 0.75, 1.05, 1.1, 1.2, 1.3]  # janvier … décembre


def demand_factor(day: date, start: date, end: date, collections: list[dict], campaigns: list[Campaign]) -> float:
    """Poids relatif des ventes d'un jour : croissance, semaine, saison, lancements, soldes, fêtes."""
    span = max(1, (end - start).days)
    factor = (1.0 + 0.8 * (day - start).days / span) * WEEKDAY[day.weekday()] * MONTH[day.month - 1]
    for c in collections:
        k = (day - c["launch_date"]).days
        if 0 <= k <= 21:
            factor *= 1 + 0.9 * math.exp(-k / 5)
    for c in campaigns:
        if c.start is not None and c.running(day) and c.demand != 1.0:
            factor *= c.demand
    if day.month == 12 and day.day <= 20:
        factor *= 1.15
    if day.month == 12 and 24 <= day.day <= 26:
        factor *= 0.55
    return factor


def acquisition_factor(day: date, campaigns: list[Campaign]) -> float:
    """Inscriptions : la demande, plus un surcroît pendant les lancements et le Black Friday."""
    boost = 1.0
    for c in campaigns:
        if c.start is not None and c.running(day) and c.kind in ("launch", "black_friday", "influencer"):
            boost += 0.25 if c.kind != "influencer" else 0.05
    return boost


# ---------------------------------------------------------------- canaux et UTM

BASE_CHANNELS = [  # (source, medium, campagne par défaut, poids)
    ("google", "cpc", "brand_search", 0.24),
    ("meta", "paid_social", "prospecting", 0.15),
    ("instagram", "social", None, 0.13),
    ("tiktok", "paid_social", "prospecting", 0.08),
    ("newsletter", "email", "weekly_newsletter", 0.16),
    ("affiliate", "referral", "partners", 0.06),
    ("pinterest", "social", None, 0.04),
]
AFFILIATES = ["vogue_partner", "cashback_club", "style_blog"]


def visit_utm(rng: random.Random, day: date, start: date, end: date, campaigns: list[Campaign],
              opted_in: bool, registration: bool) -> dict | None:
    """
    UTM d'une visite. None = visite directe (pas d'UTM).
    L'e-mail n'atteint que les clients inscrits à la newsletter (jamais une première visite).
    """
    t = (day - start).days / max(1, (end - start).days)
    running = [c for c in campaigns if c.start is not None and c.running(day) and c.channels and c.is_active_on(day)]
    allowed = (lambda ch: not (ch[1] == "email" and (registration or not opted_in)))
    if running and rng.random() < min(0.6, 0.18 * sum(c.traffic for c in running)):
        campaign = rng.choices(running, weights=[c.traffic for c in running])[0]
        channels = [ch for ch in campaign.channels if allowed(ch)]
        if channels:
            source, medium = rng.choice(channels)
            return {"source": source, "medium": medium, "campaign": campaign.name}
    if rng.random() < 0.36:
        return None
    options = [c for c in BASE_CHANNELS if allowed((c[0], c[1]))]
    weights = [w * (0.5 + 1.2 * t if s == "tiktok" else 1.0) for s, _, _, w in options]
    source, medium, campaign, _ = rng.choices(options, weights=weights)[0]
    if source == "affiliate":
        campaign = rng.choice(AFFILIATES)
    return {"source": source, "medium": medium, "campaign": campaign}


def device_for(rng: random.Random, utm: dict | None, day: date, start: date, end: date) -> str:
    """Appareil de la commande : plus de mobile avec le temps et sur les réseaux sociaux."""
    t = (day - start).days / max(1, (end - start).days)
    mobile = 0.50 + 0.10 * t
    if utm and utm["medium"] in ("social", "paid_social", "influencer"):
        mobile += 0.25
    elif utm and utm["medium"] == "cpc":
        mobile -= 0.05
    tablet = 0.08
    r = rng.random()
    return "mobile" if r < mobile else ("tablet" if r < mobile + tablet else "desktop")


# ---------------------------------------------------------------- taux de change

def fx_paths(rng: random.Random, currencies: list[dict], start: date, end: date) -> dict[str, dict[date, str]]:
    """
    Taux vers l'EUR de chaque jour : marche aléatoire qui finit exactement sur le taux courant
    de la table currencies (le taux copié dans orders.fx_rate_to_eur à la commande).
    """
    days = (end - start).days + 1
    paths: dict[str, dict[date, str]] = {}
    for cur in currencies:
        code, current = cur["currency_code"], float(cur["rate_to_eur"])
        if code == "EUR":
            paths[code] = {start + timedelta(days=i): "1.000000" for i in range(days)}
            continue
        x, walk = 0.0, []
        for _ in range(days):
            x = 0.985 * x + rng.gauss(0, 0.0035)
            walk.append(x)
        drift = walk[-1]
        paths[code] = {
            start + timedelta(days=i): f"{current * math.exp(walk[i] - drift * (i / max(1, days - 1))):.6f}"
            for i in range(days)
        }
        paths[code][end] = f"{current:.6f}"
    return paths


# ---------------------------------------------------------------- heures

LOCAL_HOURS = [1, 0.6, 0.4, 0.3, 0.3, 0.4, 0.8, 1.5, 2.2, 2.6, 2.8, 3.0,
               3.3, 3.2, 3.0, 3.0, 3.2, 3.6, 4.2, 4.8, 5.2, 4.8, 3.6, 2.2]
UTC_OFFSET = {"FR": 1, "DE": 1, "ES": 1, "GB": 0, "US": -5, "MA": 1}
CITY_OFFSET = {"Chicago": -6, "Los Angeles": -8}
NO_SUMMER_TIME = {"MA"}  # le Maroc reste à UTC+1 toute l'année (sauf pendant le ramadan, ignoré ici)


def utc_offset(iso: str, city: str, day: date) -> int:
    """Décalage approximatif de l'heure locale (heure d'été d'avril à octobre)."""
    base = CITY_OFFSET.get(city, UTC_OFFSET.get(iso, 0))
    return base + (1 if 4 <= day.month <= 10 and iso not in NO_SUMMER_TIME else 0)


def local_time(rng: random.Random, day: date, iso: str, city: str) -> datetime:
    """Heure d'achat : surtout le soir, heure locale, convertie en UTC."""
    hour = rng.choices(range(24), weights=LOCAL_HOURS)[0]
    local = datetime.combine(day, time(hour, rng.randrange(60), rng.randrange(60)))
    return local - timedelta(hours=utc_offset(iso, city, day))


def business_time(rng: random.Random, after: datetime, min_hours: float, max_hours: float) -> datetime:
    """Action de l'admin : au moins min_hours plus tard, du lundi au vendredi entre 8 h et 18 h (UTC)."""
    t = after + timedelta(hours=rng.uniform(min_hours, max_hours))
    while True:
        if t.weekday() >= 5:
            t = datetime.combine(t.date() + timedelta(days=7 - t.weekday()), time(8)) + timedelta(minutes=rng.randrange(90))
            continue
        if t.hour < 8:
            t = datetime.combine(t.date(), time(8)) + timedelta(minutes=rng.randrange(120))
        elif t.hour >= 18:
            t = datetime.combine(t.date() + timedelta(days=1), time(8)) + timedelta(minutes=rng.randrange(120))
            continue
        return t.replace(microsecond=0)
