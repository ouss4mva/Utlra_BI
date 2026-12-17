"""
Règles portées de PHP : mêmes cas et mêmes résultats que tests/run.php.
    python -m unittest discover -s generator/tests
"""
import random
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from ultra_data import rules  # noqa: E402
from ultra_data.catalog import round_in, round_mad  # noqa: E402
from ultra_data.timeline import utc_offset  # noqa: E402

RATES = {"FR": {"fee": 490, "currency": "EUR"}, "DE": {"fee": 590, "currency": "EUR"},
         "ES": {"fee": 590, "currency": "EUR"}, "GB": {"fee": 499, "currency": "GBP"},
         "US": {"fee": 799, "currency": "USD"}, "MA": {"fee": 4900, "currency": "MAD"}}
FREE_FROM = {"EUR": 6000, "GBP": 5500, "USD": 7000, "MAD": 65000}


class MoneyTest(unittest.TestCase):
    def test_cents_round_trip(self):
        for cents in (0, 1, 99, 100, 4990, 123456789, -5):
            self.assertEqual(cents, rules.to_cents(rules.from_cents(cents)))
        self.assertEqual(4990, rules.to_cents("49.9"))
        self.assertEqual(4900, rules.to_cents("49"))
        with self.assertRaises(ValueError):
            rules.to_cents("1.999")

    def test_percent_half_up(self):
        self.assertEqual(500, rules.percent(4999, "10.00"))
        self.assertEqual(125, rules.percent(1000, "12.50"))
        self.assertEqual(1500, rules.percent(10000, "15.00"))

    def test_multiply_by_fx_rate(self):
        self.assertEqual(117, rules.multiply(100, "1.170000"))
        self.assertEqual(46, rules.multiply(50, "0.920000"))


class AllocatorTest(unittest.TestCase):
    def test_php_cases(self):
        self.assertEqual([200, 300, 0], rules.allocate([1999, 2999, 1], rules.percent(4999, "10.00")))
        self.assertEqual([1999, 2999, 1], rules.allocate([1999, 2999, 1], 4999))
        self.assertEqual([0, 0], rules.allocate([500, 700], 0))
        self.assertEqual([], rules.allocate([], 0))
        self.assertEqual([123], rules.allocate([5000], 123))
        self.assertEqual([34, 33, 33], rules.allocate([1000, 1000, 1000], 100))
        self.assertEqual([1, 2], rules.allocate([100, 200], 3))
        with self.assertRaises(ValueError):
            rules.allocate([100], 101)
        with self.assertRaises(ValueError):
            rules.allocate([100], -1)

    def test_random_sums_are_exact(self):
        rng = random.Random(7)
        for _ in range(500):
            lines = [rng.randint(0, 50000) for _ in range(rng.randint(1, 8))]
            discount = rules.percent(sum(lines), f"{rng.randint(1, 100)}.{rng.randint(0, 99):02d}")
            discount = min(discount, sum(lines))
            shares = rules.allocate(lines, discount)
            self.assertEqual(discount, sum(shares))
            self.assertTrue(all(0 <= s <= l for s, l in zip(shares, lines)))


class ShippingAndCouponTest(unittest.TestCase):
    def test_shipping(self):
        self.assertEqual(490, rules.shipping_fee(RATES, FREE_FROM, "FR", 5999))
        self.assertEqual(0, rules.shipping_fee(RATES, FREE_FROM, "FR", 6000))
        self.assertEqual(499, rules.shipping_fee(RATES, FREE_FROM, "gb", 5499))
        self.assertEqual(0, rules.shipping_fee(RATES, FREE_FROM, "US", 7000))
        self.assertEqual(4900, rules.shipping_fee(RATES, FREE_FROM, "MA", 64999))
        self.assertEqual(0, rules.shipping_fee(RATES, FREE_FROM, "MA", 65000))
        with self.assertRaises(ValueError):
            rules.shipping_fee(RATES, FREE_FROM, "JP", 100)

    def test_coupon_rules(self):
        coupon = {"is_active": True, "start_date": "2026-10-02", "end_date": "2026-10-16", "max_uses": 2,
                  "times_used": 1}
        self.assertIsNone(rules.coupon_refusal(coupon, "2026-10-02"))
        self.assertIsNone(rules.coupon_refusal(coupon, "2026-10-16"))
        self.assertEqual("not_started", rules.coupon_refusal(coupon, "2026-10-01"))
        self.assertEqual("expired", rules.coupon_refusal(coupon, "2026-10-17"))
        self.assertEqual("exhausted", rules.coupon_refusal({**coupon, "times_used": 2}, "2026-10-05"))
        self.assertEqual("inactive", rules.coupon_refusal({**coupon, "is_active": False}, "2026-10-05"))
        self.assertEqual(500, rules.coupon_discount(4999, "10.00"))
        self.assertEqual(100, rules.coupon_discount(100, "100.00"))


class RefundTest(unittest.TestCase):
    def test_php_cases(self):
        net = 2 * 4999 - 101
        self.assertEqual(4948, rules.compute_refund(net, 2, 1, 0, 0))
        self.assertEqual(4949, rules.compute_refund(net, 2, 1, 4948, 1))
        self.assertEqual(net, rules.compute_refund(net, 2, 2, 0, 0))
        self.assertEqual(3333, rules.compute_refund(9999, 3, 1, 0, 0))
        self.assertEqual(6666, rules.compute_refund(9999, 3, 2, 3333, 1))
        self.assertEqual(400, rules.compute_refund(1001, 5, 2, 0, 0))
        self.assertEqual(601, rules.compute_refund(1001, 5, 3, 400, 2))
        self.assertEqual(2500, rules.compute_refund(5000, 2, 1, 0, 0))
        self.assertEqual(1999, rules.compute_refund(1999, 1, 1, 0, 0))
        self.assertEqual(0, rules.compute_refund(0, 3, 1, 0, 0))
        for bad in ((5000, 2, 3, 0, 0), (net, 2, 2, 4948, 1), (net, 2, 1, net, 2), (5000, 2, 0, 0, 0)):
            with self.assertRaises(ValueError):
                rules.compute_refund(*bad)


class AttributionTest(unittest.TestCase):
    def test_rules(self):
        empty = {"source": None, "medium": None, "campaign": None}
        self.assertEqual("coupon", rules.attribution(empty, "x")["source"])
        self.assertEqual(empty, rules.attribution(None, None))
        visit = {"source": "meta", "medium": "paid_social", "campaign": "aw26_launch"}
        self.assertEqual(visit, rules.attribution(visit, "summer_sale_2026"))
        self.assertEqual({"source": "coupon", "medium": "promo_code", "campaign": "aw26_launch"},
                         rules.attribution(None, "aw26_launch"))

    def test_utm_cleaning_and_numbers(self):
        self.assertEqual("aw26_launch", rules.clean_utm("  AW26_Launch "))
        self.assertIsNone(rules.clean_utm("  ##  "))
        self.assertEqual("ULT-000123", rules.order_number(123))
        self.assertEqual("ULT-1234567", rules.order_number(1234567))
        self.assertEqual("wide-leg-high-rise-jeans", rules.slugify("Wide-Leg High-Rise Jeans"))


class MoroccoTest(unittest.TestCase):
    def test_dirham_prices_end_in_9(self):
        self.assertEqual(21900, round_mad(19.99 * 10.8))
        self.assertEqual(53900, round_mad(49.99 * 10.8))  # 539,9 DH -> 539,00
        self.assertEqual(138900, round_mad(1393.2))       # au dirham en 9 le plus proche
        self.assertEqual(37900, round_in("MAD", 549 * 0.7))   # démarque de 30 %
        self.assertEqual(4999, round_in("EUR", 49.9))

    def test_morocco_has_no_summer_time(self):
        from datetime import date
        self.assertEqual(1, utc_offset("MA", "Rabat", date(2026, 1, 15)))
        self.assertEqual(1, utc_offset("MA", "Rabat", date(2026, 7, 15)))
        self.assertEqual(2, utc_offset("FR", "Paris", date(2026, 7, 15)))


if __name__ == "__main__":
    unittest.main()
