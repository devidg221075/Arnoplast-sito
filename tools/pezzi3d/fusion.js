// Visiera Protettiva Fusion (versione professionale, con calotta verde): forme e pezzi dalle foto del catalogo, che non da' misure.
// Dimensioni stimate su una testa media; regolazioni e agganci semplificati.
import { Group, Mesh, ExtrudeGeometry, CylinderGeometry, Shape, MeshStandardMaterial, DoubleSide } from 'three';
import { smooth, canvasTexture, plastic, sheet, wire } from './comune.js';

const black = plastic(0x1d1f22, 0.5), green = plastic(0x118a4a, 0.42), PI = Math.PI;
const add = (o, g, m, x = 0, y = 0, z = 0) => { const q = new Mesh(g, m); q.position.set(x, y, z); o.add(q); return q; };
function band(a, b, th, h, from, to) { // fascia ellittica in piedi: angoli da +z
  const s = new Shape(), n = 60, P = (rx, rz, i) => { const q = from + (to - from) * i / n; return [Math.sin(q) * rx, -Math.cos(q) * rz]; };
  for (let i = 0; i <= n; i++) (i ? s.lineTo : s.moveTo).apply(s, P(a, b, i));
  for (let i = n; i >= 0; i--) s.lineTo(...P(a - th, b - th, i));
  const g = new ExtrudeGeometry(s, { depth: h - 1.6, bevelEnabled: true, bevelSize: 0.8, bevelThickness: 0.8, bevelOffset: -0.8, bevelSegments: 2, curveSegments: 1 });
  g.rotateX(-PI / 2); g.translate(0, -h / 2, 0); return g;
}
const holes = canvasTexture(256, 32, (g) => { g.fillStyle = '#26282b'; g.fillRect(0, 0, 256, 32); g.fillStyle = '#d9dee2'; for (let x = 14; x < 256; x += 22) if (x < 95 || x > 165) { g.beginPath(); g.arc(x, 16, 5, 0, 7); g.fill(); } }, 1, 1);

function harness() { // girotesta, fascia sopra la testa, pomello dietro
  const o = new Group(); add(o, band(84, 100, 3, 22, 0, PI * 2), black, 0, 0, -8);
  const top = new Mesh(sheet((u, v) => { const a = -PI / 2 + PI * u; return [Math.sin(a) * 84, Math.cos(a) * 92, -24 + (v - 0.5) * 22 - Math.cos(a) * 14]; }, 48, 1), new MeshStandardMaterial({ map: holes, roughness: 0.55, side: DoubleSide })); o.add(top);
  for (const x of [-1, 1]) { const c = add(o, new CylinderGeometry(17, 17, 7, 40), black, x * 87, 0, -18); c.rotation.z = PI / 2; const d = add(o, new CylinderGeometry(9, 10, 5, 32), black, x * 92, 0, -18); d.rotation.z = PI / 2; }
  const k = add(o, new CylinderGeometry(17, 19, 14, 20), black, 0, 0, -114); k.rotation.x = PI / 2; add(o, band(40, 26, 5, 32, PI * 0.6, PI * 1.4), black, 0, 0, -84); return o;
}
function shell() { // calotta verde a punta, aperta dietro
  const o = new Group(); add(o, sheet((u, v) => { const a = (u - 0.5) * PI * 1.04, c = Math.cos(v * PI / 2), s = Math.sin(v * PI / 2); const q = c * 0.55 + (1 - v) * 0.45; return [Math.sin(a) * 93 * q, 64 * (s * 0.6 + v * 0.4), Math.cos(a) * 104 * q + 44 * v]; }, 48, 24), green); return o;
}
const A = 1.32, side = 92, low = 196, depth = (a) => { const q = Math.min(1, Math.max(0, (Math.abs(a) - 0.42) / (A - 0.42))); return low - (low - side) * q; };
const face = (r) => (u, v) => { const a = (u - 0.5) * 2 * A, y = -depth(a) * v; return [Math.sin(a) * (94 + r), y, Math.cos(a) * (108 + r) + y * 0.05]; };
function mesh() { // retina metallica con la cornice nera
  const o = new Group(), map = canvasTexture(16, 16, (g) => { g.clearRect(0, 0, 16, 16); g.fillStyle = '#4a4f54'; g.fillRect(0, 0, 16, 4); g.fillRect(0, 0, 4, 16); }, 96, 96);
  add(o, sheet(face(0), 60, 24), new MeshStandardMaterial({ map, transparent: true, depthWrite: false, roughness: 0.6, metalness: 0.3, side: DoubleSide })).renderOrder = 1;
  const f = face(1), pts = []; for (let i = 0; i <= 8; i++) pts.push(f(0, i / 8)); for (let i = 1; i < 40; i++) pts.push(f(i / 40, 1)); for (let i = 8; i >= 0; i--) pts.push(f(1, i / 8));
  o.add(wire(pts, 4.6, black, false, 160)); return o;
}
function clear() { // schermo trasparente in policarbonato, davanti alla parte alta
  const o = new Group(), a0 = 1.12, m = new MeshStandardMaterial({ color: 0xdfeaf0, transparent: true, opacity: 0.42, roughness: 0.06, metalness: 0.1, side: DoubleSide, depthWrite: false });
  add(o, sheet((u, v) => { const a = (u - 0.5) * 2 * a0; return [Math.sin(a) * 103, -92 * v, Math.cos(a) * 117]; }, 48, 6), m).renderOrder = 2;
  o.add(wire([...Array(41)].map((_, i) => { const a = (i / 40 - 0.5) * 2 * a0; return [Math.sin(a) * 103, -92, Math.cos(a) * 117]; }), 0.9, plastic(0xa9b8c1, 0.2), false, 120)); return o;
}
function front() { const o = new Group(); add(o, band(98, 112, 6, 26, -PI * 0.56, PI * 0.56), black); return o; }

export default function fusion() {
  const k = (a, b) => (t) => smooth(a, b, t), e = (t, a, b, d) => d * (1 - smooth(a, b, t)), sx = (r) => Math.sign(r.x || 1);
  return {
    parts: [
      { id: 'calotta', obj: shell(), at: (r) => [sx(r) * 70, 45], mid: 30, pose: (t) => ({ k: k(0.5, 1)(t), y: 12 + e(t, 0.5, 1, 150), z: 0 }) },
      { id: 'bardatura', obj: harness(), at: (r) => [sx(r) * 90, -18], mid: 0, pose: (t) => ({ k: k(0.3, 0.8)(t), y: 6 + e(t, 0.3, 0.8, 44), z: 0 }) },
      { id: 'fascia', obj: front(), at: (r) => [sx(r) * 92, 40], mid: 0, pose: (t) => ({ k: k(0.3, 0.8)(t), y: -e(t, 0.3, 0.8, 34), z: e(t, 0.3, 0.8, 30) }) },
      { id: 'schermo', obj: clear(), at: (r) => [sx(r) * 88, 60], mid: -50, pose: (t) => ({ k: k(0, 0.5)(t), y: -6 - e(t, 0, 0.5, 70), z: e(t, 0, 0.5, 80) }) },
      { id: 'rete', obj: mesh(), at: (r) => [sx(r) * 76, 60], mid: -130, pose: (t) => ({ k: k(0.1, 0.65)(t), y: -6 - e(t, 0.1, 0.65, 112), z: 0 }) },
    ],
    yaw: 0.7, pitch: 0.12, tilt: 0.02, below: 200, above: 90, depth: 110, wide: [200, 190], column: 190,
  };
}
