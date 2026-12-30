// Scrive il motore comune (modelli3d.js: three.js, scena, comandi) e un file piccolo per ogni modello (modelli3d/<nome>.js).
// I modelli usano il three.js del motore (window.arno3dThree): ogni pagina scarica il motore, che resta in cache, e solo il suo pezzo.
import { buildSync, build } from 'esbuild';
import { readFileSync, readdirSync, mkdirSync, rmSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const here = new URL('.', import.meta.url).pathname, js = new URL('../../site/static/js/', import.meta.url).pathname, dir = `${js}modelli3d/`;
const files = readdirSync(here).filter((f) => f.endsWith('.js')), source = (f) => readFileSync(here + f, 'utf8');
const models = files.filter((f) => /^export default function/m.test(source(f)));
const names = new Set(); // le classi di three.js che servono ai modelli
for (const f of [...models, 'comune.js']) for (const m of source(f).matchAll(/import \{([^}]+)\} from 'three';/g)) for (const n of m[1].split(',')) if (n.trim()) names.add(n.trim());

const size = (f) => { const b = readFileSync(js + f); console.log(`${f} ${b.length} byte, ${gzipSync(b).length} compressi`); };
const common = { bundle: true, minify: true, format: 'iife', target: 'es2020', legalComments: 'inline' };
buildSync({ ...common, outfile: `${js}modelli3d.js`, stdin: { resolveDir: here, contents: `import { ${[...names].sort().join(', ')} } from 'three'; import './main.js'; window.arno3dThree = { ${[...names].sort().join(', ')} };` } });
size('modelli3d.js');
rmSync(dir, { recursive: true, force: true }); mkdirSync(dir);
const three = { name: 'three', setup(b) { b.onResolve({ filter: /^three$/ }, () => ({ path: 'three', namespace: 'motore' })); b.onLoad({ filter: /.*/, namespace: 'motore' }, () => ({ contents: 'module.exports = window.arno3dThree;' })); } };
for (const f of models) {
  const id = f.slice(0, -3);
  await build({ ...common, outfile: dir + f, plugins: [three], stdin: { resolveDir: here, contents: `import model from './${f}'; (window.arno3dModels = window.arno3dModels || {}).${id} = model;` } });
  size(`modelli3d/${f}`);
}
