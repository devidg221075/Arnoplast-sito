import { buildSync } from 'esbuild';
import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';

const out = new URL('../../site/static/js/modelli3d.js', import.meta.url).pathname;
buildSync({ entryPoints: [new URL('main.js', import.meta.url).pathname], bundle: true, minify: true, format: 'iife', outfile: out, legalComments: 'inline', target: 'es2020' });
const js = readFileSync(out);
console.log(`modelli3d.js ${js.length} byte, ${gzipSync(js).length} compressi`);
