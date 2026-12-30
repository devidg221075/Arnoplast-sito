// Testina Batti e Vai Sirio con coppa folle, vista con il pomello in alto come nella foto del catalogo. Pezzi, ordine e proporzioni
// dall'esploso del catalogo; il diametro (137 mm) e' quello dichiarato e da' la scala. Altezze e interni sono stimati sulle foto; il colore
// del rocchetto dal bordo giallo che si vede attorno al pomello. Al montaggio il semiguscio inferiore gira e si aggancia a baionetta.
import {
  Group, Mesh, MeshStandardMaterial, LatheGeometry, ExtrudeGeometry, BoxGeometry, CylinderGeometry, TubeGeometry, CatmullRomCurve3, Curve, Shape, Path, Vector2, Vector3, DoubleSide,
} from 'three';
import { smooth } from './comune.js';

const S = 1.3, EYE = 31; // altezza dell'uscita del filo, mm
const mat = (color, roughness, metalness = 0) => new MeshStandardMaterial({ color, roughness, metalness, side: DoubleSide });
const green = mat(0x064a3b, 0.4), yellow = mat(0xd39c00, 0.42), silver = mat(0xa9abac, 0.4, 0.6), steel = mat(0xb4b9bd, 0.3, 0.8), brass = mat(0xd08a3c, 0.35, 0.6), line = mat(0xf0441a, 0.4);
const add = (o, g, m) => { const e = new Mesh(g, m); o.add(e); return e; };
// Tornitura da un elenco di punti [raggio, altezza]; un terzo valore arrotonda lo spigolo con quel raggio.
function turn(o, pts, m, closed = true) {
  const out = [], n = pts.length;
  pts.forEach(([r, y, f], i) => {
    if (!f) return out.push(new Vector2(r, y));
    const a = pts[(i + n - 1) % n], b = pts[(i + 1) % n], u = new Vector2(a[0] - r, a[1] - y), w = new Vector2(b[0] - r, b[1] - y);
    u.setLength(Math.min(f, u.length() / 2)); w.setLength(Math.min(f, w.length() / 2));
    for (let k = 0; k <= 7; k++) { const t = k / 7, q = (1 - t) * (1 - t), z = t * t; out.push(new Vector2(r + u.x * q + w.x * z, y + u.y * q + w.y * z)); }
  });
  if (closed) out.push(out[0].clone());
  return add(o, new LatheGeometry(out, 96), m);
}
const ring = (n, f) => { for (let i = 0; i < n; i++) f(i / n * Math.PI * 2, i); };

function upper() { // semiguscio superiore: disco largo 137 mm con il bordo rialzato, mozzo e alette sotto
  const o = new Group();
  turn(o, [[12.7, 0], [24, 0], [26, 3], [58, 3, 2], [63, 0, 5], [68.5, 3, 6], [68.5, 13, 7], [65, 20, 4], [62.5, 17, 3], [62.5, 8, 3], [58, 6.5, 2], [24, 6.5], [22, 8], [20, 24], [14, 24], [12.7, 22]], green);
  ring(16, (a) => { const w = add(o, new BoxGeometry(12, 3.4, 1.6), green); w.position.set(52 * Math.cos(a), 1.6, 52 * Math.sin(a)); w.rotation.y = -a + 0.6; });
  ring(12, (a) => { const w = add(o, new BoxGeometry(8, 2, 1.8), green); w.position.set(19 * Math.cos(a), -0.6, 19 * Math.sin(a)); w.rotation.y = -a; });
  ring(4, (a) => { const w = add(o, new BoxGeometry(5, 3, 15), green); w.position.set(60 * Math.cos(a), 15.5, 60 * Math.sin(a)); w.rotation.y = -a; }); // sedi della baionetta
  return o;
}

function lower() { // semiguscio inferiore: parete con le due uscite del filo, bordo tondo, foro per il pomello
  const o = new Group();
  turn(o, [[55, 9], [57.4, 9], [57.4, 14], [58, 14.6], [58, 17], [57.4, 17.6], [57, 46], [59, 48, 2], [62, 49, 4], [62, 59, 5], [56, 60.5, 3], [54, 58.6, 2], [35, 62], [33.4, 61], [33.4, 57], [53, 53.5], [54, 50], [54, 12]], green);
  ring(4, (a) => { const w = add(o, new BoxGeometry(4, 3.4, 13), green); w.position.set(58.6 * Math.cos(a + 0.4), 11, 58.6 * Math.sin(a + 0.4)); w.rotation.y = -a - 0.4; }); // denti della baionetta
  for (const k of [0, Math.PI]) {
    const g = new Group(); g.rotation.y = k; o.add(g);
    for (const y of [22.5, 39.5]) { const s = new Shape(); s.absarc(18.8, 0, 40, -0.65, 0.65, false); s.absarc(0, 0, 56, 0.446, -0.446, true); /* piu' alte al centro, sfumano ai lati */ const r = add(g, new ExtrudeGeometry(s, { depth: 1.8, bevelEnabled: true, bevelSize: 0.4, bevelThickness: 0.4, curveSegments: 20 }), green); r.rotation.x = Math.PI / 2; r.position.y = y + 0.9; }
    const hole = add(g, new CylinderGeometry(5.6, 5.6, 1.2, 28), mat(0x08130f, 0.9)); hole.rotation.z = Math.PI / 2; hole.position.set(57.2, EYE, 0); // foro della boccola
  }
  return o;
}

function bushes() { // due boccole, infilate da fuori
  const o = new Group(), two = [0, Math.PI].map((k) => {
    const g = new Group(), b = new Group(); g.rotation.y = k; o.add(g); g.add(b);
    turn(b, [[3.4, -5], [5.3, -5], [5.3, 0], [7.4, 0.2, 0.5], [7.4, 2.2, 1], [5.2, 2.8, 1], [3.6, 0]], brass); b.rotation.z = -Math.PI / 2; b.position.y = EYE;
    return b;
  });
  o.userData.bend = (k) => { for (const b of two) b.position.x = 57.6 + 34 * (1 - k); };
  return o;
}

function spool() { // rocchetto con gli otto bracci e, sopra, la coppa folle con il pomello
  const o = new Group();
  turn(o, [[23, 17], [46, 17, 1], [46, 20, 1], [35, 21], [35, 42], [47, 43, 1], [47, 46.5, 1], [37, 48], [32.4, 56], [32.4, 66, 2.5], [29.4, 67.5, 1], [29, 64], [27, 50], [23, 46]], yellow);
  ring(8, (a) => {
    const s = new Shape(); s.moveTo(33, -3.6); s.lineTo(54, -5.4); s.lineTo(54, 5.4); s.lineTo(33, 3.6); s.closePath();
    const w = add(o, new ExtrudeGeometry(s, { depth: 2.8, bevelEnabled: true, bevelSize: 0.4, bevelThickness: 0.4 }), yellow); w.rotation.set(Math.PI / 2, 0, a); w.position.y = 18.5;
  });
  turn(o, [[0, 72.4], [10, 72.1], [20, 71], [26, 69.4], [28.9, 67.6], [29.1, 66], [29.1, 60], [0, 60]], silver, false);
  return o;
}

class Coil extends Curve { // giri di filo o di molla: n giri, da un raggio all'altro, fra due altezze
  constructor(n, r0, r1, y0, y1, a0 = 0) { super(); Object.assign(this, { n, r0, r1, y0, y1, a0 }); }
  getPoint(t, v = new Vector3()) { const a = this.a0 + t * this.n * Math.PI * 2, r = this.r0 + (this.r1 - this.r0) * t; return v.set(r * Math.cos(a), this.y0 + (this.y1 - this.y0) * t, r * Math.sin(a)); }
}

function cord() { // filo avvolto; le due code escono dalle boccole a montaggio finito
  const o = new Group(), d = 1.5;
  for (const [r, a, b, n] of [[37.4, 23.6, 40.4, 5], [40.4, 25, 39, 4], [43.4, 23.8, 40.2, 5]]) add(o, new TubeGeometry(new Coil(n, r, r, a, b, r), n * 60, d, 10), line);
  const tails = [0, Math.PI].map((k) => {
    const pts = [[38, -20], [47, -13], [56, -3], [64, 1], [80, 5], [97, 13], [113, 26], [124, 41]].map(([x, z]) => new Vector3(x, EYE, z)), g = new TubeGeometry(new CatmullRomCurve3(pts), 90, d, 12);
    const e = add(o, g, line); e.rotation.y = k; e.frustumCulled = false; return g;
  });
  o.userData.bend = (k) => { for (const g of tails) g.setDrawRange(0, Math.round(90 * k) * 12 * 6); };
  return o;
}

function spring() { // molla: distesa quando e' libera, compressa a testina chiusa
  const o = new Group(), m = add(o, new TubeGeometry(new Coil(5, 21.8, 21.8, 0, 1), 320, 1.7, 10), steel), p = m.geometry.attributes.position, base = p.array.slice(), n = m.geometry.attributes.normal;
  o.userData.bend = (k) => { // si accorcia l'asse, non il tondino
    const L = 42 - 23 * k; for (let i = 0; i < p.count; i++) { const t = Math.floor(i / 11) / 320; p.setY(i, base[i * 3 + 1] - t + t * L + 8.5); } p.needsUpdate = n.needsUpdate = true;
  };
  return o;
}

function washer() {
  const o = new Group(), s = new Shape(), h = new Path(); s.absarc(0, 0, 12.7, 0, Math.PI * 2); h.absarc(0, 0, 10, 0, Math.PI * 2); s.holes.push(h);
  const m = add(o, new ExtrudeGeometry(s, { depth: 2.2, bevelEnabled: true, bevelSize: 0.3, bevelOffset: -0.3, bevelThickness: 0.3, curveSegments: 40 }), steel); m.rotation.x = -Math.PI / 2; m.position.y = 1; return o;
}

export default function sirio() {
  const wrap = (inner) => { const g = new Group(), hold = new Group(); hold.scale.setScalar(S); hold.add(inner); g.add(hold); g.userData.bend = inner.userData.bend; return g; };
  const shell = lower(); shell.userData.bend = (k) => { shell.rotation.y = 0.75 * (1 - k); }; // scatto della baionetta
  const down = (from, a, b) => (t) => from * S * (1 - smooth(a, b, t)), lift = down(122, 0.3, 0.74), core = down(53, 0.14, 0.52);
  return {
    parts: [
      { id: 'inferiore', obj: wrap(shell), r: 62 * S, mid: 54 * S, pose: (t) => ({ k: smooth(0.7, 0.84, t), y: lift(t), z: 0 }) },
      { id: 'boccole', obj: wrap(bushes()), at: (right) => [Math.sign(right.x || 1) * 94 * S, 0], /* la boccola che sta a destra */ mid: EYE * S, pose: (t) => ({ k: smooth(0.62, 0.84, t), y: lift(t), z: 0 }) },
      { id: 'rocchetto', obj: wrap(spool()), r: 36 * S, mid: 56 * S, pose: (t) => ({ k: smooth(0.3, 0.6, t), y: core(t), z: 0 }) },
      { id: 'filo', obj: wrap(cord()), r: 45 * S, mid: 28 * S, pose: (t) => ({ k: smooth(0.84, 1, t), y: core(t), z: 0 }) },
      { id: 'molla', obj: wrap(spring()), r: 22 * S, mid: 25 * S, pose: (t) => ({ k: smooth(0.18, 0.52, t), y: down(16, 0.05, 0.4)(t), z: 0 }) },
      { id: 'superiore', obj: wrap(upper()), r: 67 * S, mid: 10 * S, pose: (t) => ({ k: smooth(0.6, 0.84, t), y: 0, z: 0 }) },
      { id: 'rondella', obj: wrap(washer()), r: 12.7 * S, mid: 2 * S, pose: (t) => ({ k: smooth(0, 0.3, t), y: down(-24, 0.2, 0.36)(t), z: down(78, 0, 0.24)(t) }) },
    ],
    yaw: 0.45, pitch: 0.42, tilt: 0.1, below: 14 * S, above: 66 * S, depth: 66 * S, wide: [185, 172], column: 150,
  };
}
