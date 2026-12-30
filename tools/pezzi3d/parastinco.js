// Parastinco in nylon: guscio a doccia con il bordo cucito e tre cinghie con fibbia a scatto, dalla foto del catalogo, che non da' misure.
// Altezza, larghezza e posizione delle cinghie sono stimate.
import { Group, Mesh, BoxGeometry } from 'three';
import { smooth, canvasTexture, plastic, sheet, wire } from './comune.js';

const PI = Math.PI, H = 420, R = 66, A = 1.42, Y = [158, 58, -46], cloth = canvasTexture(64, 64, (g) => { g.fillStyle = '#4a4e53'; g.fillRect(0, 0, 64, 64); let n = 3; for (let y = 0; y < 64; y += 4) for (let x = 0; x < 64; x += 4) { n = (n * 37 + 11) % 509; g.fillStyle = n % 3 ? '#43474c' : '#575c62'; g.fillRect(x, y, 3, 3); } }, 14, 26);
const fabric = plastic(0xffffff, 0.85, { map: cloth }), edge = plastic(0x17181a, 0.7), web = plastic(0x222427, 0.8), buckle = plastic(0x101113, 0.35);
const wide = (v) => (v < 0.7 ? A - 0.12 * Math.sin(v / 0.7 * PI) : A * Math.sqrt(Math.max(0, 1 - ((v - 0.7) / 0.3) ** 2))); // stretto alla caviglia, tondo sul piede
const top = (a) => -20 * Math.max(0, 1 - (a / 0.8) ** 2); // scavo davanti al ginocchio
const point = (r, fine) => (u, q) => { const v = fine ? 1 - (1 - q) ** 1.9 : q, w = wide(v), a = (u - 0.5) * 2 * w, y = H / 2 + (1 - v) * top(a) - v * H; const flare = 1 + 0.1 * (v < 0.2 ? (0.2 - v) / 0.2 : 0); return [Math.sin(a) * r * flare, y, Math.cos(a) * r * flare - R + 20 + (v > 0.7 ? (v - 0.7) * 70 : 0)]; };

function shell() {
  const o = new Group(), f = point(R, true), pts = [];
  o.add(new Mesh(sheet(f, 48, 60), fabric), new Mesh(sheet(point(R - 7, true), 48, 60), fabric));
  const m = point(R - 3.5, true); for (let i = 0; i <= 24; i++) pts.push(m(i / 24, 0)); for (let i = 1; i < 60; i++) pts.push(m(1, i / 60)); for (let i = 59; i > 0; i--) pts.push(m(0, i / 60));
  o.add(wire(pts, 5, edge, true, 320)); 
  for (const s of [-1, 1]) for (const r of [R + 0.5, R - 7.5]) { const q = []; for (let i = 1; i <= 24; i++) { const v = i / 24 * 0.86; q.push(point(r)(0.5 + s * Math.min(0.42, 0.62 / (2 * Math.max(0.3, wide(v)))), v)); } o.add(wire(q, 1.3, edge, false, 80, false)); } // cuciture
  return o;
}
function straps(what) { // meta' cinghia per lato, incernierata al bordo del guscio; davanti alla gamba c'e' il guscio, la fibbia sta dietro
  const o = new Group(), piv = [];
  for (const y of Y) for (const s of [-1, 1]) {
    const v = (H / 2 - y) / H, w = wide(v), p0 = point(R - 3)(0.5 + s * 0.5, v), p = new Group(), zc = -R + 20, span = PI - w;
    p.position.set(p0[0], y, p0[2]);
    const at = (q) => { const a = s * (w + span * q); return [Math.sin(a) * (R - 2) - p0[0], Math.cos(a) * (R - 2) * 0.86 + zc - p0[2]]; };
    if (what === 'cinghia') p.add(new Mesh(sheet((u, z) => { const [x, d] = at(u * 0.8 - 0.06); return [x, (z - 0.5) * 25, d]; }, 24, 1), web), new Mesh(sheet((u, z) => { const [x, d] = at(u * 0.8 - 0.06); return [x * 1.02, (z - 0.5) * 25, d - 1.6]; }, 24, 1), web));
    else {
      const [x, d] = at(0.9), a = Math.atan2(at(0.98)[1] - at(0.8)[1], at(0.98)[0] - at(0.8)[0]), b = new Group(); b.position.set(x, 0, d); b.rotation.y = -a;
      const bar = (l, h, t, bx, by) => { const m = new Mesh(new BoxGeometry(l, h, t), buckle); m.position.set(bx, by, 0); b.add(m); };
      if (s > 0) { bar(20, 32, 8, 0, 0); bar(4, 34, 10, -11, 0); } else { bar(8, 34, 8, -6, 0); for (const h of [-10, 0, 10]) bar(17, 5, 6, 5, h); } p.add(b);
    }
    p.userData.s = s; piv.push(p); o.add(p);
  }
  o.userData.bend = (k) => piv.forEach((p, i) => { p.rotation.y = -p.userData.s * (1 - smooth(Math.floor(i / 2) * 0.12, 0.76 + Math.floor(i / 2) * 0.12, k)) * 1.05; }); return o;
}
export default function parastinco() {
  const k = (t) => smooth(0, 1, t), sx = (r) => Math.sign(r.x || 1);
  return {
    parts: [
      { id: 'cinghie', obj: straps('cinghia'), at: (r) => [sx(r) * 90, -44], mid: Y[0], pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
      { id: 'fibbie', obj: straps('fibbia'), at: (r) => [sx(r) * 118, -56], mid: Y[1], pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
      { id: 'guscio', obj: shell(), at: (r) => [sx(r) * 40, 10], mid: -128, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
    ],
    yaw: 2.7, pitch: 0.24, tilt: 0.04, below: 232, above: 226, depth: 60, wide: [190, 180], column: 190,
  };
}
