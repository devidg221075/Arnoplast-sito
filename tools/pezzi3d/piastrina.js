// Piastrina a 2 punte, 53 x 40 mm (catalogo): un pezzo solo, due meta' unite in cima che si chiudono sulla rete. Forma dalle foto
// (quella grande e la miniatura a pie' di pagina, che la mostra aperta); spessori, punte e interno stimati. Rete indicativa.
import { Group, Mesh, ExtrudeGeometry, CylinderGeometry, CircleGeometry, LatheGeometry, PlaneGeometry, MeshStandardMaterial, Shape, Path, Vector2, DoubleSide } from 'three';
import { smooth, canvasTexture, plastic } from './comune.js';

const S = 4.2, green = plastic(0x135c3a, 0.5), black = plastic(0x08120d, 0.9);
const add = (o, g, m, x, y, z, rx = 0) => { const q = new Mesh(g, m); q.position.set(x, y, z); q.rotation.x = rx; o.add(q); return q; };

function half(pins) { // origine sulla piega in cima; la meta' sporge verso +z
  const o = new Group(), s = new Shape(), r = 4;
  s.moveTo(-26.5 + r, -40); s.lineTo(26.5 - r, -40); s.quadraticCurveTo(26.5, -40, 26.5, -40 + r); s.lineTo(26.5, -15 - r); s.quadraticCurveTo(26.5, -15, 26.5 - r, -15);
  s.lineTo(-26.5 + r, -15); s.quadraticCurveTo(-26.5, -15, -26.5, -15 - r); s.lineTo(-26.5, -40 + r); s.quadraticCurveTo(-26.5, -40, -26.5 + r, -40);
  const g = new ExtrudeGeometry(s, { depth: 6, bevelEnabled: false, curveSegments: 8 }), p = g.attributes.position; // tronco di piramide
  for (let i = 0; i < p.count; i++) if (p.getZ(i) > 3) p.setXY(i, p.getX(i) * 0.8, -27.5 + (p.getY(i) + 27.5) * 0.52);
  g.computeVertexNormals(); add(o, g, green, 0, 0, 0.3);
  const l = new Shape(), h = new Path(); // anello di aggancio
  l.moveTo(-20, -15.5); l.bezierCurveTo(-11, -14, -11, -1, -4, -0.4); l.lineTo(4, -0.4); l.bezierCurveTo(11, -1, 11, -14, 20, -15.5); l.closePath();
  h.absellipse(0, -8.6, 6, 4.6, 0, Math.PI * 2, true); l.holes.push(h);
  add(o, new ExtrudeGeometry(l, { depth: 1.8, bevelEnabled: true, bevelSize: 0.5, bevelThickness: 0.5, bevelOffset: -0.5, bevelSegments: 2, curveSegments: 20 }), green, 0, 0, 0.8);
  for (const x of [-15, 15]) {
    if (pins) { add(o, new CylinderGeometry(1.9, 1.9, 5, 20), green, x, -27.5, -2.2, Math.PI / 2); add(o, new CylinderGeometry(0.4, 1.9, 3, 20), green, x, -27.5, -6.2, -Math.PI / 2); } else {
      const c = add(o, new LatheGeometry([[8, 3.5], [4.8, 8.2], [3.7, 8.2], [3.7, 5]].map((q) => new Vector2(...q)), 32), green, x, -27.5, 0, Math.PI / 2); c.scale.z = 1;
      add(o, new CircleGeometry(3.7, 24), black, x, -27.5, 6.45); add(o, new CircleGeometry(2.6, 24), black, x, -27.5, 0.2);
      const q = add(o, new CylinderGeometry(0.4, 1.7, 1.6, 16), green, x, -27.5, 7.2, Math.PI / 2); o.userData.tips = [...(o.userData.tips || []), q];
    }
  }
  const pivot = new Group(); if (pins) o.rotation.y = Math.PI; pivot.add(o); const all = new Group(); all.add(pivot);
  if (!pins) { const j = add(all, new CylinderGeometry(1.5, 1.5, 7, 16), green, 0, 0.2, 0); j.rotation.z = Math.PI / 2; }
  all.scale.setScalar(S);
  all.userData.bend = (k) => { pivot.rotation.x = (pins ? 1 : -1) * (1 - k) * 0.95; o.userData.tips?.forEach((q) => { q.visible = k > 0.93; }); };
  return all;
}
function net() {
  const map = canvasTexture(128, 128, (g) => { // maglia fitta verde e marrone, con un filo azzurro
    g.fillStyle = '#1c2518'; g.fillRect(0, 0, 128, 128); let n = 5;
    for (let y = 0; y < 128; y += 8) for (let x = -8; x < 136; x += 8) { n = (n * 61 + 17) % 997; g.strokeStyle = y === 48 ? '#3c659c' : ['#43371f', '#22492f', '#54452a', '#2b5a3a'][n % 4]; g.lineWidth = 3.2; g.beginPath(); g.moveTo(x, y + 6); g.quadraticCurveTo(x + 4, y - 4, x + 9, y + 5); g.stroke(); }
  }, 4, 2);
  const o = new Group(), m = new Mesh(new PlaneGeometry(86, 40, 1, 1), new MeshStandardMaterial({ map, roughness: 0.95, side: DoubleSide })); m.position.y = -37; o.add(m); o.scale.setScalar(S); return o;
}
export default function piastrina() {
  const k = (t) => smooth(0.45, 1, t);
  return {
    parts: [
      { id: 'sedi', obj: half(false), at: (r) => [Math.sign(r.x || 1) * 88, 112], mid: -84, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
      { id: 'punte', obj: half(true), at: (r) => [Math.sign(r.x || 1) * 88, -112], mid: -72, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
      { id: 'rete', obj: net(), at: (r) => [Math.sign(r.x || 1) * 150, 0], mid: -200, pose: (t) => ({ k: smooth(0.2, 1, t), y: -70 * (1 - smooth(0, 0.5, t)), z: 0 }) },
    ],
    yaw: 0.55, pitch: 0.2, tilt: 0.02, below: 245, above: 24, depth: 60, wide: [205, 180], column: 165,
  };
}
