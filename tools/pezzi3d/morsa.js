// Clips Morsa 70 con gancio: un pezzo solo, due piastre unite da due strisce che si piegano. Il telo entra tra le piastre, la clip si
// richiude, la vite la stringe e il gancio si appende alla corda. Pianta (70 x 40 mm, interasse, strisce, gancio, cerchi interni) dal
// disegno quotato del catalogo; spessori, nervature e curva del gancio stimati dalle foto. Variante senza linguetta di tenuta.
import {
  Group, Mesh, MeshStandardMaterial, BufferGeometry, Float32BufferAttribute, ExtrudeGeometry, CylinderGeometry, SphereGeometry, PlaneGeometry,
  TubeGeometry, CatmullRomCurve3, Shape, Path, Vector3, CanvasTexture, SRGBColorSpace, RepeatWrapping, DoubleSide,
} from 'three';
import { smooth } from './comune.js';

const S = 2.3, H = 19.7; // scala della scena, mezza altezza della piastra
const pp = new MeshStandardMaterial({ color: 0x868b8d, roughness: 0.5, side: DoubleSide });
const steel = new MeshStandardMaterial({ color: 0xe2e4e7, roughness: 0.32, metalness: 0.8 });
const RIM = 6.6, BOSS = 9.2, IN = -1.6, FLEX = 2.2, LEG = 19.5; // IN: faccia che tocca il telo, rispetto al centro delle strisce

function outline(o = 0) { // o: rientro dal bordo
  const s = new Shape(), w = 35 - o, h = H - o, c = 23 - o * 0.35, kx = 31.4 - o, ky = 14.2 - o * 0.75;
  s.moveTo(-c, h); s.lineTo(c, h); s.quadraticCurveTo(kx - 2.6, h - 0.3, kx, ky); s.bezierCurveTo(w, ky - 6, w, -ky + 6, kx, -ky);
  s.quadraticCurveTo(kx - 2.6, -h + 0.3, c, -h); s.lineTo(-c, -h); s.quadraticCurveTo(-kx + 2.6, -h + 0.3, -kx, -ky);
  s.bezierCurveTo(-w, -ky + 6, -w, ky - 6, -kx, ky); s.quadraticCurveTo(-kx + 2.6, h - 0.3, -c, h); return s;
}
const slab = (shape, z0, z1, b = 0) => {
  const g = new ExtrudeGeometry(shape, { depth: z1 - z0 - 2 * b, bevelEnabled: b > 0, bevelSize: b, bevelThickness: b, bevelOffset: -b, bevelSegments: 3, curveSegments: 24 });
  g.translate(0, 0, z0 + b); return new Mesh(g, pp);
};
const hole = (r, x = 0) => { const p = new Path(); p.absarc(x, 0, r, 0, Math.PI * 2, true); return p; };
const ring = (x, r, r2) => { const s = new Shape(); s.absarc(x, 0, r, 0, Math.PI * 2, false); s.holes.push(hole(r2, x)); return s; };

function plate(front) {
  const o = new Group(), rim = outline(), floor = outline(2);
  rim.holes.push(new Path(outline(3.2).getPoints(24)));
  if (front) floor.holes.push(hole(4));
  o.add(slab(rim, IN, RIM, 0.6), slab(floor, IN + 1.3, 1.4));
  for (const x of [-19.2, 19.2]) o.add(slab(ring(x, 7, front ? 4 : 5.1), IN + 0.3, IN + 1.4));
  o.add(slab(ring(0, 10.3, front ? 7.6 : 8.7), IN + 0.3, IN + 1.4));
  o.add(slab(front ? ring(0, 8, 4) : (() => { const s = new Shape(); s.absarc(0, 0, 8, 0, Math.PI * 2, false); return s; })(), 1, BOSS, 0.5));
  if (!front) { // cupola chiusa: dentro si avvita la vite
    const c = new Mesh(new CylinderGeometry(5, 5, 2.4, 40), pp); c.rotation.x = Math.PI / 2; c.position.z = BOSS + 1;
    const d = new Mesh(new SphereGeometry(5, 32, 16, 0, Math.PI * 2, 0, Math.PI / 2), pp); d.rotation.x = Math.PI / 2; d.position.z = BOSS + 2; o.add(c, d);
  }
  const edge = outline(1.6).getPoints(40);
  for (const deg of [0, 27, 57, 79, 101, 123, 153, 180, 207, 237, 259, 281, 303, 333]) { // nervature a raggiera, piu' alte al centro
    const a = deg * Math.PI / 180, c = Math.cos(a), n = Math.sin(a); let r = 0;
    for (const p of edge) if (p.x * c + p.y * n > 0 && Math.abs(p.x * n - p.y * c) < 1.6) r = Math.max(r, p.x * c + p.y * n);
    if (!r) for (let i = 0; i < edge.length; i++) { // tratti dritti del bordo: intersezione col raggio
      const p = edge[i], q = edge[(i + 1) % edge.length], u = p.x * n - p.y * c, v = q.x * n - q.y * c;
      if (u * v < 0) { const k = u / (u - v), d = (p.x + (q.x - p.x) * k) * c + (p.y + (q.y - p.y) * k) * n; if (d > 0) r = d; }
    }
    const s = new Shape(); s.moveTo(6, 1); s.lineTo(r, 1); s.lineTo(r, RIM - 0.4); s.quadraticCurveTo((r + 7) / 2, BOSS - 0.4, 7, BOSS - 0.5); s.lineTo(6, BOSS - 0.5); s.closePath();
    const g = new ExtrudeGeometry(s, { depth: 1.7, bevelEnabled: false, curveSegments: 10 }); g.translate(0, 0, -0.85); g.rotateX(Math.PI / 2); g.rotateZ(a); o.add(new Mesh(g, pp));
  }
  return o;
}
function hook() { // profilo sul piano z,y, estruso in larghezza; le cinque coste sono lo stesso profilo un po' piu' grande
  const prof = (e, w) => {
    const s = new Shape(), z = 6.2, y = 26; // rispetto al centro delle strisce
    s.moveTo(2.2, H - 2); s.lineTo(2.2, y); s.absarc(z, y, 4, Math.PI, 0, true); s.lineTo(z + 4, H + 0.6); s.quadraticCurveTo(z + 6.4, H - 2 - e, z + 8 + e, H + 1.4);
    s.lineTo(z + 8 + e, y); s.absarc(z, y, 8 + e, 0, Math.PI, false); s.lineTo(z - 8 - e, H - 2); s.closePath();
    const g = new ExtrudeGeometry(s, { depth: w - 0.6, bevelEnabled: true, bevelSize: 0.3, bevelThickness: 0.3, bevelOffset: -0.3, bevelSegments: 2, curveSegments: 24 });
    g.translate(0, 0, -(w - 0.6) / 2); g.rotateY(-Math.PI / 2); g.scale(-1, 1, 1);
    const ix = g.index; if (!ix) for (const n of ['position', 'normal', 'uv']) { const a = g.attributes[n], c = a.itemSize; for (let i = 0; i < a.count; i += 3) for (let k = 0; k < c; k++) { const t = a.array[(i + 1) * c + k]; a.array[(i + 1) * c + k] = a.array[(i + 2) * c + k]; a.array[(i + 2) * c + k] = t; } }
    g.computeVertexNormals(); return new Mesh(g, pp);
  };
  const o = new Group(); o.add(prof(0, 21.6));
  for (const x of [-8, -4, 0, 4, 8]) { const c = prof(0.9, 2.5); c.position.x = x; o.add(c); }
  return o;
}
function strip(x, y, len) { const s = new Shape(); s.moveTo(x - 4, y); s.lineTo(x + 4, y); s.lineTo(x + 4, y + len); s.lineTo(x - 4, y + len); s.closePath(); return slab(s, -1, 1); }

function clip() {
  const o = new Group(), back = new Group(), rear = plate(false), front = new Group();
  front.add(plate(true), hook()); front.position.z = FLEX;
  rear.position.y = LEG + H; back.add(rear); o.add(front, back);
  const n = 14, bends = [];
  for (const x of [-21.6, 21.6]) {
    front.add(strip(x, H - 1.5, LEG + 1.5)); back.add(strip(x, 0, LEG + 1.5));
    const idx = [], g = new BufferGeometry();
    for (let i = 0; i < n; i++) for (let k = 0; k < 4; k++) { const p = i * 8 + k * 2; idx.push(p, p + 1, p + 8, p + 1, p + 9, p + 8); }
    g.setAttribute('position', new Float32BufferAttribute(new Float32Array((n + 1) * 24), 3)); g.setIndex(idx);
    const m = new Mesh(g, pp); m.frustumCulled = false; o.add(m); bends.push([x, g]);
  }
  o.userData.bend = (k) => { // k = 1 ripiegata, 0 aperta
    const fold = Math.PI * (0.4 + 0.6 * k), L = Math.PI * FLEX, R = L / fold, y0 = H + LEG;
    for (const [x, g] of bends) {
      const a = g.attributes.position.array; let q = 0;
      for (let i = 0; i <= n; i++) {
        const f = fold * i / n, at = (r, dx) => [x + dx, y0 + r * Math.sin(f), FLEX - R + r * Math.cos(f)];
        const c = [at(R + 1, -4), at(R + 1, 4), at(R - 1, 4), at(R - 1, -4)];
        for (let e = 0; e < 4; e++) for (const v of [c[e], c[(e + 1) % 4]]) { a[q++] = v[0]; a[q++] = v[1]; a[q++] = v[2]; }
      }
      g.attributes.position.needsUpdate = true; g.computeVertexNormals();
    }
    back.position.set(0, y0 + R * Math.sin(fold), FLEX - R + R * Math.cos(fold)); back.rotation.x = -fold;
  };
  o.userData.bend(1); return o;
}
function screw() { // origine sotto la rondella
  const o = new Group(), add = (r1, r2, h, z, seg = 40, m = steel) => { const c = new Mesh(new CylinderGeometry(r1, r2, h, seg), m); c.rotation.x = Math.PI / 2; c.position.z = z; o.add(c); };
  add(8.4, 8.4, 1.3, 0.65); add(5.4, 5.8, 1, 1.7); add(4.3, 4.5, 4, 4, 6); add(2.3, 2.3, 21, -10.5); add(2.3, 0.4, 3, -22.4, 24);
  const pts = []; for (let i = 0; i <= 260; i++) { const a = i / 260 * Math.PI * 2 * 9; pts.push(new Vector3(Math.cos(a) * 2.5, Math.sin(a) * 2.5, -4 - i / 260 * 17)); }
  o.add(new Mesh(new TubeGeometry(new CatmullRomCurve3(pts), 420, 0.42, 5), steel));
  o.userData.bend = (k) => { o.rotation.z = (1 - k) * 16; };
  return o;
}
function canvasTexture(w, h, paint, rx, ry) {
  const c = document.createElement('canvas'); c.width = w; c.height = h; paint(c.getContext('2d'));
  const t = new CanvasTexture(c); t.wrapS = t.wrapT = RepeatWrapping; t.repeat.set(rx, ry); t.anisotropy = 8; t.colorSpace = SRGBColorSpace; return t;
}
function cord() { // corda elastica nera con i segnafili rossi, piegata dal peso della clip
  const pts = []; for (let x = -78; x <= 78; x += 6) { const d = Math.max(0, Math.abs(x) - 9); pts.push(new Vector3(x, d * d / (d + 14) * 0.52, 0)); }
  const map = canvasTexture(64, 64, (g) => {
    g.fillStyle = '#17181a'; g.fillRect(0, 0, 64, 64); g.lineWidth = 5;
    for (const [c, d] of [['#303236', 1], ['#0b0b0c', -1]]) { g.strokeStyle = c; for (let i = -64; i < 128; i += 16) { g.beginPath(); g.moveTo(i, d > 0 ? 0 : 64); g.lineTo(i + 64, d > 0 ? 64 : 0); g.stroke(); } }
    g.fillStyle = '#d3121c'; g.fillRect(6, 10, 15, 8);
  }, 16, 2);
  const curve = new CatmullRomCurve3(pts), o = new Group();
  o.add(new Mesh(new TubeGeometry(curve, 160, 3.7, 20), new MeshStandardMaterial({ map, roughness: 0.85 })));
  for (const u of [0, 1]) { // tagli alle estremita'
    const c = new Mesh(new CylinderGeometry(3.7, 3.7, 0.3, 24), new MeshStandardMaterial({ color: 0x2a2b2e, roughness: 0.9 }));
    c.position.copy(pts[u * (pts.length - 1)]); c.quaternion.setFromUnitVectors(new Vector3(0, 1, 0), curve.getTangent(u)); o.add(c);
  }
  return o;
}
function sheet() { // telo: teso tra le piastre, ondulato dove e' libero
  const w = 138, h = 82, g = new PlaneGeometry(w, h, 90, 50); g.translate(0, 15 - h / 2, 0);
  const map = canvasTexture(64, 64, (c) => {
    c.fillStyle = '#8ba3b6'; c.fillRect(0, 0, 64, 64);
    for (let i = 0; i < 4; i++) for (let j = 0; j < 4; j++) { c.fillStyle = (i + j) % 2 ? '#a9bccb' : '#99afc0'; c.fillRect(i * 16 + 1, j * 16 + 1, 14, 14); }
  }, 16, 9.5);
  const m = new Mesh(g, new MeshStandardMaterial({ map, roughness: 0.42, side: DoubleSide })), P = g.attributes.position; m.frustumCulled = false;
  m.userData.bend = (k) => {
    for (let i = 0; i < P.count; i++) {
      const x = P.getX(i), y = P.getY(i), far = smooth(0, 26, Math.hypot(Math.max(0, Math.abs(x) - 31), Math.max(0, -y - 17)));
      P.setZ(i, (far * k + (1 - k)) * (3.4 * Math.sin(x / 9.5 + y / 40) + 1.6 * Math.sin(x / 23 - y / 17)));
    }
    P.needsUpdate = true; g.computeVertexNormals();
  };
  return m;
}

export default function morsa() {
  const wrap = (inner) => { const g = new Group(); inner.scale.setScalar(S); g.add(inner); g.userData.bend = inner.userData.bend; return g; };
  const way = new CatmullRomCurve3([[0, 72, 34], [0, 38, 36], [0, 14, 25], [0, 13.5, 14], [0, 26, 8.4]].map((p) => new Vector3(...p))), p = new Vector3();
  const at = (k, y, z) => ({ k, y: y * S, z: z * S });
  return {
    parts: [
      { id: 'corda', obj: wrap(cord()), r: 32 * S, mid: 7 * S, pose: (t) => { const k = smooth(0.7, 1, t); way.getPoint(k, p); return at(k, p.y, p.z); } },
      { id: 'clip', obj: wrap(clip()), r: 27 * S, mid: 32 * S, pose: (t) => at(smooth(0.26, 0.56, t), 0, 0) },
      { id: 'telo', obj: wrap(sheet()), r: 60 * S, mid: -26 * S, pose: (t) => { const k = smooth(0, 0.3, t); return at(k, -44 * (1 - k), 0); } },
      { id: 'vite', obj: wrap(screw()), r: 9 * S, mid: 0, pose: (t) => { const k = smooth(0.5, 0.78, t); return at(k, 0, BOSS + FLEX + 46 * (1 - k)); } },
    ],
    yaw: 0.52, pitch: 0.16, tilt: 0.06, below: 68 * S, above: 31 * S, depth: 30, wide: [190, 172], column: 176,
  };
}
