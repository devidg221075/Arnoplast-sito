// Coprimorsetto: un guscio unico, vaschetta e coperchio uniti da una cerniera. La vaschetta sale da sotto attorno al morsetto, il coperchio
// si chiude sopra la corda e la linguetta scatta nell'asola. Misure dal disegno quotato del catalogo (aperto 114 mm, largo 37, profondo 38,
// coperchio 23 con la linguetta); lo spessore delle pareti e' stimato. Morsetto e corda sono proporzionati sulla foto.
import {
  Group, Mesh, MeshStandardMaterial, BufferGeometry, Float32BufferAttribute, ExtrudeGeometry, CylinderGeometry, TubeGeometry, Curve, Shape, Path, Vector3, DoubleSide,
} from 'three';
import { smooth, canvasTexture } from './comune.js';

const S = 2.6, HX = 18.5, HZ = 27.5, T = 2, HOLE = 9.1, PIN = -29.6; // mm: meta' larghezza e lunghezza, spessore del bordo, raggio del passaggio corda, asse della cerniera
const COVER = -22, BARE = 33, OPEN = 2.75; // posizione dei due morsetti lungo la corda; apertura del coperchio in radianti
const pp = new MeshStandardMaterial({ color: 0x2c2e31, roughness: 0.46, side: DoubleSide }), zinc = new MeshStandardMaterial({ color: 0xa9adb1, roughness: 0.4, metalness: 0.7 });
const extrude = (s, depth, bevel = 0.3) => new ExtrudeGeometry(s, { depth: depth - bevel * 2, bevelEnabled: bevel > 0, bevelThickness: bevel, bevelSize: bevel, bevelOffset: -bevel, bevelSegments: 2, curveSegments: 20 }).translate(0, 0, bevel);
const add = (o, g, m) => { const e = new Mesh(g, m); o.add(e); return e; };

// Bordo piatto, meta' davanti e meta' dietro: in mezzo passano la corda e il vano (hx, hz).
function rim(o, hx, hz, y, front, back) {
  for (const k of [1, -1]) {
    const s = new Shape(), r = 10;
    s.moveTo(HX, HOLE); s.lineTo(HX, HZ - r); s.quadraticCurveTo(HX, HZ, HX - r, HZ); s.lineTo(r - HX, HZ); s.quadraticCurveTo(-HX, HZ, -HX, HZ - r); s.lineTo(-HX, HOLE);
    s.lineTo(-hx, HOLE); s.lineTo(-hx, hz); s.lineTo(hx, hz); s.lineTo(hx, HOLE); s.closePath();
    for (const [x, z, w, h] of k > 0 ? front : back) { const p = new Path(); p.moveTo(x - w, z - h); p.lineTo(x + w, z - h); p.lineTo(x + w, z + h); p.lineTo(x - w, z + h); p.closePath(); s.holes.push(p); }
    const g = extrude(s, T); g.rotateX(Math.PI / 2); if (k < 0) g.rotateY(Math.PI); g.translate(0, y, 0); add(o, g, pp);
  }
}

// Mezzo anello attorno alla corda, dal raggio a al raggio b, da x0 per una lunghezza w; up: sopra o sotto.
function half(o, a, b, x0, w, up, m = pp) {
  const s = new Shape(); s.absarc(0, 0, b, 0, Math.PI, false); s.lineTo(-a, 0); s.absarc(0, 0, a, Math.PI, 0, true); s.closePath();
  const g = extrude(s, w); if (up < 0) g.rotateZ(Math.PI); g.rotateY(Math.PI / 2); g.translate(x0, 0, 0); return add(o, g, m);
}

function cup(o, off) { // vaschetta: anelli rettangolari raccordati che scendono; in alto il bordo si abbassa dove passa la corda
  const P = [], idx = [], X = 13 - off, Z = 21 - off, R = 9.5 - off, B = -38 + off, C = 7 - off, ring = [], arc = 8;
  const plan = (d) => {
    const hx = X - d, hz = Z - d, r = Math.min(C - 0.35 * d, hx - 0.05), out = [];
    for (const [cx, cz, a0] of [[1, 1, 0], [-1, 1, 1], [-1, -1, 2], [1, -1, 3]]) {
      for (let i = 0; i <= arc; i++) { const a = (a0 + i / arc) * Math.PI / 2; out.push([cx * (hx - r) + r * Math.cos(a), cz * (hz - r) + r * Math.sin(a)]); }
      const flat = a0 % 2 ? 24 : 6, e = out[out.length - 1], q = a0 === 0 ? [r - hx, hz] : a0 === 1 ? [-hx, r - hz] : a0 === 2 ? [hx - r, -hz] : [hx, hz - r];
      for (let i = 1; i < flat; i++) out.push([e[0] + (q[0] - e[0]) * i / flat, e[1] + (q[1] - e[1]) * i / flat]);
    }
    return out;
  };
  const row = (d, y) => { const pts = plan(d); ring.push(P.length / 3); for (const [x, z] of pts) P.push(x, typeof y === 'function' ? y(x, z) : y, z); return pts.length; };
  const n = row(0, (x, z) => (Math.abs(x) > X - 0.5 && Math.abs(z) < HOLE ? -Math.sqrt(HOLE * HOLE - z * z) : -0.6));
  row(0.1, -HOLE - 1); row(0.5, B + R); for (let i = 1; i <= 8; i++) { const a = i / 8 * Math.PI / 2; row(0.5 + R * (1 - Math.cos(a)) * 0.96, B + R - R * Math.sin(a)); }
  for (let k = 0; k + 1 < ring.length; k++) for (let i = 0; i < n; i++) { const a = ring[k] + i, b = ring[k] + (i + 1) % n, c = ring[k + 1] + i, d = ring[k + 1] + (i + 1) % n; idx.push(a, b, c, b, d, c); }
  const last = ring[ring.length - 1], mid = P.length / 3; P.push(0, B, 0); for (let i = 0; i < n; i++) idx.push(last + i, last + (i + 1) % n, mid);
  if (off) for (let i = 0; i < idx.length; i += 3) [idx[i], idx[i + 1]] = [idx[i + 1], idx[i]]; // parete interna: rivolta verso il vano
  const g = new BufferGeometry(); g.setAttribute('position', new Float32BufferAttribute(P, 3)); g.setIndex(idx); g.computeVertexNormals(); add(o, g, pp);
}

function cover() {
  const o = new Group(), lid = new Group(), top = new Group();
  rim(o, 11.4, 19.4, 0, [[0, 23.3, 5.2, 1.5]], [[16.2, 17.5, 1.3, 3.3], [-16.2, 17.5, 1.3, 3.3]]); cup(o, 0); cup(o, 1.6);
  for (const x of [11.3, -HX]) half(o, HOLE, 11.1, x, HX - 11.3, -1);
  rim(top, 12.8, 14.3, T, [], []); half(top, 14.3, 16, -14.5, 29, 1); // coperchio: volta, testate con il foro, passaggi della corda
  for (const x of [12.7, -14.5]) half(top, HOLE, 15.4, x, 1.8, 1);
  for (const x of [13.5, -HX]) half(top, HOLE, 11.5, x, HX - 13.5, 1);
  for (const k of [1, -1]) { // nervature
    const s = new Shape(); s.moveTo(26.2, 1.9); s.lineTo(8.9, 13.3); s.absarc(0, 0, 15, 0.98, 0.13, true); s.closePath();
    const g = extrude(s, 1.8, 0.2); g.translate(0, 0, -0.9); g.rotateY(-Math.PI / 2 * k); add(top, g, pp);
  }
  const hook = new Shape(); hook.moveTo(-0.7, 1); hook.lineTo(0.7, 1); hook.lineTo(0.7, -3.4); hook.lineTo(1.5, -3.6); hook.lineTo(0.1, -7); hook.lineTo(-0.7, -5); hook.closePath(); // linguetta che scatta sotto il bordo
  const tongue = extrude(hook, 9.6, 0.15); tongue.translate(0, 0, -4.8); tongue.rotateY(-Math.PI / 2); tongue.translate(0, 0, 23.2); add(top, tongue, pp);
  for (const k of [1, -1]) { // due perni di guida vicino alla cerniera
    const s = new Shape(); s.moveTo(-3, 1); s.lineTo(3, 1); s.lineTo(3, -4); s.absarc(0, -4, 3, 0, Math.PI, true); s.closePath();
    const g = extrude(s, 1.8, 0.2); g.translate(0, 0, -0.9); g.rotateY(Math.PI / 2); g.translate(k * 16.2, 0, -17.5); add(top, g, pp);
  }
  top.position.z = -PIN; lid.add(top); lid.position.z = PIN; o.add(lid);
  const N = 10, g = new BufferGeometry(), P = new Float32Array((N + 1) * 6), idx = []; for (let i = 0; i < N; i++) { const a = i * 2; idx.push(a, a + 1, a + 2, a + 1, a + 3, a + 2); }
  g.setAttribute('position', new Float32BufferAttribute(P, 3)); g.setIndex(idx); const strap = add(o, g, pp); strap.frustumCulled = false; // cerniera
  o.userData.bend = (k) => {
    const a = OPEN * (1 - k), p = g.attributes.position, w = -PIN - HZ; lid.rotation.x = -a;
    const ay = -T / 2, az = -HZ + 0.4, r = w + 0.4, by = Math.sin(a) * r + Math.cos(a) * T / 2, bz = PIN + Math.cos(a) * r - Math.sin(a) * T / 2;
    for (let i = 0; i <= N; i++) { const t = i / N, u = 1 - t, y = u * u * ay + t * t * by, z = u * u * az + 2 * u * t * (PIN - 1.4 * k) + t * t * bz; p.setXYZ(i * 2, -7.5, y, z); p.setXYZ(i * 2 + 1, 7.5, y, z); }
    p.needsUpdate = true; g.computeVertexNormals();
  };
  o.position.x = COVER; const wrap = new Group(); wrap.add(o); wrap.userData.bend = o.userData.bend; return wrap;
}

class Bow extends Curve { getPoint(t, v = new Vector3()) { const L = 29, a = Math.PI * 8.6, s = t * (2 * L + a); if (s < L) return v.set(0, s - L, 8.6); if (s > L + a) return v.set(0, L + a - s, -8.6); const q = (s - L) / 8.6; return v.set(0, 8.6 * Math.sin(q), 8.6 * Math.cos(q)); } }

function clamp() { // morsetto: cavallotto sopra la corda, sella sotto, due dadi
  const o = new Group(); add(o, new TubeGeometry(new Bow(), 90, 3, 16), zinc);
  const f = new Shape(); f.moveTo(-8, 1); f.lineTo(-6.4, 1); f.bezierCurveTo(-6, -7, -4, -9.6, 0, -9.6); f.bezierCurveTo(4, -9.6, 6, -7, 6.4, 1); f.lineTo(8, 1); f.lineTo(6.6, -16.6); f.lineTo(-6.6, -16.6); f.closePath();
  for (const z of [5.1, -13.3]) { const g = extrude(f, 8.2, 0.5); g.translate(0, 0, z); add(o, g, zinc); }
  const b = new Shape(); b.moveTo(-7.4, -5.2); b.lineTo(7.4, -5.2); b.lineTo(6.6, -16.6); b.lineTo(-6.6, -16.6); b.closePath(); const base = extrude(b, 11, 0.2); base.translate(0, 0, -5.5); add(o, base, zinc);
  for (const z of [8.6, -8.6]) {
    const n = add(o, new CylinderGeometry(6.2, 6.2, 5.6, 6), new MeshStandardMaterial({ color: 0xc4c6c4, roughness: 0.42, metalness: 0.65, flatShading: true })); n.position.set(0, -19.6, z); n.rotation.y = Math.PI / 6;
    for (let i = 0; i < 6; i++) { const r = add(o, new CylinderGeometry(3.25, 3.25, 0.55, 20), zinc); r.position.set(0, -23.4 - i * 0.95, z); } // filetto
    const e = add(o, new CylinderGeometry(3, 2.5, 0.8, 20), zinc); e.position.set(0, -29.2, z);
  }
  return o;
}

function rope() { // sei trefoli avvolti
  const g = new CylinderGeometry(5, 5, 132, 96, 220, true), p = g.attributes.position, uv = g.attributes.uv;
  for (let i = 0; i < p.count; i++) {
    const y = p.getY(i), a = Math.atan2(p.getZ(i), p.getX(i)), q = 6 * (a + y * 0.105), r = 4.1 + 0.95 * Math.sqrt(Math.abs(Math.cos(q / 2)));
    p.setX(i, r * Math.cos(a)); p.setZ(i, r * Math.sin(a)); uv.setXY(i, (a + y * 0.02) * 9, y * 0.12);
  }
  g.computeVertexNormals(); g.rotateZ(Math.PI / 2);
  const wires = canvasTexture(64, 64, (c) => { c.fillStyle = '#c9cccd'; c.fillRect(0, 0, 64, 64); for (let i = 0; i < 4; i++) { c.fillStyle = '#74797d'; c.fillRect(i * 16, 0, 3, 64); c.fillStyle = '#eef0f0'; c.fillRect(i * 16 + 7, 0, 4, 64); } }, 1, 1);
  const o = new Group(); add(o, g, new MeshStandardMaterial({ map: wires, color: 0xa4a8ac, roughness: 0.5, metalness: 0.5 }));
  for (const k of [1, -1]) { const e = add(o, new CylinderGeometry(4.7, 4.7, 0.4, 24), new MeshStandardMaterial({ color: 0x7d8286, roughness: 0.6, metalness: 0.4 })); e.rotation.z = Math.PI / 2; e.position.x = k * 65.6; }
  return o;
}

export default function copri() {
  const wrap = (...inner) => { const g = new Group(), hold = new Group(); hold.scale.setScalar(S); hold.add(...inner); g.add(hold); g.userData.bend = inner[0].userData.bend; return g; };
  const still = () => ({ k: 1, y: 0, z: 0 }), one = clamp(), two = clamp(); one.position.x = COVER; two.position.x = BARE;
  return {
    parts: [
      { id: 'corda', obj: wrap(rope()), at: [63 * S, 0], mid: 1 * S, always: true, pose: still },
      { id: 'morsetto', obj: wrap(one, two), at: [(BARE + 5) * S, 9 * S], mid: -20 * S, always: true, pose: still },
      { id: 'copri', obj: wrap(cover()), at: [(COVER + 13) * S, 12 * S], mid: -22 * S, pose: (t) => ({ k: smooth(0.5, 0.96, t), y: -46 * S * (1 - smooth(0, 0.56, t)), z: 0 }) },
    ],
    yaw: 0.5, pitch: 0.32, tilt: 0, below: 40 * S, above: (t) => (20 + 34 * smooth(0.3, 0.6, t) * (1 - smooth(0.74, 0.96, t))) * S, depth: 20 * S, wide: [212, 182], column: 150,
  };
}
