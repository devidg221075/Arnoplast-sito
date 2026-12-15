# Proposta: filtri del catalogo e notifiche email

Data: 15 dicembre 2026. Stato: **in gran parte realizzato** (vedi sotto); il testo che segue è la proposta originale.

### Stato di avanzamento (15 dicembre 2026)

| Voce | Stato |
|---|---|
| A, fase 1: filtri per materiale e tipo sul sito | **Fatto** (PR #16) |
| A, fase 2: campo materiale modificabile dal backoffice, completamento dei 45 prodotti senza materiale | Da fare (servono i dati del cliente) |
| A, fase 3: filtro per misura | Da decidere con il cliente: dipende da misure verificate |
| B, fase 1: responsabile della richiesta, pagina Notifiche (backoffice 0.15.0) | **Fatto** (PR #14) |
| B, fase 2: promemoria e riepilogo giornaliero, 5 giorni lavorativi (0.16.0) | **Fatto** (PR #15) |
| B, fase 3: avvisi per e-mail non partite e preventivi accettati (0.17.0) | **Fatto** (PR #17) |

Da fare sul server per le notifiche: caricare il backoffice 0.17.0, aggiungere il processo cron orario per `bin/notify.php` e salvare la pagina Notifiche (finché non si salva, i nuovi avvisi restano spenti).


---

## A. Filtri del catalogo (sito)

### Obiettivo
Chi cerca un articolo deve arrivarci in pochi clic, senza conoscere la struttura del catalogo. Oggi si naviga per linea → categoria → prodotto, oppure si usa la ricerca per testo.

### Cosa si può filtrare oggi (dati già presenti, nessun lavoro per il cliente)
Su 168 prodotti e 740 articoli:

| Filtro | Dati disponibili | Note |
|---|---|---|
| Linea (Agricoltura, Garden, Raccolta olive) | tutti | già nella struttura |
| Categoria (Copripalo, Placchette, …) | tutti | già nella struttura |
| **Materiale** (PA, PP, PVC, FV, PE, PET, AL, …) | 123 prodotti su 168 | i 45 senza materiale vanno completati |
| Tipo di articolo: articolo / ricambio / optional | tutti (602 / 130 / 8) | utile per chi cerca solo ricambi |
| Con dimensioni indicate | 83 prodotti | testo libero («215x115x120 mm») |
| Con video | oggi 0 prodotti collegati nei dati | il dato va collegato ai prodotti |

### Cosa NON è filtrabile senza lavoro sui dati
- **Misura** (es. «7x7», «Ø 8 mm»): è scritta dentro la descrizione di ciascun articolo («Coprip Prisma 7x7»); solo in circa 47 descrizioni su 740 compare in forma riconoscibile. Per un filtro per misura serve un campo dedicato, da compilare o ricavare e **far verificare al cliente**.
- **Colore**, **uso** (es. «vite», «olivo»): non esistono come dati.

### Come funzionerebbe
- Barra dei filtri nelle pagine di linea e di categoria, con le caselle per materiale e tipo, e il numero di risultati.
- Il filtro si applica subito, senza ricaricare la pagina, e resta nell'indirizzo (si può copiare e mandare un link già filtrato).
- Senza JavaScript la pagina resta intera e leggibile (nessun contenuto nascosto).
- Italiano e inglese insieme. Nessuna richiesta esterna, nessun font web; resta entro i limiti del progetto (CSS sotto i 30 KB, nessun salto di layout, rispetto di `prefers-reduced-motion`).

### Backoffice
Nella scheda prodotto un campo per il materiale (oggi c'è nei dati ma non è modificabile dal backoffice) e, se si sceglie di fare il filtro per misura, un campo «Misura» per articolo. Le correzioni a mano seguono le regole già in vigore (prevalgono sugli IDML, avviso di conflitto, export CSV).

### Fasi e impegno (stima in lavoro, non in euro)
1. **Filtri per materiale e tipo** sul sito, con test e controllo in italiano e inglese. Circa 1–2 giornate.
2. **Campo materiale modificabile dal backoffice** e completamento dei 45 prodotti senza materiale (il completamento dei dati richiede il cliente). Circa mezza giornata più il lavoro del cliente.
3. **Filtro per misura**: definizione del campo, estrazione assistita dalle descrizioni, verifica del cliente, filtro sul sito. Circa 2–3 giornate, **dipende dai dati**.

### Decisioni da prendere con il cliente
- Quali filtri servono davvero ai clienti (materiale e tipo bastano per partire?).
- Chi completa i materiali mancanti e, se si fa, le misure.
- Se il filtro per misura vale lo sforzo oppure basta la ricerca per codice o testo.

### Rischi
- Dati incompleti: un filtro per materiale su dati parziali nasconde prodotti che hanno quel materiale. Va mostrato solo a dati completi, oppure con la voce «non indicato».
- Le misure estratte automaticamente possono essere sbagliate: non si pubblicano senza verifica.

---

## B. Notifiche email

### Cosa c'è già (da non rifare)
Il backoffice invia già email, e questo cambia la proposta:
- **Alla ricezione di una richiesta** (contatto o preventivo): email di conferma al cliente e email al personale, agli indirizzi configurati (`mail.notify_to`) con il link alla richiesta.
- **Quando il cliente risponde** alla email: la risposta entra nella richiesta e il personale riceve un avviso; una richiesta chiusa o con preventivo inviato torna «in lavorazione».
- La casella viene controllata ogni 5 minuti con una pianificazione (cron) sul server.

### Cosa manca davvero
1. **Nessuno è responsabile di una richiesta**: non esiste un campo «assegnata a». Tutti i destinatari ricevono tutto.
2. **Nessun promemoria**: una richiesta «nuova» che nessuno apre resta lì senza che nessuno se ne accorga.
3. **Destinatari solo da file di configurazione**: cambiare chi riceve gli avvisi richiede di modificare un file sul server.
4. **Nessun riepilogo**: chi non entra ogni giorno nel backoffice non vede cosa è fermo.
5. **Nessun avviso per le altre cose**: ordini accettati, errori di invio, pubblicazioni da fare (bozze in attesa).

### Proposta
**Fase 1 — Assegnazione e destinatari dal backoffice** (circa 1–1,5 giornate)
- Campo «Assegnata a» sulla richiesta (scelta tra gli utenti) e assegnazione rapida dall'elenco.
- Pagina «Notifiche» nelle impostazioni: chi riceve cosa (nuove richieste, risposte dei clienti, ordini), per ciascun utente, senza toccare file sul server.
- Se una richiesta è assegnata, l'avviso va alla persona assegnata (e a un indirizzo di copertura, se impostato).

**Fase 2 — Promemoria e riepilogo** (circa 1 giornata)
- Promemoria se una richiesta resta «nuova» oltre un limite (per esempio 24 ore lavorative) o se un preventivo inviato non ha avuto risposta dopo N giorni.
- Riepilogo quotidiano (una sola email al mattino, solo se c'è qualcosa da fare): richieste ferme, risposte non lette, bozze da pubblicare.
- Usa la stessa pianificazione già esistente (cron), con un secondo comando.

**Fase 3 — Altri eventi** (circa mezza giornata)
- Avviso al responsabile se un invio di email fallisce (oggi finisce solo nel registro).
- Avviso quando un preventivo viene accettato.

### Cosa serve dal cliente
- Chi riceve cosa, e chi deve rispondere a cosa (regole di assegnazione).
- I tempi giusti per i promemoria (ore, giorni lavorativi).
- Verifica che il server permetta una seconda pianificazione (cron) e l'invio di email dalla casella già usata.

### Cose da decidere o su cui stare attenti
- **Privacy**: le email di servizio al personale contengono dati di clienti; vanno inviate solo a indirizzi aziendali e non devono includere più del necessario (il link alla richiesta basta).
- **Troppi avvisi**: meglio pochi avvisi utili che molti ignorati. Per questo il riepilogo quotidiano al posto di un avviso per ogni cosa.
- **Recapito**: il server di posta del cliente deve avere SPF/DKIM corretti, altrimenti gli avvisi finiscono nella posta indesiderata. Si verifica prima di partire.

---

## Ordine consigliato
1. B fase 1 (assegnazione e destinatari): sblocca il resto e non dipende da dati del cliente.
2. A fase 1 (filtri per materiale e tipo): visibile subito sul sito.
3. B fase 2 (promemoria e riepilogo).
4. A fasi 2 e 3 (materiali completi, misura), dopo aver visto se i filtri vengono usati (le statistiche del sito lo dicono).

Le stime sono di lavoro, escluse le revisioni del cliente; per ogni fase si presenta il risultato con schermate o con la copia sfogliabile prima di darla per conclusa.
