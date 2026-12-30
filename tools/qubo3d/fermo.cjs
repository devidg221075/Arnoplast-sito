// Immagine ferma del modello smontato: node fermo.cjs <file.png> (serve Playwright). Poi si converte in WebP a 450 e 900 px.
const { chromium } = require('playwright'), { readFileSync } = require('fs'), path = require('path');
const S = path.join(__dirname, '../../site/static');
const ids = ['vite', 'piastrina', 'trasversale', 'rondella2', 'rete', 'rondella1', 'colmo', 'copripalo', 'inserto', 'palo'];
(async () => {
  const b = await chromium.launch(), p = await b.newPage({ viewport: { width: 450, height: 620 }, deviceScaleFactor: 2 });
  await p.setContent(`<style>body{margin:0;font-family:Arial,sans-serif}:root{--ink:#0b0b0c;--red:#e30613}${readFileSync(S + '/css/qubo3d.css', 'utf8')}
    .q3{padding:0}.q3-stage{height:620px;background:none}.x{display:none}</style><div class="q3 is-live"><div class="q3-stage"><canvas></canvas><div class="q3-labels"></div></div>
    <div class="x"><button class="q3-play"></button><input type="range">${ids.map((d, i) => `<button data-part="${d}" data-n="${i + 1}"><span></span></button>`).join('')}</div></div>`);
  await p.addScriptTag({ content: readFileSync(S + '/js/qubo3d.js', 'utf8') });
  await p.evaluate(() => { window.arnoQubo3d(document.querySelector('.q3'), {}); });
  await p.waitForTimeout(3000);
  await p.screenshot({ path: process.argv[2], omitBackground: true });
  await b.close();
})();
