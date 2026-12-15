"""Lettura delle tabelle articoli dai file IDML di InDesign.

Un IDML è uno zip di XML: ogni tabella del catalogo (Cod. EAN, Art., Descrizione,
Conf., Box) è una <Table> dentro una storia. Qui si leggono le righe, senza
toccare il catalogo. L'abbinamento italiano/inglese si fa per tabelle (stessa
pagina, stessa sequenza di codici articolo), poi riga per riga.
Gemello in PHP: backoffice/src/Idml.php (devono dare gli stessi risultati).
"""
from __future__ import annotations

import re
import zipfile
from dataclasses import dataclass

from defusedxml import ElementTree as ET

# codici: 4 cifre, trattino, 3-4 cifre, al massimo due lettere (1807-0108GR, 1704-0115C, 1705-301S)
CODE = re.compile(r"\d{4}-\d{3,4}[A-Za-z]{0,2}")
EAN = re.compile(r"\d{13}")

# intestazioni delle colonne, in tutte le varianti trovate nei cataloghi (italiano e inglese)
_HEAD = {
    "ean": ("cod. ean", "ean"),
    "code": ("art.", "art", "cod.", "cod", "item", "item no.", "code"),
    "conf": ("conf.", "conf", "pack", "pack."),
    "box": ("box", "imb.", "imb", "carton"),
    "pallet": ("pallet",),
}


@dataclass
class Row:
    story: str
    code: str
    ean: str
    description: str
    conf: int | None
    box: int | None
    spare: bool  # tabella «parti di ricambio»
    pallet: int | None = None  # solo nei cataloghi che hanno la colonna «Pallet» (Agricoltura)
    pos: tuple | None = None  # (pagina, x, y) del riquadro della tabella
    tab: tuple | None = None  # (storia, numero della tabella nella storia): le righe della stessa tabella hanno lo stesso valore


def _text(el) -> str:
    return "".join(x.text or "" for x in el.iter("Content")).strip()


def _cell_text(el) -> str:
    """Testo di una cella: i paragrafi (separati da <Br/>) uniti da uno spazio, spazi doppi e a capo rigido tolti."""
    return " ".join(" ".join(p.replace(" ", " ").split()) for p in _paras(el))


def _int(v: str) -> int | None:
    """Numero intero; ammessi i punti delle migliaia e il suffisso dei pezzi («6000pz», «1 pc»)."""
    v = re.sub(r"\s*(pz|pcs?|pezzi?)\.?$", "", v.replace(" ", " ").strip(), flags=re.I).replace(".", "").strip()
    return int(v) if v.isdigit() else None


# «Cod ean 8025721030886», «Cod. EAN: 8025721030886», «Cd ean …», «Cod. 802572103357»: l'EAN scritto dentro la descrizione
_EAN_IN_TEXT = re.compile(r"\s*[-–]?\s*\bCo?d\.?\s*(?:ean\.?\s*:?\s*)?(\d{12,13})\b", re.I)


def split_ean(description: str) -> tuple[str, str]:
    """(descrizione senza l'EAN, EAN). L'EAN vale solo se ha 13 cifre."""
    m = _EAN_IN_TEXT.search(description)
    if not m:
        return description, ""
    cleaned = description[:m.start()] + " " + description[m.end():]
    return " ".join(cleaned.replace(" ", " ").split()), (m.group(1) if len(m.group(1)) == 13 else "")


def _column(head: list[str], kind: str) -> int | None:
    for i, h in enumerate(head):
        if h.strip().lower() in _HEAD[kind]:
            return i
    return None


def read_rows(path: str) -> list[Row]:
    """Righe di tutte le tabelle articoli dell'IDML, in ordine di pagina e di posizione sul foglio."""
    rows: list[Row] = []
    with zipfile.ZipFile(path) as z:
        names = sorted(n for n in z.namelist() if re.search(r"Stories/Story_.*\.xml$", n))
        for name in names:
            root = ET.fromstring(z.read(name))
            story = name.rsplit("Story_", 1)[1][:-4]
            for ti, tb in enumerate(root.iter("Table")):
                cols = int(tb.get("ColumnCount") or 0)
                cells: dict[tuple[int, int], str] = {}
                for c in tb.findall("Cell"):
                    a, b = c.get("Name").split(":")
                    cells[(int(a), int(b))] = _cell_text(c)
                head = [cells.get((i, 0), "") for i in range(cols)]
                ic, ie = _column(head, "code"), _column(head, "ean")
                if ic is None:
                    # Liste di viteria senza intestazione: codice, descrizione, quantità (righe da 0, la prima può essere un titolo).
                    n = int(tb.get("BodyRowCount") or 0)
                    for r in range(0, n + 1):
                        code = cells.get((0, r), "").strip()
                        if cols >= 3 and CODE.fullmatch(code):
                            rows.append(Row(story=story, code=code.upper(), ean="", description=cells.get((1, r), ""),
                                            conf=_int(cells.get((2, r), "")), box=None, spare=True, tab=(story, ti)))
                    continue
                icf, ib, ipl = _column(head, "conf"), _column(head, "box"), _column(head, "pallet")
                idesc = next((i for i, h in enumerate(head) if h.lower().startswith("descri")), None)
                spare = "ricambio" in " ".join(head).lower() or "spare" in " ".join(head).lower()
                for r in range(1, int(tb.get("BodyRowCount") or 0) + 1):
                    code = cells.get((ic, r), "").strip()
                    if not CODE.fullmatch(code):
                        continue
                    ean = cells.get((ie, r), "") if ie is not None else ""
                    desc, ean_in_text = split_ean(cells.get((idesc, r), "") if idesc is not None else "")
                    if not EAN.fullmatch(ean):
                        ean = ean_in_text
                    rows.append(Row(
                        story=story,
                        code=code.upper(),
                        ean=ean if EAN.fullmatch(ean) else "",
                        description=desc,
                        conf=_int(cells.get((icf, r), "")) if icf is not None else None,
                        box=_int(cells.get((ib, r), "")) if ib is not None else None,
                        spare=spare,
                        pallet=_int(cells.get((ipl, r), "")) if ipl is not None else None,
                        tab=(story, ti),
                    ))
    return _place(path, rows)


def _place(path: str, rows: list[Row]) -> list[Row]:
    """Assegna a ogni tabella la sua posizione sul foglio (pagina, x, y) e mette le righe in quell'ordine.
    I nomi dei file delle storie cambiano da un IDML all'altro e non servono ad abbinare italiano e inglese."""
    where: dict[str, tuple[str, int, int]] = {}
    try:
        frames = read_frames(path)
    except KeyError:  # IDML senza designmap: nessuna posizione, si resta nell'ordine del file
        frames = []
    for f in frames:
        if f.table and f.story not in where:
            where[f.story] = (f.page, round(f.x), round(f.y))
    for r in rows:
        r.pos = where.get(r.story)
    idx = {id(r): i for i, r in enumerate(rows)}

    def order(r: Row):
        if r.pos is None:
            return (10**6, 0, 0, idx[id(r)])
        page, x, y = r.pos
        return (int(page) if page.isdigit() else 10**5, y, x, idx[id(r)])

    return sorted(rows, key=order)


def _tables(rows: list[Row]) -> list[list[Row]]:
    out: dict[tuple, list[Row]] = {}
    for r in rows:
        out.setdefault(r.tab or ("?", id(r)), []).append(r)
    return list(out.values())


def _align(a: list[str], b: list[str]) -> list[tuple[int, int | None]]:
    """Allinea due sequenze di codici (sottosequenza comune più lunga): uguali con uguali; tra due punti fissi, un
    blocco di uguale lunghezza ma codici diversi (refusi) si abbina riga per riga; il resto resta senza corrispondente.
    Stessa logica in backoffice/src/Idml.php."""
    n, m = len(a), len(b)
    L = [[0] * (m + 1) for _ in range(n + 1)]
    for i in range(n - 1, -1, -1):
        for j in range(m - 1, -1, -1):
            L[i][j] = L[i + 1][j + 1] + 1 if a[i] == b[j] else max(L[i + 1][j], L[i][j + 1])
    fixed: list[tuple[int, int]] = []
    i = j = 0
    while i < n and j < m:
        if a[i] == b[j]:
            fixed.append((i, j))
            i, j = i + 1, j + 1
        elif L[i + 1][j] >= L[i][j + 1]:
            i += 1
        else:
            j += 1
    fixed.append((n, m))
    out: list[tuple[int, int | None]] = []
    pi = pj = 0
    for fi, fj in fixed:
        if fi - pi == fj - pj:
            out += [(pi + k, pj + k) for k in range(fi - pi)]
        else:
            out += [(k, None) for k in range(pi, fi)]
        if fi < n:
            out.append((fi, fj))
        pi, pj = fi + 1, fj + 1
    return out


def pair(it_rows: list[Row], en_rows: list[Row]) -> tuple[list[tuple[Row, Row | None]], list[str]]:
    """Collega italiano e inglese riga per riga.

    I due IDML hanno lo stesso impaginato, ma le posizioni di un riquadro cambiano di qualche punto da una lingua
    all'altra e i nomi dei file interni sono diversi. Si abbinano quindi le tabelle: prima quelle con la stessa
    sequenza di codici articolo sulla stessa pagina, poi quelle con la stessa sequenza su un'altra pagina, poi quelle
    che hanno almeno metà dei codici in comune (refusi o righe in più), infine la tabella che resta sulla stessa pagina.
    Dentro una tabella le righe si abbinano per codice; dove i codici differiscono ma la tabella ha lo stesso numero
    di righe nello stesso punto, per posizione. Ogni abbinamento «per posizione» o tra tabelle diverse è segnalato,
    perché può nascondere un errore dei file. Una tabella senza corrispondente resta senza inglese.
    """
    problems: list[str] = []
    it_tabs, en_tabs = _tables(it_rows), _tables(en_rows)
    page_of = lambda t: t[0].pos[0] if t[0].pos else None  # noqa: E731
    seq = lambda t: [r.code for r in t]  # noqa: E731
    used: set[int] = set()
    match: dict[int, int] = {}

    def take(i: int, j: int) -> None:
        match[i] = j
        used.add(j)

    for i, t in enumerate(it_tabs):      # 1) stessa sequenza, stessa pagina
        j = next((j for j, e in enumerate(en_tabs) if j not in used and page_of(e) == page_of(t) and seq(e) == seq(t)), None)
        if j is not None:
            take(i, j)
    for i, t in enumerate(it_tabs):      # 2) stessa sequenza, altra pagina
        if i not in match:
            j = next((j for j, e in enumerate(en_tabs) if j not in used and seq(e) == seq(t)), None)
            if j is not None:
                take(i, j)
                problems.append(f"{t[0].code}…{t[-1].code}: tabella a pagina {page_of(t)} in italiano, a pagina {page_of(en_tabs[j])} in inglese")
    for i, t in enumerate(it_tabs):      # 3) almeno metà dei codici in comune (preferendo la stessa pagina)
        if i in match:
            continue
        best, score = None, 0.0
        for j, e in enumerate(en_tabs):
            if j in used:
                continue
            common = len(set(seq(t)) & set(seq(e))) / max(len(t), len(e))
            common += 0.01 if page_of(e) == page_of(t) else 0
            if common > score:
                best, score = j, common
        if best is not None and score >= 0.5:
            take(i, best)
    for i, t in enumerate(it_tabs):      # 4) «in ogni caso»: la tabella che resta sulla stessa pagina, anche con pochi codici in comune
        if i in match:
            continue
        free = [j for j, e in enumerate(en_tabs) if j not in used and page_of(e) == page_of(t)]
        if len(free) == 1 or (free and any(set(seq(t)) & set(seq(en_tabs[j])) for j in free)):
            j = max(free, key=lambda j: len(set(seq(t)) & set(seq(en_tabs[j]))))
            take(i, j)
            problems.append(f"pagina {page_of(t)}: tabella {t[0].code}…{t[-1].code} abbinata a {en_tabs[j][0].code}…{en_tabs[j][-1].code} con pochi codici in comune")

    pairs: list[tuple[Row, Row | None]] = []
    for i, t in enumerate(it_tabs):
        if i not in match:
            problems.append(f"{t[0].code}…{t[-1].code} (pagina {page_of(t)}): nessuna tabella inglese corrispondente")
            pairs += [(r, None) for r in t]
            continue
        e = en_tabs[match[i]]
        seen: set[int] = set()
        for a, b in _align(seq(t), seq(e)):
            r = t[a]
            if b is None:
                problems.append(f"{r.code} (pagina {page_of(t)}): riga senza corrispondente inglese")
                pairs.append((r, None))
                continue
            seen.add(b)
            x = e[b]
            if x.code != r.code:
                problems.append(f"pagina {page_of(t)}: {r.code} in italiano abbinato per posizione a {x.code} in inglese")
            for f in ("ean", "conf", "box", "pallet"):
                if getattr(r, f) != getattr(x, f):
                    problems.append(f"{r.code}: {f} diverso tra le lingue ({getattr(r, f)} / {getattr(x, f)})")
            pairs.append((r, x))
        for b in range(len(e)):
            if b not in seen:
                problems.append(f"{e[b].code}: riga solo nel file inglese (pagina {page_of(e)})")
    for j, e in enumerate(en_tabs):
        if j not in used:
            problems.append(f"{e[0].code}…{e[-1].code}: tabella presente solo nel file inglese")
    return pairs, problems


# --- pagine e schede prodotto -------------------------------------------------

@dataclass
class Frame:
    page: str
    x: float
    y: float
    text: str
    paras: list[str]
    table: bool
    story: str = ""


def _paras(root) -> list[str]:
    """Paragrafi di una storia, escluse le tabelle (i <Br/> separano i paragrafi)."""
    out: list[list[str]] = [[]]

    def walk(e) -> None:
        for c in e:
            if c.tag == "Table":
                continue
            if c.tag == "Content":
                out[-1].append(c.text or "")
            elif c.tag == "Br":
                out.append([])
            else:
                walk(c)

    walk(root)
    return [t for t in ("".join(x).strip() for x in out) if t]


def _nums(s: str) -> list[float]:
    return [float(v) for v in s.split()]


def read_frames(path: str) -> list[Frame]:
    """Tutti i riquadri di testo di ogni pagina, con posizione e paragrafi."""
    frames: list[Frame] = []
    with zipfile.ZipFile(path) as z:
        names = set(z.namelist())
        design = ET.fromstring(z.read("designmap.xml"))
        spreads = [e.get("src") for e in design.iter()
                   if e.tag.endswith("Spread") and (e.get("src") or "").startswith("Spreads/")]
        stories: dict[str, object] = {}
        for src in spreads:
            sp = ET.fromstring(z.read(src)).find("Spread")
            pages = []
            for pg in sp.findall("Page"):
                t, b = _nums(pg.get("ItemTransform")), _nums(pg.get("GeometricBounds"))
                pages.append((pg.get("Name"), t[4], t[4] + b[3] - b[1]))
            for tf in sp.iter("TextFrame"):
                t = _nums(tf.get("ItemTransform"))
                pts = [tuple(map(float, p.get("Anchor").split())) for p in tf.iter("PathPointType")]
                if not pts:
                    continue
                x, y = t[4] + min(p[0] for p in pts), t[5] + min(p[1] for p in pts)
                page = next((n for n, a, b in pages if a - 5 <= x <= b), None)
                sid = tf.get("ParentStory")
                fn = f"Stories/Story_{sid}.xml"
                if page is None or fn not in names:
                    continue
                root = stories.get(sid) or stories.setdefault(sid, ET.fromstring(z.read(fn)))
                text = _text(root)
                if text:
                    frames.append(Frame(page, x, y, text, _paras(root), root.find(".//Table") is not None, sid))
    return frames


def _norm(s: str) -> str:
    return " ".join(re.sub(r"\W+", " ", s.lower()).split())


@dataclass
class Card:
    page: str
    title_en: str | None
    features_it: list[str]
    features_en: list[str]
    aligned: bool  # stesso numero di punti in italiano e inglese
    ambiguous: bool = False  # pagina con più prodotti o titolo ripetuto: da verificare a mano


def cards(it_path: str, en_path: str, names: dict[str, str]) -> tuple[dict[str, Card], list[str]]:
    """Scheda di ogni prodotto: titolo e caratteristiche in italiano e inglese.

    `names` = {codice scheda: nome italiano}. Il titolo si trova per nome sulla
    pagina; la caratteristiche sono il riquadro «CARATTERISTICHE» più vicino sotto
    il titolo; l'inglese è il riquadro nella stessa posizione dello stesso foglio.
    """
    it, en = read_frames(it_path), read_frames(en_path)
    problems: list[str] = []

    def twin(f: Frame) -> Frame | None:
        return next((e for e in en if e.page == f.page and abs(e.x - f.x) < 1 and abs(e.y - f.y) < 1), None)

    out: dict[str, Card] = {}
    for slug, name in names.items():
        hits = [f for f in it if not f.table and _norm(f.text) == _norm(name)]
        if not hits:
            problems.append(f"{slug}: titolo «{name}» non trovato nell'IDML")
            continue
        t = hits[0]
        feats = [f for f in it if f.page == t.page and not f.table
                 and f.text.upper().startswith("CARATTERISTICHE") and f.y >= t.y - 5]
        feat = min(feats, key=lambda f: f.y - t.y) if feats else None
        on_page = sum(1 for f in it if f.page == t.page and not f.table and f.text.upper().startswith("CARATTERISTICHE"))
        ambiguous = len(hits) > 1 or on_page > 1
        te, fe = twin(t), (twin(feat) if feat else None)
        fi = feat.paras[1:] if feat else []
        fn = fe.paras[1:] if fe else []
        aligned = bool(fe) and len(fi) == len(fn)
        if ambiguous:
            problems.append(f"{slug}: pagina con più prodotti o titolo ripetuto: nome e caratteristiche da verificare a mano, non proposti")
        elif feat and not aligned:
            problems.append(f"{slug}: {len(fi)} punti in italiano, {len(fn)} in inglese (le lingue restano indipendenti)")
        out[slug] = Card(t.page, te.text if te else None, fi, fn, aligned, ambiguous)
    return out, problems
