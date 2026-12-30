"""Testata "dall'impianto al pezzo" della pagina Agricoltura (LINE_TOURS, _tour.html, tour.css, tour.js)."""
import re
from pathlib import Path

import pytest

from arnoplast.catalog import load_catalog
from arnoplast.site import build as B
from arnoplast.site.i18n import t

ROOT = Path(__file__).resolve().parent.parent
STATIC = ROOT / "site" / "static"


@pytest.fixture(scope="module")
def site(tmp_path_factory):
    out, c = tmp_path_factory.mktemp("site"), load_catalog(ROOT / "data" / "catalog.json")
    for lang in ("it", "en"):
        B.build_site(c, out, lang=lang)
    return out, c


def tour(out, lang="it"):
    h = (out / lang / "agricoltura" / "index.html").read_text(encoding="utf-8")
    return h[h.index('<section class="tour" data-tour>'):h.index('<section class="wrap section" id="famiglie">')]


@pytest.mark.parametrize("lang", ["it", "en"])
def test_every_family_is_linked_once_with_catalog_numbers(site, lang):
    out, c = site
    h, fams = tour(out, lang), {f.slug: len(f.products) for f in c.lines[0].families}
    lists = "".join(re.findall(r'<ul class="tour-fams">.*?</ul>', h, re.S))
    got = {s: int(n) for s, n in re.findall(rf'href="/{lang}/agricoltura/([\w-]+)/">[^<]+<span>(\d+) ', lists)}
    assert got == fams
    spots = re.findall(r'<a class="tour-spot"[^>]*>', h)
    assert sorted(re.search(r'agricoltura/([\w-]+)/', s).group(1) for s in spots) == sorted(fams)
    for s in spots:  # ripetono gli elenchi: solo per il puntatore
        assert 'tabindex="-1"' in s and 'aria-hidden="true"' in s
        at = [float(v) for v in re.search(r'data-at="([^"]+)"', s).group(1).split(",")]
        assert len(at) == 4 and all(0 < v < 1 for v in at)


@pytest.mark.parametrize("lang", ["it", "en"])
def test_images_are_labelled_as_reconstruction(site, lang):
    h = tour(site[0], lang)
    n = len(B.LINE_TOURS["agricoltura"])
    assert h.count(f'<p class="tour-tag">{t("tour.label", lang)}</p>') == n
    alts = re.findall(r'<img\b[^>]*alt="([^"]+)"', h)
    assert len(alts) == len(set(alts)) == n and all("3D" in a for a in alts)


def test_first_image_has_priority_and_others_wait(site):
    imgs = re.findall(r"<img\b[^>]*>", tour(site[0]))
    assert 'fetchpriority="high"' in imgs[0] and all('loading="lazy"' in i and "fetchpriority" not in i for i in imgs[1:])


def test_opening_keeps_breadcrumb_title_and_shortcuts(site):
    h = tour(site[0])
    assert h.count("<h1") == 1 and h.count("<h2") == 3
    assert 'class="breadcrumb hx-crumb"' in h and 'href="#famiglie"' in h


def test_tour_assets_only_on_that_page(site):
    out, _ = site
    for f in out.rglob("*.html"):
        has = "/static/js/tour.js" in f.read_text(encoding="utf-8")
        assert has == (f.relative_to(out).as_posix() in ("it/agricoltura/index.html", "en/agricoltura/index.html")), f


def test_static_layout_without_js_or_with_reduced_motion():
    css, js = ((STATIC / d / f"tour.{d}").read_text(encoding="utf-8") for d in ("css", "js"))
    cond = "(prefers-reduced-motion: no-preference) and (min-height: 500px)"
    assert cond in js and css.count(f"@media {cond}") == 2
    base = css[:css.index(f"@media {cond}")]
    assert ".js" not in re.sub(r"/\*.*?\*/", "", base, flags=re.S) and "sticky" not in base.split("*/", 1)[1]
    assert "http" not in css + js and "fetch(" not in js


def test_missing_family_or_image_falls_back(site, monkeypatch, tmp_path):
    line = site[1].lines[0]
    monkeypatch.setitem(B.LINE_TOURS, line.slug, [("palo", "palo", {"non-esiste": (.1, .1, .1, .1)})])
    assert B.line_tour(line, "it") is None
    monkeypatch.undo()
    monkeypatch.setattr(B, "TOUR_IMG_DIR", tmp_path)
    assert B.line_tour(line, "it") is None
