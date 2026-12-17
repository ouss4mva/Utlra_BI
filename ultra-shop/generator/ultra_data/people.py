"""
Clients fictifs : identité, coordonnées, âge, préférences de taille et appétence d'achat.

Aucune donnée réelle :
- e-mails sur les domaines réservés example.com / .net / .org (RFC 2606) ;
- téléphones uniquement dans les plages réservées à la fiction (Ofcom, NANP 555-01xx, ARCEP,
  Bundesnetzagentur) ; l'Espagne et le Maroc n'en ont pas de connue, leurs clients n'ont donc pas de téléphone ;
- adresses composées de noms de rue génériques et de numéros tirés au hasard.
"""
from __future__ import annotations

import random
import unicodedata
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta

FIRST_NAMES = {
    "FR": {"F": ["Camille", "Léa", "Manon", "Chloé", "Emma", "Inès", "Sarah", "Julie", "Clara", "Louise", "Alice",
                 "Margaux", "Zoé", "Juliette", "Anaïs"],
           "M": ["Lucas", "Hugo", "Louis", "Thomas", "Nathan", "Jules", "Arthur", "Théo", "Antoine", "Maxime", "Paul",
                 "Raphaël", "Gabriel", "Adam", "Victor"]},
    "DE": {"F": ["Anna", "Lena", "Lea", "Hannah", "Mia", "Laura", "Sophie", "Lisa", "Julia", "Marie", "Katharina",
                 "Jana"],
           "M": ["Lukas", "Leon", "Finn", "Jonas", "Paul", "Felix", "Maximilian", "Elias", "Tim", "Jan", "Niklas",
                 "Moritz"]},
    "ES": {"F": ["Lucía", "María", "Paula", "Laura", "Marta", "Sara", "Carmen", "Ana", "Elena", "Claudia", "Irene",
                 "Alba"],
           "M": ["Hugo", "Daniel", "Pablo", "Alejandro", "Álvaro", "Javier", "Sergio", "Adrián", "Diego", "Carlos",
                 "Mario", "Marcos"]},
    "GB": {"F": ["Olivia", "Amelia", "Isla", "Ava", "Emily", "Sophie", "Grace", "Lily", "Freya", "Charlotte", "Ella",
                 "Poppy"],
           "M": ["Oliver", "George", "Harry", "Jack", "Charlie", "Noah", "Leo", "Oscar", "Alfie", "Henry", "Freddie",
                 "Archie"]},
    "US": {"F": ["Emma", "Olivia", "Ava", "Sophia", "Isabella", "Mia", "Abigail", "Madison", "Chloe", "Harper",
                 "Avery", "Ella"],
           "M": ["Liam", "Noah", "James", "Benjamin", "Lucas", "Mason", "Ethan", "Logan", "Jackson", "Aiden", "Carter",
                 "Wyatt"]},
    "MA": {"F": ["Fatima", "Khadija", "Salma", "Yasmine", "Imane", "Sara", "Meryem", "Hajar", "Nora", "Aya", "Zineb",
                 "Ghita"],
           "M": ["Mohamed", "Youssef", "Amine", "Omar", "Mehdi", "Hamza", "Ayoub", "Karim", "Rachid", "Anas",
                 "Othmane", "Ilyas"]},
}
LAST_NAMES = {
    "FR": ["Martin", "Bernard", "Dubois", "Thomas", "Robert", "Richard", "Petit", "Durand", "Leroy", "Moreau", "Simon",
           "Laurent", "Lefebvre", "Michel", "Garcia", "Roux", "Fournier", "Girard", "Bonnet", "Mercier"],
    "DE": ["Müller", "Schmidt", "Schneider", "Fischer", "Weber", "Meyer", "Wagner", "Becker", "Schulz", "Hoffmann",
           "Koch", "Richter", "Klein", "Wolf"],
    "ES": ["García", "Fernández", "González", "Rodríguez", "López", "Martínez", "Sánchez", "Pérez", "Gómez", "Martín",
           "Jiménez", "Ruiz", "Hernández", "Díaz"],
    "GB": ["Smith", "Jones", "Taylor", "Brown", "Williams", "Wilson", "Johnson", "Davies", "Patel", "Wright", "Walker",
           "Evans", "Thomas", "Roberts"],
    "US": ["Smith", "Johnson", "Williams", "Brown", "Jones", "Garcia", "Miller", "Davis", "Rodriguez", "Martinez",
           "Lee", "Walker", "Hall", "Young"],
    "MA": ["Alaoui", "Bennani", "El Amrani", "Idrissi", "Tazi", "Berrada", "Benjelloun", "Chraibi", "El Fassi",
           "Lahlou", "Benali", "Ouazzani", "Kettani", "Saidi"],
}
STREETS = {
    "FR": ["rue de la République", "rue Victor Hugo", "avenue Jean Jaurès", "boulevard Voltaire", "rue des Lilas",
           "rue du Moulin", "rue Pasteur", "avenue de la Gare", "rue des Écoles", "place du Marché"],
    "DE": ["Hauptstraße", "Bahnhofstraße", "Gartenstraße", "Schillerstraße", "Lindenweg", "Bergstraße", "Kirchweg",
           "Am Markt"],
    "ES": ["Calle Mayor", "Calle del Sol", "Avenida de la Constitución", "Calle Real", "Calle de la Luna",
           "Plaza de la Fuente", "Calle de los Olivos"],
    "GB": ["High Street", "Station Road", "Church Lane", "Park Avenue", "Victoria Road", "Mill Lane", "Queen Street"],
    "US": ["Main Street", "Oak Avenue", "Maple Drive", "Park Place", "Washington Street", "Lakeview Road",
           "Elm Street", "Cedar Lane"],
    "MA": ["Boulevard Mohammed V", "Avenue Hassan II", "Rue de la Liberté", "Boulevard Zerktouni", "Avenue des FAR",
           "Rue Ibn Battouta", "Avenue Mohammed VI", "Rue Allal Ben Abdellah"],
}
POSTAL_CODES = {
    "Paris": [f"750{n:02d}" for n in range(1, 21)], "Lyon": [f"6900{n}" for n in range(1, 10)],
    "Marseille": [f"130{n:02d}" for n in range(1, 17)], "Lille": ["59000", "59160", "59260", "59777", "59800"],
    "Berlin": ["10115", "10178", "10243", "10437", "10719", "12043", "13353"],
    "Hamburg": ["20095", "20249", "20354", "22041", "22765"], "Munich": ["80331", "80469", "80797", "81369", "81675"],
    "Cologne": ["50667", "50674", "50823", "50937", "51103"],
    "Madrid": ["28001", "28004", "28010", "28013", "28015", "28045"],
    "Barcelona": ["08001", "08007", "08012", "08015", "08022"], "Valencia": ["46001", "46002", "46004", "46010"],
    "Seville": ["41001", "41003", "41004", "41010", "41018"],
    "London": ["E1", "E2", "N1", "N7", "SE1", "SE15", "SW4", "SW11", "W2", "NW1", "EC1V", "WC2H"],
    "Manchester": ["M1", "M4", "M14", "M20"], "Birmingham": ["B1", "B5", "B13", "B29"],
    "Edinburgh": ["EH1", "EH3", "EH6", "EH10"],
    "New York": ["10001", "10003", "10011", "10025", "11201", "11215"],
    "Los Angeles": ["90012", "90026", "90034", "90046", "90291"],
    "Chicago": ["60601", "60614", "60622", "60647", "60657"], "Miami": ["33125", "33130", "33137", "33139", "33145"],
    "Casablanca": ["20000", "20050", "20100", "20250", "20330"], "Rabat": ["10000", "10020", "10090", "10170"],
    "Marrakech": ["40000", "40020", "40070"], "Tangier": ["90000", "90010", "90060"],
}
# Plages téléphoniques réservées aux œuvres de fiction
FICTION_PHONES = {
    "GB": lambda rng, city: f"+44 7700 900{rng.randrange(1000):03d}",
    "US": lambda rng, city: (f"+1 {({'New York': 212, 'Los Angeles': 213, 'Chicago': 312, 'Miami': 305}).get(city, 202)}"
                             f" 555 01{rng.randrange(100):02d}"),
    "FR": lambda rng, city: f"+33 6 39 98 {rng.randrange(100):02d} {rng.randrange(100):02d}",
    "DE": lambda rng, city: {"Berlin": "+49 30 23125 ", "Hamburg": "+49 40 66969 ", "Munich": "+49 89 99998 ",
                             "Cologne": "+49 221 4710 "}.get(city, "+49 30 23125 ") + f"{rng.randrange(1000):03d}",
}
COUNTRY_SHARE = {"FR": 28, "DE": 20, "ES": 12, "GB": 20, "US": 20, "MA": 9}  # Maroc : environ 8 %
CITY_SHARE = {"Paris": 50, "Lyon": 20, "Marseille": 18, "Lille": 12, "Berlin": 42, "Hamburg": 22, "Munich": 20,
              "Cologne": 16, "Madrid": 45, "Barcelona": 35, "Valencia": 12, "Seville": 8, "London": 60,
              "Manchester": 15, "Birmingham": 15, "Edinburgh": 10, "New York": 40, "Los Angeles": 30, "Chicago": 18,
              "Miami": 12, "Casablanca": 45, "Rabat": 20, "Marrakech": 20, "Tangier": 15}
DOMAINS = ["example.com", "example.net", "example.org"]
LETTERS = ["XS", "S", "M", "L", "XL", "XXL"]


@dataclass
class Customer:
    customer_id: int
    city_id: int
    iso: str
    city: str
    first_name: str
    last_name: str
    email: str
    phone: str | None
    gender: str | None
    birth_date: date | None
    marketing_opt_in: bool
    created_at: datetime
    first_utm: dict | None
    address: str
    postal_code: str
    propensity: float               # appétence : poids dans le tirage des clients qui reviennent
    churn_at: datetime              # après cette date, le client ne commande plus
    letter_size: int                # indice dans LETTERS
    shoe_size: int
    kid_size: str
    moved_at: datetime | None = None
    old_city_id: int | None = None
    old_address: tuple[str, str] | None = None
    last_order_at: datetime | None = None
    tier: str = "standard"
    tier_changed_at: datetime | None = None
    spend_eur_cents: int = 0
    orders: list[int] = field(default_factory=list)

    def ship_to(self, when: datetime) -> tuple[int, str, str]:
        """Ville, adresse et code postal du client à une date (avant ou après un déménagement)."""
        if self.moved_at is not None and when < self.moved_at and self.old_address:
            return self.old_city_id, self.old_address[0], self.old_address[1]
        return self.city_id, self.address, self.postal_code


def ascii_fold(text: str) -> str:
    return unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode().lower().replace(" ", "")


def address_for(rng: random.Random, iso: str, city: str) -> tuple[str, str]:
    """Adresse (rue + numéro, au format du pays) et code postal plausible de la ville."""
    street, number = rng.choice(STREETS[iso]), rng.randint(1, 180)
    if iso == "DE":
        line = f"{street} {number}"
    elif iso == "ES":
        line = f"{street}, {number}"
    else:
        line = f"{number} {street}"
    if iso == "US" and rng.random() < 0.4:
        line += f", Apt {rng.randint(1, 40)}"
    codes = POSTAL_CODES.get(city) or [f"{rng.randrange(10000, 99999)}"]
    code = rng.choice(codes)
    if iso == "GB":  # partie « inward » : chiffre + deux lettres (hors C I K M O V)
        code += f" {rng.randint(1, 9)}{''.join(rng.choice('ABDEFGHJLNPQRSTUWXYZ') for _ in range(2))}"
    return line, code


def make_customer(rng: random.Random, customer_id: int, created_at: datetime, cities: list[dict],
                  countries: dict[int, str], emails: set[str], first_utm: dict | None, end: datetime) -> Customer:
    iso = rng.choices(list(COUNTRY_SHARE), weights=list(COUNTRY_SHARE.values()))[0]
    candidates = [c for c in cities if countries[c["country_id"]] == iso] or cities
    city = rng.choices(candidates, weights=[CITY_SHARE.get(c["name"], 10) for c in candidates])[0]
    iso = countries[city["country_id"]]

    gender = rng.choices(["F", "M", "X", None], weights=[52, 42, 2, 4])[0]
    pool = FIRST_NAMES.get(iso, FIRST_NAMES["GB"])
    first = rng.choice(pool[gender] if gender in ("F", "M") else pool[rng.choice("FM")])
    last = rng.choice(LAST_NAMES.get(iso, LAST_NAMES["GB"]))
    base = f"{ascii_fold(first)}.{ascii_fold(last)}"
    email = f"{base}@{rng.choice(DOMAINS)}"
    while email in emails:
        email = f"{base}{rng.randint(2, 9999)}@{rng.choice(DOMAINS)}"
    emails.add(email)

    phone_maker = FICTION_PHONES.get(iso)
    phone = phone_maker(rng, city["name"]) if phone_maker and rng.random() < 0.55 else None

    birth = None
    if rng.random() < 0.85:  # 18 ans au moins le jour de l'inscription (règle min_age:18)
        low, high = rng.choices([(18, 24), (25, 34), (35, 44), (45, 54), (55, 70)], weights=[18, 34, 25, 14, 9])[0]
        age = rng.randint(low, high)
        reg = created_at.date()
        try:
            birth = reg.replace(year=reg.year - age)
        except ValueError:  # 29 février
            birth = reg.replace(year=reg.year - age, day=28)
        birth -= timedelta(days=rng.randrange(365))

    address, postal = address_for(rng, iso, city["name"])
    lifetime = timedelta(days=rng.expovariate(1 / 420))
    return Customer(
        customer_id=customer_id, city_id=city["city_id"], iso=iso, city=city["name"], first_name=first,
        last_name=last, email=email, phone=phone, gender=gender, birth_date=birth,
        marketing_opt_in=rng.random() < 0.45, created_at=created_at, first_utm=first_utm, address=address,
        postal_code=postal, propensity=rng.lognormvariate(0, 0.9), churn_at=min(end, created_at + lifetime),
        letter_size=max(0, min(5, round(rng.gauss(1.9 if gender == "F" else 3.0 if gender == "M" else 2.4, 0.9)))),
        shoe_size=round(rng.gauss(38.5 if gender == "F" else 42.5 if gender == "M" else 40.5, 1.4)),
        kid_size=rng.choice(["4Y", "6Y", "8Y", "10Y", "12Y"]),
    )


def maybe_move(rng: random.Random, customer: Customer, cities: list[dict], countries: dict[int, str],
               end: datetime) -> None:
    """6 % des clients déménagent une fois, dans leur pays : city_id change, les commandes suivent."""
    if rng.random() >= 0.06:
        return
    span = (end - customer.created_at).total_seconds()
    if span < 86400 * 30:
        return
    when = customer.created_at + timedelta(seconds=rng.uniform(0.2, 0.95) * span)
    others = [c for c in cities if countries[c["country_id"]] == customer.iso and c["city_id"] != customer.city_id]
    if not others:
        return
    new_city = rng.choice(others)
    customer.old_city_id, customer.old_address = customer.city_id, (customer.address, customer.postal_code)
    customer.city_id, customer.city = new_city["city_id"], new_city["name"]
    customer.address, customer.postal_code = address_for(rng, customer.iso, new_city["name"])
    customer.moved_at = when.replace(microsecond=0)
