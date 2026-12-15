"""Traduzione di un IDML: scrive una copia con i testi sostituiti da un dizionario {testo italiano: testo inglese}.

  python tools/idml_translate.py estrai   ITALIANO.idml  dizionario.json            (elenca i testi da tradurre)
  python tools/idml_translate.py applica  ITALIANO.idml  dizionario.json  OUT.idml  (scrive l'IDML tradotto)

Il dizionario può essere piatto ({"italiano": "inglese"}) oppure, come data/traduzioni/*.json, avere le sezioni
«cliente» e «tradotti_da_noi».

L'unità è il paragrafo (le parti separate da <Br/>, anche dentro una cella di tabella): il testo tradotto va nel
primo pezzo del paragrafo e gli altri si svuotano, così stili, tabelle e posizioni restano quelli dell'originale.
Il codice EAN scritto in una descrizione («Cod ean 80257…») si conserva e si rimette dopo la traduzione.
Numeri, codici articolo e testi senza lettere non si toccano. Il file si modifica come testo, senza rileggere
l'XML, per non cambiare la struttura che InDesign si aspetta.
"""
from __future__ import annotations

import html
import json
import re
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))

from arnoplast.extract import idml  # noqa: E402

TOKEN = re.compile(r"<Content>(.*?)</Content>|<Content/>|<Br\s*/>|</Cell>|<Cell\b[^>]*>|<Table\b[^>]*>|</Story>", re.S)
SKIP = re.compile(r"^[\d\W_]*$")  # solo numeri e segni: non si traduce


def paragraphs(xml: str) -> list[list[tuple[int, int, str]]]:
    """Paragrafi di una storia come liste di pezzi (inizio, fine, testo) del contenuto nel testo XML."""
    out: list[list[tuple[int, int, str]]] = [[]]
    for m in TOKEN.finditer(xml):
        if m.group(0).startswith("<Content>"):
            out[-1].append((m.start(1), m.end(1), html.unescape(m.group(1))))
        elif not m.group(0).startswith("<Content/>"):
            out.append([])
    return [p for p in out if p]


def _clean(para: list[tuple[int, int, str]]) -> str:
    return " ".join("".join(c[2] for c in para).replace(" ", " ").split())


def units(path: str) -> dict[str, int]:
    """Testi italiani traducibili dell'IDML (senza EAN), con quante volte compaiono."""
    count: dict[str, int] = {}
    with zipfile.ZipFile(path) as z:
        for n in sorted(z.namelist()):
            if re.search(r"Stories/Story_.*\.xml$", n):
                for para in paragraphs(z.read(n).decode("utf-8")):
                    core, _ = idml.split_ean(_clean(para))
                    if core and not SKIP.match(core) and not idml.CODE.fullmatch(core):
                        count[core] = count.get(core, 0) + 1
    return count


def apply(src: str, dictionary: dict[str, str], out: str) -> tuple[int, list[str]]:
    """Scrive l'IDML tradotto. Restituisce (paragrafi tradotti, testi senza traduzione)."""
    done, missing = 0, []
    with zipfile.ZipFile(src) as zin, zipfile.ZipFile(out, "w") as zout:
        for zi in zin.infolist():
            data = zin.read(zi.filename)
            if re.search(r"Stories/Story_.*\.xml$", zi.filename):
                xml = data.decode("utf-8")
                edits: list[tuple[int, int, str]] = []
                for para in paragraphs(xml):
                    t = _clean(para)
                    core, _ = idml.split_ean(t)
                    if not core or SKIP.match(core) or idml.CODE.fullmatch(core):
                        continue
                    en = dictionary.get(core)
                    if en is None:
                        missing.append(core)
                        continue
                    m = idml._EAN_IN_TEXT.search(t)
                    new = en + (" - " + m.group(0).strip(" -–") if m else "")
                    edits.append((para[0][0], para[0][1], html.escape(new, quote=False)))
                    edits += [(a, b, "") for a, b, _ in para[1:]]
                    done += 1
                for a, b, txt in sorted(edits, reverse=True):
                    xml = xml[:a] + txt + xml[b:]
                data = xml.encode("utf-8")
            zout.writestr(zi, data, compress_type=zipfile.ZIP_STORED if zi.filename == "mimetype" else zipfile.ZIP_DEFLATED)
    return done, sorted(set(missing))


def known_pairs(it_path: str, en_path: str) -> dict[str, str]:
    """Traduzioni già fatte dal cliente: testi italiani e inglesi nella stessa posizione di due IDML gemelli."""
    en_frames = idml.read_frames(en_path)
    out: dict[str, str] = {}
    for f in idml.read_frames(it_path):
        e = next((x for x in en_frames if x.page == f.page and abs(x.x - f.x) < 8 and abs(x.y - f.y) < 8), None)
        if e and len(e.paras) == len(f.paras):
            for a, b in zip(f.paras, e.paras):
                a2, _ = idml.split_ean(" ".join(a.replace(" ", " ").split()))
                if a2 and a2 != b and not SKIP.match(a2):
                    out.setdefault(a2, b)
    return out


def load_dictionary(path: str) -> dict[str, str]:
    d = json.loads(Path(path).read_text(encoding="utf-8"))
    if "tradotti_da_noi" in d or "cliente" in d:
        return {**d.get("cliente", {}), **d.get("tradotti_da_noi", {})}
    return {k: v for k, v in d.items() if not k.startswith("_")}


if __name__ == "__main__":
    if len(sys.argv) >= 4 and sys.argv[1] == "estrai":
        d = units(sys.argv[2])
        Path(sys.argv[3]).write_text(json.dumps({k: "" for k in d}, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
        print(f"{len(d)} testi da tradurre in {sys.argv[3]}")
    elif len(sys.argv) == 5 and sys.argv[1] == "applica":
        n, miss = apply(sys.argv[2], load_dictionary(sys.argv[3]), sys.argv[4])
        print(f"{n} paragrafi tradotti; senza traduzione: {len(miss)}")
        for m in miss:
            print("  ", m)
    else:
        sys.exit(__doc__)
