// Scatola kit inserti per testine (24 mm, 54 pezzi): scatola trasparente a nove scomparti dalla foto del catalogo. Misure della scatola,
// forma esatta degli inserti e disposizione dei pezzi negli scomparti sono indicative; un maschio e una femmina sono ripetuti in grande.
import { Group, Mesh, BoxGeometry, CylinderGeometry, LatheGeometry, ExtrudeGeometry, PlaneGeometry, Shape, Path, Vector2, MeshStandardMaterial, DoubleSide } from 'three';
import { smooth, canvasTexture } from './comune.js';

const W = 236, D = 156, H = 38, PI = Math.PI;
const clear = new MeshStandardMaterial({ color: 0xa9b6be, transparent: true, opacity: 0.4, roughness: 0.25, side: DoubleSide, depthWrite: false });
const zinc = new MeshStandardMaterial({ color: 0x858c92, roughness: 0.36, metalness: 0.5, side: DoubleSide }), dark = new MeshStandardMaterial({ color: 0x3f4448, roughness: 0.5, metalness: 0.4, side: DoubleSide });
const box = (o, w, h, d, x, y, z) => { const m = new Mesh(new BoxGeometry(w, h, d), clear); m.position.set(x, y, z); m.renderOrder = 2; o.add(m); };

const hexShape = (hole) => { const s = new Shape(); for (let i = 0; i < 6; i++) { const a = i * PI / 3, r = 12 / Math.cos(PI / 6); (i ? s.lineTo : s.moveTo).call(s, r * Math.cos(a), r * Math.sin(a)); } s.closePath(); if (hole) { const p = new Path(); p.absarc(0, 0, hole, 0, PI * 2, true); s.holes.push(p); } return s; };
const flat = (hole) => { const g = new ExtrudeGeometry(hexShape(hole), { depth: 5, bevelEnabled: true, bevelSize: 0.7, bevelThickness: 0.7, bevelOffset: -0.7, bevelSegments: 2, curveSegments: 24 }); g.rotateX(-PI / 2); return g; };
const thread = (r, h, n) => { const p = []; for (let i = 0; i <= n; i++) p.push(new Vector2(r, i * h / n), new Vector2(r - 0.75, (i + 0.5) * h / n)); return new LatheGeometry(p.slice(0, -1), 28); };
const G = { m: flat(0), f: flat(4.6), stud: thread(5, 18, 14), bore: thread(4.6, 5.6, 5), cap: new CylinderGeometry(4.2, 4.9, 0.8, 28) };
function insert(male) { const o = new Group(); o.add(new Mesh(male ? G.m : G.f, zinc)); const s = new Mesh(male ? G.stud : G.bore, male ? zinc : dark); if (male) { s.position.y = 5.6; const c = new Mesh(G.cap, zinc); c.position.y = 23.9; o.add(c); } o.add(s); return o; }

function base() { // fondo, bordi, divisori e coperchio aperto con l'etichetta
  const o = new Group(); box(o, W, 2, D, 0, 1, 0);
  for (const x of [-1, 1]) box(o, 2, H, D, x * W / 2, H / 2, 0);
  for (const z of [-1, 1]) box(o, W, H, 2, 0, H / 2, z * D / 2);
  for (const x of [-1, 1]) box(o, 1.6, H - 5, D, x * W / 6, H / 2 - 2, 0);
  for (const z of [-1, 1]) box(o, W, H - 5, 1.6, 0, H / 2 - 2, z * D / 6);
  const lid = new Group(); box(lid, W, D, 2, 0, D / 2, -7); for (const x of [-1, 1]) box(lid, 2, D, 9, x * W / 2, D / 2, -3); box(lid, W, 2, 9, 0, D, -3);
  const map = canvasTexture(700, 400, (g) => {
    g.fillStyle = '#fbfbfa'; g.fillRect(0, 0, 700, 400); g.fillStyle = '#26282b'; g.textAlign = 'center';
    g.font = '600 62px Arial, sans-serif'; g.fillText('SCATOLA KIT', 350, 90); g.font = '34px Arial, sans-serif'; g.fillText('INSERTI MASCHIO – FEMMINA', 350, 190); g.fillText('PER TESTINE', 350, 250);
    g.font = '700 48px Arial, sans-serif'; g.fillStyle = '#d3121c'; g.fillText('ARNO', 285, 330); g.fillStyle = '#26282b'; g.fillText('plast', 420, 330);
  }, 1, 1);
  const l = new Mesh(new PlaneGeometry(168, 96), new MeshStandardMaterial({ map, roughness: 0.8 })); l.position.set(0, D / 2 + 6, -5.6); lid.add(l);
  lid.position.set(0, H, -D / 2); lid.rotation.x = -0.22; o.add(lid); return o;
}
function pieces() { // 54 pezzi, sei per scomparto
  const o = new Group(); let n = 3;
  for (let c = 0; c < 9; c++) for (let i = 0; i < 6; i++) {
    n = (n * 71 + 29) % 1009; const male = [0, 4, 6, 8].includes(c), p = insert(male); p.scale.setScalar(0.92);
    p.position.set((c % 3 - 1) * W / 3 + (i % 3 - 1) * 24, 3 + (i % 2) * 5, (Math.floor(c / 3) - 1) * D / 3 + (i < 3 ? -11 : 11));
    if (male) p.rotation.set(1.15 + n % 7 * 0.07, 0, (n % 13 - 6) * 0.22, 'YXZ'); else p.rotation.set((n % 9 - 4) * 0.07, n % 11, (n % 5 - 2) * 0.09); if (male) p.position.y += 9; o.add(p);
  }
  return o;
}
function big(male, x) { const o = new Group(), p = insert(male); p.scale.setScalar(2.7); p.rotation.set(0.42, 0.4, 0, 'YXZ'); p.position.x = x; o.add(p); o.userData.bend = (k) => { p.scale.setScalar(Math.max(0.02, 2.7 * (1 - k))); o.visible = k < 0.98; }; return o; }

export default function kit() {
  const up = (t, d) => d * (1 - smooth(0, 0.75, t)), k = (t) => smooth(0, 0.6, t), sx = (r) => Math.sign(r.x || 1);
  return {
    parts: [
      { id: 'maschio', obj: big(true, -62), at: [-32, 0], mid: 26, pose: (t) => ({ k: k(t), y: 20 + up(t, 262), z: 0 }) },
      { id: 'femmina', obj: big(false, 62), at: [92, 0], mid: 4, pose: (t) => ({ k: k(t), y: 20 + up(t, 252), z: 0 }) },
      { id: 'inserti', obj: pieces(), at: (r) => [sx(r) * 100, 30], mid: 16, pose: (t) => ({ k: k(t), y: up(t, 70), z: up(t, 34) }) },
      { id: 'scatola', obj: base(), at: (r) => [sx(r) * 118, 40], mid: 20, pose: (t) => ({ k: k(t), y: 0, z: 0 }) },
    ],
    yaw: 0.42, pitch: 0.42, tilt: 0.1, below: 10, above: (t) => 200 - 130 * (1 - smooth(0, 0.6, t)), depth: 100, wide: [165, 160], column: 170,
  };
}
