// Gancio B2 (Gancio B1 - B2): la fascetta gira attorno al fusto e due dei quattro piedini scattano dall'alto sul filo tutore; l'anello
// resta largo, cosi' la pianta cresce senza strozzarsi. Lunghezza (188 mm) e altezza (15 mm) dal catalogo; posizione dei piedini,
// tacche e spessori misurati sulle foto (non c'e' un disegno tecnico). Fusto e filo sono illustrativi.
import {
  Group, Mesh, MeshStandardMaterial, BufferGeometry, Float32BufferAttribute, ExtrudeGeometry, CylinderGeometry, CircleGeometry, PlaneGeometry, Shape, Vector3,
} from 'three';
import { smooth, canvasTexture } from './comune.js';

const S = 1.5, LONG = 188, FEET = [8.8, 104.5, 142.7, 180.3], MID = (FEET[0] + FEET[2]) / 2; // mm; il filo passa nel primo e nel terzo piedino
const RAD = 24, LEG = (FEET[2] - FEET[0] - Math.PI * RAD) / 2, WIRE = 1.4, TOP = 7.5; // raggio dell'anello, tratti dritti, raggio del filo, bordo alto
const nylon = new MeshStandardMaterial({ color: 0x3a3c40, roughness: 0.5 });

// Asse della fascetta visto dall'alto: dritta con k = 0, a U attorno al fusto con k = 1. s: mm dal primo piedino (a destra).
function axis(s, k, p) {
  const d = MID - s, h = Math.PI * RAD / 2, a = Math.min(Math.abs(d), h), t = Math.abs(d) - a, q = k * a / RAD, side = Math.sign(d) || 1;
  const x = k < 1e-4 ? a : RAD / k * Math.sin(q), z = k < 1e-4 ? 0 : -RAD / k * (1 - Math.cos(q));
  p.x = side * (x + t * Math.cos(q)); p.z = RAD + z - t * Math.sin(q); p.a = side * q; // a: rotazione attorno all'asse verticale
  return p;
}

function foot() {
  const s = new Shape(), y = -TOP, half = [];
  const lobe = (cy, r, neck) => { const a = Math.acos(neck / r); for (let i = 0; i <= 10; i++) { const q = -a + 2 * a * i / 10; half.push([r * Math.cos(q), cy + r * Math.sin(q)]); } };
  half.push([1.55, y + 0.5], [1.2, y + 1.6], [0.75, y + 3.6]); lobe(y + 5.3, 1.45, 0.75); lobe(y + 8.7, 1.2, 0.75); // tacche: dal basso verso l'alto
  half[half.length - 1] = [0, y + 9.9];
  s.moveTo(-8.5, TOP - 0.6); s.quadraticCurveTo(-8.4, TOP, -7.8, TOP); s.lineTo(7.8, TOP); s.quadraticCurveTo(8.4, TOP, 8.5, TOP - 0.6);
  s.lineTo(6.8, y + 3); s.quadraticCurveTo(6.2, y, 4, y); s.quadraticCurveTo(2.2, y, half[0][0], half[0][1]);
  for (const p of half) s.lineTo(...p); for (const p of half.reverse()) s.lineTo(-p[0], p[1]);
  s.quadraticCurveTo(-2.2, y, -4, y); s.quadraticCurveTo(-6.2, y, -6.8, y + 3); s.closePath();
  const g = new ExtrudeGeometry(s, { depth: 3.2, bevelEnabled: true, bevelThickness: 0.35, bevelSize: 0.3, bevelOffset: -0.3, bevelSegments: 2, curveSegments: 8 });
  g.translate(0, 0, -1.6); return g;
}

function hook() {
  const o = new Group(), N = 140, g = new BufferGeometry(), P = new Float32Array((N + 1) * 24), Q = new Float32Array((N + 1) * 24), idx = [], p = {};
  const box = [[0.95, TOP], [0.95, 0.4], [-0.95, 0.4], [-0.95, TOP]]; // sezione: spessore 1,9 e altezza 7,1 mm
  for (let i = 0; i < N; i++) for (let f = 0; f < 4; f++) { const a = i * 8 + f * 2, b = a + 8; idx.push(a, a + 1, b, b, a + 1, b + 1); }
  g.setAttribute('position', new Float32BufferAttribute(P, 3)); g.setAttribute('normal', new Float32BufferAttribute(Q, 3)); g.setIndex(idx);
  const m = new Mesh(g, nylon); m.frustumCulled = false; o.add(m);
  const shape = foot(), feet = FEET.map((s) => { const f = new Mesh(shape, nylon); f.userData.s = s; o.add(f); return f; });
  const mark = canvasTexture(128, 64, (c) => { c.font = 'bold 54px Arial,sans-serif'; c.textAlign = 'center'; c.fillStyle = '#7a7e84'; c.fillText('B2', 64, 52); }, 1, 1);
  const tag = new Mesh(new PlaneGeometry(6.6, 3.3), new MeshStandardMaterial({ map: mark, transparent: true, roughness: 0.6 })); tag.rotation.z = Math.PI / 2; tag.position.set(-4.4, 1.6, 1.97); feet[1].add(tag);
  o.userData.bend = (k) => {
    const at = g.attributes;
    for (let i = 0; i <= N; i++) {
      axis(1 + (LONG - 2) * i / N, k, p); const nx = Math.sin(p.a), nz = Math.cos(p.a);
      box.forEach(([d, y], j) => {
        const [e, w] = box[(j + 1) % 4], q = i * 8 + j * 2, out = j === 0 ? 1 : j === 2 ? -1 : 0, up = j === 1 ? -1 : j === 3 ? 1 : 0;
        at.position.setXYZ(q, p.x + nx * d, y, p.z + nz * d); at.position.setXYZ(q + 1, p.x + nx * e, w, p.z + nz * e);
        at.normal.setXYZ(q, nx * out, up, nz * out); at.normal.setXYZ(q + 1, nx * out, up, nz * out);
      });
    }
    at.position.needsUpdate = at.normal.needsUpdate = true;
    for (const f of feet) { axis(f.userData.s, k, p); f.position.set(p.x, 0, p.z); f.rotation.y = p.a; }
  };
  return o;
}

function trunk() { // fusto con la corteccia, tagliato sopra e sotto
  const o = new Group(), R = 18.5, H = 108, g = new CylinderGeometry(R, R, H, 72, 60, true), p = g.attributes.position, v = new Vector3();
  for (let i = 0; i < p.count; i++) {
    v.fromBufferAttribute(p, i); const a = Math.atan2(v.z, v.x), y = v.y;
    const r = 1 + 0.02 * Math.sin(3 * a + y * 0.03) + 0.007 * Math.sin(11 * a + 1.6 * Math.sin(y * 0.09)) + 0.004 * Math.sin(19 * a - 1.2 * Math.sin(y * 0.13 + 1));
    p.setXYZ(i, v.x * r, y, v.z * r);
  }
  g.computeVertexNormals();
  const bark = canvasTexture(512, 512, (c) => {
    let n = 11; const rnd = () => (n = (n * 16807) % 2147483647) / 2147483647;
    c.fillStyle = '#7d6b59'; c.fillRect(0, 0, 512, 512); c.lineCap = 'round';
    for (let i = 0; i < 4200; i++) { // fessure e scaglie verticali, ripetute ai bordi per non lasciare la giunta
      const x = rnd() * 512, y = rnd() * 512, l = 10 + rnd() * 60, deep = i % 3 === 0, b = (rnd() - 0.5) * 12, v = rnd() * 45;
      c.strokeStyle = deep ? `rgba(47,37,29,${0.1 + rnd() * 0.32})` : `rgba(${120 + v | 0},${103 + v | 0},${86 + v | 0},.22)`; c.lineWidth = deep ? 0.6 + rnd() * 2 : 1 + rnd() * 6;
      for (const e of [0, 512, -512]) for (const w of [0, -512]) { c.beginPath(); c.moveTo(x + e, y + w); c.quadraticCurveTo(x + e + b, y + w + l / 2, x + e, y + w + l); c.stroke(); }
    }
  }, 1, 1);
  o.add(new Mesh(g, new MeshStandardMaterial({ map: bark, roughness: 0.95 })));
  const rings = canvasTexture(256, 256, (c) => { c.fillStyle = '#c9b08a'; c.fillRect(0, 0, 256, 256); for (let r = 122; r > 4; r -= 11) { c.strokeStyle = '#a98a62'; c.lineWidth = 3; c.beginPath(); c.ellipse(132, 125, r, r * 0.95, 0.3, 0, 7); c.stroke(); } }, 1, 1);
  for (const k of [1, -1]) { const e = new Mesh(new CircleGeometry(R * 1.018, 64), new MeshStandardMaterial({ map: rings, roughness: 0.9 })); e.rotation.x = -k * Math.PI / 2; e.position.y = k * (H / 2 - 0.3); o.add(e); }
  o.position.z = -LEG + 21.2; return o;
}

function wire() {
  const m = new Mesh(new CylinderGeometry(WIRE, WIRE, 176, 18), new MeshStandardMaterial({ color: 0xa3a9b1, roughness: 0.34, metalness: 0.8 }));
  m.rotation.z = Math.PI / 2; m.position.set(0, -TOP + 5.3, -LEG); const o = new Group(); o.add(m); return o;
}

export default function legatura() {
  const wrap = (inner) => { const g = new Group(), hold = new Group(); hold.scale.setScalar(S); hold.add(inner); g.add(hold); g.userData.bend = inner.userData.bend; return g; };
  const still = () => ({ k: 1, y: 0, z: 0 });
  return {
    parts: [
      { id: 'fusto', obj: wrap(trunk()), at: [17 * S, (-LEG + 21) * S], mid: 36 * S, always: true, pose: still },
      { id: 'filo', obj: wrap(wire()), at: [66 * S, -LEG * S], mid: -2 * S, always: true, pose: still },
      { id: 'gancio', obj: wrap(hook()), at: [66 * S, RAD * S], mid: -3 * S, pose: (t) => ({ k: smooth(0.1, 0.74, t), y: S * (19 * smooth(0.05, 0.6, t) * (1 - smooth(0.76, 1, t)) - 3 * (1 - smooth(0.05, 0.6, t))) , z: 34 * S * (1 - smooth(0, 0.55, t)) }) },
    ],
    yaw: -0.62, pitch: 0.36, tilt: 0, below: 48 * S, above: 44 * S, depth: 14 * S, wide: [204, 156], column: 130,
  };
}
