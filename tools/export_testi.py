"""Esporta i testi fissi del sito per il backoffice: backoffice/seed/testi.json.

Contiene i gruppi (per pagina), i testi originali italiani e inglesi e l'elenco dei testi legali esclusi.
Rilanciare dopo ogni modifica a i18n.py / i18n_en.py (un test controlla che il file sia aggiornato).
Uso: python tools/export_testi.py
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT))

from arnoplast.site import build as site_build, i18n, pagetexts, texts  # noqa: E402,F401  (build registra i testi della storia e degli imballaggi)

# (id, nome per il cliente, a cosa serve, prefissi delle chiavi)
GROUPS = [
    ("home", "Home: testata e primo schermo", "Titolo, sottotitolo e scritte della prima schermata della home.", ("home.", "hs.")),
    ("home2", "Home: sezioni", "Le sezioni sotto la testata: ricerca, preventivo in tre passi, famiglie, azienda.", ("hv.",)),
    ("company", "Azienda", "Etichette della pagina Azienda (la storia è nel gruppo «Azienda: la storia»).", ("co.",)),
    ("story", "Azienda: la storia", "Titoli e testi della storia dell'azienda (pagina Azienda): tappe 1975, 1983, anni Ottanta e Novanta, e «Oggi».", ("story.",)),
    ("packaging", "Azienda: imballaggi", "Pagina Imballaggi: titolo, paragrafi, righe della tabella (imballaggio, codice, raccolta) e nota. Nei paragrafi **parola** diventa grassetto.", ("pack.",)),
    ("contacts", "Contatti", "Pagina Contatti e modulo di contatto.", ("ct.", "contacts.")),
    ("corp", "Dati societari e contatti", "Ragione sociale, indirizzo, telefoni, e-mail, partita IVA, REA, capitale sociale: compaiono nel piè di pagina, in Contatti, nella home e nei dati per i motori di ricerca. Valgono per italiano e inglese. Solo amministratore.", ("corp.",)),
    ("links", "Collegamenti social e app", "Indirizzi di Facebook, LinkedIn, Instagram, App Store e Google Play (devono iniziare con https://). Valgono per italiano e inglese. Solo amministratore.", ("link.",)),
    ("usertypes", "Contatti: tipologia utente", "Le voci del menu «Tipologia utente» del modulo Contatti: il testo italiano è anche quello che arriva nella richiesta.", ("ut.",)),
    ("heroalt", "Testi alternativi delle foto di testata", "Descrizioni (per chi non vede le immagini e per i motori di ricerca) delle grandi foto in alto nelle pagine.", ("hero.",)),
    ("meta", "Descrizioni per i motori di ricerca", "Il breve testo che i motori di ricerca mostrano sotto il titolo delle pagine Fiere e Cataloghi.", ("meta.",)),
    ("quote", "Preventivo e moduli", "Pagina Richiesta di preventivo, messaggi dei moduli.", ("quote.", "form.", "qty.", "card.")),
    ("fairs", "Fiere", "Testi della pagina Fiere (le singole fiere sono in «Fiere»).", ("fairs.",)),
    ("openday", "Open Day", "Testo della pagina Open Day.", ("od.",)),
    ("gallery", "Galleria", "Testi della pagina Galleria.", ("gallery.",)),
    ("videos", "Video e tutorial", "Testi della pagina Video e tutorial.", ("vid.", "video.")),
    ("catalogs", "Cataloghi e sfoglia catalogo", "Pagina Cataloghi e download, visualizzatore sfogliabile.", ("cat.", "flip.")),
    ("products", "Prodotti, famiglie e linee", "Etichette delle schede prodotto, famiglie e linee.", ("product.", "family.", "filter.", "line.", "col.", "pk.")),
    ("tour", "Agricoltura: testata in 3D", "Titoli, testi e descrizioni delle quattro tappe della testata della pagina Agricoltura (impianto, filare, rete, palo).", ("tour.",)),
    ("q3", "Pezzi in 3D: pulsanti", "Titolo, pulsanti e messaggi comuni ai modelli 3D nelle schede prodotto e nelle testate di categoria.", ("q3.", "h3.")),
    ("qubo", "Copripalo Qubo in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Copripalo Qubo.", ("qubo.",)),
    ("roma", "Placchetta Roma in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Placchetta Roma.", ("roma.",)),
    ("morsa", "Clips Morsa 70 in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Clips Morsa 70.", ("morsa.",)),
    ("moschettone", "Moschettone Autobloccante in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Moschettone Autobloccante.", ("moschettone.",)),
    ("barretta", "Barretta Sostegno 165 in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Barretta Sostegno 165.", ("barretta.",)),
    ("legatura", "Gancio B2 in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Gancio B2.", ("legatura.",)),
    ("copri", "Coprimorsetto in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Coprimorsetto.", ("copri.",)),
    ("sirio", "Testina Sirio in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Testina Sirio.", ("sirio.",)),
    ("bobina", "Bobina Highlander in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Bobina Highlander.", ("bobina.",)),
    ("disco", "Disco Widia in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Disco Widia.", ("disco.",)),
    ("piastrina", "Piastrina a 2 Punte in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Piastrina a 2 Punte.", ("piastrina.",)),
    ("fusion", "Visiera Fusion in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Visiera Fusion.", ("fusion.",)),
    ("kit", "Scatola Kit Inserti in 3D", "Nomi dei pezzi e note del modello 3D nella scheda della Scatola Kit Inserti.", ("kit.",)),
    ("espositore", "Espositore da banco in 3D", "Nomi dei pezzi e note del modello 3D nella scheda dell'espositore da banco.", ("espositore.",)),
    ("parastinco", "Parastinco in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Parastinco.", ("parastinco.",)),
    ("martino", "Martino Light in 3D", "Nomi dei pezzi e note del modello 3D nella scheda del Martino Light.", ("martino.",)),
    ("reserved", "Area riservata", "Pagina di accesso e informazioni dell'area riservata.", ("rs.", "reserved.")),
    ("press", "Rassegna stampa e social", "Blocchi «Dicono di noi» e «Seguici».", ("press.", "so.")),
    ("footer", "Piè di pagina e menu", "Menu principale e piè di pagina.", ("footer.", "menu.", "site.")),
    ("general", "Altri testi", "Nomi delle pagine, pulsanti, ricerca, messaggi generali e descrizioni delle immagini.",
     ("page.", "action.", "lang.", "search.", "kind.", "noscript.", "soon.", "skip", "breadcrumb.", "alt.")),
]


def build() -> dict:
    it, en = i18n.STRINGS["it"], i18n.STRINGS["en"]
    keys = [k for k in it if not texts.is_legal(k)]
    groups, used = [], set()
    for gid, name, help_, prefixes in GROUPS:
        ks = [k for k in keys if k.startswith(prefixes)]
        used.update(ks)
        groups.append({"id": gid, "name": name, "help": help_, "keys": ks, **({"neutral": True, "admin_only": True} if gid in ("corp", "links") else {})})
    rest = [k for k in keys if k not in used]
    if rest:
        raise SystemExit(f"Testi senza gruppo: {rest}: aggiungere il prefisso in GROUPS")
    return {"groups": groups, "texts": {k: {"it": it[k], "en": en[k]} for k in keys}, "max_len": texts.MAX_LEN,
            "labels": {k: v for k, v in pagetexts.labels(site_build.HEROES, len(site_build.USER_TYPES)).items() if k in it}, "max_len_long": pagetexts.LONG_MAX, "long_prefixes": list(pagetexts.LONG_PREFIXES),
            "legal_excluded": sorted(k for k in it if texts.is_legal(k))}


def render() -> str:
    return json.dumps(build(), ensure_ascii=False, indent=1) + "\n"


if __name__ == "__main__":
    out = ROOT / "backoffice" / "seed" / "testi.json"
    out.write_text(render(), encoding="utf-8")
    d = build()
    print(f"{len(d['texts'])} testi in {len(d['groups'])} gruppi → {out} ({len(d['legal_excluded'])} testi legali esclusi)")
