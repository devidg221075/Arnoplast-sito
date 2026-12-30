"""Miniature di serie del menu Prodotti: dalle immagini ferme dei modelli 3D (site/static/img/pezzi3d/<modello>-hero-640.webp)
a site/static/img/menu/<linea>--<categoria>.webp, con la copia piccola per il backoffice (backoffice/public/assets/menu).

Uso: python tools/menu_images.py   (dopo aver cambiato un modello 3D o FAMILY_3D)
"""
from __future__ import annotations

import shutil
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))

from arnoplast.site import menu  # noqa: E402
from arnoplast.site.build import FAMILY_3D  # noqa: E402

COPY = ROOT / "backoffice" / "public" / "assets" / "menu"

if __name__ == "__main__":
    COPY.mkdir(parents=True, exist_ok=True)
    for fam, model in FAMILY_3D.items():
        stem = fam.replace("/", "--")
        menu.render(ROOT / "site" / "static" / "img" / "pezzi3d" / f"{model}-hero-640.webp", menu.STATIC, stem)
        shutil.copyfile(menu.STATIC / f"{stem}.webp", COPY / f"{stem}.webp")
    print(len(FAMILY_3D), "miniature")
