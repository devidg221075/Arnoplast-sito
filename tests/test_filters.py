"""Filtri della pagina famiglia (materiale, tipo): quando compaiono, dati sulle schede, script, nessun filtro inutile."""
import re
from pathlib import Path

from arnoplast.catalog import Article, Family, Product, load_catalog
from arnoplast.site.build import family_filters

ROOT = Path(__file__).resolve().parent.parent
STATIC = ROOT / "site" / "static"


def _prod(slug, materials, kinds=("article",)):
    arts = [Article(f"1000-{i:04d}", {"it": "Art"}, 1, 2, 3, k) for i, k in enumerate(kinds)]
    return Product(slug, {"it": slug}, list(materials), [], [], None, None, arts)


def test_materials_filter_needs_two_materials_and_five_products():
    few = Family("f", {"it": "F"}, [_prod(f"p{i}", ["PP"] if i % 2 else ["PA"]) for i in range(4)])
    assert family_filters(few)["materials"] == []
    same = Family("f", {"it": "F"}, [_prod(f"p{i}", ["PP"]) for i in range(6)])
    assert family_filters(same)["materials"] == []
    ok = Family("f", {"it": "F"}, [_prod(f"p{i}", ["PP"] if i < 4 else ["PA"]) for i in range(6)])
    assert family_filters(ok)["materials"] == ["PP", "PA"]          # dal piu' frequente
    assert family_filters(ok)["unspecified"] is False


def test_unspecified_option_only_when_some_products_have_no_material():
    prods = [_prod(f"p{i}", ["PP"] if i < 3 else ["PA"]) for i in range(5)] + [_prod("senza", [])]
    f = family_filters(Family("f", {"it": "F"}, prods))
    assert f["unspecified"] is True and f["materials"] == ["PP", "PA"]


def test_kind_filter_only_with_more_than_one_kind():
    one = Family("f", {"it": "F"}, [_prod("a", ["PP"], ("article", "article"))])
    assert family_filters(one)["kinds"] == []
    mixed = Family("f", {"it": "F"}, [_prod("a", ["PP"], ("article", "spare")), _prod("b", ["PP"], ("optional",))])
    assert family_filters(mixed)["kinds"] == ["article", "spare", "optional"]


def test_real_catalog_filters_where_they_help():
    cat = load_catalog(ROOT / "data" / "catalog.json")
    by = {(l.slug, f.slug): family_filters(f) for l in cat.lines for f in l.families}
    assert by[("agricoltura", "copripalo")]["materials"][:2] == ["PP", "PE"]
    assert by[("agricoltura", "copripalo")]["kinds"] == ["article", "optional"]
    assert by[("garden", "filo-nylon")] == {"materials": [], "unspecified": False, "kinds": []}
    assert by[("garden", "testine")]["kinds"] == ["article", "spare"]


def test_family_pages_have_filter_bar_data_and_script(tmp_path):
    from arnoplast.site.build import build_site
    cat = load_catalog(ROOT / "data" / "catalog.json")
    for lang in ("it", "en"):
        out = tmp_path / lang
        build_site(cat, out, lang=lang)
        base = out / lang if (out / lang).is_dir() else out
        html = (base / "agricoltura" / "copripalo" / "index.html").read_text(encoding="utf-8")
        assert "data-pfilter" in html and "/static/js/filters.js" in html
        cards = re.findall(r'<li class="pcard" data-m="([^"]+)" data-t="([^"]+)"', html)
        assert len(cards) == 20 and all(m and t for m, t in cards)
        assert html.count('class="pchip"') >= 4
        plain = (base / "garden" / "filo-nylon" / "index.html").read_text(encoding="utf-8")
        assert "data-pfilter" not in plain and "filters.js" not in plain


def test_filter_script_and_css_budget():
    js = (STATIC / "js" / "filters.js").read_text(encoding="utf-8")
    assert "fetch(" not in js and "XMLHttpRequest" not in js and "http" not in js.replace("https://", "")
    assert (STATIC / "css" / "main.css").stat().st_size < 30 * 1024
    css = (STATIC / "css" / "cards.css").read_text(encoding="utf-8")
    assert "html:not(.js) .pfilter { display: none; }" in css and "prefers-reduced-motion" in css
