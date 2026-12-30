// Agevolatore Martino Light, solo la parte alta: i due pettini in plastica morbida, la testa rossa e l'attacco dell'asta telescopica con il
// bloccaggio rapido. Forme dalle foto e dal disegno del catalogo; dimensioni della testa stimate e asta accorciata (intera va da 2,13 a 3,10 m).
import { Group, Mesh, ExtrudeGeometry, CylinderGeometry, SphereGeometry, BoxGeometry, TubeGeometry, CatmullRomCurve3, Shape, Vector3, MeshStandardMaterial } from 'three';
import { smooth, canvasTexture, plastic } from './comune.js';

const PI = Math.PI, red = plastic(0xd4261c, 0.45), black = plastic(0x1f2124, 0.6), screw = plastic(0x3a1512, 0.6), LEAN = 0.86, ARM = 118, C = 74; // C: centro della forcella
const carbon = canvasTexture(32, 32, (g) => { g.fillStyle = '#24272a'; g.fillRect(0, 0, 32, 32); g.fillStyle = '#3a3e43'; g.fillRect(0, 0, 16, 16); g.fillRect(16, 16, 16, 16); }, 14, 26);
const cyl = (o, r1, r2, h, m, y, x = 0, z = 0) => { const q = new Mesh(new CylinderGeometry(r1, r2, h, 40), m); q.position.set(x, y, z); o.add(q); return q; };

function head() { // forcella rossa: tre bracci raccordati
  const o = new Group(), s = new Shape(), dirs = [PI / 2 - LEAN, PI / 2 + LEAN, -PI / 2], len = [ARM - 26, ARM - 26, 62], wid = [16, 16, 20];
  const end = (i, side) => { const a = dirs[i], n = a + side * PI / 2; return [Math.cos(a) * len[i] + Math.cos(n) * wid[i], C + Math.sin(a) * len[i] + Math.sin(n) * wid[i]]; };
  const mid = (i, j) => { const a = Math.atan2(Math.sin(dirs[i]) + Math.sin(dirs[j]), Math.cos(dirs[i]) + Math.cos(dirs[j])); return [Math.cos(a) * 17, C + Math.sin(a) * 17]; };
  s.moveTo(...end(0, -1)); s.lineTo(...end(0, 1)); s.quadraticCurveTo(...mid(0, 1), ...end(1, -1)); s.lineTo(...end(1, 1)); s.quadraticCurveTo(...mid(1, 2), ...end(2, -1)); s.lineTo(...end(2, 1)); s.quadraticCurveTo(...mid(2, 0), ...end(0, -1));
  const g = new ExtrudeGeometry(s, { depth: 14, bevelEnabled: true, bevelSize: 8, bevelThickness: 9, bevelOffset: -6, bevelSegments: 6, curveSegments: 30 }); g.translate(0, 0, -7); o.add(new Mesh(g, red));
  cyl(o, 25, 21, 22, red, 4); cyl(o, 27, 27, 6, red, -8);
  for (const i of [0, 1, 2]) for (const r of [0.45, 0.85]) for (const n of [-1, 1]) { const a = dirs[i], q = a + n * PI / 2, w = wid[i] * 0.62, m = new Mesh(new CylinderGeometry(2.6, 2.6, 1.6, 16), screw); m.rotation.x = PI / 2; m.position.set(Math.cos(a) * len[i] * r + Math.cos(q) * w, C + Math.sin(a) * len[i] * r + Math.sin(q) * w, 16); o.add(m); }
  return o;
}
function combs() { // due pettini: manicotto, mozzo e otto dita curve con la punta a croce
  const o = new Group(), all = [];
  for (const side of [-1, 1]) {
    const p = new Group(), q = new Group(); cyl(q, 14, 15, 34, black, 0); cyl(q, 17, 14, 14, black, 22); const h = new Mesh(new SphereGeometry(21, 32, 20), black); h.scale.y = 0.72; h.position.y = 34; q.add(h);
    for (let i = 0; i < 8; i++) {
      const a = i * PI / 4 + 0.2, up = i % 2 ? 46 : 14, c = Math.cos(a), n = Math.sin(a), pts = [[12, 33], [36, 32], [58, 34 + up * 0.35], [76, 36 + up]].map(([r, y]) => new Vector3(c * r, y, n * r));
      const t = new Mesh(new TubeGeometry(new CatmullRomCurve3(pts), 24, 4.2, 10), black); q.add(t);
      const tip = new Group(); tip.position.copy(pts[3]); tip.rotation.y = -a; for (const g of [[22, 6, 6], [6, 6, 24]]) tip.add(new Mesh(new BoxGeometry(...g), black)); tip.rotateZ(up > 20 ? 0.7 : 0.25); q.add(tip);
    }
    p.add(q); p.rotation.z = -side * LEAN; p.position.set(Math.sin(LEAN) * ARM * side, C + Math.cos(LEAN) * ARM, 0); all.push([p, side]); o.add(p);
  }
  o.userData.bend = (k) => { for (const [p, s] of all) { const d = ARM + 62 * (1 - k); p.position.set(Math.sin(LEAN) * d * s, C + Math.cos(LEAN) * d, 0); } }; return o;
}
function tube() { const o = new Group(); cyl(o, 13, 13, 200, new MeshStandardMaterial({ map: carbon, roughness: 0.32, metalness: 0.2 }), -100); return o; }
function lock() { // bloccaggio rapido: manicotto, morsetto e leva
  const o = new Group(); cyl(o, 21, 23, 46, black, 0); cyl(o, 24, 24, 7, black, 18); cyl(o, 24, 24, 7, black, -4);
  const l = new Group(), a = new Mesh(new BoxGeometry(11, 48, 7), plastic(0xc3c8cc, 0.35, { metalness: 0.5 })); a.position.y = -20; l.add(a); l.position.set(0, 20, 26); o.add(l); const pin = cyl(o, 4, 4, 30, black, 20, 0, 24); pin.rotation.z = PI / 2;
  o.userData.bend = (k) => { l.rotation.x = -(1 - k) * 1.1; }; return o;
}
function pole() { const o = new Group(); cyl(o, 18, 18, 120, new MeshStandardMaterial({ color: 0x8f979d, roughness: 0.4, metalness: 0.35 }), -60); return o; }

export default function martino() {
  const e = (t, a, b, d) => d * (1 - smooth(a, b, t)), sx = (r) => Math.sign(r.x || 1);
  return {
    parts: [
      { id: 'pettini', obj: combs(), at: (r) => [sx(r) * 175, 0], mid: 200, pose: (t) => ({ k: smooth(0.45, 1, t), y: 0, z: 0 }) },
      { id: 'testa', obj: head(), at: (r) => [sx(r) * 30, 0], mid: C, pose: (t) => ({ k: smooth(0.45, 1, t), y: 0, z: 0 }) },
      { id: 'tubo', obj: tube(), r: 13, mid: -70, pose: (t) => ({ k: smooth(0.3, 0.8, t), y: 6 - e(t, 0.3, 0.8, 50), z: 0 }) },
      { id: 'bloccaggio', obj: lock(), r: 24, mid: 0, pose: (t) => ({ k: smooth(0, 0.5, t), y: -92 - e(t, 0, 0.5, 104) - e(t, 0.3, 0.8, 50) + e(t, 0.3, 0.8, 0), z: 0 }) },
      { id: 'asta', obj: pole(), r: 18, mid: -60, pose: (t) => ({ k: smooth(0, 0.5, t), y: -104 - e(t, 0, 0.5, 134) - e(t, 0.3, 0.8, 50), z: 0 }) },
    ],
    yaw: 0.45, pitch: 0.12, tilt: 0.04, below: 122, above: (t) => 325 - 55 * smooth(0.45, 1, t), depth: 90, wide: [250, 235], column: 240,
  };
}
