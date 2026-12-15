import io
import json
import sys
import zipfile
from pathlib import Path

from arnoplast.extract import idml


def _story(rows, head=("Cod. EAN", "Art.", "Descrizione", "Conf.", "Box")):
    cells = []
    for c, h in enumerate(head):
        cells.append(f'<Cell Name="{c}:0"><Content>{h}</Content></Cell>')
    for r, row in enumerate(rows, 1):
        for c, v in enumerate(row):
            cells.append(f'<Cell Name="{c}:{r}"><Content>{v}</Content></Cell>')
    return (f'<Story><Table ColumnCount="{len(head)}" BodyRowCount="{len(rows)}">'
            + "".join(cells) + "</Table></Story>")


def _idml(tmp_path, name, rows, **kw):
    p = tmp_path / name
    with zipfile.ZipFile(p, "w") as z:
        z.writestr("Stories/Story_u1.xml", _story(rows, **kw))
    return str(p)


def test_legge_righe_con_ean_conf_box(tmp_path):
    p = _idml(tmp_path, "a.idml", [("8025721033412", "1104-0501", "Testina", "", "12"),
                                    ("", "1704-0115C", "Clip", "250", "3000")])
    a, b = idml.read_rows(p)
    assert (a.code, a.ean, a.box, a.conf) == ("1104-0501", "8025721033412", 12, None)
    assert (b.code, b.ean, b.conf, b.box) == ("1704-0115C", "", 250, 3000)


def test_ignora_righe_senza_codice_valido(tmp_path):
    p = _idml(tmp_path, "a.idml", [("", "ABC", "x", "", "1")])
    assert idml.read_rows(p) == []


def test_abbina_per_posizione_anche_con_codici_ripetuti(tmp_path):
    it = idml.read_rows(_idml(tmp_path, "it.idml", [("", "2411-0318", "Rondella", "", "10"),
                                                       ("", "2411-0318", "Rondella", "", "10")]))
    en = idml.read_rows(_idml(tmp_path, "en.idml", [("", "2411-0318", "Washer A", "", "10"),
                                                       ("", "2411-0318", "Washer B", "", "10")]))
    pairs, problems = idml.pair(it, en)
    assert problems == []
    assert [e.description for _, e in pairs] == ["Washer A", "Washer B"]


def test_codice_diverso_in_una_tabella_uguale_si_abbina_per_posizione_con_avviso(tmp_path):
    it = idml.read_rows(_idml(tmp_path, "it.idml", [("", "1104-0501", "A", "", "12")]))
    en = idml.read_rows(_idml(tmp_path, "en.idml", [("", "1104-0502", "B", "", "12")]))
    pairs, problems = idml.pair(it, en)
    assert pairs[0][1] is not None and pairs[0][1].description == "B"
    assert any("1104-0501" in p and "1104-0502" in p and "per posizione" in p for p in problems)


def _two_tables(tmp_path, name, first, second):
    """IDML con due tabelle in storie dai nomi diversi (come tra i file italiano e inglese)."""
    p = tmp_path / name
    with zipfile.ZipFile(p, "w") as z:
        z.writestr("Stories/Story_" + first[0] + ".xml", _story(first[1]))
        z.writestr("Stories/Story_" + second[0] + ".xml", _story(second[1]))
    return str(p)


def test_abbina_le_tabelle_per_codici_anche_se_le_storie_hanno_nomi_diversi(tmp_path):
    a = [("", "1103-0301", "Testina", "", "12")]
    b = [("", "2411-0302", "Semiguscio", "", "1")]
    it = idml.read_rows(_two_tables(tmp_path, "it.idml", ("u10", a), ("u20", b)))
    # nell'inglese i nomi file sono invertiti: in ordine alfabetico la tabella dei ricambi viene per prima
    en = idml.read_rows(_two_tables(tmp_path, "en.idml", ("u20", [("", "1103-0301", "Head", "", "12")]),
                                    ("u10", [("", "2411-0302", "Half shell", "", "1")])))
    pairs, problems = idml.pair(it, en)
    assert problems == []
    assert {r.code: e.description for r, e in pairs} == {"1103-0301": "Head", "2411-0302": "Half shell"}


def test_agricoltura_intestazioni_cod_imb_pallet_e_codici_con_due_lettere(tmp_path):
    p = _idml(tmp_path, "agr.idml", [("1807-0108gr", "Prova", "40", "640", "10240")], head=("Cod.", "Descrizione", "Conf.", "Imb.", "Pallet"))
    (r,) = idml.read_rows(p)
    assert (r.code, r.conf, r.box, r.pallet, r.ean) == ("1807-0108GR", 40, 640, 10240, "")


def test_numeri_con_suffisso_pezzi_e_ean_scritto_nella_descrizione(tmp_path):
    """Raccolta olive: «6000pz», «1 pc» e «Cod ean 80257…» dentro la descrizione."""
    p = _idml(tmp_path, "olive.idml", [
        ("1705-0202", "Chiodo cuci-rete in PP nero (conf. 250pz.)Cod ean 8025721030886", "6000pz"),
        ("2803-0008", "Telo 6x50mt - Cod ean 8025721034228 (rotolo)", "1 pc"),
        ("2801-0404", "Agevolatore EXCELSO Cod. 802572103357", "2pz"),   # 12 cifre: non è un EAN valido
    ], head=("Cod.", "Descrizione", "Imb."))
    a, b, c = idml.read_rows(p)
    assert (a.box, a.ean, a.description) == (6000, "8025721030886", "Chiodo cuci-rete in PP nero (conf. 250pz.)")
    assert (b.box, b.ean, b.description) == (1, "8025721034228", "Telo 6x50mt (rotolo)")
    assert (c.box, c.ean, c.description) == (2, "", "Agevolatore EXCELSO")


# --- schede prodotto -----------------------------------------------------------

def _frame(story, x, y):
    return (f'<TextFrame ParentStory="{story}" ItemTransform="1 0 0 1 {x} {y}"><Properties><PathGeometry>'
            '<GeometryPathType><PathPointArray>'
            '<PathPointType Anchor="0 0"/><PathPointType Anchor="100 50"/>'
            '</PathPointArray></GeometryPathType></PathGeometry></Properties></TextFrame>')


def _story_par(*paras):
    inner = "<Br/>".join(f"<Content>{p}</Content>" for p in paras)
    return f"<Story><CharacterStyleRange>{inner}</CharacterStyleRange></Story>"


def _catalog_idml(tmp_path, name, title, feats):
    p = tmp_path / name
    spread = ('<idPkg:Spread xmlns:idPkg="x"><Spread><Page Name="9" ItemTransform="1 0 0 1 0 0" '
              'GeometricBounds="0 0 800 600"/>'
              + _frame("t1", 10, 10) + _frame("f1", 10, 100) + "</Spread></idPkg:Spread>")
    with zipfile.ZipFile(p, "w") as z:
        z.writestr("designmap.xml", '<Document><idPkg:Spread xmlns:idPkg="x" src="Spreads/Spread_a.xml"/></Document>')
        z.writestr("Spreads/Spread_a.xml", spread)
        z.writestr("Stories/Story_t1.xml", _story_par(title))
        z.writestr("Stories/Story_f1.xml", _story_par(*feats))
    return str(p)


def test_scheda_prodotto_abbina_italiano_e_inglese_per_posizione(tmp_path):
    it = _catalog_idml(tmp_path, "it.idml", "TESTINA STILO", ["CARATTERISTICHE", "Resistente", "Leggera"])
    en = _catalog_idml(tmp_path, "en.idml", "STILO HEAD", ["FEATURES", "Strong", "Light"])
    cards, problems = idml.cards(it, en, {"stilo": "Testina Stilo"})
    c = cards["stilo"]
    assert (c.title_en, c.features_it, c.features_en, c.aligned) == (
        "STILO HEAD", ["Resistente", "Leggera"], ["Strong", "Light"], True)
    assert problems == []


def test_scheda_con_punti_diversi_viene_segnalata(tmp_path):
    it = _catalog_idml(tmp_path, "it.idml", "TESTINA STILO", ["CARATTERISTICHE", "A", "B"])
    en = _catalog_idml(tmp_path, "en.idml", "STILO HEAD", ["FEATURES", "A"])
    cards, problems = idml.cards(it, en, {"stilo": "Testina Stilo"})
    assert cards["stilo"].aligned is False
    assert "2 punti in italiano, 1 in inglese" in problems[0]


def test_titolo_mancante_e_un_problema_non_un_errore(tmp_path):
    it = _catalog_idml(tmp_path, "it.idml", "ALTRO", ["CARATTERISTICHE", "A"])
    cards, problems = idml.cards(it, it, {"stilo": "Testina Stilo"})
    assert cards == {} and "non trovato" in problems[0]


def test_traduzione_idml_sostituisce_i_paragrafi_e_conserva_l_ean(tmp_path):
    sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools"))
    import idml_translate as T

    src = tmp_path / "it.idml"
    with zipfile.ZipFile(src, "w") as z:
        z.writestr("mimetype", "application/vnd.adobe.indesign-idml-package")
        z.writestr("Stories/Story_u1.xml",
                   '<Story><CharacterStyleRange><Content>Pettini in carbonio</Content><Br/>'
                   '<Content>Per lavorare una intera giornata si consiglia di </Content><Content>usare una batteria</Content></CharacterStyleRange>'
                   '<Table><Cell Name="0:1"><Content>Rastrello 9 denti </Content><Content>Cod ean 8025721031463</Content></Cell>'
                   '<Cell Name="1:1"><Content>2pz</Content></Cell><Cell Name="2:1"><Content>2801-0404</Content></Cell></Table></Story>')
    d = {"Pettini in carbonio": "Carbon combs", "Per lavorare una intera giornata si consiglia di usare una batteria": "To work a full day use a battery",
         "Rastrello 9 denti": "9-tooth rake", "2pz": "2 pcs"}
    out = tmp_path / "en.idml"
    n, missing = T.apply(str(src), d, str(out))
    xml = zipfile.ZipFile(out).read("Stories/Story_u1.xml").decode()
    assert n == 4 and missing == []
    assert "<Content>Carbon combs</Content>" in xml and "<Content>To work a full day use a battery</Content><Content></Content>" in xml
    assert "9-tooth rake - Cod ean 8025721031463" in xml and "<Content>2801-0404</Content>" in xml    # codice articolo intatto
    assert zipfile.ZipFile(out).namelist()[0] == "mimetype" and zipfile.ZipFile(out).getinfo("mimetype").compress_type == zipfile.ZIP_STORED
    n2, miss2 = T.apply(str(src), {"2pz": "2 pcs"}, str(tmp_path / "x.idml"))
    assert n2 == 1 and "Pettini in carbonio" in miss2    # senza traduzione: resta com'è ed è elencato


def test_dizionario_inglese_di_raccolta_olive_ha_la_forma_giusta():
    root = Path(__file__).resolve().parents[1]
    d = json.loads((root / "data" / "traduzioni" / "olive-en-2023.json").read_text(encoding="utf-8"))
    assert set(d) >= {"_nota", "cliente", "tradotti_da_noi"} and "DA VERIFICARE" in d["_nota"]
    merged = T_load(root)
    assert len(merged) >= 130 and all(v.strip() for v in merged.values())
    # nessuna traduzione lascia un nome di prodotto dell'italiano senza inglese
    for it in ("RASTRELLO", "CHIODI CUCI-RETE", "RETI PER OLIVE", "AGEVOLATORI"):
        assert merged[it] != it


def T_load(root):
    sys.path.insert(0, str(root / "tools"))
    import idml_translate as T
    return T.load_dictionary(str(root / "data" / "traduzioni" / "olive-en-2023.json"))
