"""Categorie nel menu Prodotti (data/menu.json): ordine, visibilita', nomi, miniature, allineamento con il backoffice."""
import json
import re
from pathlib import Path

from PIL import Image

from arnoplast.catalog import load_catalog
from arnoplast.site import build as B
from arnoplast.site import menu as MN

ROOT = Path(__file__).resolve().parent.parent
CAT = load_catalog(ROOT / "data" / "catalog.json")
GARDEN = next(x for x in CAT.lines if x.slug == "garden")


def test_config_and_backoffice_copy_are_the_same():
    d = (ROOT / "data/menu.json").read_text(encoding="utf-8")
    assert d == (ROOT / "backoffice/seed/menu.json").read_text(encoding="utf-8")
    known = {f"{ln.slug}/{f.slug}" for ln in CAT.lines for f in ln.families}
    ids = [x["id"] for x in MN.load()]
    assert len(ids) == len(set(ids)) and set(ids) <= known


def test_every_category_has_a_standard_thumbnail_also_in_the_backoffice():
    for ln in CAT.lines:
        for f in ln.families:
            name = f"{ln.slug}--{f.slug}.webp"
            src = ROOT / "site/static/img/menu" / name
            with Image.open(src) as im:
                assert im.size == (144, 144)
            assert src.stat().st_size < 10_000, name
            assert (ROOT / "backoffice/public/assets/menu" / name).read_bytes() == src.read_bytes()


def test_order_hidden_names_and_missing_entries():
    cfg = [{"id": "garden/lame"}, {"id": "garden/testine", "nome": "Testine per decespugliatore"}, {"id": "garden/visiere", "nascosta": True}]
    got = MN.families(GARDEN, "it", cfg)
    assert [x["href"] for x in got[:2]] == ["/it/garden/lame/", "/it/garden/testine/"]
    assert got[1]["label"] == "Testine per decespugliatore"
    assert len(got) == len(GARDEN.families) - 1 and all("visiere" not in x["href"] for x in got)  # chi manca dal file resta nel menu
    assert MN.families(GARDEN, "en", cfg)[1]["label"] == next(f for f in GARDEN.families if f.slug == "testine").name["en"]


def test_uploaded_thumbnail(tmp_path, monkeypatch):
    up = tmp_path / "up"
    up.mkdir()
    Image.new("RGB", (400, 300), "red").save(up / "garden--lame-0a1b2c3d.png")
    cfg = tmp_path / "menu.json"
    cfg.write_text(json.dumps({"categorie": [{"id": "garden/lame", "immagine": "garden--lame-0a1b2c3d.png"},
                                             {"id": "garden/testine", "immagine": "../x.png"}]}), encoding="utf-8")
    monkeypatch.setattr(MN, "UPLOADS", up)
    monkeypatch.setattr(MN, "DATA", cfg)
    lame, testine = MN.families(GARDEN, "it")[:2]
    assert lame["thumb"] == "/static/img/menu/garden--lame-0a1b2c3d.webp"
    assert testine["thumb"] == "/static/img/menu/garden--testine.webp"  # nome non valido: quella di serie
    MN.write_uploads(tmp_path)
    with Image.open(tmp_path / "static/img/menu/garden--lame-0a1b2c3d.webp") as im:
        assert im.size == (144, 144)
    assert (tmp_path / "static/img/menu/garden--lame-0a1b2c3d-l.webp").is_file()


def test_nav_marks_one_link_and_its_parents():
    items = B.nav_state("/it/garden/lame/", "it")
    prod = next(i for i in items if i["key"] == "menu.products")
    line = next(c for c in prod["children"] if c["key"] == "menu.garden")
    assert prod["active"] and line["parent"] and not line.get("current")
    assert [f["href"] for f in line["children"] if f.get("current")] == ["/it/garden/lame/"]
    assert not any(i.get("active") for i in B.nav_state("/it/garden/lame/", "it") if i["key"] != "menu.products")


def test_menu_images_are_lazy_and_sized():
    html = B._env("it").get_template("base.html").render(path="/it/garden/lame/", nav=B.nav_state("/it/garden/lame/", "it"))
    mega = re.search(r'<div class="sub mega".*?</div></div>', html, re.S).group(0)
    imgs = re.findall(r"<img [^>]+>", mega)
    assert imgs and all('loading="lazy"' in i and "width=" in i and "height=" in i and 'alt=""' in i for i in imgs)
