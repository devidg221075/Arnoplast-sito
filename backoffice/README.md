# Backoffice

Backoffice riusabile per siti statici. Tappa 1: ricezione dei moduli (contatti e preventivo), e-mail al cliente e
all'azienda con modelli grafici, registro delle richieste con stato e note interne, utenti con due ruoli, registro delle attività.
Tappa 4a: fiere modificabili in bozza (nuove, modificate, eliminate), con anteprima; il sito cambia solo con «Pubblica» (tappa 4b).
Tappa 3: preventivo con prezzi, sconti, trasporto, IVA e PDF allegato all'e-mail.
Tappa 2: risposte al cliente dalla scheda della richiesta e lettura delle risposte dalla casella (conversazione completa in un solo posto).

Requisiti: PHP 8.3 o successivo (provato con 8.3; pensato anche per 8.5), MySQL, estensioni `pdo_mysql`, `mbstring`, `openssl`.
Non servono SSH né Composer sull'hosting: la cartella `vendor/` è già nel repository.

## Struttura

| Cartella | Contenuto |
|---|---|
| `public/` | L'unica cartella esposta al web: `index.php` (backoffice), `api/submit.php` (riceve i moduli), `assets/` |
| `src/` | Codice: `App` (configurazione, database, limiti), `Auth` (accesso), `Submit` (controlli e salvataggio), `Mailer` (SMTP), `Conversation` (risposte e collegamento ai messaggi), `Imap` e `Mime` (lettura della posta), `Inbox` (controllo della casella) |
| `src/Quote*.php` | Preventivo: calcolo (`Quote`), PDF (`QuotePdf`, libreria FPDF), schermata nella scheda richiesta (`QuoteView`) |
| `src/Content.php`, `Fairs*.php` | Archivio delle bozze/pubblicato (riusabile per galleria, pagine, download) e gestione delle fiere; `seed/fiere.json` = copia di `data/fiere.json` da importare |
| `bin/` | `fetch-mail.php` (controllo della casella) e `notify.php` (promemoria e riepilogo), da lanciare con una pianificazione (cron) |
| `tests/` | `php tests/inbox_test.php`: prova della conversazione con un server di posta finto (serve `python3`) |
| `emails/` | Modelli e-mail e anteprima (`php emails/preview.php <cartella>`) |
| `config.sample.php` | Modello della configurazione. `config.php` non va mai nel repository |

## Installazione su cPanel

1. **Database**: cPanel → Database MySQL → crea un database e un utente con tutti i privilegi su quel database.
2. **Sottodominio**: cPanel → Domini → crea `gestione.<dominio>` con cartella principale (document root) puntata a `backoffice/public`.
   Attiva il certificato (SSL/TLS Status) e imposta PHP 8.3 o successivo (Gestione MultiPHP).
3. **File**: carica la cartella `backoffice/` (Gestione file o Git Version Control), `vendor/` compresa.
4. **Configurazione**: copia `config.sample.php` in `config.php` e compila database, casella di posta, indirizzi e due stringhe casuali
   (`secret`, `setup_token`). Le tabelle si creano da sole al primo accesso.
5. **Primo utente**: apri `https://gestione.<dominio>/`, inserisci il `setup_token` e crea l'amministratore. Poi svuota `setup_token`.
6. **Sito**: ricostruisci il sito con `ARNO_FORMS_ENDPOINT=https://gestione.<dominio>/api/submit.php`. I moduli spediscono al backoffice e
   la politica di sicurezza del sito (CSP) lo consente. Senza la variabile i moduli aprono il programma di posta, come prima.
7. **Origini**: in `config.php`, `allowed_origins` deve elencare gli indirizzi del sito da cui partono i moduli.

## Galleria (tappa 4a)

Menu **Galleria**: «Importa le foto del sito» porta le 145 foto di `data/galleria.json` (`seed/galleria.json`, deve restare identico). Per ogni foto: categoria,
testo alternativo in italiano e in inglese, posizione; si possono aggiungere foto nuove (JPG/PNG/WebP, 10 MB, fino a 20 per volta) ed eliminarne. Tutto in bozza.
Le foto nuove si conservano come originali in `var/content/galleria/`; le converte la build del sito con `python tools/galleria_apply.py` (due WebP per foto, come le altre).
Le anteprime delle foto già sul sito si prendono da `assets_url` (in `config.php`: oggi `https://nuovo.arnoplast.it`).

## Testi del sito (tappa 4a)

Menu **Testi**: i 333 testi fissi del sito (titoli, pulsanti, descrizioni), raggruppati per pagina, in italiano e inglese. Il campo vuoto = testo originale; si salvano
solo le correzioni, in bozza. Gli originali stanno in `seed/testi.json`, generato dal sito con `python tools/export_testi.py` (un test controlla che sia aggiornato).
In pubblicazione le correzioni diventano `data/testi.json`, che la build applica sopra gli originali. I testi legali (privacy, cookie, banner) non sono modificabili.

## Fiere (tappa 4a)

Menu **Fiere** (amministratore): «Importa le fiere del sito» (una volta) porta nel backoffice le schede di `data/fiere.json` (`seed/fiere.json`, deve restare identico: lo controlla un test).
Ogni scheda ha una bozza e la versione pubblicata: «Nuova», «Modificata», «Pubblicata», «Da eliminare». I controlli sono quelli della build (date, link https, identificativo,
foto JPG/PNG/WebP entro 6 MB riconosciuta dal contenuto). Le foto caricate si conservano in `var/content/fiere/` in attesa della pubblicazione. Inglese: campi
dedicati e casella «Traduzione richiesta a Claude» (la traduzione si fa in chat, il backoffice non traduce).

## Preventivi con prezzi (tappa 3)

Dalla scheda di una richiesta: «Prepara il preventivo» (parte dagli articoli chiesti dal cliente) → prezzi, sconti, trasporto/imballo, aliquota IVA, validità,
pagamento, consegna, note → «Salva e vai all'invio» → controllo del PDF → invio con il PDF allegato a un'e-mail con la grafica del sito.
Il numero è quello della richiesta (P-AAAA-NNNN); un preventivo inviato non si modifica: si crea una nuova revisione («rev. 2»). Gli importi si
salvano in centesimi. La copia esatta del PDF inviato resta in `var/quotes/` (fuori dal web). Le condizioni generali (italiano e inglese) si inseriscono
nella pagina **Condizioni PDF** (amministratore): il backoffice non le scrive.

## Risposte dei clienti: lettura della casella (tappa 2)

Il backoffice legge la casella `mail.user` (la stessa da cui spedisce) via IMAP, senza estensioni: prende solo i messaggi con un riferimento
(`C-AAAA-NNNN` o `P-AAAA-NNNN`) nell'oggetto, oppure che rispondono a una conversazione già avviata. Gli altri non si toccano:
si leggono senza segnarli come letti e non si spostano né si cancellano. Risposte automatiche, bollettini e posta di liste si ignorano.
Gli allegati non si copiano: il messaggio li segnala e restano nella casella.

Per il controllo automatico, in cPanel → **Processi Cron** aggiungi, ogni 5 minuti:

```
/usr/local/bin/ea-php83 /home/<utente-cpanel>/backoffice/bin/fetch-mail.php >> /home/<utente-cpanel>/backoffice/var/fetch.log 2>&1
```

(se `ea-php83` non esiste, il percorso del PHP 8.3 si legge in cPanel → Gestione MultiPHP). In alternativa, o per provare, la pagina **Posta**
(amministratore) ha il pulsante «Controlla la posta ora». Impostazioni facoltative in `config.php`: `imap` con `host`, `port`, `user`, `password`,
`encryption` (`ssl`), `verify_peer`, `folder`; se manca si usano i dati di `mail`.

### Promemoria e riepilogo

Per i promemoria sulle richieste senza risposta e per il riepilogo del mattino aggiungi un secondo processo cron, **una volta all'ora**:

```
/usr/local/bin/ea-php83 /home/<utente-cpanel>/backoffice/bin/notify.php >> /home/<utente-cpanel>/backoffice/var/notify.log 2>&1
```

Non parte nulla finché un amministratore non salva la pagina **Notifiche**, dove si sceglie per persona chi riceve promemoria e riepilogo e dopo
quanti giorni lavorativi (lun–ven, festività escluse) scatta il promemoria (preimpostato: 5). Il promemoria si invia una volta sola per richiesta
finché il cliente non scrive di nuovo; il riepilogo una volta al giorno, nei giorni feriali dopo le 8.

Lo stesso comando segnala le **e-mail non partite** (negli ultimi 7 giorni, una sola volta per invio: se la posta è ferma l'avviso aspetta che torni a funzionare).
L'avviso **«Preventivo accettato»** parte invece subito, quando qualcuno segna il preventivo come accettato (e quindi nasce l'ordine).

## Sicurezza

- Controlli lato server su ogni campo; trappola antispam; limite di 5 invii ogni 10 minuti e 30 al giorno per indirizzo.
- Moduli accettati solo dai siti in `allowed_origins`.
- La richiesta si salva prima di spedire: se la posta non parte resta nel registro, segnata come «non inviata».
- Password con `password_hash`, almeno 12 caratteri; 5 tentativi falliti → blocco di 15 minuti; sessione con cookie `HttpOnly`, `SameSite=Lax`, scadenza dopo 2 ore di inattività.
- Protezione CSRF su tutti i moduli del backoffice; nessuno script nelle pagine; intestazioni di sicurezza restrittive.
- Gli indirizzi IP non si salvano in chiaro: solo un'impronta.

## Riuso su un altro sito

Stesso codice, installazione separata: cambiano `config.php` (nome, indirizzi, posta, tipologie) e, in `emails/templates.php`, colori,
dati aziendali e testi. I moduli specifici (preventivo con articoli) si attivano solo se il sito li usa.
