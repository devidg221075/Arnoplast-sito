"""Modello 3D nella scheda del Copripalo Qubo (PRODUCT_3D, _qubo3d.html, qubo3d.css, pezzo3d.js, qubo3d.js)."""
import re
from pathlib import Path

import pytest

from arnoplast.catalog import load_catalog
from arnoplast.site import build as B

ROOT = Path(__file__).resolve().parent.parent
STATIC = ROOT / "site" / "static"
PAGE = "agricoltura/copripalo/copripalo-qubo/index.html"


@pytest.fixture(scope="module")
def site(tmp_path_factory):
    out, c = tmp_path_factory.mktemp("site"), load_catalog(ROOT / "data" / "catalog.json")
    for lang in ("it", "en"):
        B.build_site(c, out, lang=lang)
    return out


def test_only_the_chosen_product_has_the_model(site):
    pages = {p.relative_to(site).as_posix() for p in site.rglob("*.html") if "data-q3 " in p.read_text(encoding="utf-8")}
    assert pages == {f"it/{PAGE}", f"en/{PAGE}"}
    assert B.PRODUCT_3D == {PAGE.removesuffix("/index.html")}


@pytest.mark.parametrize("lang", ["it", "en"])
def test_engine_is_not_loaded_with_the_page(site, lang):
    h = (site / lang / PAGE).read_text(encoding="utf-8")
    assert "/static/js/pezzo3d.js" in h and "qubo3d.js" not in h
    assert re.search(r'<img class="q3-still"[^>]*alt="[^"]+3D[^"]*"[^>]*loading="lazy"', h)
    assert h.index('id="tre-d"') > h.index('class="articles"')  # la tabella degli articoli resta prima


def test_every_part_of_the_engine_is_in_the_list(site):
    ids = set(re.findall(r"^    \['(\w+)', |\], \['(\w+)', |, \['(\w+)', ", (ROOT / "tools/qubo3d/main.js").read_text(encoding="utf-8"), re.M))
    ids = {x for t in ids for x in t if x}
    listed = re.findall(r'data-part="(\w+)"', (site / "it" / PAGE).read_text(encoding="utf-8"))
    assert len(listed) == len(set(listed)) == 10 and set(listed) <= ids


def test_engine_is_local_and_keeps_the_licence():
    js = (STATIC / "js" / "qubo3d.js").read_text(encoding="utf-8")
    assert "SPDX-License-Identifier: MIT" in js and "arnoQubo3d" in js
    assert set(re.findall(r"https?://[\w./]+", js)) <= {"http://www.w3.org/1999/xhtml"}
    assert len(js) < 650_000 and (STATIC / "js" / "pezzo3d.js").stat().st_size < 3_000
