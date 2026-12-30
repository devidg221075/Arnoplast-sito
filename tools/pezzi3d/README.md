# Pezzi in 3D nelle schede prodotto

- `main.js`: scena, comandi ed etichette comuni, con [three.js](https://threejs.org) (licenza MIT, avviso conservato nel file generato).
- `qubo.js`, `roma.js`, `morsa.js`, `moschettone.js`, `barretta.js`, `legatura.js`, `copri.js`, `sirio.js`, `bobina.js`, `disco.js`, `piastrina.js`, `fusion.js`, `kit.js`, `espositore.js`, `parastinco.js`, `martino.js`: forme e montaggio di ogni modello. Uno nuovo si aggiunge anche in `PRODUCT_3D` e `PARTS_3D`
  (`arnoplast/site/build.py`) e nei testi `<modello>.*` (`i18n.py`, `i18n_en.py`, `tools/export_testi.py`).
- `swing` (facoltativo): nella testata il modello va e torna di quell'angolo invece di fare un giro intero. Serve ai pezzi piatti, che di taglio sparirebbero.
- Le testate animate delle categorie (`FAMILY_3D`, `hero3d.js`, `hero3d.css`) usano gli stessi modelli: si aprono, girano e si richiudono una volta.
- Un modello puo' avere titolo, pulsanti e aiuto propri (la bobina: Srotola / Riavvolgi): basta scrivere `<modello>.mount`, `.unmount`, `.title`... in `i18n.py` e `i18n_en.py`; altrimenti valgono i testi `q3.*`.
- `npm ci && npm run build`: scrive `site/static/js/modelli3d.js` (il motore, uguale per tutti) e `site/static/js/modelli3d/<modello>.js` (un file piccolo per pezzo), che vanno salvati nel repository.
- `fermo.cjs`: riprende l'immagine ferma (prima del clic e senza JavaScript) che sta in `site/static/img/pezzi3d/`.

Dal catalogo vengono gli ingombri (Qubo 120 x 115 x 160 mm, Roma 83 x 40 mm e 81 x 58 con i braccetti), la pianta della Roma e
l'ordine dei pezzi. Il resto (viteria, scanalature, spessori, punte) e' **stimato a occhio**: da verificare con ARNOplast,
meglio se con i file STEP.
