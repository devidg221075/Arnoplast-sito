// Placchetta Roma: due coperchi e due basi con le punte. Ogni coppia stringe il bordo di una rete, poi le due meta' scorrono
// una sull'altra e si agganciano. Pianta e posizione di fori, feritoie e braccetti dal disegno quotato del catalogo (83 x 40 mm,
// 81 x 58 con i braccetti); spessori, altezza delle punte e profondita' delle conche stimati dalle foto.
import {
  Group, Mesh, MeshStandardMaterial, BufferGeometry, Float32BufferAttribute, ExtrudeGeometry, ConeGeometry, PlaneGeometry,
  Shape, Path, Vector2, CanvasTexture, SRGBColorSpace, DoubleSide,
} from 'three';
import { smooth } from './comune.js';

const S = 2.4; // la scena e' tarata sul Qubo: la placchetta, piu' piccola, si ingrandisce
const plastic = new MeshStandardMaterial({ color: 0x232427, roughness: 0.55, side: DoubleSide });
const plastic2 = new MeshStandardMaterial({ color: 0x2b2c30, roughness: 0.6, side: DoubleSide });
const FLOOR = 1.4, TOP = 6.6, BASE = 3.4, SPIKE = 5.6;
// x, z del foro; x, z, semiassi e inclinazione della conca (z negativa = lato alto del disegno)
const PITS = [
  [-28, -9.6, -28.4, -10.2, 9.1, 5.3, 0.26], [-9, -11.6, -9, -12.3, 7.7, 5.1, 0], [9, -11.6, 9, -12.3, 7.7, 5.1, 0], [28, -9.6, 28.4, -10.2, 9.1, 5.3, -0.26],
  [-25.8, 11.8, -28.3, 11.6, 9.1, 5.3, -0.26], [-9, 11.8, -9, 11.8, 7.7, 5.1, 0], [9, 11.8, 9, 11.8, 7.7, 5.1, 0], [25.8, 11.8, 28.3, 11.6, 9.1, 5.3, 0.26],
];

// Le sagome stanno sul piano x,-z; girate di -90 gradi diventano piastre orizzontali.
function outline(hw = 41.5) {
  const s = new Shape(), q = (cx, cz, x, z) => s.quadraticCurveTo(cx, -cz, x, -z);
  s.moveTo(-hw + 13, 18.4);
  q(0, -21.6, hw - 13, -18.4); s.bezierCurveTo(hw - 4, 16.6, hw, 11, hw, 4); s.lineTo(hw, -6);
  s.bezierCurveTo(hw, -14, hw - 6, -20, hw - 14, -20); q(0, 19, -hw + 14, 20);
  s.bezierCurveTo(-hw + 6, -20, -hw, -14, -hw, -6); s.lineTo(-hw, 4); s.bezierCurveTo(-hw, 11, -hw + 4, 16.6, -hw + 13, 18.4);
  return s;
}
const flat = (shape, y0, h, bevel = 0) => {
  const g = new ExtrudeGeometry(shape, { depth: h - 2 * bevel, bevelEnabled: bevel > 0, bevelSize: bevel, bevelThickness: bevel, bevelOffset: -bevel, bevelSegments: 4, curveSegments: 28 });
  g.rotateX(-Math.PI / 2); g.translate(0, y0 + bevel, 0); return g;
};
const rect = (x, z, w, d) => { const p = new Path(); p.moveTo(x - w / 2, -z - d / 2); p.lineTo(x - w / 2, -z + d / 2); p.lineTo(x + w / 2, -z + d / 2); p.lineTo(x + w / 2, -z - d / 2); p.closePath(); return p; };
const oval = (x, z, a, b, rot) => { const p = new Path(); p.absellipse(x, -z, a, b, 0, Math.PI * 2, true, rot); return p; };

function pit([hx, hz, cx, cz, a, b, rot]) { // conca: dall'ovale in superficie al foro rettangolare sul fondo
  const n = 48, m = 8, pos = [], idx = [], c = Math.cos(rot), s = Math.sin(rot);
  for (let j = 0; j <= m; j++) for (let i = 0; i < n; i++) {
    const t = j / m, e = Math.sin(t * Math.PI / 2), an = i / n * Math.PI * 2, u = Math.cos(an), v = Math.sin(an);
    const ox = cx + a * u * c - b * v * s, oz = cz - (a * u * s + b * v * c);
    const q = 1 / Math.max(Math.abs(u) / 2.1, Math.abs(v) / 2.6), ix = hx + u * q, iz = hz - v * q;
    pos.push(ox + (ix - ox) * t, TOP - 0.45 - (TOP - 0.45 - FLOOR) * e, oz + (iz - oz) * t);
  }
  for (let j = 0; j < m; j++) for (let i = 0; i < n; i++) { const p = j * n + i, q = j * n + (i + 1) % n; idx.push(p, q, p + n, q, q + n, p + n); }
  const g = new BufferGeometry(); g.setAttribute('position', new Float32BufferAttribute(pos, 3)); g.setIndex(idx); g.computeVertexNormals(); return g;
}
function mark() { // scritte e frecce in rilievo
  const k = 16, w = 50, h = 14, c = document.createElement('canvas'); c.width = w * k; c.height = h * k;
  const g = c.getContext('2d'); g.scale(k, k); g.textAlign = 'center'; g.textBaseline = 'middle'; g.lineJoin = 'round';
  const draw = (dx, dy, color) => {
    g.save(); g.translate(w / 2 + dx, h / 2 + dy); g.strokeStyle = g.fillStyle = color; g.lineWidth = 0.42;
    g.font = '700 5.6px Arial, sans-serif'; g.strokeText('ROMA', 0, 0.4);
    g.font = '700 2.7px Arial, sans-serif'; g.fillText('RETE', -17.8, 5.2); g.fillText('NET', 17.8, 5.2);
    for (const x of [-17.8, 17.8]) { g.beginPath(); [[0, -6], [2.5, -1.4], [1.1, -1.4], [1.1, 3], [-1.1, 3], [-1.1, -1.4], [-2.5, -1.4]].forEach(([a, b], i) => g[i ? 'lineTo' : 'moveTo'](x + a, b)); g.closePath(); g.stroke(); }
    g.restore();
  };
  draw(0.16, 0.16, '#0c0d0e'); draw(-0.1, -0.1, '#6a6c71');
  const t = new CanvasTexture(c); t.colorSpace = SRGBColorSpace; t.anisotropy = 8;
  const m = new Mesh(new PlaneGeometry(w, h), new MeshStandardMaterial({ map: t, transparent: true, roughness: 0.6, polygonOffset: true, polygonOffsetFactor: -2 }));
  m.rotation.x = -Math.PI / 2; m.position.set(0, TOP + 0.03, 0); return m;
}
function cover() { // lato rete in y = 0
  const o = new Group(), body = outline(), floor = outline(40.8);
  for (const [hx, hz, cx, cz, a, b, rot] of PITS) { body.holes.push(oval(cx, cz, a, b, rot)); floor.holes.push(rect(hx, hz, 4.2, 5.2)); }
  o.add(new Mesh(flat(body, 0.6, TOP - 0.6, 0.6), plastic), new Mesh(flat(floor, 0, FLOOR), plastic), mark());
  for (const p of PITS) o.add(new Mesh(pit(p), plastic));
  return o;
}
function base(arms) { // lato rete in y = BASE, lato d'incontro in y = 0
  const o = new Group();
  let s = outline();
  if (arms) { // piastra piu' stretta, a trapezio, con i due braccetti ai lati
    s = new Shape(); s.moveTo(-32, 18.2); s.quadraticCurveTo(0, 21.6, 32, 18.2); s.quadraticCurveTo(35, 17.6, 34.5, 14);
    s.lineTo(31.4, -17); s.quadraticCurveTo(31, -20, 28, -20); s.quadraticCurveTo(0, -19, -28, -20); s.quadraticCurveTo(-31, -20, -31.4, -17); s.lineTo(-34.5, 14); s.quadraticCurveTo(-35, 17.6, -32, 18.2);
  }
  for (const x of [-20.6, -14, -3.3, 3.3, 14, 20.6]) s.holes.push(rect(x, 0, 3.4, 24));
  for (const [x, z] of PITS) s.holes.push(rect(x, z + (z < 0 ? -2.6 : 2.6), 5, 1.8));
  o.add(new Mesh(flat(s, 0, BASE, 0.4), plastic2));
  for (const [x, z] of PITS) { // punte a sezione quadra, con lo scatto sotto la cima
    const foot = new Mesh(new ConeGeometry(1.5, SPIKE - 1.6, 4, 1, false, Math.PI / 4), plastic2); foot.position.set(x, BASE + (SPIKE - 1.6) / 2, z);
    const tip = new Mesh(new ConeGeometry(1.9, 2.8, 4, 1, false, Math.PI / 4), plastic2); tip.position.set(x, BASE + SPIKE - 1.4, z);
    o.add(foot, tip);
  }
  if (arms) for (const m of [1, -1]) {
    const a = [[31.6, -18.6], [36, -18.6], [40.2, -15.5], [40.2, -10], [37.6, 11.3], [40.4, 10.8], [40.2, 15], [37.4, 20], [36.2, 25], [36.4, 31.7], [34.4, 35.8], [31, 37.4], [29.7, 34.4], [32, 23.3], [35.6, -9], [33.4, -14]];
    const p = new Shape(); p.setFromPoints(a.map(([x, z]) => new Vector2(m * x, -z))); o.add(new Mesh(flat(p, 0, BASE, 0.4), plastic2));
  }
  return o;
}
function net(dir) { // bordo rinforzato (fitto) tra base e coperchio, poi la maglia larga
  const w = 105.4, z0 = -15, z1 = 64, band = 24, pos = [], idx = [], col = [];
  const strand = (n, r, at, c) => {
    const s0 = pos.length / 3, off = [[0, r], [r * 0.87, -r / 2], [-r * 0.87, -r / 2]];
    for (let i = 0; i <= n; i++) for (const o of off) { pos.push(...at(i / n, o)); col.push(c, c, c * 1.08); }
    for (let i = 0; i < n; i++) for (let k = 0; k < 3; k++) { const q = s0 + i * 3 + k, e = s0 + i * 3 + (k + 1) % 3; idx.push(q, e, q + 3, e, e + 3, q + 3); }
  };
  for (let x = -w / 2; x <= w / 2 + 0.01; x += 3.1) strand(40, 0.24, (t, [a, b]) => [x + a, b, dir * (z0 + (z1 - z0) * t)], 0.075);
  for (let x = -w / 2 + 1.55; x < w / 2; x += 3.1) strand(12, 0.26, (t, [a, b]) => [x + a, b, dir * (z0 + (band - z0) * t)], 0.03);
  for (let z = z0; z <= band; z += 1.5) strand(50, 0.3, (t, [a, b]) => [(t - 0.5) * w, b, dir * z + a], 0.03);
  for (let z = band + 4; z <= z1 + 0.01; z += 5) strand(50, 0.24, (t, [a, b]) => [(t - 0.5) * w, b, dir * z + a], 0.075);
  const g = new BufferGeometry(), P = new Float32BufferAttribute(pos, 3);
  g.setAttribute('position', P); g.setAttribute('color', new Float32BufferAttribute(col, 3)); g.setIndex(idx); g.computeVertexNormals();
  const m = new Mesh(g, new MeshStandardMaterial({ vertexColors: true, roughness: 0.8, side: DoubleSide })); m.frustumCulled = false;
  m.userData.bend = (k) => { // ondulata da sola, tesa quando e' stretta nella placchetta
    for (let i = 0; i < P.count; i++) {
      const x = pos[i * 3], z = Math.max(0, Math.abs(pos[i * 3 + 2]) - 20);
      P.array[i * 3 + 1] = pos[i * 3 + 1] + (1 - k) * 2.6 * Math.sin(x / 15) - k * (dir > 0 ? 1 : -0.4) * z * z * 0.0016;
    }
    P.needsUpdate = true;
  };
  return m;
}

export default function roma() {
  const wrap = (inner, flip) => { const g = new Group(); inner.scale.setScalar(S); if (flip) inner.rotation.z = Math.PI; g.add(inner); if (inner.userData.bend) g.userData.bend = inner.userData.bend; return g; };
  // id, oggetto, quota montata, distanza dalla sua base, verso (1 = meta' sopra), raggio etichetta, [inizio, fine]
  const list = [
    ['coperchio1', wrap(cover()), BASE + 0.7, 54, 1, 42, 0.14, 0.46], ['rete1', wrap(net(1)), BASE + 0.35, 31, 1, 53, 0, 0.28], ['base1', wrap(base(false)), 0, 0, 1, 42, 0.46, 0.7],
    ['base2', wrap(base(true), true), 0, 0, -1, 42, 0.46, 0.7], ['rete2', wrap(net(-1)), BASE + 0.35, 31, -1, 53, 0, 0.28], ['coperchio2', wrap(cover(), true), BASE + 0.7, 54, -1, 42, 0.14, 0.46],
  ];
  return {
    parts: list.map(([id, obj, y, off, d, r, a, b]) => ({
      id, obj, r: r * S, mid: 0,
      pose: (t) => ({ k: smooth(a, b, t), y: d * S * (y + off * (1 - smooth(a, b, t)) + 17 * (1 - smooth(0.46, 0.68, t))), z: d * S * 26 * (1 - smooth(0.66, 1, t)) }),
    })),
    yaw: 0.5, pitch: 0.42, tilt: 0.42, below: 20, above: 24, depth: 150, wide: [205, 198], column: 172,
  };
}
