"""Versione del sito: compare nel piè di pagina e la pagina «novita-sito» elenca le versioni (data/novita.json)."""
import json
from pathlib import Path

from arnoplast.catalog import load_catalog
from arnoplast.site import build as B

ROOT = Path(__file__).resolve().parents[1]


def _build(tmp_path, lang="it"):
    B.build_site(load_catalog(ROOT / "data" / "catalog.json"), tmp_path, lang=lang)


def test_versioni_in_ordine_e_con_voci():
    d = json.loads((ROOT / "data" / "novita.json").read_text(encoding="utf-8"))
    vs = [tuple(int(x) for x in v["versione"].split(".")) for v in d["versioni"]]
    assert vs == sorted(vs, reverse=True) and len(set(vs)) == len(vs)
    assert all(v["voci"] and v["titolo"] and v["data"] for v in d["versioni"])


def test_piede_e_pagina(tmp_path):
    _build(tmp_path, "it")
    _build(tmp_path, "en")
    cur = B.load_novita()["corrente"]["versione"]
    for lang, word in (("it", "Versione del sito"), ("en", "Site version")):
        home = (tmp_path / lang / "index.html").read_text(encoding="utf-8")
        assert f'href="/{lang}/novita-sito/">{word} {cur}</a>' in home
        page = (tmp_path / lang / "novita-sito" / "index.html").read_text(encoding="utf-8")
        assert f"<strong>{cur}</strong>" in page and 'name="robots" content="noindex"' in page and 'lang="it"' in page
    assert "novita-sito" not in (tmp_path / "sitemap.xml").read_text(encoding="utf-8")


def test_senza_dettagli_solo_versioni(tmp_path, monkeypatch):
    real = B.load_novita
    monkeypatch.setattr(B, "load_novita", lambda: dict(real(), dettagli=False))
    _build(tmp_path)
    page = (tmp_path / "it" / "novita-sito" / "index.html").read_text(encoding="utf-8")
    assert "nv-item" in page and "<li>Tutte le pagine" not in page and "0.1.0" in page
