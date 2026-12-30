// Moschettone Autobloccante: la corda entra da uno dei due fori in basso, passa nell'asola a strozzo, esce dall'altro foro e tirando
// i capi si blocca (i tre passaggi del montaggio a catalogo); poi il gancio prende l'occhiello del telo. Sagoma, alleggerimenti e
// asola ricalcati dal disegno del catalogo (alto 65 mm); la profondita', che cresce verso il basso, e' stimata dalle foto.
import {
  Group, Mesh, MeshStandardMaterial, BufferGeometry, Float32BufferAttribute, ExtrudeGeometry, CylinderGeometry, CircleGeometry, TorusGeometry,
  ShapeGeometry, CatmullRomCurve3, Shape, Path, Vector2, Vector3, DoubleSide,
} from 'three';
import { clamp, smooth, canvasTexture, cordMaterial } from './comune.js';

const S = 2.45, U = 18.55, R = 3.7; // scala della scena, punti del disegno per mm, raggio della corda
const nylon = new MeshStandardMaterial({ color: 0x4a4d51, roughness: 0.55, side: DoubleSide });
const mm = ([x, y]) => new Vector3((x - 318) / U, (697 - y) / U, 0);
const loop = (list, n) => new CatmullRomCurve3(list.map(mm), true, 'centripetal').getPoints(n).slice(0, -1).map((p) => new Vector2(p.x, p.y));
const deep = (y) => 7.9 - 0.112 * y; // mezza profondita': 11,5 mm in basso, 4,3 in cima

const BODY = [[574, 489], [590, 465], [592, 330], [575, 250], [530, 170], [455, 115], [380, 98], [318, 94], [230, 104], [140, 145], [100, 195], [80, 260], [62, 390], [48, 520], [45, 680],
  [55, 800], [85, 1030], [122, 1240], [145, 1284], [185, 1295], [320, 1297], [455, 1298], [485, 1280], [520, 1225], [565, 1095], [592, 1000], [598, 935], [592, 870], [578, 780], [560, 715],
  [545, 670], [532, 610], [530, 530], [541, 440], [527, 416], [512, 428], [500, 490], [493, 570], [497, 640], [512, 710], [532, 795], [537, 850], [537, 940], [524, 1030], [512, 1030],
  [520, 940], [518, 850], [502, 795], [465, 745], [400, 680], [340, 600], [285, 500], [252, 390], [242, 290], [245, 245], [265, 227], [300, 224], [390, 240], [470, 275], [520, 330], [550, 400], [560, 470]];
const CAVITY = [[155, 437], [205, 445], [225, 475], [235, 515], [275, 600], [330, 685], [400, 755], [450, 820], [463, 880], [460, 960], [452, 1030], [432, 1205], [418, 1217], [320, 1217], [210, 1217], [193, 1205], [150, 1000], [125, 880], [108, 730], [95, 540], [98, 490], [115, 450]];
const POCKETS = [
  [[112, 330], [125, 311], [155, 307], [182, 315], [190, 340], [195, 395], [185, 408], [125, 409], [112, 398]], [[135, 233], [195, 246], [199, 256], [193, 276], [182, 279], [130, 268], [124, 258]],
  [[175, 162], [190, 170], [217, 208], [210, 222], [198, 220], [154, 199], [155, 188]], [[230, 132], [305, 131], [314, 141], [314, 178], [304, 188], [262, 184], [235, 165], [217, 142]],
  [[355, 139], [396, 146], [403, 156], [390, 193], [378, 201], [350, 196], [342, 186], [344, 150]], [[443, 173], [500, 209], [506, 221], [494, 243], [482, 246], [424, 213], [418, 203], [430, 178]],
];

function carve(shape, half, taper) { // estrusione simmetrica in z; con taper la profondita' segue l'altezza e le facce restano piane
  const g = new ExtrudeGeometry(shape, taper ? { depth: 1.84, bevelEnabled: true, bevelThickness: 0.08, bevelSize: 0.3, bevelOffset: -0.3, bevelSegments: 2 } : { depth: 2, bevelEnabled: false });
  g.translate(0, 0, taper ? -0.92 : -1);
  const p = g.attributes.position; for (let i = 0; i < p.count; i++) p.setZ(i, p.getZ(i) * (taper ? deep(p.getY(i)) : half));
  g.computeVertexNormals(); return new Mesh(g, nylon);
}
function body() {
  const o = new Group(), frame = new Shape(loop(BODY, 420));
  for (const h of [CAVITY, ...POCKETS]) frame.holes.push(new Path(loop(h, h === CAVITY ? 120 : 40)));
  const rim = carve(frame, 0, true); o.add(rim);
  for (const h of POCKETS) o.add(carve(new Shape(loop(h, 40)), 2.2));
  const web = new Shape(loop(CAVITY, 120)), key = [], c = mm([218, 735]), a0 = -0.88, a1 = Math.PI + 1.36; // setto con l'asola a strozzo
  for (let i = 0; i <= 40; i++) { const a = a0 + (a1 - a0) * i / 40; key.push(new Vector2(c.x + 5.2 * Math.cos(a), c.y + 5.2 * Math.sin(a))); }
  for (const q of [[235, 890], [250, 960], [262, 1020], [272, 1039], [287, 1043], [302, 1035], [308, 1012], [283, 905]]) { const p = mm(q); key.push(new Vector2(p.x, p.y)); }
  web.holes.push(new Path(key)); o.add(carve(web, 1.1));
  for (const z of [1, -1]) { // i due fori in basso
    const d = new Mesh(new CircleGeometry(R + 0.5, 32), new MeshStandardMaterial({ color: 0x08090a, roughness: 1 })); d.rotation.x = -Math.PI / 2; d.position.set(-0.3, mm([0, 1216]).y + 0.04, z * 5.4); o.add(d);
  }
  const P = rim.geometry.attributes.position, was = P.array.slice(), leaf = []; // linguetta elastica: cede quando entra l'occhiello
  for (let i = 0; i < P.count; i++) {
    const x = was[i * 3] * U + 318, y = 697 - was[i * 3 + 1] * U;
    if (y > 408 && y < 835 && x > (y > 730 ? 510 : 488) && !(y < 496 && x > 546)) leaf.push(i);
  }
  o.userData.bend = (k) => { // k = flessione
    for (const i of leaf) { const h = clamp((was[i * 3 + 1] + 7.5) / 22.6); P.array[i * 3] = was[i * 3] - 5.4 * k * h * h; }
    P.needsUpdate = true;
  };
  return o;
}

// Percorso della corda: largo mentre passa nell'asola, stretto quando si tirano i capi.
const V = (x, y, z) => new Vector3(x, y, z), END = -53;
const LOOSE = [V(-0.3, END, 6.4), V(-0.3, -43, 5.6), V(-0.3, -33, 5.4), V(-0.5, -25, 7), V(-2, -13, 13.2), V(-4.4, -3.5, 10.6), V(-5.4, -1.6, 0), V(-4.4, -3.5, -10.6), V(-2, -13, -13.2), V(-0.5, -25, -7), V(-0.3, -33, -5.4), V(-0.3, -43, -5.6), V(-0.3, END + 5, -6.4)];
const TIGHT = [V(-0.3, END, 6.4), V(-0.3, -43, 5.6), V(-0.3, -33, 5.4), V(-0.4, -28, 5.4), V(-0.8, -22, 5.5), V(-1.8, -15.2, 4.4), V(-2.3, -12.4, 0), V(-1.8, -15.2, -4.4), V(-0.8, -22, -5.5), V(-0.4, -28, -5.4), V(-0.3, -33, -5.4), V(-0.3, -43, -5.6), V(-0.3, END + 5, -6.4)];
function cord() {
  const N = 190, M = 18, o = new Group(), g = new BufferGeometry(), idx = [], P = new Float32Array((N + 1) * (M + 1) * 3), Q = new Float32Array((N + 1) * (M + 1) * 3), W = new Float32Array((N + 1) * (M + 1) * 2);
  for (let i = 0; i < N; i++) for (let j = 0; j < M; j++) { const a = i * (M + 1) + j, b = a + M + 1; idx.push(a, b, a + 1, b, b + 1, a + 1); }
  g.setAttribute('position', new Float32BufferAttribute(P, 3)); g.setAttribute('normal', new Float32BufferAttribute(Q, 3)); g.setAttribute('uv', new Float32BufferAttribute(W, 2)); g.setIndex(idx);
  const m = new Mesh(g, cordMaterial(1, 2)); m.frustumCulled = false; o.add(m);
  const caps = [0, 1].map(() => { const c = new Mesh(new CylinderGeometry(R, R, 0.3, 24), new MeshStandardMaterial({ color: 0x2a2b2e, roughness: 0.9 })); o.add(c); return c; });
  const up = V(0, 1, 0), p = V(), T = V(), A = V(), B = V(), n = V();
  o.userData.bend = (k) => { // 0-0,72: la corda avanza; poi si tira
    const pull = smooth(0.72, 1, k), run = clamp(k / 0.72), way = new CatmullRomCurve3(LOOSE.map((q, i) => q.clone().lerp(TIGHT[i], pull)), false, 'centripetal');
    way.arcLengthDivisions = 260;
    const L = way.getLength(), from = 15 / L, head = from + (1 - from) * run * run * (3 - 2 * run), at = g.attributes; // all'inizio la punta e' sotto il foro
    for (let i = 0; i <= N; i++) {
      const u = head * i / N; way.getPointAt(u, p); way.getTangentAt(u, T);
      A.set(1, 0, 0).addScaledVector(T, -T.x).normalize(); B.crossVectors(T, A);
      const thin = 1 - 0.42 * pull * Math.exp(-p.z * p.z / 9) * (p.y > -20 ? 1 : 0); // strozzata nell'asola
      for (let j = 0; j <= M; j++) {
        const a = j / M * Math.PI * 2, q = i * (M + 1) + j; n.copy(A).multiplyScalar(Math.cos(a)).addScaledVector(B, Math.sin(a));
        at.normal.setXYZ(q, n.x, n.y, n.z); at.uv.setXY(q, (u - head) * L / 9.8, j / M);
        at.position.setXYZ(q, p.x + A.x * Math.cos(a) * R * thin + B.x * Math.sin(a) * R, p.y + A.y * Math.cos(a) * R * thin + B.y * Math.sin(a) * R, p.z + A.z * Math.cos(a) * R * thin + B.z * Math.sin(a) * R);
      }
      if (i === 0 || i === N) { const c = caps[i ? 1 : 0]; c.position.copy(p); c.quaternion.setFromUnitVectors(up, T); }
    }
    for (const a of Object.values(at)) a.needsUpdate = true;
  };
  return o;
}

function sheet() { // angolo del telo con l'occhiello: scorre lungo il gancio, dalla punta alla cima
  const o = new Group(), tab = new Group(), s = new Shape(), w = 27;
  s.moveTo(-3, -11.5); s.quadraticCurveTo(0, -13.5, 3, -11.5); s.lineTo(w, 13); s.lineTo(w, 23); s.lineTo(-w, 23); s.lineTo(-w, 13); s.closePath();
  const h = new Path(); h.absarc(0, 0, 7, 0, Math.PI * 2, true); s.holes.push(h);
  const map = canvasTexture(64, 64, (c) => { c.fillStyle = '#8ba3b6'; c.fillRect(0, 0, 64, 64); for (let i = 0; i < 4; i++) for (let j = 0; j < 4; j++) { c.fillStyle = (i + j) % 2 ? '#a9bccb' : '#99afc0'; c.fillRect(i * 16 + 1, j * 16 + 1, 14, 14); } }, 0.16, 0.16);
  const cloth = new Mesh(new ShapeGeometry(s, 40), new MeshStandardMaterial({ map, roughness: 0.45, side: DoubleSide }));
  const ring = new Mesh(new TorusGeometry(8.2, 1.7, 14, 56), new MeshStandardMaterial({ color: 0xdfe1e4, roughness: 0.3, metalness: 0.8 })); ring.scale.z = 0.62;
  tab.rotation.y = 0.82; tab.add(cloth, ring); o.add(tab);
  const way = new CatmullRomCurve3([[900, 690], [770, 610], [640, 540], [576, 440], [560, 330], [505, 235], [420, 180], [318, 158]].map(mm), false, 'centripetal');
  const lean = [-1.0, -1.05, -1.25, -1.45, -1.2, -0.8, -0.4, 0];
  o.userData.bend = (k) => {
    const p = way.getPoint(k), f = k * 7, i = Math.min(6, Math.floor(f)); o.position.copy(p); o.rotation.z = lean[i] + (lean[i + 1] - lean[i]) * (f - i);
  };
  return o;
}

export default function moschettone() {
  const wrap = (inner) => { const g = new Group(), hold = new Group(); hold.scale.setScalar(S); hold.add(inner); g.add(hold); g.userData.bend = inner.userData.bend; return g; };
  const hang = (t) => smooth(0.6, 1, t);
  return {
    parts: [
      { id: 'telo', obj: wrap(sheet()), r: 24 * S, mid: 40 * S, pose: (t) => { const k = hang(t); return { k, y: 0, z: 0, mid: (8 + 32 * k) * S, r: (46 - 22 * k) * S }; } }, // l'etichetta segue il telo
      { id: 'moschettone', obj: wrap(body()), r: 14 * S, mid: -12 * S, always: true, pose: (t) => { const k = hang(t); return { k: smooth(0.16, 0.3, k) * (1 - smooth(0.5, 0.62, k)), y: 0, z: 0 }; } },
      { id: 'corda', obj: wrap(cord()), r: 4 * S, mid: -44 * S, always: true, pose: (t) => ({ k: clamp(t / 0.66), y: 0, z: 0 }) },
    ],
    yaw: 0.4, pitch: 0.17, tilt: 0, below: 50 * S, above: 50 * S, depth: 24, wide: [146, 146], column: 118,
  };
}
