# Ricostruzione 3D dell'impianto (testata di Agricoltura)

- `scena.py`: la scena in Blender/Cycles. L'impianto è **ricostruito a occhio** dalle foto della galleria e dei prodotti: da verificare con ARNOplast. Non è un disegno tecnico.
- `qubo.json.gz`: le parti del Copripalo Qubo, ricostruite dal disegno del catalogo.
- `immagini.py`: dai PNG di Blender alle sorgenti in `content/impianto3d/` e ai WebP in `site/static/img/impianto/`.

## Rifare le immagini

1. `python -m venv venv && venv/bin/pip install bpy` (provato con bpy 5.3.1).
2. Mettere in `tools/impianto3d/tex/` i materiali di [Poly Haven](https://polyhaven.com) (licenza CC0, uso commerciale consentito; non sono foto di ARNOplast): il cielo `kloofendal_48d_partly_cloudy_puresky` (4k) come `sky.hdr` e i materiali `bark_willow`, `concrete_wall_006`, `dirt_floor`, `forrest_ground_01`, `leafy_grass` come `<nome>.jpg` (colore) e `<nome>_d.jpg` (rilievo).
3. `venv/bin/python scena.py 1920 1080 72 0,1,2,3 g` (larghe) e `venv/bin/python scena.py 1080 2160 60 0,1,2,3 n` (telefono): 5-10 minuti a immagine su 4 processori.
4. `python tools/impianto3d/immagini.py tools/impianto3d`

I punti cliccabili (`LINE_TOURS` in `arnoplast/site/build.py`) sono posizioni nella foto, da 0 a 1: se cambia l'inquadratura vanno aggiornati.
