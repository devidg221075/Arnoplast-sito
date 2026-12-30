// Uso: python -m arnoplast.site.build && (cd dist && python3 -m http.server 8000) & node tools/check_behaviour.js [http://localhost:8000]
// Verifica il comportamento del prototipo (lista richiesta, modulo, ricerca) con Playwright + Chromium.
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);
const { chromium } = require('playwright');

const BASE = (process.argv[2] || 'http://localhost:8000').replace(/\/$/, '');
const PRODUCT = '/it/agricoltura/copripalo/copripalo-prisma/';
const QUOTE = '/it/richiesta-preventivo/';
const origin = new URL(BASE).origin;

let failures = 0;
const ok = (cond, msg) => {
  console.log(`${cond ? 'OK  ' : 'FAIL'} ${msg}`);
  if (!cond) failures += 1;
};

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 390, height: 844 } });
const page = await context.newPage();
const requests = [];
const mailtos = [];
const errors = [];
page.on('request', (r) => {
  if (r.url().startsWith('mailto:')) mailtos.push(r.url());
  else requests.push(r.url());
});
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
page.on('pageerror', (e) => errors.push(e.message));
await page.route('mailto:*', (route) => route.abort()); // mai aprire un client di posta

const stored = () => page.evaluate(() => JSON.parse(localStorage.getItem('arnoplast.quote.v2') || '[]'));
const counters = () => page.$$eval('.quote-count', (els) => els.map((e) => e.textContent.trim()));

await page.goto(BASE + PRODUCT, { waitUntil: 'networkidle' });
await page.evaluate(() => localStorage.clear());
await page.reload({ waitUntil: 'networkidle' });

const rows = page.locator('tbody tr');
const codeA = await rows.nth(0).getAttribute('id');
const codeB = await rows.nth(1).getAttribute('id');
await rows.nth(0).locator('.qty').fill('2');
await rows.nth(0).locator('.add-to-quote').click();
ok(await rows.nth(0).locator('.add-to-quote').evaluate((b) => b.classList.contains('is-added')), 'feedback "Aggiunto" sul pulsante');
await rows.nth(0).locator('.qty').fill('3');
await rows.nth(0).locator('.add-to-quote').click();
await rows.nth(1).locator('.add-to-quote').click();
let list = await stored();
ok(list.length === 2 && list[0].code === codeA && list[0].qty === 5, `codice ripetuto: quantita' sommata (${JSON.stringify(list)})`);
ok((await counters()).every((c) => c === '2'), 'contatori = 2');

await rows.nth(2).locator('.qty').fill('0');
await rows.nth(2).locator('.add-to-quote').click();
ok((await stored()).length === 2, 'quantita\' 0 non aggiunta');
ok(/non valida/.test(await rows.nth(2).locator('.qty-msg').textContent()), 'messaggio inline per quantita\' non valida');
await rows.nth(2).locator('.qty').fill('100000');
await rows.nth(2).locator('.add-to-quote').click();
ok((await stored()).length === 2, 'quantita\' oltre 99999 non aggiunta');

await page.reload({ waitUntil: 'networkidle' });
ok((await counters()).every((c) => c === '2'), 'dopo ricarica: contatori = 2');

await page.goto(BASE + QUOTE, { waitUntil: 'networkidle' });
ok(await page.locator('.quote-line').count() === 2, 'pagina richiesta: 2 righe');
ok(await page.locator('#quote-empty').isHidden(), '#quote-empty nascosto con lista piena');

const qtyB = page.locator(`.quote-line[data-code="${codeB}"] .qty`);
await qtyB.fill('7');
await qtyB.dispatchEvent('change');
ok((await stored()).find((i) => i.code === codeB).qty === 7, 'modifica quantita\' salvata');
await qtyB.fill('-3');
await qtyB.dispatchEvent('change');
ok((await qtyB.inputValue()) === '7' && (await stored()).find((i) => i.code === codeB).qty === 7, 'quantita\' non valida ripristinata');

await page.locator(`.quote-line[data-code="${codeA}"] .ql-remove`).click();
list = await stored();
ok(list.length === 1 && list[0].code === codeB, 'rimozione riga');
ok((await counters()).every((c) => c === '1'), 'contatori = 1');

// Sincronizzazione tra schede.
const page2 = await context.newPage();
await page2.goto(BASE + PRODUCT, { waitUntil: 'networkidle' });
await page2.locator('tbody tr').nth(3).locator('.add-to-quote').click();
await page.waitForTimeout(200);
ok(await page.locator('.quote-line').count() === 2, 'altra scheda: lista aggiornata via evento storage');
await page2.close();

// Lista vuota: invio bloccato.
while (await page.locator('.ql-remove').count()) await page.locator('.ql-remove').first().click();
ok(await page.locator('#quote-empty').isVisible(), '#quote-empty visibile con lista vuota');
await page.fill('#q-name', 'Mario Rossi');
await page.fill('#q-email', 'mario@example.com');
await page.check('#q-privacy');
await page.click('#quote-form button[type=submit]');
ok(/lista è vuota/.test(await page.locator('#form-message').textContent()) && mailtos.length === 0, 'lista vuota: invio bloccato con messaggio');

// Lista piena ma consenso/email mancanti.
await page.goto(BASE + PRODUCT, { waitUntil: 'networkidle' });
await page.locator('tbody tr').nth(0).locator('.add-to-quote').click();
await page.locator('tbody tr').nth(1).locator('.qty').fill('12');
await page.locator('tbody tr').nth(1).locator('.add-to-quote').click();
await page.goto(BASE + QUOTE, { waitUntil: 'networkidle' });
await page.fill('#q-name', 'Mario Rossi');
await page.fill('#q-email', 'non-una-email');
await page.click('#quote-form button[type=submit]');
const msg = await page.locator('#form-message').textContent();
ok(/email valido/.test(msg) && /privacy/.test(msg) && mailtos.length === 0, 'email non valida e consenso mancante: invio bloccato');

// Invio valido: link mailto con il corpo atteso.
await page.fill('#q-email', 'mario@example.com');
await page.fill('#q-company', 'Az. Agricola');
await page.fill('#q-notes', 'Consegna a marzo');
await page.check('#q-privacy');
await page.click('#quote-form button[type=submit]');
await page.waitForTimeout(300);
ok(mailtos.length === 1, 'invio valido: una navigazione mailto');
if (mailtos.length) {
  const u = mailtos[0];
  const body = decodeURIComponent(u.split('&body=')[1] || '');
  ok(u.startsWith('mailto:info@arnoplast.it?subject=Richiesta%20di%20preventivo&body='), 'mailto: destinatario e oggetto');
  ok(body.includes('Nome: Mario Rossi') && body.includes('Email: mario@example.com') && body.includes('Righe richieste: 2')
    && body.includes(`${codeA} |`) && body.includes(`${codeB} |`) && body.includes('q.tà 12'), 'mailto: corpo con dati e righe');
  console.log('     mailto body:\n' + body.split('\n').map((l) => `       ${l}`).join('\n'));
}
ok(await page.locator('#form-message.ok').isVisible(), 'messaggio di ringraziamento');
ok((await stored()).length === 2, 'lista conservata dopo l\'invio');

// Ricerca.
await page.click('#site-search');
await page.keyboard.type('prisma');
await page.waitForSelector('#search-results a');
const n = await page.locator('#search-results a').count();
ok(n > 0 && n <= 8, `ricerca: ${n} risultati (max 8)`);
await page.keyboard.press('ArrowDown');
ok(await page.evaluate(() => document.activeElement.closest('#search-results') !== null), 'freccia giu\': fuoco sul primo risultato');
await page.keyboard.press('Escape');
ok(await page.locator('#search-results').evaluate((e) => e.childElementCount === 0), 'Esc chiude i risultati');
await page.keyboard.type(' 7x7');
await page.waitForSelector('#search-results a');
await page.mouse.click(200, 600);
ok(await page.locator('#search-results').evaluate((e) => e.childElementCount === 0), 'clic fuori chiude i risultati');
await page.fill('#site-search', '1807-135');
await page.waitForSelector('#search-results a');
await page.locator('#site-search').press('Enter');
await page.waitForURL(/#1807-135/);
ok(/#1807-135\d$/.test(page.url()), `Invio apre il primo risultato (${page.url().replace(BASE, '')})`);

// Menu mobile.
await page.locator('.menu-toggle').click();
ok((await page.locator('.menu-toggle').getAttribute('aria-expanded')) === 'true' && await page.locator('#site-menu a').first().isVisible(), 'menu aperto (aria-expanded=true)');
await page.keyboard.press('Escape');
ok((await page.locator('.menu-toggle').getAttribute('aria-expanded')) === 'false', 'Esc chiude il menu');

// Tetto di 99999 sul totale di una riga.
await page.goto(BASE + PRODUCT, { waitUntil: 'networkidle' });
await page.evaluate(() => localStorage.clear());
await page.reload({ waitUntil: 'networkidle' });
const capRow = page.locator('tbody tr').nth(0);
await capRow.locator('.qty').fill('99999');
await capRow.locator('.add-to-quote').click();
await capRow.locator('.qty').fill('1');
await capRow.locator('.add-to-quote').click();
ok(/massima per riga: 99\.999/.test(await capRow.locator('.qty-msg').textContent())
  && (await capRow.locator('.qty').getAttribute('aria-invalid')) === 'true', 'tetto 99999: secondo inserimento rifiutato con messaggio');
ok((await stored())[0].qty === 99999, `tetto 99999: quantita' salvata resta 99999 (${JSON.stringify(await stored())})`);
await page.reload({ waitUntil: 'networkidle' });
ok((await stored()).length === 1 && (await stored())[0].qty === 99999 && (await counters()).every((c) => c === '1'), 'tetto 99999: dopo ricarica resta 99999');
await page.evaluate(() => localStorage.setItem('arnoplast.quote.v2', JSON.stringify([{ code: 'X', description: '', qty: 199998 }])));
await page.goto(BASE + QUOTE, { waitUntil: 'networkidle' });
ok(await page.locator('.quote-line').count() === 0, 'riga salvata oltre 99999 scartata al caricamento');

// Home: contatore in testata, ingresso ricerca della pagina.
await page.evaluate(() => localStorage.setItem('arnoplast.quote.v2', JSON.stringify([{ code: '1807-1351', description: 'Coprip Prisma 7x7', qty: 3 }])));
await page.goto(`${BASE}/it/`, { waitUntil: 'networkidle' });
ok((await counters()).every((c) => c === '1'), 'home: contatori = 1');
await page.locator('label[for="site-search"]:not(.sr-only)').first().click();
ok(await page.evaluate(() => document.activeElement && document.activeElement.id === 'site-search'), "home: l'ingresso ricerca porta il fuoco su #site-search");
await page.keyboard.type('prisma');
await page.waitForSelector('#search-results a');
ok(await page.locator('#search-results a').count() > 0, 'home: tendina risultati');
await page.keyboard.press('Escape');

// Ricerca con indice non raggiungibile: nessun errore.
await page.route('**/search-index.json', (r) => r.abort());
await page.goto(BASE + '/it/', { waitUntil: 'networkidle' });
await page.click('#site-search');
await page.keyboard.type('prisma');
await page.waitForTimeout(300);
await page.unroute('**/search-index.json');

// Stesso codice con confezione/prodotto diversi (1807-1310GZ in Prisma e Qubo): voci separate, con confezione e prodotto.
await page.goto(BASE + PRODUCT, { waitUntil: 'networkidle' });
await page.evaluate(() => localStorage.clear());
for (const prod of ['copripalo-prisma', 'copripalo-qubo']) {
  await page.goto(`${BASE}/it/agricoltura/copripalo/${prod}/`, { waitUntil: 'networkidle' });
  await page.locator('tbody tr[id="1807-1310GZ"] .add-to-quote').click();
}
const packs = await stored();
ok(packs.length === 2 && packs[0].conf !== packs[1].conf && packs.every((i) => i.product), `stesso codice, due confezioni: due voci (${packs.map((i) => `${i.product} da ${i.conf}`).join('; ')})`);
await page.goto(BASE + QUOTE, { waitUntil: 'networkidle' });
ok(await page.locator('.quote-line').count() === 2 && (await page.locator('.ql-meta').allTextContents()).every((t) => /conf\. da \d+\s+Copripalo/.test(t)), 'pagina richiesta: confezione e prodotto su ogni riga');
await page.fill('#q-name', 'Mario Rossi');
await page.fill('#q-email', 'mario@example.com');
await page.check('#q-privacy');
await page.click('#quote-form button[type=submit]');
const copy = await page.locator('textarea.copy-text').inputValue();
ok(/info@arnoplast\.it/.test(await page.locator('#form-message').textContent()) && copy.includes('conf. (da') && copy.split('1807-1310GZ').length === 3, 'testo copiabile con le due righe e conf.');

// Telefono (390 px): nessuno scroll orizzontale e bottone visibile, su famiglie, prodotti e preventivo.
const noOverflow = () => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
for (const path of ['/it/agricoltura/copripalo/', '/it/agricoltura/copripalo/copripalo-prisma/', '/it/agricoltura/copripalo/copripalo-qubo/',
  '/it/agricoltura/moschettoni-e-tiranti/colibri/', '/it/garden/testine/', QUOTE, '/it/', '/it/agricoltura/', '/it/garden/', '/it/olive/', '/it/azienda/']) {
  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  ok(await noOverflow(), `390 px ${path}: nessun overflow orizzontale`);
  if (path.includes('copripalo-')) {
    const b = await page.locator('.add-to-quote').first().boundingBox();
    ok(b && b.x >= 0 && b.x + b.width <= 390, `390 px ${path}: bottone Aggiungi dentro lo schermo (x=${Math.round(b.x)}-${Math.round(b.x + b.width)})`);
  }
}

// Schede prodotto (famiglia): foto caricate, scheda intera cliccabile, link video sopra la scheda.
await page.goto(BASE + '/it/agricoltura/copripalo/', { waitUntil: 'networkidle' });
await page.evaluate(async () => { for (let y = 0; y <= document.body.scrollHeight; y += 400) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 50)); } });
await page.waitForTimeout(600);
const cardImgs = await page.$$eval('.pcard img', (els) => els.map((i) => ({ ok: i.complete && i.naturalWidth > 0, alt: i.alt, w: i.naturalWidth, src: i.currentSrc })));
ok(cardImgs.length === 20 && cardImgs.every((i) => i.ok && i.alt), `schede: ${cardImgs.length} foto caricate, tutte con alt`);
ok(cardImgs.every((i) => /\/photos\//.test(i.src)), 'schede: foto ritagliate (non la pagina del catalogo)');
const vid = page.locator('.pcard-video').first();
await vid.scrollIntoViewIfNeeded();
const vb = await vid.boundingBox();
ok(await page.evaluate(([x, y]) => !!document.elementFromPoint(x, y).closest('.pcard-video'), [vb.x + vb.width / 2, vb.y + vb.height / 2])
  && (await vid.getAttribute('target')) === '_blank' && /noopener/.test(await vid.getAttribute('rel')), 'schede: link video cliccabile sopra la scheda, nuova scheda con noopener');
const meta = page.locator('.pcard-meta').nth(3);
await meta.scrollIntoViewIfNeeded();
const mb = await meta.boundingBox();
await page.mouse.click(mb.x + 10, mb.y + mb.height / 2); // il clic arriva al link esteso sulla scheda
await page.waitForURL(/copripalo-monviso\/$/);
ok(true, 'schede: clic sul corpo della scheda apre la pagina prodotto');
ok(await page.locator('.product-videos .video-link').count() === 2 && await page.locator('img.product-photo').evaluate((i) => i.complete && i.naturalWidth > 0), 'Monviso: foto ritagliata e 2 link video');

// Animazioni: dopo lo scorrimento tutto e' visibile e i contatori arrivano al valore della pagina.
// Con una slide fiera attiva titolo, pulsanti e ricerca dell'hero sono nascosti apposta ("slide pulita"): non contano.
const allShown = (pg) => pg.evaluate(() => [...document.querySelectorAll('[data-reveal], [data-reveal="stagger"] > *, .hx-c, .hx-in > *')]
  .filter((el) => !(document.querySelector('.hs.is-fairslide') && el.closest('.a-hero-in') && !el.closest('.hs-bar') && !el.matches('.hs-bar')))
  .every((el) => parseFloat(getComputedStyle(el).opacity) > 0.99 && !el.classList.contains('rv-wait')));
const scrollAll = (pg) => pg.evaluate(async () => { for (let y = 0; y <= document.body.scrollHeight; y += 300) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } });
for (const path of ['/it/', '/it/agricoltura/', '/it/azienda/']) {
  const want = [...(await (await fetch(BASE + path)).text()).matchAll(/data-countup>(\d+)</g)].map((m) => m[1]);
  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  await scrollAll(page);
  await page.waitForTimeout(3500);
  const got = await page.evaluate(() => [...document.querySelectorAll('[data-countup]')].map((e) => e.textContent));
  ok(await allShown(page), `${path}: dopo lo scorrimento tutti i blocchi animati sono visibili`);
  ok(JSON.stringify(want) === JSON.stringify(got), `${path}: contatori al valore della pagina (${got.join(', ')})`);
  // Home con una fiera senza foto come prima slide: fondo grafico in CSS, nessuna immagine prioritaria.
  const prio = await page.evaluate(() => ({ n: document.querySelectorAll('img[fetchpriority="high"]').length, poster: !!document.querySelector('.hs-pic:first-child .hs-poster') }));
  ok(prio.n === (prio.poster ? 0 : 1), `${path}: ${prio.n} immagine prioritaria${prio.poster ? ' (prima slide: fiera senza foto, fondo grafico)' : ''}`);
}
// Movimento ridotto: nessuna animazione, contenuto visibile subito senza scorrere.
const calm = await browser.newContext({ viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' });
const p3 = await calm.newPage();
for (const path of ['/it/', '/it/garden/', '/it/azienda/']) {
  await p3.goto(BASE + path, { waitUntil: 'networkidle' });
  const still = await p3.evaluate(() => [...document.querySelectorAll('.hx-img, .hx-c, [data-parallax], [data-reveal] > *')]
    .every((el) => getComputedStyle(el).animationName === 'none' && getComputedStyle(el).transform === 'none'));
  ok(still && await allShown(p3), `movimento ridotto ${path}: nessuna animazione, tutto visibile`);
}
await calm.close();

// Senza JavaScript: avviso con mailto e telefono, nessun modulo inerte.
const nojs = await browser.newContext({ viewport: { width: 390, height: 844 }, javaScriptEnabled: false });
const p2 = await nojs.newPage();
await p2.goto(BASE + PRODUCT);
ok(await p2.locator('.noscript-note a[href^="mailto:info@arnoplast.it"]').isVisible() && !(await p2.locator('.add-row').first().isVisible()), 'senza JS (prodotto): avviso mailto, nessun bottone inerte');
await p2.goto(BASE + QUOTE);
ok(await p2.locator('.noscript-note a[href^="mailto:info@arnoplast.it"]').isVisible() && !(await p2.locator('#quote-form').isVisible()), 'senza JS (preventivo): avviso mailto, modulo nascosto');
for (const path of ['/it/', '/it/olive/', '/it/azienda/']) {
  await p2.goto(BASE + path);
  await p2.waitForTimeout(1200);
  ok(await allShown(p2), `senza JS ${path}: hero e sezioni visibili`);
}
await p2.goto(BASE + '/it/');
{
  // Senza JS vale la build: tante voci quante slide (fiere future + 4 sezioni); prima slide = foto o fondo grafico.
  const nSlides = await p2.locator('.hs-cap').count();
  const first = p2.locator('.hs-pic').first();
  const firstOk = await first.locator('.hs-poster').count()
    ? await first.locator('.hs-poster').isVisible() && await p2.locator('img[fetchpriority="high"]').count() === 0
    : await p2.locator('img[fetchpriority="high"]').evaluate((i) => i.complete && i.naturalWidth > 0);
  ok(nSlides >= 4 && await p2.locator('.hs-links a').count() === nSlides && await p2.locator('.hs-links a').last().isVisible() && !(await p2.locator('.hs-ctrl').isVisible()) && firstOk,
    `senza JS /it/: prima slide visibile, link alle ${nSlides} slide, comandi nascosti`);
}
await nojs.close();

// --- Carosello dell'hero della home.
const watch = (pg) => {
  pg.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()); });
  pg.on('pageerror', (e) => errors.push(e.message));
  pg.on('request', (r) => requests.push(r.url()));
};
const hs = (pg) => pg.evaluate(() => {
  const idx = (sel) => [...document.querySelectorAll(sel)].findIndex((e) => e.classList.contains('is-active'));
  return {
    pic: idx('.hs-pic'), cap: idx('.hs-cap'),
    dot: [...document.querySelectorAll('.hs-dot')].findIndex((d) => d.getAttribute('aria-current') === 'true'),
    live: document.querySelector('.hs-caps').getAttribute('aria-live'),
    visibleCaps: [...document.querySelectorAll('.hs-cap')].filter((c) => getComputedStyle(c).visibility === 'visible').length,
    srcs: [...document.querySelectorAll('.hs-pic img')].map((i) => i.currentSrc),
    srcsets: [...document.querySelectorAll('.hs-pic img, .hs-pic source')].map((e) => e.getAttribute('srcset') || ''),
  };
});
// Slide i attiva ovunque (foto, didascalia, indicatore) e una sola didascalia visibile (finita la dissolvenza).
const at = (st, i) => st.pic === i && st.cap === i && st.dot === i && st.visibleCaps === 1;
const deskCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const d1 = await deskCtx.newPage();
watch(d1);
await d1.goto(BASE + '/it/?luce=giorno', { waitUntil: 'domcontentloaded' });
let st = await hs(d1);
const N = await d1.locator('.hs-cap').count();
// Nel markup (prima di qualsiasi script) solo la prima slide ha srcset veri; le altre solo data-srcset.
const homeHtml = await (await fetch(BASE + '/it/')).text();
const media = homeHtml.slice(homeHtml.indexOf('class="hx-media"'), homeHtml.indexOf('class="wrap a-hero-in'));
const restSets = media.split('<div class="hs-pic').slice(2).filter((part) => / srcset="/.test(part)).length;
ok(at(st, 0) && restSets === 0 && st.live === 'off', `carosello: all'apertura solo la prima slide ha srcset (${st.srcsets.filter(Boolean).length} su ${st.srcsets.length}), ${N} slide, aria-live=off`);
await d1.waitForLoadState('load');
await d1.waitForTimeout(3500);
st = await hs(d1);
ok(st.srcsets.every(Boolean) && st.srcs.every((u) => u && !/-3200\.webp/.test(u)), `carosello 1440: dopo load + inattivita' tutte le foto caricate, nessuna da 3200 (${st.srcs.map((u) => u.split('/').pop()).join(', ')})`);
ok(await d1.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), '1440 px /it/: nessun overflow orizzontale');
// Rotazione automatica (mouse fuori dal carosello, nessun fuoco dentro).
await d1.mouse.move(700, 40);
await d1.waitForTimeout(7200 - 3500);
st = await hs(d1);
ok(at(st, 1) && st.live === 'off', `carosello: rotazione automatica alla slide 2 dopo ~6,5 s (slide ${st.pic + 1}, aria-live=${st.live})`);
// Comandi: successiva, frecce, indicatori, precedente.
await d1.locator('.hs-next').click();
await d1.waitForTimeout(800);
st = await hs(d1);
ok(at(st, 2) && st.live === 'polite', `carosello: "successiva" porta alla slide 3 (aria-live=${st.live} col fuoco nel carosello)`);
await d1.keyboard.press('ArrowRight');
await d1.waitForTimeout(800);
ok(at(await hs(d1), 3), 'carosello: freccia destra -> slide 4');
await d1.locator('.hs-dot').nth(N - 1).click();
await d1.waitForTimeout(800);
ok(at(await hs(d1), N - 1) && await d1.locator('.hs-count').textContent() === `${String(N).padStart(2, '0')} / ${String(N).padStart(2, '0')}`, `carosello: indicatore dell'ultima slide, contatore "${await d1.locator('.hs-count').textContent()}"`);
await d1.keyboard.press('ArrowRight');
await d1.waitForTimeout(800);
ok(at(await hs(d1), 0), 'carosello: freccia destra dall\'ultima torna alla prima');
await d1.keyboard.press('ArrowLeft');
await d1.waitForTimeout(800);
ok(at(await hs(d1), N - 1), 'carosello: freccia sinistra dalla prima va all\'ultima');
await d1.locator('.hs-dot').nth(1).click();
await d1.waitForTimeout(800);
ok(at(await hs(d1), 1), 'carosello: clic sull\'indicatore 2');
await d1.locator('.hs-prev').click();
await d1.waitForTimeout(800);
ok(at(await hs(d1), 0), 'carosello: "precedente" -> slide 1');
// Pausa: ferma la rotazione anche fuori dal carosello.
await d1.locator('.hs-pause').click();
const pausedLabel = await d1.locator('.hs-pause').getAttribute('aria-label');
await d1.mouse.move(700, 40);
await d1.evaluate(() => document.activeElement.blur());
await d1.waitForTimeout(8000);
st = await hs(d1);
ok(at(st, 0) && st.live === 'polite' && /Riprendi/.test(pausedLabel), `carosello: in pausa resta sulla slide 1 per 8 s (aria-live=${st.live}, pulsante "${pausedLabel}")`);
await d1.locator('.hs-pause').click();
// Ricerca in uso: la rotazione si ferma mentre si scrive, poi la ricerca funziona.
// Le slide delle fiere sono pulite (ricerca nascosta): si passa a una slide normale.
await d1.locator('.hs-dot').nth(2).click();
await d1.waitForTimeout(800);
await d1.locator('label[for="site-search"]:not(.sr-only)').first().click();
await d1.mouse.move(700, 40);
await d1.keyboard.type('prisma', { delay: 120 });
await d1.waitForTimeout(7500);
ok(at(await hs(d1), 2), 'carosello: nessun cambio di slide mentre si scrive nella ricerca');
await d1.waitForSelector('#search-results a');
ok(await d1.locator('#search-results a').count() > 0, 'home 1440: ricerca dalla home con risultati');
await d1.keyboard.press('Escape');
await d1.locator('.hs-dot').nth(0).click();
await d1.waitForTimeout(800);
// Mouse sopra il carosello: pausa temporanea.
await d1.evaluate(() => document.activeElement.blur());
await d1.mouse.move(1100, 500);
await d1.waitForTimeout(7500);
ok(at(await hs(d1), 0), 'carosello: nessun cambio di slide col mouse sopra');
await d1.mouse.move(700, 40);
await d1.waitForTimeout(7500);
ok(at(await hs(d1), 1), 'carosello: tolto il mouse la rotazione riprende');
await deskCtx.close();

// Di sera (?luce=notte): foto notturne su tutte le slide che le hanno, anche quelle caricate dopo.
for (const [w, h] of [[1440, 900], [390, 844]]) {
  const c = await browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: w < 600 ? 2 : 1 });
  const pg = await c.newPage();
  watch(pg);
  await pg.goto(BASE + '/it/?luce=notte', { waitUntil: 'load' });
  await pg.waitForTimeout(4000);
  const night = await pg.evaluate(() => [...document.querySelectorAll('.hs-pic')].filter((p) => p.querySelector('img')).map((p) => ({
    has: !!p.querySelector('[data-night-srcset]'), src: p.querySelector('img').currentSrc })));
  ok(night.every((n) => n.src && (n.has ? /-notte-/.test(n.src) : !/-notte-/.test(n.src))) && night.filter((n) => n.has).length === 2,
    `${w} px ?luce=notte: foto notturne sulle slide che le hanno (${night.map((n) => n.src.split('/').pop()).join(', ')})`);
  const agri = night.find((n) => /agricoltura-/.test(n.src)) || night[0];
  if (w < 600) ok(/-alto-840\.webp$/.test(agri.src), `390 px @2x: foto di Agricoltura dal ritaglio verticale da 840 px (${agri.src.split('/').pop()})`);
  await c.close();
}

// Swipe su touch screen (telefono): sinistra = successiva, destra = precedente.
const touch = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
const t1 = await touch.newPage();
watch(t1);
await t1.goto(BASE + '/it/', { waitUntil: 'load' });
const cdpT = await touch.newCDPSession(t1);
const swipe = async (x0, x1) => {
  await cdpT.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: x0, y: 300 }] });
  for (let k = 1; k <= 5; k++) await cdpT.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: x0 + (x1 - x0) * k / 5, y: 302 }] });
  await cdpT.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
  await t1.waitForTimeout(800);
};
await swipe(320, 80);
ok(at(await hs(t1), 1), 'carosello: swipe verso sinistra -> slide 2');
await swipe(80, 320);
ok(at(await hs(t1), 0), 'carosello: swipe verso destra -> slide 1');
await touch.close();

// Movimento ridotto: nessuna rotazione ne' zoom, comandi manuali attivi, pulsante pausa nascosto.
const calm2 = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
const r1 = await calm2.newPage();
watch(r1);
await r1.goto(BASE + '/it/', { waitUntil: 'load' });
await r1.mouse.move(700, 40);
await r1.waitForTimeout(8000);
st = await hs(r1);
ok(at(st, 0) && await r1.locator('.hs-pause').isHidden() && st.live === 'polite', `movimento ridotto: resta sulla slide 1 dopo 8 s, pausa nascosta, aria-live=${st.live}`);
await r1.locator('.hs-next').click();
await r1.waitForTimeout(400);
ok(at(await hs(r1), 1) && await r1.evaluate(() => [...document.querySelectorAll('.hs-pic img, .hs-fill')].every((e) => getComputedStyle(e).animationName === 'none')),
  'movimento ridotto: "successiva" funziona, nessuna animazione');
await calm2.close();

// --- Slide delle fiere nell'hero: scadenza in pagina (data-fair-end + hero-slides.js) con l'orologio spostato.
{
  const html = await (await fetch(BASE + '/it/')).text();
  const ends = [...html.matchAll(/class="hs-cap hs-fair[^"]*"[^>]*data-fair-end="([\d-]+)"/g)].map((m) => m[1]);
  const base = (html.match(/class="hs-cap[ "]/g) || []).length - ends.length;
  const scen = async (iso, w) => {
    const ctx = await browser.newContext({ viewport: { width: w, height: w < 600 ? 844 : 900 } });
    const pg = await ctx.newPage();
    watch(pg);
    await pg.clock.setFixedTime(new Date(iso + 'T10:00:00'));
    await pg.goto(BASE + '/it/?luce=giorno', { waitUntil: 'load' });
    await pg.waitForTimeout(600);
    const r = await pg.evaluate(() => {
      const caps = [...document.querySelectorAll('.hs-cap')];
      const pic0 = document.querySelector('.hs-pic');
      const img0 = pic0 && pic0.querySelector('img');
      return {
        n: caps.length, pics: document.querySelectorAll('.hs-pic').length, dots: document.querySelectorAll('.hs-dot').length,
        labels: caps.map((c) => c.getAttribute('aria-label')),
        dotLabels: [...document.querySelectorAll('.hs-dot')].map((d) => d.getAttribute('aria-label')),
        count: document.querySelector('.hs-count').textContent.trim(),
        active: caps.findIndex((c) => c.classList.contains('is-active')),
        pic0: !!pic0 && pic0.classList.contains('is-active') && !pic0.hasAttribute('aria-hidden'),
        dot0: document.querySelector('.hs-dot').getAttribute('aria-current') === 'true',
        img0: img0 ? img0.getAttribute('srcset') || '' : 'poster',
        overflow: document.documentElement.scrollWidth > window.innerWidth,
      };
    });
    if (r.img0 !== 'poster') r.loaded = await pg.locator('.hs-pic').first().locator('img').evaluate((i) => i.complete && i.naturalWidth > 0);
    // Slide fiera "pulita": sulle fiere il titolo fisso, i pulsanti e i dati si dissolvono; sulle altre tornano.
    const clean = () => pg.evaluate(() => {
      const root = document.querySelector('.hs');
      const vis = (sel) => getComputedStyle(document.querySelector(sel)).visibility;
      return { fair: root.classList.contains('is-fairslide'), cta: vis('.a-ctas'), facts: vis('.a-facts') };
    });
    r.clean0 = await clean();
    r.active0Fair = await pg.evaluate(() => document.querySelector('.hs-cap.is-active').classList.contains('hs-fair'));
    // La rotazione riparte dalle slide rimaste: "successiva" va alla seconda, il contatore segue.
    await pg.locator('.hs-next').click();
    await pg.waitForTimeout(700);
    r.next = await pg.locator('.hs-count').textContent();
    r.clean1 = await clean();
    r.active1Fair = await pg.evaluate(() => document.querySelector('.hs-cap.is-active').classList.contains('hs-fair'));
    await ctx.close();
    return r;
  };
  const pad = (x) => String(x).padStart(2, '0');
  for (const [iso, label] of [['2026-10-31', '(a)'], ['2026-11-20', '(b)'], ['2026-12-01', '(c)']]) {
    const want = base + ends.filter((e) => e >= iso).length;
    for (const w of [1440, 390]) {
      const r = await scen(iso, w);
      const labelsOk = r.labels.every((l, j) => l.startsWith(`${j + 1} di ${want}: `)) && r.dotLabels.every((l, j) => l === r.labels[j]);
      ok(r.n === want && r.pics === want && r.dots === want && r.count === `01 / ${pad(want)}` && labelsOk && r.active === 0 && r.pic0 && r.dot0
        && (r.img0 === 'poster' || (r.img0 && r.loaded)) && r.next.trim() === `02 / ${pad(want)}` && !r.overflow,
        `hero fiere ${label} ${iso} ${w} px: ${r.n} slide (attese ${want}), contatore "${r.count}", prima "${r.labels[0]}", successiva "${r.next.trim()}"`);
      ok(r.clean0.fair === r.active0Fair && r.clean1.fair === r.active1Fair
        && (!r.clean0.fair || (r.clean0.cta === 'hidden' && r.clean0.facts === 'hidden'))
        && (r.clean0.fair || r.clean0.cta === 'visible') && (r.clean1.fair || r.clean1.cta === 'visible'),
        `hero fiere ${label} ${iso} ${w} px: slide fiera pulita solo sulle fiere (prima: ${r.clean0.fair}, seconda: ${r.clean1.fair})`);
      if (iso === '2026-12-01') ok(/Agricoltura$/.test(r.labels[0]) && r.loaded, `hero fiere ${label} ${w} px: prima slide Agricoltura con la foto caricata subito`);
    }
  }
  ok(base === 4 && ends.length >= 0, `hero: ${ends.length} slide fiera nel build + ${base} sezioni`);
}

// --- Menu principale: sottomenu (mouse e tastiera, 1440 px), fisarmonica (390 px), lingua, pagine nuove.
const navCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const n1 = await navCtx.newPage();
watch(n1);
await n1.goto(BASE + '/it/fiere/', { waitUntil: 'load' });
const prodLi = n1.locator('.has-sub', { has: n1.locator('.menu-btn', { hasText: 'Prodotti' }) });
const prodSub = prodLi.locator('.sub');
ok(await prodSub.isHidden(), 'sottomenu Prodotti chiuso all\'apertura');
await prodLi.locator('.menu-btn').hover();
await n1.waitForTimeout(250);
ok(await prodSub.isVisible() && (await prodSub.locator('.mg-t').allTextContents()).join('|') === 'Agricoltura|Garden|Raccolta olive' && (await prodSub.locator('.mg li a').count()) > 3
  && (await n1.locator('.menu > li > a[href="/it/cataloghi/"]').isVisible()), 'mouse sopra Prodotti: pannello con le tre linee e le loro categorie; Download e\' una voce a se\'');
await n1.mouse.move(700, 600);
await n1.waitForTimeout(250);
ok(await prodSub.isHidden(), 'mouse fuori: tendina chiusa');
// Tastiera: Tab fino ad Azienda, Invio apre, freccia giu' tra le voci, Esc chiude e torna al pulsante.
const azBtn = n1.locator('.menu-btn', { hasText: 'Azienda' });
await azBtn.focus();
await n1.keyboard.press('Enter');
ok((await azBtn.getAttribute('aria-expanded')) === 'true' && await n1.locator('#' + await azBtn.getAttribute('aria-controls')).isVisible(), 'tastiera: Invio apre Azienda (aria-expanded=true)');
await n1.keyboard.press('ArrowDown');
ok(await n1.evaluate(() => document.activeElement.textContent.trim()) === 'Chi siamo', 'tastiera: freccia giu\' sulla prima voce');
await n1.keyboard.press('ArrowDown');
ok(await n1.evaluate(() => document.activeElement.textContent.trim()) === 'Imballaggi', 'tastiera: freccia giu\' sulla seconda voce');
await n1.keyboard.press('Escape');
ok((await azBtn.getAttribute('aria-expanded')) === 'false' && await n1.evaluate(() => document.activeElement.textContent.trim()) === 'Azienda', 'tastiera: Esc chiude e torna al pulsante');
await n1.keyboard.press('ArrowDown');
await n1.keyboard.press('Enter');
await n1.waitForURL(/\/it\/azienda\/$/);
ok(true, 'tastiera: freccia giu\' + Invio apre Chi siamo');
ok(await n1.locator('.menu a[aria-current="page"]').textContent() === 'Chi siamo' && await n1.locator('.has-sub.is-active .menu-btn').textContent() === 'Azienda', 'voce attiva: Chi siamo nel sottomenu Azienda');
const azShown = await n1.evaluate(() => getComputedStyle(document.querySelector('.has-sub.is-active > .menu-btn')).boxShadow);
ok(/inset/.test(azShown), 'voce attiva evidenziata (sottolineatura rossa)');
// Fuoco visibile sul pulsante del sottomenu.
await azBtn.focus();
await n1.keyboard.press('Shift+Tab'); await n1.keyboard.press('Tab');
ok(await n1.evaluate(() => getComputedStyle(document.activeElement).outlineStyle !== 'none'), 'fuoco visibile sulle voci di menu');
// Selettore di lingua (porta alla stessa pagina): dalla home, EN apre la home inglese (noindex), IT torna all'italiano.
await n1.goto(BASE + '/it/', { waitUntil: 'load' });
await n1.locator('.lang a[hreflang="en"]').click();
await n1.waitForURL(/\/en\/$/);
ok(/Plastic accessories/i.test(await n1.locator('h1').textContent()) && (await n1.locator('meta[name="robots"]').getAttribute('content')) === 'noindex'
  && (await n1.locator('.lang a[aria-current]').getAttribute('hreflang')) === 'en', 'lingua: EN apre /en/ (noindex, EN attivo)');
await n1.locator('.lang a[hreflang="it"]').click();
await n1.waitForURL(/\/it\/$/);
ok(true, 'lingua: IT torna alla home italiana');
for (const path of ['/it/azienda/', '/it/azienda/imballaggi/', '/it/fiere/', '/it/cataloghi/', '/en/']) {
  await n1.goto(BASE + path, { waitUntil: 'load' });
  ok(await n1.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `1440 px ${path}: nessun overflow orizzontale`);
}
await navCtx.close();

const mobCtx = await browser.newContext({ viewport: { width: 390, height: 844 } });
const m1 = await mobCtx.newPage();
watch(m1);
await m1.goto(BASE + '/it/agricoltura/copripalo/', { waitUntil: 'load' });
await m1.locator('.menu-toggle').click();
const mProd = m1.locator('.menu-btn', { hasText: 'Prodotti' });
const mAz = m1.locator('.menu-btn', { hasText: 'Azienda' });
ok((await mProd.getAttribute('aria-expanded')) === 'true' && await m1.locator('.mg li a[aria-current="page"]', { hasText: 'Copripalo' }).isVisible(), '390 px: la sezione corrente (Prodotti > Agricoltura > Copripalo) parte aperta');
ok((await mAz.getAttribute('aria-expanded')) === 'false' && await m1.locator('#' + await mAz.getAttribute('aria-controls')).isHidden(), '390 px: Azienda chiusa');
await mAz.click();
ok((await mAz.getAttribute('aria-expanded')) === 'true' && await m1.locator('#' + await mAz.getAttribute('aria-controls') + ' a').first().isVisible(), '390 px: tocco su Azienda apre le sottovoci (fisarmonica)');
await mAz.click();
ok((await mAz.getAttribute('aria-expanded')) === 'false', '390 px: secondo tocco richiude');
ok(await m1.locator('.lang a[hreflang="en"]').isVisible() && await m1.locator('.reserved-link').isVisible(), '390 px: lingua e Area riservata nel pannello');
await m1.keyboard.press('Escape');
ok((await m1.locator('.menu-toggle').getAttribute('aria-expanded')) === 'false', '390 px: Esc chiude il pannello');
for (const path of ['/it/azienda/', '/it/azienda/imballaggi/?luce=notte', '/it/fiere/', '/it/cataloghi/', '/en/']) {
  await m1.goto(BASE + path, { waitUntil: 'load' });
  ok(await m1.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `390 px ${path}: nessun overflow orizzontale`);
}
await m1.goto(BASE + '/it/azienda/imballaggi/?luce=notte', { waitUntil: 'load' });
ok(/imballaggi-notte-alto/.test(await m1.locator('img[fetchpriority="high"]').evaluate((i) => i.currentSrc)), '390 px imballaggi ?luce=notte: ritaglio verticale notturno');
await mobCtx.close();

// --- Fiere: scadenza in pagina (data-fair-end + fairs.js) con l'orologio del browser spostato in avanti.
{
  const at = async (iso, width) => {
    const ctx = await browser.newContext({ viewport: { width, height: 900 } });
    const pg = await ctx.newPage();
    watch(pg);
    if (iso) await pg.clock.setFixedTime(new Date(iso + 'T10:00:00'));
    await pg.goto(BASE + '/it/fiere/', { waitUntil: 'load' });
    const st = await pg.evaluate(() => ({
      ends: [...document.querySelectorAll('#prossime [data-fair-end]')].map((c) => [c.id, c.getAttribute('data-fair-end'), !c.hidden && c.offsetHeight > 0]),
      none: !!document.getElementById('fr-none') && document.getElementById('fr-none').offsetHeight > 0,
      overflow: document.documentElement.scrollWidth > window.innerWidth,
    }));
    await ctx.close();
    return st;
  };
  const next = (iso) => { const d = new Date(iso + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + 1); return d.toISOString().slice(0, 10); };
  const now = await at(null, 1440);
  if (!now.ends.length) {
    ok(now.none, 'fiere: nessuna fiera futura nel build, messaggio "nessuna fiera in programma" visibile (scadenza non verificabile)');
  } else {
    ok(now.ends.every((e) => e[2]) && !now.none, `fiere: ${now.ends.length} prossime visibili oggi, messaggio nascosto`);
    const first = now.ends.map((e) => e[1]).sort()[0];
    const last = now.ends.map((e) => e[1]).sort().pop();
    for (const w of [1440, 390]) {
      const mid = await at(next(first), w);
      ok(mid.ends.every((e) => e[2] === (e[1] >= next(first))) && (mid.ends.some((e) => e[2]) || mid.none) && !mid.overflow,
        `fiere ${w} px al ${next(first)}: schede finite il ${first} nascoste, le altre visibili, nessun overflow`);
      const after = await at(next(last), w);
      ok(after.ends.every((e) => !e[2]) && after.none && !after.overflow, `fiere ${w} px al ${next(last)}: nessuna scheda, messaggio "nessuna fiera in programma"`);
    }
  }
}

const foreign = requests.filter((u) => new URL(u).origin !== origin);
ok(foreign.length === 0, `nessuna richiesta esterna (${requests.length} richieste, ${new Set(requests).size} URL distinti)`);
// Messaggio di Chromium (non un errore JS) quando lo script naviga mentre una transizione tra pagine e' in corso.
const errs = errors.filter((e) => !/search-index\.json|ERR_FAILED|^Transition was aborted because of invalid state/.test(e));
ok(errs.length === 0, `nessun errore in console${errs.length ? ': ' + errs.join(' | ') : ''}`);
if (process.env.SHOW_URLS) console.log([...new Set(requests)].map((u) => u.replace(origin, '')).sort().join('\n'));

await browser.close();
console.log(failures ? `\n${failures} controlli falliti` : '\nTutti i controlli superati');
process.exit(failures ? 1 : 0);
