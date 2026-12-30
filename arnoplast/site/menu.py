"""Categorie nel menu Prodotti (data/menu.json): ordine, visibilita', nome breve e miniatura. Modificabili dal backoffice («Menu»).

Ogni voce: {"id": "<linea>/<categoria>"} e, solo se servono, "nascosta": true, "nome", "nome_en" (al posto del nome del
catalogo) e "immagine" (file in content/photos/menu). Senza "immagine" vale la miniatura di serie, site/static/img/menu
(tools/menu_images.py). Una categoria del catalogo che manca dal file compare in fondo alla sua linea: nessuna si perde."""
from __future__ import annotations

import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent.parent
DATA = ROOT / "data" / "menu.json"
UPLOADS = ROOT / "content" / "photos" / "menu"
STATIC = ROOT / "site" / "static" / "img" / "menu"
SIZES = {"": 144, "-l": 400}  # elenco (mostrata a 60 px) e riquadro grande della linea con una sola categoria
_FILE = re.compile(r"^[a-z0-9-]+\.png$")


def load() -> list[dict]:
    d = json.loads(DATA.read_text(encoding="utf-8")) if DATA.is_file() else {}
    return [x for x in d.get("categorie", []) if isinstance(x, dict) and x.get("id")]


def upload(entry: dict) -> Path | None:
    """Miniatura caricata dal backoffice, se c'e' davvero (nome semplice, mai un percorso)."""
    name = str(entry.get("immagine") or "")
    p = UPLOADS / name
    return p if _FILE.match(name) and p.is_file() else None


def families(line, lang: str, config: list[dict] | None = None) -> list[dict]:
    """Categorie visibili di una linea del catalogo, nell'ordine del menu: href, label, thumb e thumb_l (None se mancano)."""
    config = load() if config is None else config
    entries = {x["id"]: x for x in config}
    order = {k: i for i, k in enumerate(entries)}
    out = []
    for f in sorted(line.families, key=lambda f: order.get(f"{line.slug}/{f.slug}", len(order))):  # stabile: il resto nell'ordine del catalogo
        e = entries.get(f"{line.slug}/{f.slug}", {})
        if e.get("nascosta"):
            continue
        name = f.name.get(lang) or f.name.get("it") or f.slug
        up = upload(e)
        stem = up.stem if up else f"{line.slug}--{f.slug}"
        has = up is not None or (STATIC / f"{stem}.webp").is_file()
        out.append({"href": f"/{lang}/{line.slug}/{f.slug}/",
                    "label": e.get("nome_en" if lang == "en" else "nome") or name,
                    "thumb": f"/static/img/menu/{stem}.webp" if has else None,
                    "thumb_l": f"/static/img/menu/{stem}-l.webp" if has else None})
    return out


def render(src: Path, dest: Path, stem: str) -> None:
    """Miniature quadrate WebP: un'immagine con fondo trasparente si centra intera, una foto si ritaglia al centro."""
    from PIL import Image, ImageOps
    with Image.open(src) as im:
        im = im.convert("RGBA")
    if im.getchannel("A").getextrema()[0] < 255:
        im = im.crop(im.getchannel("A").getbbox())
        side = round(max(im.size) * 1.06)
        sq = Image.new("RGBA", (side, side), (0, 0, 0, 0))
        sq.paste(im, ((side - im.width) // 2, (side - im.height) // 2))
        im = sq
    else:
        im = ImageOps.fit(im.convert("RGB"), (min(im.size),) * 2, Image.LANCZOS)
    dest.mkdir(parents=True, exist_ok=True)
    for suffix, px in SIZES.items():
        im.resize((px, px), Image.LANCZOS).save(dest / f"{stem}{suffix}.webp", "WEBP", quality=80, method=6)


def write_uploads(out: Path) -> None:
    """Miniature caricate dal backoffice -> out/static/img/menu."""
    for e in load():
        src = upload(e)
        if src is None:
            if e.get("immagine"):
                print(f"ATTENZIONE: miniatura del menu mancante per {e['id']}: uso quella di serie", file=sys.stderr)
            continue
        render(src, out / "static" / "img" / "menu", src.stem)
