// Espositore da banco a 4 ganci, 54 x 40 x 20 cm (catalogo): telaio in filo metallico, insegna, ganci e matasse di filo dalla foto.
// Spessori, lunghezza dei ganci e numero di confezioni per gancio sono indicativi.
import { Group, Mesh, BoxGeometry, CylinderGeometry, TorusGeometry, PlaneGeometry, CircleGeometry, MeshStandardMaterial, DoubleSide } from 'three';
import { smooth, canvasTexture, plastic, wire } from './comune.js';

const H = 324, W = 240, D = 120, cream = plastic(0xe9e2c4, 0.45, { metalness: 0.1 }), Z = -D / 2 + 8, PI = Math.PI;
const ROWS = [H - 62, H / 2 - 22], COLS = [-W / 4, W / 4];
function frame() {
  const o = new Group(), w = W / 2;
  o.add(wire([[-w, 0, D / 2], [-w, 0, Z], [-w, H - 34, Z]], 2.6, cream, false, 90), wire([[w, 0, D / 2], [w, 0, Z], [w, H - 34, Z]], 2.6, cream, false, 90));
  for (const [y, z] of [[0, D / 2], [ROWS[0] + 12, Z], [ROWS[1] + 12, Z]]) o.add(wire([[-w, y, z], [w, y, z]], 2.4, cream)); return o;
}
function sign() { // insegna con il marchio
  const o = new Group(), map = canvasTexture(1000, 150, (g) => {
    g.fillStyle = '#f3eccb'; g.fillRect(0, 0, 1000, 150); g.fillStyle = '#fff'; g.fillRect(210, 0, 590, 150); g.fillStyle = '#14703a'; g.fillRect(210, 0, 165, 150);
    g.font = '700 112px Arial, sans-serif'; g.fillStyle = '#d3121c'; g.fillText('ARNO', 224, 112); g.fillStyle = '#1b1c1e'; g.fillText('plast', 540, 112);
  }, 1, 1);
  const b = new Mesh(new BoxGeometry(W + 6, 37, 3), cream), f = new Mesh(new PlaneGeometry(W + 4, 36), new MeshStandardMaterial({ map, roughness: 0.6 })); b.position.set(0, H - 18, Z); f.position.set(0, H - 18, Z + 1.8); o.add(b, f); return o;
}
function hooks() {
  const o = new Group();
  for (const y of ROWS) for (const x of COLS) for (const s of [-4, 4]) o.add(wire([[x + s, y + 12, Z + 2], [x + s, y + 14, Z + 30], [x + s, y + 16, Z + 84], [x + s * 0.6, y + 24, Z + 92]], 1.7, cream, false, 40)); return o;
}
function label(kind) {
  return canvasTexture(256, 256, (g) => {
    g.fillStyle = kind ? '#f2c719' : '#f4f3ee'; g.fillRect(0, 0, 256, 256); g.fillStyle = '#166b39'; g.fillRect(0, 158, 256, 98); g.textAlign = 'center';
    if (kind) { g.fillStyle = '#b3261e'; g.font = '700 36px Georgia, serif'; g.fillText('HIGHLANDER', 128, 118); } else { g.font = '700 46px Arial, sans-serif'; g.fillStyle = '#d3121c'; g.fillText('ARNO', 76, 108); g.fillStyle = '#1b1c1e'; g.fillText('plast', 186, 108); }
    g.fillStyle = '#fff'; g.fillRect(50, 138, 156, 34);
  }, 1, 1);
}
function coils() { // matasse in blister: tre per gancio, quella davanti con i giri e l'etichetta
  const o = new Group(), film = new MeshStandardMaterial({ color: 0xeef4f6, transparent: true, opacity: 0.28, roughness: 0.08, side: DoubleSide, depthWrite: false });
  const red = [plastic(0xef5a4a, 0.4), plastic(0xd3141a, 0.4)], g0 = new CylinderGeometry(45, 45, 9, 48, 1, true), g1 = new CylinderGeometry(55, 55, 12, 56), g2 = new TorusGeometry(55, 1.2, 8, 56), ear = new TorusGeometry(9, 2.2, 8, 28);
  const rings = [...Array(9)].map((_, i) => new TorusGeometry(23 + i * 2.75, 1.7, 8, 56)), tex = [label(0), label(1)], face = new CircleGeometry(20, 40);
  ROWS.forEach((y) => COLS.forEach((x, c) => { for (let n = 0; n < 3; n++) {
    const p = new Group(), last = n === 2, a = new Mesh(g0, red[c]); a.rotation.x = PI / 2; p.add(a);
    const f = new Mesh(g1, film); f.rotation.x = PI / 2; f.renderOrder = 3; p.add(f, new Mesh(g2, film), Object.assign(new Mesh(ear, film), { renderOrder: 3 })); p.children[3].position.y = 60;
    rings.forEach((q) => { const m = new Mesh(q, red[c]); m.position.z = 3.4; if (last) p.add(m); });
    if (last) { const l = new Mesh(face, new MeshStandardMaterial({ map: tex[c], roughness: 0.6 })); l.position.z = 6.6; p.add(l); }
    p.position.set(x, y - 45, Z + 26 + n * 17); o.add(p);
  } }));
  return o;
}
export default function espositore() {
  const e = (t, a, b, d) => d * (1 - smooth(a, b, t)), sx = (r) => Math.sign(r.x || 1);
  return {
    parts: [
      { id: 'insegna', obj: sign(), at: (r) => [sx(r) * 122, Z], mid: H - 18, pose: (t) => ({ k: smooth(0.55, 1, t), y: e(t, 0.55, 1, 56), z: 0 }) },
      { id: 'matasse', obj: coils(), at: (r) => [sx(r) * 112, Z + 60], mid: ROWS[0] - 45, pose: (t) => ({ k: smooth(0, 0.7, t), y: 0, z: e(t, 0, 0.7, 118) }) },
      { id: 'ganci', obj: hooks(), at: (r) => [sx(r) * 64, Z + 60], mid: ROWS[1] + 14, pose: (t) => ({ k: smooth(0, 0.7, t), y: 0, z: 0 }) },
      { id: 'telaio', obj: frame(), at: (r) => [sx(r) * 120, Z + 30], mid: 2, pose: (t) => ({ k: smooth(0, 0.7, t), y: 0, z: 0 }) },
    ],
    yaw: 0.6, pitch: 0.14, tilt: 0.02, below: 14, above: H + 6, depth: 110, wide: [215, 205], column: 215,
  };
}
