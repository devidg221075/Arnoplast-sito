"""Immagini della testata 3D di Agricoltura: dai rendering ai WebP del sito.

Uso: python tools/impianto3d/immagini.py [cartella con i PNG di scena.py]
Con la cartella, copia prima i PNG (g<n>.png larghi, n<n>.png verticali) in content/impianto3d/<nome>[-alto].jpg.
Poi scrive site/static/img/impianto/<nome>[-alto]-<larghezza>.webp: ogni file <= 250 KB (come tools/hero_images.py).
"""
import sys
from pathlib import Path

from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
SRC, OUT = ROOT / "content" / "impianto3d", ROOT / "site" / "static" / "img" / "impianto"
NAMES = ("impianto", "filare", "rete", "palo")  # viste 0-3 di scena.py, tappe di LINE_TOURS in build.py
WIDE, TALL = (800, 1280, 1920), (420, 840, 1080)
MAX_BYTES = 250 * 1024


def main(renders: Path | None) -> None:
    for d in (SRC, OUT):
        d.mkdir(parents=True, exist_ok=True)
    for i, name in enumerate(NAMES):
        for tag, suffix, widths in (("g", "", WIDE), ("n", "-alto", TALL)):
            src = SRC / f"{name}{suffix}.jpg"
            if renders:
                Image.open(renders / f"{tag}{i}.png").convert("RGB").save(src, quality=93, subsampling=0)
            im = Image.open(src).convert("RGB")
            for w in widths:
                r = im.resize((w, round(im.height * w / im.width)), Image.LANCZOS) if w != im.width else im
                f, q = OUT / f"{name}{suffix}-{w}.webp", 70 if suffix else 80  # verticali: LCP sui telefoni, leggere
                while True:
                    r.save(f, "WEBP", quality=q, method=6)
                    if f.stat().st_size <= MAX_BYTES or q <= 50:
                        break
                    q -= 2
                print(f.name, r.size, f.stat().st_size, f"q{q}")


if __name__ == "__main__":
    main(Path(sys.argv[1]) if len(sys.argv) > 1 else None)
