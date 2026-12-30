// Bobina industriale di filo Highlander che si srotola, con le due sezioni del filo ingrandite (tonda e quadra). Proporzioni, raggi delle
// flange e mozzo grigio dalla foto del catalogo; nessuna quota disponibile: misure e spessore del filo sono indicativi.
import {
  Group, Mesh, MeshStandardMaterial, LatheGeometry, ExtrudeGeometry, BoxGeometry, CylinderGeometry, TubeGeometry, Curve, Shape, Vector2, Vector3, DoubleSide,
} from 'three';
import { smooth } from './comune.js';

const H = 188, F = 15, R = 100, FULL = 94, LEFT = 70; // altezza, flangia, raggio della flangia, del filo pieno e di quello rimasto
const mat = (color, roughness, metalness = 0) => new MeshStandardMaterial({ color, roughness, metalness, side: DoubleSide });
const black = mat(0x141516, 0.55), grey = mat(0x8d9194, 0.5, 0.3), red = mat(0xc40f05, 0.3), cut = mat(0x8a0a04, 0.6);
const add = (o, g, m) => { const e = new Mesh(g, m); o.add(e); return e; };
const lathe = (o, pts, m) => add(o, new LatheGeometry([...pts, pts[0]].map(([r, y]) => new Vector2(r, y)), 96), m);
const TURNS = 2.2, spin = (k) => (1 - k) * TURNS * Math.PI * 2;

function reel() {
  const o = new Group(), turn = new Group(); o.add(turn);
  const flange = () => {
    const f = new Group();
    lathe(f, [[14, 0], [R - 2, 0], [R, 2], [R, F - 2], [R - 1.5, F], [R - 5, F], [R - 6, F - 5], [40, F - 5], [14, F - 5]], black);
    lathe(f, [[14, F - 5], [38, F - 5], [38, F - 1.6], [36.5, F - 0.6], [15.5, F - 0.6], [14, F - 2]], grey);
    for (const r of [58, 78]) lathe(f, [[r - 0.9, F - 5], [r + 0.9, F - 5], [r + 0.9, F - 1], [r - 0.9, F - 1]], black);
    for (let i = 0; i < 40; i++) { const a = i / 40 * Math.PI * 2, b = add(f, new BoxGeometry(56, 4, 1.5), black); b.position.set(67 * Math.cos(a), F - 3, 67 * Math.sin(a)); b.rotation.y = -a; }
    for (let i = 0; i < 4; i++) { const a = i / 4 * Math.PI * 2 + 0.4, b = add(f, new CylinderGeometry(2.6, 2.6, 1, 18), black); b.position.set(27 * Math.cos(a), F - 0.5, 27 * Math.sin(a)); }
    return f;
  };
  const top = flange(), low = flange(); top.position.y = H - F; low.rotation.x = Math.PI; low.position.y = F; turn.add(top, low);
  lathe(turn, [[14, F - 2], [44, F - 2], [44, H - F + 2], [14, H - F + 2]], black);
  o.userData.bend = (k) => { turn.rotation.y = -spin(k); };
  return o;
}

class Wound extends Curve { // un giro accanto all'altro, con le piccole irregolarita' dell'avvolgimento
  constructor(n) { super(); this.n = n; }
  getPoint(t, v = new Vector3()) { const a = t * this.n * Math.PI * 2, r = FULL - 2 + 0.7 * Math.sin(a * 0.37) + 0.5 * Math.sin(a * 1.13); return v.set(r * Math.cos(a), F + 2 + (H - 2 * F - 4) * t + 0.8 * Math.sin(a * 0.71), r * Math.sin(a)); }
}
class Free extends Curve { // capo libero: lascia la bobina, scende e si posa a spire larghe attorno alla base
  constructor(k) { super(); this.k = k; this.r = FULL - (FULL - LEFT) * (1 - k); this.end = 0.75 + (TURNS * Math.PI * 2 - 0.75) * (1 - k); }
  getPoint(t, v = new Vector3()) {
    const u = t * this.end, a = 0.9 + u, r = this.r + (124 - this.r) * smooth(0, 1.1, u) + 2.6 * Math.max(0, u - 1.1) + 2 * Math.sin(u * 1.7) * smooth(1, 3, u);
    return v.set(r * Math.cos(a), 2.4 + 66 * (1 - smooth(0.35, 2.4, u)), r * Math.sin(a));
  }
}
function line() {
  const o = new Group(), n = 37, w = new Group(); o.add(w);
  add(w, new TubeGeometry(new Wound(n), n * 72, 2.2, 8), red);
  const core = add(w, new CylinderGeometry(FULL - 2.6, FULL - 2.6, H - 2 * F - 1, 72, 1, true), cut); core.position.y = H / 2;
  const free = add(o, new TubeGeometry(new Free(1), 20, 2.2, 10), red); free.frustumCulled = false;
  o.userData.bend = (k) => {
    const s = 1 - (1 - LEFT / FULL) * (1 - k); w.scale.set(s, 1, s); w.rotation.y = -spin(k);
    free.geometry.dispose(); free.geometry = new TubeGeometry(new Free(k), Math.round(24 + 190 * (1 - k)), 2.2, 10);
  };
  return o;
}

function section(square, x, y = 0) { // spezzone ingrandito, con la faccia tagliata verso chi guarda
  const o = new Group(), hold = new Group(), bar = new Group(); hold.add(bar); o.add(hold); hold.position.set(x * 0.88, y, -x * 0.48);
  if (square) {
    const a = 13, q = 2.6, s = new Shape(); s.moveTo(-a + q, -a); s.lineTo(a - q, -a); s.quadraticCurveTo(a, -a, a, -a + q); s.lineTo(a, a - q); s.quadraticCurveTo(a, a, a - q, a); s.lineTo(-a + q, a); s.quadraticCurveTo(-a, a, -a, a - q); s.lineTo(-a, -a + q); s.quadraticCurveTo(-a, -a, -a + q, -a);
    const m = add(bar, new ExtrudeGeometry(s, { depth: 104, bevelEnabled: false }), red); m.position.z = -52; m.rotation.z = 0.5;
    const c = add(bar, new ExtrudeGeometry(s, { depth: 0.6, bevelEnabled: false }), cut); c.position.z = 52; c.rotation.z = 0.5;
  } else { const m = add(bar, new CylinderGeometry(14, 14, 104, 48), red); m.rotation.x = Math.PI / 2; const c = add(bar, new CylinderGeometry(14, 14, 0.6, 48), cut); c.rotation.x = Math.PI / 2; c.position.z = 52.3; }
  bar.rotation.set(-0.62, 0.02, 0, 'YXZ');
  o.userData.bend = (k) => { hold.visible = k < 0.98; hold.scale.setScalar(Math.max(0.02, 1 - k)); };
  return o;
}

export default function bobina() {
  const Y = 246, out = (t) => ({ k: smooth(0, 0.3, t), y: Y, z: 0 }); // le sezioni si rimpiccioliscono sul posto
  return {
    parts: [
      { id: 'tondo', obj: section(false, -56, 24), at: [-36, 68], mid: 58, pose: out },
      { id: 'quadro', obj: section(true, 56), at: [61, -25], mid: 6, pose: out },
      { id: 'bobina', obj: reel(), r: R, mid: H - 8, pose: (t) => ({ k: smooth(0.12, 1, t), y: 0, z: 0 }) },
      { id: 'filo', obj: line(), r: LEFT + 2, mid: 92, pose: (t) => ({ k: smooth(0.12, 1, t), y: 0, z: 0 }) },
    ],
    yaw: 0.5, pitch: 0.4, tilt: -0.06, below: 6, above: (t) => 64 + (H - Y - 64) * smooth(0.05, 0.5, t), depth: 118, wide: [190, 176], column: 158,
  };
}
