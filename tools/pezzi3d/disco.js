// Disco Widia 255 x 1,8 mm, 36 denti (misure e numero di denti dal catalogo). Forma dei denti, asole a goccia, foro centrale e fascia
// scura dalla foto, che pero' mostra 40 denti: da verificare. Misure dei riporti stimate. Un dente e' ripetuto in grande.
import { Group, Mesh, MeshStandardMaterial, ExtrudeGeometry, Shape, Path, DoubleSide } from 'three';
import { smooth, canvasTexture } from './comune.js';

const R = 127.5, N = 36, RIM = 110, TILT = 0.5, STEP = Math.PI * 2 / N;
const mat = (color, roughness, metalness) => new MeshStandardMaterial({ color, roughness, metalness, side: DoubleSide });
const dark = mat(0x2b2e31, 0.55, 0.15), tip = mat(0x8d9296, 0.4, 0.2);
function brushed() { // acciaio spazzolato: righe sottili, sempre le stesse
  const m = mat(0xffffff, 0.55, 0.12);
  m.map = canvasTexture(256, 256, (g) => { g.fillStyle = '#7d8286'; g.fillRect(0, 0, 256, 256); let n = 7; for (let y = 0; y < 256; y++) { n = (n * 73 + 41) % 1009; g.fillStyle = n % 2 ? '#fff' : '#000'; g.globalAlpha = n / 1009 * 0.13; g.fillRect(0, y, 256, 1); } }, 1 / 90, 1 / 90);
  return m;
}
const polar = (r, a) => [r * Math.cos(a), r * Math.sin(a)];
const slab = (shape, depth, m, bevel = 0.15) => { const g = new ExtrudeGeometry(shape, { depth: depth - bevel * 2, bevelEnabled: true, bevelSize: bevel, bevelOffset: -bevel, bevelThickness: bevel, bevelSegments: 1, curveSegments: 48 }); g.translate(0, 0, -depth / 2 + bevel); return new Mesh(g, m); };
// Profilo di un dente (frazione del passo, raggio), nel verso di taglio: gola tonda, dorso, sede del riporto, fronte.
const TOOTH = [];
for (let i = 0; i <= 12; i++) TOOTH.push([0.1 + 0.6 * i / 12, 113.4 + 13.3 * Math.sin(i / 12 * Math.PI / 2) ** 1.25]);
TOOTH.push([0.71, 118.4], [0.9, 118.4]);
for (let i = 1; i <= 6; i++) { const q = i / 6, w = 1 - q; TOOTH.push([0.9 * w * w + 1.66 * w * q + 1.08 * q * q, 118.4 * w * w + 227 * w * q + 113.4 * q * q]); } // gola tonda sotto il riporto
const TIP = [[0.71, 118.4], [0.9, 118.4], [0.945, R], [0.7, R - 0.6]];
const outline = (list, a0) => list.map(([f, r]) => polar(r, a0 + f * STEP));

function body() { // corpo in acciaio: fascia dentata scura e disco chiaro con quattro asole a goccia
  const o = new Group(), turn = new Group(), rim = new Shape(), hole = new Path(), core = new Shape(), bore = new Path();
  for (let i = 0; i < N; i++) outline(TOOTH, i * STEP).forEach(([x, y], j) => (i || j ? rim.lineTo(x, y) : rim.moveTo(x, y)));
  rim.closePath(); hole.absarc(0, 0, RIM, 0, Math.PI * 2, true); rim.holes.push(hole);
  core.absarc(0, 0, RIM + 0.05, 0, Math.PI * 2); bore.absarc(0, 0, 12.7, 0, Math.PI * 2, true); core.holes.push(bore);
  for (let i = 0; i < 4; i++) { // goccia: due archi e le tangenti
    const a = i * Math.PI / 2 + 0.9, [x1, y1] = polar(63, a), [x2, y2] = polar(76, a - 0.7), r1 = 8.5, r2 = 3.2, dir = Math.atan2(y2 - y1, x2 - x1), w = Math.acos((r1 - r2) / Math.hypot(x2 - x1, y2 - y1)), p = new Path();
    p.absarc(x1, y1, r1, dir + w, dir - w, false); p.absarc(x2, y2, r2, dir - w, dir + w, false); p.closePath(); core.holes.push(p);
  }
  turn.add(slab(rim, 1.8, dark), slab(core, 1.8, brushed())); o.add(turn); o.rotation.x = -TILT;
  const g = new Group(); g.add(o); g.userData.bend = (k) => { turn.rotation.z = -spin(k); }; return g;
}
const spin = (k) => (1 - k) * Math.PI * 2.5; // gira nel verso dei denti

function tips() { // 36 riporti, staccati verso l'esterno
  const o = new Group(), turn = new Group(), all = [];
  const s = new Shape(); outline(TIP, 0).forEach(([x, y], j) => (j ? s.lineTo(x, y) : s.moveTo(x, y))); s.closePath();
  const base = slab(s, 2.8, tip, 0.25);
  for (let i = 0; i < N; i++) { const arm = new Group(), m = i ? new Mesh(base.geometry, tip) : base; arm.rotation.z = i * STEP; arm.add(m); turn.add(arm); all.push(m); }
  o.add(turn); o.rotation.x = -TILT;
  const [ux, uy] = polar(1, 0.82 * STEP), g = new Group(); g.add(o);
  g.userData.bend = (k) => { turn.rotation.z = -spin(k); const d = 20 * (1 - smooth(0.05, 0.6, k)); for (const m of all) m.position.set(ux * d, uy * d, 0); };
  return g;
}

function detail() { // un dente e il suo riporto, quattro volte piu' grandi
  const o = new Group(), hold = new Group(), Z = 4.2, a0 = Math.PI / 2 - STEP * 0.6;
  const s = new Shape(), pts = [...TOOTH.map((p) => [...p]), [1.08, 108], [0.1, 108]]; outline(pts, a0).forEach(([x, y], j) => (j ? s.lineTo(x, y - 117) : s.moveTo(x, y - 117))); s.closePath();
  const q = new Shape(); outline(TIP, a0).forEach(([x, y], j) => (j ? q.lineTo(x, y - 117) : q.moveTo(x, y - 117))); q.closePath();
  const t = slab(q, 2.8, tip, 0.25); hold.add(slab(s, 1.8, dark), t); hold.rotation.set(-0.25, 0.75, 0, 'YXZ'); o.add(hold);
  o.userData.bend = (k) => { hold.visible = k < 0.98; hold.scale.setScalar(Math.max(0.02, Z * (1 - k))); t.position.set(-1.2 * (1 - k), 3 * (1 - k), 0); };
  return o;
}

export default function disco() {
  const Y = 178, C = Math.cos(TILT), D = Math.sin(TILT), k = (t) => smooth(0.12, 1, t);
  return {
    parts: [
      { id: 'dente', obj: detail(), at: [30, 0], mid: 6, pose: (t) => ({ k: smooth(0, 0.28, t), y: Y, z: -62 }) },
      { id: 'riporti', obj: tips(), at: (right) => [Math.sign(right.x || 1) * 138, -40 * D], mid: 48 * C, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
      { id: 'corpo', obj: body(), at: (right) => [Math.sign(right.x || 1) * 88, 40 * D], mid: -40 * C, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
    ],
    yaw: 0.6, swing: 1.2, pitch: 0.24, tilt: 0.12, below: 126, above: (t) => 46 + (120 - Y - 46) * smooth(0.05, 0.5, t), depth: 74, wide: [180, 172], column: 160,
  };
}
