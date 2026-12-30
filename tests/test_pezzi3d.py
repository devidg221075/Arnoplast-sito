"""Modelli 3D nelle schede prodotto (PRODUCT_3D, PARTS_3D, _pezzo3d.html, pezzo3d.css, pezzo3d.js, modelli3d.js)."""
import re
from pathlib import Path

import pytest

from arnoplast.catalog import load_catalog
from arnoplast.site import build as B

ROOT = Path(__file__).resolve().parent.parent
STATIC = ROOT / "site" / "static"
PAGES = {m: f"{path}/index.html" for path, m in B.PRODUCT_3D.items()}


@pytest.fixture(scope="module")
def site(tmp_path_factory):
    out, c = tmp_path_factory.mktemp("site"), load_catalog(ROOT / "data" / "catalog.json")
    for lang in ("it", "en"):
        B.build_site(c, out, lang=lang)
    return out


def test_only_the_chosen_products_have_a_model(site):
    pages = {p.relative_to(site).as_posix() for p in site.rglob("*.html") if "data-q3=" in p.read_text(encoding="utf-8")}
    assert pages == {f"{lang}/{page}" for lang in ("it", "en") for page in PAGES.values()}
    assert set(PAGES) == {"qubo", "roma", "morsa", "moschettone", "barretta", "legatura", "copri", "sirio", "bobina", "disco", "piastrina", "fusion", "kit", "espositore", "parastinco", "martino"} == set(B.PARTS_3D)


@pytest.mark.parametrize("lang", ["it", "en"])
@pytest.mark.parametrize("model", sorted(PAGES))
def test_engine_is_not_loaded_with_the_page(site, lang, model):
    h = (site / lang / PAGES[model]).read_text(encoding="utf-8")
    assert "/static/js/pezzo3d.js" in h and "modelli3d.js" not in h and f'data-q3="{model}"' in h
    assert re.search(rf'<img class="q3-still" src="/static/img/pezzi3d/{model}-900.webp"[^>]*alt="[^"]+3D[^"]*"[^>]*loading="lazy"', h)
    assert all((STATIC / "img" / "pezzi3d" / f"{model}-{w}.webp").is_file() for w in (450, 900))
    assert h.index('id="tre-d"') > h.index('class="articles"')  # la tabella degli articoli resta prima


@pytest.mark.parametrize("model", sorted(PAGES))
def test_list_and_engine_have_the_same_parts(site, model):
    src = (ROOT / "tools" / "pezzi3d" / f"{model}.js").read_text(encoding="utf-8")
    if "const list = [" in src:
        ids = re.findall(r"\['(\w+)', ", src[src.index("const list = ["):src.index("  return {\n    parts:")])
    else:
        ids = re.findall(r"\{ id: '(\w+)'", src)
    listed = re.findall(r'data-part="(\w+)"', (site / "it" / PAGES[model]).read_text(encoding="utf-8"))
    assert tuple(listed) == B.PARTS_3D[model]
    assert sorted(listed) == sorted(ids)


def test_engine_is_local_and_keeps_the_licence():
    js = (STATIC / "js" / "modelli3d.js").read_text(encoding="utf-8")
    assert "SPDX-License-Identifier: MIT" in js and "arno3d" in js
    assert set(re.findall(r"https?://[\w./]+", js)) <= {"http://www.w3.org/1999/xhtml"}
    assert len(js) < 650_000 and (STATIC / "js" / "pezzo3d.js").stat().st_size < 3_000


def test_every_model_has_its_own_small_file():
    engine = (STATIC / "js" / "modelli3d.js").read_text(encoding="utf-8")
    assert "arno3dModels." not in engine.replace("arno3dModels[", "")
    assert {f.stem for f in (STATIC / "js" / "modelli3d").iterdir()} == set(PAGES)
    for model in PAGES:
        js = (STATIC / "js" / "modelli3d" / f"{model}.js").read_text(encoding="utf-8")
        assert "arno3dModels" in js and "arno3dThree" in js and not re.search(r"https?://", js)
        assert len(js) < 20_000  # solo il pezzo: three.js sta nel motore
    used = set().union(*(re.findall(r"\w+", block) for f in (ROOT / "tools" / "pezzi3d").glob("*.js") if f.name != "main.js"
                         for block in re.findall(r"import \{([^}]+)\} from 'three'", f.read_text(encoding="utf-8"))))
    shared = re.findall(r"window\.arno3dThree=\{([^}]*)\}", engine)[0]
    assert used == set(re.findall(r"(\w+):", shared))


def test_family_heroes(site):
    pages = {p.relative_to(site / "it").as_posix() for p in (site / "it").rglob("*.html") if "data-h3=" in p.read_text(encoding="utf-8")}
    assert pages == {f"{f}/index.html" for f in B.FAMILY_3D}
    for fam, model in B.FAMILY_3D.items():
        assert next(p for p, m in B.PRODUCT_3D.items() if m == model).startswith(fam + "/")
        for lang in ("it", "en"):
            h = (site / lang / fam / "index.html").read_text(encoding="utf-8")
            assert f'src="/static/img/pezzi3d/{model}-hero-1280.webp"' in h and "modelli3d.js" not in h
            assert 'href="#prodotti"' in h and 'id="prodotti"' in h and "data-part=" not in h
        assert all((STATIC / "img" / "pezzi3d" / f"{model}-hero-{w}.webp").is_file() for w in (640, 1280))


def test_family_hero_stays_still_with_reduced_motion():
    js = (STATIC / "js" / "hero3d.js").read_text(encoding="utf-8")
    assert "prefers-reduced-motion: reduce" in js and "saveData" in js
    assert "if (still.matches) return;" in (ROOT / "tools" / "pezzi3d" / "main.js").read_text(encoding="utf-8")
