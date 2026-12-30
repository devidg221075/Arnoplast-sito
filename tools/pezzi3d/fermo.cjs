// Immagine ferma del modello smontato: node fermo.cjs <modello> <file.png> [montaggio 0-1] [giro] [altezza]; con HERO=1 la testata di categoria (640x440, WebP a 640 e 1280 px). Serve Playwright; poi WebP a 450 e 900 px.
const { chromium } = require('playwright'), { readFileSync } = require('fs'), path = require('path');
const S = path.join(__dirname, '../../site/static');
const [id, file, t = 0, yaw, pitch] = process.argv.slice(2);
const ids = { qubo: ['vite', 'piastrina', 'trasversale', 'rondella2', 'rete', 'rondella1', 'colmo', 'copripalo', 'inserto', 'palo'], roma: ['coperchio1', 'rete1', 'base1', 'base2', 'rete2', 'coperchio2'], morsa: ['corda', 'clip', 'telo', 'vite'], moschettone: ['telo', 'moschettone', 'corda'], barretta: ['fili', 'barretta', 'dadi', 'cavallotto', 'palo'], legatura: ['fusto', 'filo', 'gancio'], copri: ['corda', 'morsetto', 'copri'], sirio: ['inferiore', 'boccole', 'rocchetto', 'filo', 'molla', 'superiore', 'rondella'], bobina: ['tondo', 'quadro', 'bobina', 'filo'], disco: ['dente', 'riporti', 'corpo'], piastrina: ['sedi', 'punte', 'rete'], fusion: ['calotta', 'bardatura', 'fascia', 'schermo', 'rete'], kit: ['maschio', 'femmina', 'inserti', 'scatola'], espositore: ['insegna', 'matasse', 'ganci', 'telaio'], parastinco: ['cinghie', 'fibbie', 'guscio'], martino: ['pettini', 'testa', 'tubo', 'bloccaggio', 'asta'] }[id];
(async () => {
  const b = await chromium.launch(), p = await b.newPage({ viewport: process.env.HERO ? { width: 640, height: 440 } : { width: 450, height: 620 }, deviceScaleFactor: 2 });
  await p.setContent(`<style>body{margin:0;font-family:Arial,sans-serif}:root{--ink:#0b0b0c;--red:#e30613}${readFileSync(S + '/css/pezzo3d.css', 'utf8')}
    .q3{padding:0}.q3-stage{height:100vh;background:none}.x{display:none}</style><div class="q3 is-live"><div class="q3-stage"><canvas></canvas><div class="q3-labels"></div></div>
    <div class="x"><button class="q3-play"></button><input type="range">${(process.env.HERO ? [] : ids).map((d, i) => `<button data-part="${d}" data-n="${i + 1}"><span></span></button>`).join('')}</div></div>`);
  for (const f of ['modelli3d.js', `modelli3d/${id}.js`]) await p.addScriptTag({ content: readFileSync(`${S}/js/${f}`, 'utf8') });
  p.on('pageerror', (e) => console.error(e.message));
  await p.evaluate(([id, t, y, h]) => { const v = window.arno3d(id, document.querySelector('.q3'), {}); v.set(t); if (y) v.view(+y, +h); }, [id, +t, yaw, pitch]);
  await p.waitForTimeout(3000);
  await p.screenshot({ path: file, omitBackground: true });
  await b.close();
})();
