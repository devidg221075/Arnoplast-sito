# Changelog del backoffice ARNOplast

Formato: versione, data, cosa cambia. La versione sta nel file `VERSION` e compare in basso nella barra laterale: cliccandola si apre questa pagina («Novità»).

## 0.18.0 — 30 dicembre 2026

### Menu del sito (nuova sezione)
- Nuova voce **«Menu»**: le categorie che si aprono sotto «Prodotti» (sito 0.26.0). Per ognuna si cambiano l'ordine, la visibilità, il nome breve in italiano e in inglese e la **miniatura** (JPG, PNG o WebP; si può tornare a quella di serie).
- Le modifiche restano in bozza e vanno sul sito con «Pubblica», come le altre. Una categoria nascosta sparisce solo dal menu. Può usarla anche il ruolo Redattore.

### Testi del sito
- La voce «Cataloghi e download» del menu si chiama ora **«Download»** (in inglese «Downloads»): si cambia in Testi, «Piè di pagina e menu».

## 0.17.19 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Martino Light in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.25.0), in italiano e in inglese.

## 0.17.18 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Parastinco in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.24.0), in italiano e in inglese.

## 0.17.17 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Espositore da banco in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.23.0), in italiano e in inglese.

## 0.17.16 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Scatola Kit Inserti in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.22.0), in italiano e in inglese.

## 0.17.15 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Visiera Fusion in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.21.0), in italiano e in inglese.

## 0.17.14 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Piastrina a 2 Punte in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.20.0), in italiano e in inglese.

## 0.17.13 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Disco Widia in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.19.0), in italiano e in inglese.

## 0.17.12 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Bobina Highlander in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.18.0), in italiano e in inglese.

## 0.17.11 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Testina Sirio in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.17.0), in italiano e in inglese.

## 0.17.10 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Coprimorsetto in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.16.0), in italiano e in inglese.

## 0.17.9 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Gancio B2 in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.15.0), in italiano e in inglese.

## 0.17.8 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Barretta Sostegno 165 in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.14.0), in italiano e in inglese.

## 0.17.7 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Moschettone Autobloccante in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.13.0), in italiano e in inglese.

## 0.17.6 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Clips Morsa 70 in 3D»** nella pagina Testi: nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.12.0), in italiano e in inglese.

## 0.17.5 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Placchetta Roma in 3D»** nella pagina Testi (sito 0.11.0). Titolo, pulsanti e messaggi comuni ai modelli 3D stanno ora in **«Pezzi in 3D: pulsanti»**, insieme al pulsante delle testate di categoria.

## 0.17.4 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Copripalo Qubo in 3D»** nella pagina Testi: pulsanti, nomi dei pezzi e note del modello 3D nella scheda prodotto (sito 0.10.0), in italiano e in inglese.

## 0.17.3 — 30 dicembre 2026

### Testi del sito
- Nuovo gruppo **«Agricoltura: testata in 3D»** nella pagina Testi: titoli, frasi e descrizioni delle quattro tappe della nuova testata della pagina Agricoltura (impianto, filare, rete, palo), in italiano e in inglese.
- Elenco dei testi allineato al sito 0.9.0, compresa la pagina Cookie e privacy corretta con la versione 0.8.1.

## 0.17.2 — 19 dicembre 2026

### Controllo dei requisiti all'avvio
- **Messaggio chiaro al posto dell'errore 500**: prima di qualsiasi altro codice, il backoffice controlla che il server abbia PHP 8.3 o successivo, le estensioni `pdo` (e il driver del database indicato in `config.php`, di solito `pdo_mysql`), `mbstring`, `openssl`, `curl`, `fileinfo`, `gd`, `zip`, che ci siano `vendor/autoload.php` e un `config.php` valido, e che `var/` e le sue sottocartelle siano scrivibili. Se qualcosa manca, le pagine mostrano una spiegazione in italiano (HTTP 503), le API rispondono `{"error":"requirements","details":[…]}` e gli script di `bin/` scrivono il messaggio su STDERR ed escono con codice 1. Esempio: «Serve PHP 8.3 o superiore, ma questo dominio usa PHP 5.6: cambialo in cPanel > MultiPHP Manager».
- Nei messaggi non compaiono mai percorsi del server né contenuto di `config.php` (per un errore di sintassi si indica solo la riga). `config.php` con caratteri davanti a `<?php` (BOM) o che non restituisce l'elenco dei valori viene riconosciuto.
- **Costo trascurabile**: se è tutto a posto il risultato si ricorda in `var/.preflight-web` e `var/.preflight-cli`, finché non cambiano versione di PHP, estensioni o data di `config.php`.
- **Struttura**: `public/index.php`, `public/api/*.php` e `bin/*.php` sono ora file sottili senza sintassi moderna (altrimenti PHP 5 va in errore prima di poter dire qualunque cosa). Il codice vero è in `src/entry/` e parte solo se il controllo (`src/preflight.php`) passa. Indirizzi e comandi del cron non cambiano.
- L'estensione `imap` non serve: la posta si legge senza (`src/Imap.php`).

### Aggiornamento dello zip senza rompere la versione di PHP
- `public/.htaccess` non è più nello zip: estraendolo sostituiva il file del server, compreso il blocco «# SP BEGIN php handler» con cui cPanel/Serverplan sceglie la versione di PHP (il dominio tornava a PHP 5.6). Le regole sono in `public/htaccess.sample`: alla prima installazione si copiano in `.htaccess` (README), poi gli aggiornamenti non lo toccano.

### Prove
- Nuova `tests/preflight_test.php` (versione, estensioni mancanti, librerie, `config.php` guasto, cartelle non scrivibili, risposte web/API/riga di comando, cache, avvio reale dei file di ingresso, sintassi compatibile con PHP 5.3 dei file sottili, `php -l` su tutti i file).

## 0.17.1 — 15 dicembre 2026

### Revisione di sicurezza
- **Elenco richieste protetto**: un utente senza il permesso «richieste» (ad esempio il redattore) poteva vedere l'elenco dei preventivi aprendo l'indirizzo di uscita (`?p=logout`) con un normale collegamento. Ora ogni pagina che non è l'elenco rimanda alla pagina di partenza del ruolo.
- **Accessi**: il codice di prima installazione sbagliato ora conta come tentativo (max 5 ogni 15 minuti); oltre al limite per e-mail + indirizzo c'è un limite per solo account (30 tentativi ogni 15 minuti); cambiando la password le altre sessioni aperte decadono; il sito del backoffice rimanda da http a https e il cookie di sessione è «Secure» quando l'indirizzo è https.
- **Foto**: galleria e fiere rifiutano immagini oltre 40 megapixel (file piccoli ma enormi in pixel bloccavano la pubblicazione).
- **Posta**: una risposta con il riferimento di una richiesta ma da un indirizzo diverso da quello del cliente si conserva con un avviso in testa, non riapre la richiesta e non diventa «Rispondi a»; riconosciute meglio le risposte automatiche e i rimbalzi; messaggi HTML enormi non rallentano più la lettura.
- **Moduli del sito**: la conferma al cliente parte al massimo 3 volte al giorno per indirizzo e 300 all'ora in tutto (la richiesta si salva comunque), così il modulo non serve a bombardare di e-mail un indirizzo altrui.
- **Pubblica**: in caso di errore imprevisto non si mostrano più i dettagli tecnici.

## 0.17.0 — 15 dicembre 2026

### Altri avvisi: e-mail non partite e preventivi accettati
- **E-mail non partite**: se una e-mail ai clienti non parte (posta ferma, casella piena, indirizzo respinto), chi ha scelto l'avviso riceve l'elenco con la richiesta, il destinatario e il motivo. Se la richiesta ha un responsabile, l'avviso va a lui. Si segnala una sola volta per invio; se il problema è proprio il server di posta, l'avviso parte appena torna a funzionare. Vale per gli ultimi 7 giorni.
- **Preventivo accettato**: quando un collega segna un preventivo come accettato e nasce l'ordine, gli altri che hanno scelto l'avviso (o il responsabile della richiesta) ricevono una e-mail con numero ordine, totale e link. Non la riceve chi ha fatto l'operazione.
- **Pagina Notifiche**: due colonne in più («Invii e-mail falliti», «Preventivi accettati»). Gli indirizzi di copertura ricevono anche questi.
- Finché non si salva la pagina Notifiche non parte nessuno dei nuovi avvisi. L'avviso sulle e-mail non partite usa lo stesso comando orario dei promemoria (`bin/notify.php`).

## 0.16.0 — 15 dicembre 2026

### Promemoria e riepilogo giornaliero
- **Promemoria**: quando una richiesta aspetta una nostra risposta da più di N giorni lavorativi (preimpostato 5, si cambia dalla pagina Notifiche), parte un'e-mail al responsabile; se non c'è un responsabile, a chi ha scelto i promemoria. Si invia una sola volta, finché il cliente non scrive ancora. La conferma automatica al cliente non conta come risposta.
- **Riepilogo del mattino**: nei giorni feriali, dopo le 8, un'e-mail con le richieste in attesa (quelle assegnate a te e quelle senza responsabile). Non parte se non c'è nulla da fare.
- **Pagina Notifiche**: due colonne in più («Promemoria», «Riepilogo giornaliero») e il numero di giorni. Gli indirizzi di copertura ricevono anche promemoria e riepilogo (tutte le richieste).
- **Da fare sul server**: aggiungere un secondo processo cron, una volta all'ora, con `bin/notify.php` (vedi README). Fino a quando non si salva la pagina Notifiche non parte nulla.

## 0.15.0 — 15 dicembre 2026

### Notifiche e responsabile delle richieste
- **Responsabile**: ogni richiesta può essere assegnata a una persona dello staff (scheda richiesta, riquadro «Stato e note interne»). L'elenco richieste ha la colonna e il filtro «Responsabile» (tutte / senza responsabile / una persona).
- **Pagina «Notifiche»** (solo amministratori): per ogni persona si sceglie quali e-mail riceve — nuove richieste, risposte dei clienti, richieste assegnate a lei. Niente più file sul server da modificare.
- **Indirizzi di copertura**: uno o più indirizzi che ricevono sempre nuove richieste e risposte.
- Se la richiesta ha un responsabile, le risposte dei clienti vanno a lui (più la copertura). Quando si assegna una richiesta a qualcuno, riceve un'e-mail «Richiesta assegnata a te».
- Finché non si salva la pagina Notifiche, tutto resta come prima (indirizzi del file di configurazione).

## 0.14.2 — 15 dicembre 2026

### Correzioni (segnalate dalla revisione automatica)
- **Righe aggiunte e già pubblicate**: le correzioni successive (descrizione, confezione, EAN, tipo) ora arrivano davvero sul sito; prima restavano solo nel backoffice.
- **Togliere una riga già pubblicata** lascia il segno «tolta», così sparisce anche dal sito (prima restava online).
- **«Annulla le modifiche»** ripristina anche le righe tolte in bozza, con i valori pubblicati.

## 0.14.1 — 15 dicembre 2026

### Correzioni dal controllo accurato (schede prodotto)
- **Righe nuove non ancora pubblicate**: le correzioni fatte a una riga appena aggiunta non andavano perse ma nemmeno comparivano; ora si applicano alla riga nuova.
- **«Annulla le modifiche di questo prodotto»** riporta alla *ultima versione pubblicata* (prima tornava al catalogo originale, mostrando nel backoffice valori diversi dal sito). Il testo del pulsante lo dice.
- Togliere una riga nuova ancora in bozza ora conta come modifica (prima mostrava «Nessuna modifica»).
- Foto da telefono: l'orientamento (EXIF) viene rispettato, niente più foto ruotate.
- Il modulo salvato dopo un errore viene riproposto solo per lo stesso prodotto.

## 0.14.0 — 15 dicembre 2026

### Novità: avviso di conflitto con i nuovi IDML e elenco delle correzioni a mano (solo amministratore)
- **Le correzioni fatte a mano prevalgono.** Quando confronti un IDML nuovo, i valori che hai corretto dalla scheda prodotto (descrizioni, confezione, box, pallet, nome e caratteristiche inglesi, righe tolte) non entrano nei gruppi da approvare: compaiono in un riquadro «Conflitti con le tue correzioni a mano», con il tuo valore e quello dell'IDML. Per usare quello dell'IDML lo correggi dalla scheda; se è l'IDML a essere sbagliato, lo correggi in InDesign.
- **Scarica le correzioni a mano (CSV).** Un file per Excel (UTF-8, punto e virgola) con tutte le correzioni fatte dalle schede: catalogo, prodotto, codice, campo, valore attuale, stato (in bozza o pubblicata), comprese le righe aggiunte e tolte. Serve per riportarle nei file InDesign. Il link sta nella pagina «Prodotti» e nel riquadro dei conflitti. Le celle che iniziano con = + - @ sono neutralizzate, perché Excel non le legga come formule.

## 0.13.0 — 15 dicembre 2026

### Novità: schede prodotto (solo amministratore)
- **Prodotti.** L'elenco dei 168 prodotti con ricerca per nome o per codice articolo e filtro per linea. Aprendo un prodotto si correggono: il nome inglese, le caratteristiche italiane e inglesi (un punto per riga) e la tabella articoli riga per riga (descrizione italiana e inglese, confezione, box, pallet, EAN, tipo).
- **Righe nuove e righe tolte.** In fondo alla tabella ci sono tre righe vuote per aggiungere articoli; la casella «Togli» elimina una riga. Un codice già usato da un'altra scheda viene rifiutato.
- **Controlli.** Descrizione italiana obbligatoria, numeri interi non negativi, EAN di 13 cifre con cifra di controllo corretta, codice nel formato 1234-567. Se c'è un errore non si salva nulla e il modulo resta compilato.
- **Tutto in bozza.** Le modifiche vanno sul sito con «Pubblica». «Annulla le modifiche di questo prodotto» le riporta a come sono sul sito. Le correzioni fatte a mano sono segnate nella bozza (servono al prossimo passo: avviso di conflitto con i nuovi IDML).
- **Filtri e anteprima.** In alto il catalogo (Tutti, Agricoltura, Garden, Raccolta olive, con il numero di prodotti) e sotto le categorie del catalogo scelto. Accanto al nome di ogni prodotto, e in cima alla scheda, c'è l'anteprima dell'immagine (serve `assets_url` in `config.php`; se manca compare un riquadro con le iniziali).
- **Foto del prodotto.** In fondo alla scheda: la foto attuale e il caricamento di una nuova (JPG, PNG o WebP, almeno 600 pixel, fino a 10 MB). Viene convertita in PNG e ridotta a 2000 pixel al massimo, e sostituisce quella ricavata dai cataloghi PDF nelle schede e nella pagina del prodotto. Resta in bozza fino a «Pubblica» (voce «Foto prodotti»); una foto non ancora pubblicata si può annullare, una già pubblicata si sostituisce con un'altra. L'anteprima compare anche nell'elenco. Il sito legge la foto da `content/photos/prodotti/<linea>/<scheda>.png`.
- La Dashboard mostra il numero reale di prodotti. I redattori non vedono più «Prodotti» (era un segnaposto).

## 0.12.3 — 15 dicembre 2026

### Correzioni (dal controllo CARBON del 27 novembre)
- **Testi inglesi con numeri diversi dall'italiano non entrano più nei gruppi.** Se per un codice l'italiano dice «6 MM» e l'inglese «2,0MM», quella descrizione inglese esce dal gruppo «Descrizioni inglesi» e compare in un riquadro «Descrizioni inglesi con numeri diversi dall'italiano», da correggere in InDesign. Vale anche per gli articoli nuovi (l'inglese dubbio non viene salvato).
- **Le descrizioni italiane che tolgono informazioni sono un gruppo a parte, non spuntato in partenza.** «…PET BOB. 200MT» che diventa «…PET», o due articoli della stessa scheda che diventano identici: la schermata mostra «perde: bob, 200mt» o «diventa uguale a un altro articolo della scheda». Il gruppo «Descrizioni italiane corrette» ora contiene solo le correzioni che non tolgono nulla (spazi, maiuscole, «25MM» → «25 MM»).
- **Memoria.** Il confronto non tiene più in memoria tutti i file dell'IDML: Agricoltura passa da 98 MB a circa 11 MB e funziona anche con un limite PHP di 48 MB (prima andava in errore sotto i 100 MB).
- **File troppo grandi.** Un IDML che una volta aperto supera 80 MB di testo (per esempio uno zip da 300 KB che si espande a 316 MB) viene rifiutato subito con un messaggio chiaro, invece dell'errore fatale e della pagina bianca.

## 0.12.2 — 26 novembre 2026

### Novità
- **Catalogo: legge anche Raccolta olive.** Riconosce le quantità con il suffisso dei pezzi («6000pz», «1 pc») e il codice EAN scritto dentro la descrizione («Cod ean 8025721030886»): l'EAN viene letto e tolto dal testo. Un EAN con 12 cifre (non valido) non viene usato.
- **Abbinamento italiano/inglese «in ogni caso».** Se due tabelle hanno codici diversi (un refuso in una delle due lingue), il confronto le abbina lo stesso, per posizione, e lo segnala sotto «Da controllare». In Agricoltura le righe senza testo inglese passano da 51 a 5.
- Nuovo strumento `tools/idml_translate.py` e dizionario `data/traduzioni/olive-en-2023.json`: scrivono l'IDML inglese di Raccolta olive (tradotto da noi, da far verificare al cliente).

## 0.12.1 — 26 novembre 2026

### Novità
- **Catalogo: legge anche l'IDML di Agricoltura.** Riconosce le tabelle con le intestazioni «Cod.», «Imb.» e «Pallet» (in inglese «PACK» e «BOX»), i codici con due lettere in fondo (per esempio `1807-0108GR`, anche scritti in minuscolo) e le liste di viteria senza intestazione. La colonna «Pallet» entra nel confronto («Confezioni, box e pallet cambiati»).

### Correzioni
- **Abbinamento italiano/inglese più solido.** Prima si abbinavano le righe nell'ordine dei file; con Agricoltura i due IDML hanno un ordine interno diverso e l'abbinamento sbagliava. Ora si abbinano le tabelle sulla stessa pagina con la stessa sequenza di codici articolo, poi riga per riga.

## 0.12.0 — 25 novembre 2026

### Novità
- **Catalogo: approvazione dei cambiamenti.** Dopo il confronto con gli IDML scegli quali gruppi accettare: articoli nuovi (con la scheda in cui inserirli), descrizioni italiane corrette, confezioni e box, descrizioni inglesi, caratteristiche italiane, nomi e caratteristiche inglesi dei prodotti. Quello che accetti resta in **bozza**; arriva sul sito con **Pubblica**. Una bozza si può scartare dalla stessa pagina.
- **Pubblica** scrive `data/catalog.json`, `data/en_prodotti.json` e `data/en_articoli.json` partendo dai file attuali del repository, quindi non perde nulla di quanto è già pubblicato; i testi inglesi del cliente sostituiscono quelli «tradotti da noi».
- I prodotti su pagine con più schede insieme, o con titolo ripetuto, non si propongono in automatico (l'abbinamento per posizione potrebbe sbagliare): compaiono sotto «Da controllare».

## 0.11.0 — 25 novembre 2026

### Novità
- **Catalogo (solo amministratore)**: nuova voce nel menu. Carichi i due file IDML di InDesign di una linea, italiano e inglese, e vedi le differenze con quello che c'è oggi sul sito: articoli nuovi, articoli tolti, descrizioni e dati cambiati, codici EAN (finora assenti), schede prodotto con caratteristiche in italiano e in inglese. Per ora è solo una anteprima: non cambia nulla sul sito (l'approvazione e la bozza arrivano dopo).
- Italiano e inglese restano lingue indipendenti: i punti delle caratteristiche non si abbinano riga per riga; i casi con numero di punti diverso sono elencati sotto «Da controllare».
- Il file viene letto e poi scartato: non resta salvato sul server, e si rifiutano file con dichiarazioni esterne.

## 0.10.4 — 18 novembre 2026

### Correzioni
- **«MySQL server has gone away» nel caricamento di molte foto**: il backoffice ora controlla la connessione al database dopo una pausa (per esempio mentre elabora le foto) e, se il server l'ha chiusa, la riapre da solo.
- **Foto doppie**: una foto identica a una già presente (stesso contenuto) viene rifiutata al caricamento, con il numero di quella già presente. Se ce ne sono già, in «Galleria» compare «Ci sono N foto doppie» con un solo pulsante per toglierle (si tiene la prima di ogni gruppo; il sito cambia dopo «Pubblica»).
- «Pubblica» scrive `data/galleria.json` con lo stesso formato del file del sito, così nei confronti su GitHub si vedono solo le foto cambiate.

## 0.10.3 — 14 novembre 2026

### Correzioni
- **«Pubblica» tiene allineata la copia dei dati nel pacchetto del backoffice** (`seed/fiere.json`, `seed/galleria.json`, `seed/video.json`): a ogni pubblicazione le copie vengono aggiornate nello stesso commit, così restano uguali ai dati del sito e il controllo automatico non segnala più differenze. Sistemato anche lo stato attuale delle fiere.

## 0.10.2 — 14 novembre 2026

### Novità
- **Testi: controllo su tutte le pagine di servizio**. Nuovi gruppi in «Testi»: «Dati societari e contatti» (ragione sociale, indirizzo, telefoni, e-mail, partita IVA, REA, capitale sociale, sito), «Collegamenti social e app» (Facebook, LinkedIn, Instagram, App Store, Google Play), «Contatti: tipologia utente» (12 voci del menu del modulo), «Testi alternativi delle foto di testata» e «Descrizioni per i motori di ricerca» (Fiere e Cataloghi). «Made in Italy» e il titolo del riquadro Facebook della home entrano nei testi del piè di pagina, della home e della sezione social.
- **Dati societari e collegamenti solo per l'amministratore**: il redattore non li vede né li modifica; valgono per italiano e inglese (una sola colonna). Indirizzi web solo https, e-mail controllata.
- Nel backoffice i campi hanno un'etichetta chiara (per esempio «Telefono principale»), accanto al nome tecnico.
- Senza correzioni il sito costruito resta identico (verificato confrontando tutte le pagine).

### Tecnico
- `pagetexts.py` (chiavi `corp.*`, `link.*`, `ut.N`, `hero.*.alt`, `meta.*`), `refresh_contacts()` nella build, controlli di formato in Python e PHP, test dedicati.

## 0.10.1 — 14 novembre 2026

### Novità
- **Testi: tutta la pagina Azienda**. Nuovi gruppi «Azienda: la storia» (titoli, tappe 1975, 1983, anni Ottanta e Novanta, «Oggi», in italiano e inglese) e «Azienda: imballaggi» (titolo, paragrafi, righe della tabella e nota). I paragrafi lunghi accettano fino a 3000 caratteri.
- Per le pagine di servizio restano fuori, per ora, i **dati societari** (indirizzo, telefoni, e-mail, partita IVA) e le voci del modulo contatti.

### Tecnico
- `arnoplast/site/pagetexts.py` (chiavi `story.*` e `pack.*`), limite per tipo di testo, seed dei testi aggiornato, `tests/test_pagetexts.py`.

## 0.10.0 — 14 novembre 2026

### Novità
- **Pubblica**: nuova voce del menu (solo amministratore). Mostra le modifiche in bozza di Testi, Fiere, Galleria e Video e, dopo la conferma, le salva nel repository del sito in un solo commit (file dati e foto nuove). GitHub Actions ricostruisce il sito e lo consegna via FTP in pochi minuti; la schermata mostra lo stato dell'ultima costruzione.
- **Costruzione automatica del sito** (GitHub Actions): a ogni pubblicazione e a mano. La notte solo se serve davvero (ieri è finita una fiera, o è il primo gennaio); negli altri giorni si ferma dopo un controllo di pochi secondi. Le prove automatiche girano su ogni modifica.
- Le pubblicazioni finiscono nel registro attività («sito.pubblicato») con il collegamento al commit.

### Tecnico
- `GitHub.php`, `Publisher.php`, `PublishView.php`, `Content::publishAll`; chiave GitHub a permessi minimi solo in `config.php` (`github`); guida in `docs/pubblicazione-ftp.md`; `tests/publish_test.php`.

## 0.9.1 — 14 novembre 2026

### Novità
- **Grafica del kit**: il backoffice adotta i fogli CSS del kit grafico (`admin.css` e `premium.css`): barra laterale antracite con voce attiva verde, barra in alto con ricerca, indicatori verdi e pesca, tabelle, grafico e attività come nel mockup. Icone dallo sprite del kit.
- **Pagina «Novità»**: le note di versione si leggono dentro il backoffice, aperta a tutti gli utenti. Si raggiunge cliccando la versione in basso a sinistra o il link nel piè di pagina.

### Tecnico
- Nuovo `extra.css` per le aggiunte ARNOplast sopra i fogli del kit; `Changelog.php` e `tests/changelog_test.php`.

## 0.9.0 — 13 novembre 2026 (prova sul server, non ancora definitiva)

### Novità
- **Statistiche proprie senza cookie**: pagine viste, visite, visitatori stimati, pagine di ingresso e di uscita, percorsi più frequenti, provenienze, dispositivi, browser e paesi (paesi solo con il database geografico GeoLite2).
- **Listini riservati ai commerciali**: account per persona con ruolo «Commerciale», accesso limitato ai listini, download registrati nel registro attività, revoca immediata.
- **Video e tutorial**: elenco per gruppo, aggiunta da link YouTube o Vimeo, modifica, eliminazione e annullamento in bozza.
- **Testi del sito**: campi precompilati con il testo attuale, annullamento delle modifiche per pagina.
- **Galleria**: modifica, ordine, aggiunta di foto, annullamento.
- **Fiere e Open Day**: schede in bozza con modifica e annullamento.
- **Nuova grafica**: barra superiore scura, carte, tabelle, pulsanti e campi; versione per telefono.

- **Ordini**: il preventivo inviato si segna come accettato e crea l'ordine (O-AAAA-NNNN). Stati confermato, in lavorazione, spedito, chiuso, solo in avanti.
- **Dashboard iniziale**: indicatori con variazione rispetto al periodo precedente, ultime richieste, andamento preventivi e ordini, attività recenti e metriche, tutti dai dati reali.
- **Nuova interfaccia**: barra laterale con il menu, barra in alto con ricerca, notifiche e utente, colori e decorazioni del mockup.
- **Ruolistica interna**: quattro ruoli (Amministratore, Redattore contenuti, ARNOplast vendite, Commerciale) con una tabella unica dei permessi. Cambio ruolo dalla pagina «Utenti», con protezione dell'ultimo amministratore; ogni cambio finisce nel registro.

### Sicurezza
- Il backoffice non salva l'indirizzo IP dei visitatori: serve solo a un'impronta giornaliera.
- Le segnalazioni di pagina non usano cookie e rispettano «Non tracciare».
- Eliminate le pagine di prova e le vecchie copie di configurazione dal server.

### Tecnico
- Dipendenza `maxmind-db/reader` (lettura del database geografico, solo PHP).
- Prove automatiche per ogni sezione (`backoffice/tests/`) e controlli di parità con i dati del sito.

## 0.8.0 — 11 novembre 2026
- Area riservata: accesso dal backoffice e listini in PDF.

## 0.7.0 — 10 novembre 2026
- Galleria modificabile dal backoffice; strumenti di conversione per la build.

## 0.6.0 — 8 novembre 2026
- Testi fissi del sito, Fiere e Open Day in bozza, pubblicazione del sito di prova.

## 0.5.0 — 5 novembre 2026
- Preventivi con prezzi e PDF, revisioni, invio al cliente.
- Lettura automatica della casella delle richieste.

## 0.1.0 — primi moduli
- Richieste dai moduli del sito, risposte al cliente, e-mail con logo incorporato.
