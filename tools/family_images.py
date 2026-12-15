"""Anteprime delle categorie del catalogo (pagina «Agricoltura», «Garden», «Raccolta olive» del sito).

Per ogni categoria prende dal catalogo PDF italiano la pagina di apertura (quella con la fotografia grande e il nome della
categoria), ritaglia la parte di fotografia senza logo e la salva in site/static/img/famiglie/<linea>-<categoria>.webp
(480x360, formato fisso: nessuno spostamento di pagina). Le foto sono quelle del cliente, nei suoi cataloghi.

Uso: python tools/family_images.py   (serve poppler: pdftoppm, pdftotext)
"""
from __future__ import annotations

import json
import subprocess
import tempfile
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "site" / "static" / "img" / "famiglie"
SIZE = (480, 360)
PDF = {"agricoltura": "agricoltura-it", "garden": "garden-it", "olive": "olive-it"}
# Da dove ritagliare (parte della pagina, dall'alto): il logo sta in alto nelle pagine di Agricoltura, in basso in quelle di Garden.
CROP = {"agricoltura": "bottom", "garden": "top", "olive": "bottom"}
DPI = 110
# Pagine di apertura particolari: ritaglio (sinistra, alto, destra) in frazioni della pagina; None = nessuna foto di apertura.
SPECIAL = {("agricoltura", "ferma-teli-e-reti"): (0.53, 0.12, 1.0), ("garden", "espositori"): None}


def first_pages() -> list[tuple[str, str, int]]:
    photos = json.loads((ROOT / "data" / "photos.json").read_text(encoding="utf-8"))
    cat = json.loads((ROOT / "data" / "catalog.json").read_text(encoding="utf-8"))
    out = []
    for line in cat["lines"]:
        for fam in line["families"]:
            pages = [photos[p["image"]]["page"] for p in fam["products"] if p.get("image") in photos]
            if pages:
                out.append((line["slug"], fam["slug"], min(pages)))
    return out


def text_len(pdf: Path, page: int) -> int:
    r = subprocess.run(["pdftotext", "-f", str(page), "-l", str(page), str(pdf), "-"], capture_output=True, text=True, check=True)
    return len("".join(r.stdout.split()))


def opener(pdf: Path, first: int) -> int:
    """La pagina di apertura è quella con meno testo tra la prima dei prodotti e la precedente."""
    return first - 1 if first > 1 and text_len(pdf, first - 1) <= text_len(pdf, first) else first


def crop(im: Image.Image, where: str | tuple) -> Image.Image:
    w, h = im.size
    if isinstance(where, tuple):  # (sinistra, alto, destra) in frazioni: l'altezza segue il formato 4:3
        x0, y0, x1 = round(w * where[0]), round(h * where[1]), round(w * where[2])
        return im.crop((x0, y0, x1, y0 + round((x1 - x0) * SIZE[1] / SIZE[0]))).resize(SIZE, Image.LANCZOS)
    if where == "top":  # Garden: sopra il riquadro del logo (dal 3% al 40% dell'altezza), a destra
        y0, y1 = round(h * 0.03), round(h * 0.40)
        cw = round((y1 - y0) * SIZE[0] / SIZE[1])
        x0 = w - cw  # la foto sta a destra della pagina
        return im.crop((x0, y0, x0 + cw, y1)).resize(SIZE, Image.LANCZOS)
    ch = round(w * SIZE[1] / SIZE[0])
    return im.crop((0, h - ch, w, h)).resize(SIZE, Image.LANCZOS)


def main() -> None:
    OUT.mkdir(parents=True, exist_ok=True)
    with tempfile.TemporaryDirectory() as tmp:
        for line, fam, first in first_pages():
            where = SPECIAL.get((line, fam), CROP[line])
            if where is None:
                (OUT / f"{line}-{fam}.webp").unlink(missing_ok=True)
                print(f"{line}/{fam}: nessuna pagina di apertura")
                continue
            pdf = ROOT / "content" / "source" / f"{PDF[line]}.pdf"
            page = opener(pdf, first)
            base = Path(tmp) / f"{line}-{fam}"
            subprocess.run(["pdftoppm", "-r", str(DPI), "-f", str(page), "-l", str(page), "-png", "-singlefile", str(pdf), str(base)], check=True)
            with Image.open(f"{base}.png") as im:
                crop(im.convert("RGB"), where).save(OUT / f"{line}-{fam}.webp", "WEBP", quality=74, method=6)
            print(f"{line}/{fam}: pagina {page}")


if __name__ == "__main__":
    main()
