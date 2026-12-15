from pathlib import Path

from arnoplast.catalog import load_catalog
from arnoplast.site.build import build_site
from arnoplast.site.redirects import load_redirects

ROOT = Path(__file__).resolve().parent.parent
CSV = ROOT / "data" / "redirects.csv"


def test_every_redirect_target_exists_in_dist(tmp_path):
    build_site(load_catalog(ROOT / "data" / "catalog.json"), tmp_path)
    rows = load_redirects(CSV)
    assert rows
    missing = [new for _, new in rows if not (tmp_path / new.lstrip("/") / "index.html").is_file()]
    assert not missing, missing


def test_no_redirect_loops():
    rows = load_redirects(CSV)
    olds = {o for o, _ in rows}
    for old, new in rows:
        assert old != new
        assert new not in olds, (old, new)


def test_old_paths_unique():
    olds = [o for o, _ in load_redirects(CSV)]
    assert len(olds) == len(set(olds))


def test_all_old_paths_start_with_slash_and_have_no_domain():
    for old, new in load_redirects(CSV):
        for p in (old, new):
            assert p.startswith("/") and "://" not in p and not p.startswith("//"), p


def test_self_redirects_are_dropped_from_the_generated_rules():
    """«/en» → «/en/» resta nell'elenco dei vecchi indirizzi, ma non si scrive nelle regole: su Apache varrebbe anche per
    «/en/» e darebbe un giro infinito di reindirizzamenti (nuovo.arnoplast.it/en/ non si apriva)."""
    from arnoplast.site.redirects import without_self_redirects

    rows = [("/en", "/en/"), ("/it/", "/it"), ("/vecchia", "/it/nuova/")]
    assert without_self_redirects(rows) == [("/vecchia", "/it/nuova/")]


def test_generated_htaccess_never_redirects_a_page_that_exists(tmp_path):
    """Nessuna regola di .htaccess deve scattare per un indirizzo che è una pagina vera del sito (altrimenti non si apre):
    si provano tutte le pagine costruite, in italiano e in inglese, con e senza la barra finale."""
    import re

    build_site(load_catalog(ROOT / "data" / "catalog.json"), tmp_path)
    rules = re.findall(r'RedirectMatch 301 "([^"]+)" "([^"]+)"', (tmp_path / ".htaccess").read_text(encoding="utf-8"))
    assert rules
    # Le pagine «spostata» (con il reindirizzamento nell'HTML) esistono apposta per i server senza regole: si escludono.
    pages = ["/" + p.parent.relative_to(tmp_path).as_posix() + "/" for p in tmp_path.rglob("index.html")
             if p.parent != tmp_path and 'http-equiv="refresh"' not in p.read_text(encoding="utf-8")]
    assert "/en/" in pages and "/it/" in pages
    hit = [(page, pat) for page in pages for pat, _ in rules if re.search(pat, page) or re.search(pat, page.rstrip("/"))]
    assert not hit, hit[:5]
    # e nessuna regola rimanda a un indirizzo che la stessa regola intercetta (giro infinito)
    assert not [(pat, tgt) for pat, tgt in rules if re.search(pat, tgt)]
