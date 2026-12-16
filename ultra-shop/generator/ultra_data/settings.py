"""
Réglages du générateur : configuration de l'application (lue dans config/config.php) et volumes.

La configuration est lue par PHP lui-même : base de données, frais de port, seuils de livraison
offerte, transporteurs et délai de retour sont donc exactement ceux de l'application, et aucun
mot de passe n'est recopié ailleurs.
"""
from __future__ import annotations

import json
import os
import shutil
import subprocess
from dataclasses import dataclass
from pathlib import Path

APP_ROOT = Path(__file__).resolve().parents[2]  # dossier ultra-shop/

# Volumes proposés. orders et customers sont des cibles : le résultat exact dépend du hasard (graine).
PROFILES: dict[str, dict[str, int]] = {
    "small": {"customers": 500, "orders": 2_000, "products_per_collection": 12},
    "medium": {"customers": 3_000, "orders": 15_000, "products_per_collection": 30},
    "large": {"customers": 15_000, "orders": 80_000, "products_per_collection": 50},
}


@dataclass(frozen=True)
class AppConfig:
    db: dict
    shipping_rates: dict          # {"FR": {"fee": 490, "currency": "EUR"}, ...}
    free_from: dict               # {"EUR": 6000, ...}
    carriers: list[str]
    return_window_days: int
    pexels_key: str = ""          # photos des produits ; jamais affichée


def find_php(explicit: str | None) -> str:
    """Exécutable PHP : --php, puis ULTRA_PHP, puis le PATH, puis l'emplacement XAMPP habituel."""
    for candidate in (explicit, os.environ.get("ULTRA_PHP"), shutil.which("php"), r"C:\xampp\php\php.exe"):
        if candidate and (shutil.which(candidate) or Path(candidate).is_file()):
            return candidate
    raise SystemExit("PHP not found: pass --php C:\\xampp\\php\\php.exe (or set ULTRA_PHP).")


def load_app_config(php: str) -> AppConfig:
    """Lit config/config.php avec PHP et renvoie les réglages utiles au générateur."""
    config_file = APP_ROOT / "config" / "config.php"
    if not config_file.is_file():
        raise SystemExit(f"{config_file} is missing: copy config/config.example.php first.")
    code = "echo json_encode(require $argv[1], JSON_THROW_ON_ERROR);"
    result = subprocess.run([php, "-r", code, "--", str(config_file)], capture_output=True, text=True, check=False)
    if result.returncode != 0:
        raise SystemExit(f"Could not read config/config.php: {result.stderr.strip() or result.stdout.strip()}")
    config = json.loads(result.stdout)

    shipping = config.get("shipping") or {}
    if not shipping.get("rates") or not shipping.get("free_from") or not shipping.get("carriers"):
        raise SystemExit("config/config.php has no complete 'shipping' section (rates, free_from, carriers): "
                         "copy it from config/config.example.php.")
    rates = {iso.upper(): {"fee": int(r["fee"]), "currency": str(r["currency"])} for iso, r in shipping["rates"].items()}
    return AppConfig(
        db=config["db"],
        shipping_rates=rates,
        free_from={k: int(v) for k, v in shipping["free_from"].items()},
        carriers=[str(c) for c in shipping["carriers"]],
        return_window_days=int((config.get("returns") or {}).get("window_days", 30)),
        # La variable d'environnement l'emporte (Docker : .env) ; sinon pexels.api_key de config/config.php
        pexels_key=(os.environ.get("PEXELS_API_KEY") or str((config.get("pexels") or {}).get("api_key") or "")).strip(),
    )
