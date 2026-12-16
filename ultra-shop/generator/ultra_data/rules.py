"""
Règles métier de l'application, portées à l'identique depuis PHP.

Tous les montants sont des centimes entiers : aucun flottant n'intervient dans un calcul d'argent.
Chaque fonction cite son original ; tests/test_rules.py reprend les cas de tests/run.php.
"""
from __future__ import annotations

import re
from decimal import Decimal

_DECIMAL = re.compile(r"^(-)?(\d+)(?:\.(\d{1,8}))?$")
_CENTS = re.compile(r"^(-)?(\d+)(?:\.(\d{1,2}))?$")


def to_cents(value: str | int | Decimal) -> int:
    """Money::toCents : "49.9" -> 4990. Plus de deux décimales : erreur (pas d'arrondi silencieux)."""
    text = str(value).strip()
    match = _CENTS.match(text)
    if not match:
        raise ValueError(f"Invalid amount: {value!r}")
    sign, units, decimals = match.groups()
    cents = int(units) * 100 + int((decimals or "").ljust(2, "0"))
    return -cents if sign else cents


def from_cents(cents: int) -> str:
    """Money::fromCents : 4990 -> "49.90" (texte pour une colonne DECIMAL)."""
    sign = "-" if cents < 0 else ""
    cents = abs(cents)
    return f"{sign}{cents // 100}.{cents % 100:02d}"


def multiply(cents: int, factor: str) -> int:
    """Money::multiply : montant × facteur décimal, arrondi demi vers le haut (en valeur absolue)."""
    match = _DECIMAL.match(factor.strip())
    if not match:
        raise ValueError(f"Invalid decimal factor: {factor!r}")
    sign, units, decimals = match.groups()
    decimals = decimals or ""
    power = 10 ** len(decimals)
    scaled = int(units) * power + int(decimals or "0")
    if sign:
        scaled = -scaled
    product = cents * scaled
    quotient, remainder = divmod(abs(product), power)
    if remainder * 2 >= power:
        quotient += 1
    return -quotient if product < 0 else quotient


def _divide_by_100(percent: str) -> str:
    """ "15.5" -> "0.155" sans flottant (Money::divideBy100). """
    match = re.match(r"^(\d+)(?:\.(\d+))?$", percent.strip())
    if not match:
        raise ValueError(f"Invalid percent: {percent!r}")
    units, decimals = match.group(1), match.group(2) or ""
    digits = (units.lstrip("0") + decimals) or "0"
    scale = len(decimals) + 2
    digits = digits.rjust(scale + 1, "0")
    return f"{digits[:-scale]}.{digits[-scale:]}"


def percent(cents: int, rate: str) -> int:
    """Money::percent : percent(10000, "15.00") -> 1500."""
    return multiply(cents, _divide_by_100(rate))


def allocate(line_totals: list[int], discount: int) -> list[int]:
    """
    DiscountAllocator::allocate : répartit la remise sur les lignes, au prorata, au centime près.
    Les centimes restants vont aux plus grands restes, puis à la ligne la plus chère, puis dans l'ordre.
    """
    if any((not isinstance(a, int)) or a < 0 for a in line_totals):
        raise ValueError("Line totals must be non-negative integers (cents).")
    total = sum(line_totals)
    if discount < 0 or discount > total:
        raise ValueError("Discount must be between 0 and the total.")
    shares = [0] * len(line_totals)
    if discount == 0:
        return shares
    remainders = []
    for i, amount in enumerate(line_totals):
        shares[i], rest = divmod(discount * amount, total)
        remainders.append(rest)
    order = sorted(range(len(line_totals)), key=lambda i: (-remainders[i], -line_totals[i], i))
    for i in order[: discount - sum(shares)]:
        shares[i] += 1
    return shares


def coupon_discount(subtotal: int, discount_percent: str) -> int:
    """CouponService::evaluate (partie montant) : remise sur les articles, jamais plus que le sous-total."""
    return min(subtotal, percent(max(0, subtotal), discount_percent))


def coupon_refusal(coupon: dict, date: str) -> str | None:
    """CouponService::evaluate (partie règles). date au format AAAA-MM-JJ, bornes incluses. None = valable."""
    if not coupon["is_active"]:
        return "inactive"
    if coupon["start_date"] is not None and date < coupon["start_date"]:
        return "not_started"
    if coupon["end_date"] is not None and date > coupon["end_date"]:
        return "expired"
    if coupon["max_uses"] is not None and coupon["max_uses"] <= coupon["times_used"]:
        return "exhausted"
    return None


def shipping_fee(rates: dict, free_from: dict, iso: str, subtotal_after_discount: int) -> int:
    """ShippingService::quote : frais du pays de livraison, offerts à partir du seuil de sa devise."""
    rate = rates.get(iso.upper())
    if rate is None:
        raise ValueError(f"No shipping rate for country '{iso}'.")
    threshold = free_from[rate["currency"]]
    return 0 if subtotal_after_discount >= threshold else int(rate["fee"])


def compute_refund(net: int, line_quantity: int, requested: int, already_refunded: int, already_returned: int) -> int:
    """
    ReturnService::computeRefund : part du net de la ligne, au plancher ; le dernier retour solde le reste,
    pour que la somme des remboursements soit exactement le net de la ligne.
    """
    remaining = line_quantity - already_returned
    if (net < 0 or line_quantity < 1 or already_returned < 0 or already_refunded < 0
            or requested < 1 or requested > remaining):
        raise ValueError("Invalid refund parameters")
    left = max(0, net - already_refunded)
    if requested == remaining:
        return left
    return min(left, net * requested // line_quantity)


def attribution(last_visit: dict | None, coupon_campaign: str | None) -> dict:
    """
    CheckoutService::attribution : UTM de la commande.
    1. UTM de la dernière visite ; 2. sinon campagne du code promo (source « coupon ») ; 3. sinon rien.
    """
    if last_visit and any(last_visit.get(k) for k in ("source", "medium", "campaign")):
        return {k: last_visit.get(k) for k in ("source", "medium", "campaign")}
    if coupon_campaign:
        return {"source": "coupon", "medium": "promo_code", "campaign": coupon_campaign}
    return {"source": None, "medium": None, "campaign": None}


def clean_utm(value: str | None) -> str | None:
    """Utm::clean : minuscules, lettres, chiffres, . - _ ; 100 caractères ; vide -> None."""
    if value is None:
        return None
    cleaned = re.sub(r"[^a-z0-9._-]", "", value.strip().lower())[:100]
    return cleaned or None


def slugify(text: str) -> str:
    """Slug::from pour des noms ASCII : minuscules, tirets, 170 caractères au plus (place pour un suffixe)."""
    slug = re.sub(r"[^a-z0-9]+", "-", text.strip().lower()).strip("-")[:170].strip("-")
    return slug or "product"


def order_number(order_id: int) -> str:
    """OrderService::number : 123 -> ULT-000123."""
    return f"ULT-{order_id:06d}"
