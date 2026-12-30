// Barretta Sostegno 165: la barretta si appoggia al palo, il cavallotto passa da dietro nelle due asole, i dadi la stringono e i due
// fili entrano dall'alto nei ganci alle estremita' (foto e disegno del catalogo). Sagoma, asole e ganci ricalcati dal disegno quotato
// 163 x 23 x 10 mm; palo, cavallotto, dadi e fili sono proporzionati sulla foto. Il cavallotto non e' incluso nel prodotto.
import {
  Group, Mesh, MeshStandardMaterial, ExtrudeGeometry, CylinderGeometry, TubeGeometry, CatmullRomCurve3, CurvePath, LineCurve3, QuadraticBezierCurve3,
  Shape, Path, Vector3,
} from 'three';
import { clamp, smooth, canvasTexture } from './comune.js';

const S = 1.5, U = 8.816, LEG = 46, BACK = -73, ROD = 3; // scala della scena, punti del disegno per mm; mm: gambe e fondo del cavallotto, raggio del tondino
const mm = (x, y) => new Vector3((x - 578.5) / U, (406 - y) / U, 0);
// Estremita' destra: gola, labbra del gancio, tasca e bordo esterno; la sinistra e' speculare.
const HOOK = [[1145, 311], [1161, 318], [1167, 335], [1167, 368], [1173, 389], [1187, 402], [1203, 406], [1228, 400], [1239, 400], [1245, 408], [1239, 416], [1228, 418], [1227, 430], [1234, 442], [1249, 448], [1264, 442],
  [1271, 430], [1270, 408], [1258, 402], [1253, 390], [1258, 378], [1270, 372], [1271, 353], [1264, 339], [1249, 333], [1234, 339], [1227, 353], [1228, 363], [1239, 365], [1245, 373], [1239, 381], [1227, 382],
  [1213, 376], [1207, 362], [1207, 350], [1219, 319], [1249, 307], [1283, 321], [1297, 355], [1297, 445], [1279, 488], [1237, 505]];

const nylon = new MeshStandardMaterial({ color: 0x3b3d41, roughness: 0.52 });
const zinc = new MeshStandardMaterial({ color: 0xd4d7db, roughness: 0.3, metalness: 0.85 });

function bar() {
  const half = new CatmullRomCurve3(HOOK.map((p) => mm(...p)), false, 'centripetal').getPoints(260), s = new Shape();
  half.forEach((p, i) => (i ? s.lineTo(p.x, p.y) : s.moveTo(p.x, p.y))); half.reverse().forEach((p) => s.lineTo(-p.x, p.y)); s.closePath();
  for (const k of [1, -1]) { const h = new Path(), a = 30.9, b = 51.6, r = 3.5; h.absarc(k * 41.25 + (b - a) / 2, 0, r, -Math.PI / 2, Math.PI / 2, false); h.absarc(k * 41.25 - (b - a) / 2, 0, r, Math.PI / 2, Math.PI * 1.5, false); h.closePath(); s.holes.push(h); }
  const g = new ExtrudeGeometry(s, { depth: 9, bevelEnabled: true, bevelThickness: 0.5, bevelSize: 0.35, bevelOffset: -0.35, bevelSegments: 2, curveSegments: 16 });
  g.translate(0, 0, 0.5); return new Mesh(g, nylon);
}

function post() {
  const s = new Shape(), w = 41, d = 35, r = 5; // spigoli smussati, 82 x 70 mm
  s.moveTo(-w + r, -d); s.lineTo(w - r, -d); s.quadraticCurveTo(w, -d, w, -d + r); s.lineTo(w, d - r); s.quadraticCurveTo(w, d, w - r, d); s.lineTo(-w + r, d); s.quadraticCurveTo(-w, d, -w, d - r); s.lineTo(-w, -d + r); s.quadraticCurveTo(-w, -d, -w + r, -d);
  const map = canvasTexture(256, 256, (c) => { // cemento: grana e pori
    let n = 7; const rnd = () => (n = (n * 16807) % 2147483647) / 2147483647;
    c.fillStyle = '#bdb9b2'; c.fillRect(0, 0, 256, 256);
    for (let i = 0; i < 2600; i++) { const v = 150 + rnd() * 75 | 0; c.fillStyle = `rgba(${v},${v - 4},${v - 11},.4)`; c.fillRect(rnd() * 256, rnd() * 256, 1 + rnd() * 5, 1 + rnd() * 5); }
    for (let i = 0; i < 90; i++) { c.fillStyle = `rgba(70,66,62,${0.25 + rnd() * 0.4})`; c.beginPath(); c.ellipse(rnd() * 256, rnd() * 256, 0.8 + rnd() * 2, 0.8 + rnd() * 1.6, 0, 0, 7); c.fill(); }
  }, 0.0125, 0.0125);
  const g = new ExtrudeGeometry(s, { depth: 128, bevelEnabled: false, curveSegments: 6 });
  g.rotateX(-Math.PI / 2); g.translate(0, -64, -35);
  return new Mesh(g, new MeshStandardMaterial({ map, color: 0xc4c1bc, roughness: 0.95 }));
}

function clevis() { // cavallotto: tondino piegato a U, filettato in punta
  const o = new Group(), way = new CurvePath(), r = 9, v = (x, z) => new Vector3(x, 0, z), F = 22;
  way.add(new LineCurve3(v(-LEG, F), v(-LEG, BACK + r))); way.add(new QuadraticBezierCurve3(v(-LEG, BACK + r), v(-LEG, BACK), v(-LEG + r, BACK)));
  way.add(new LineCurve3(v(-LEG + r, BACK), v(LEG - r, BACK))); way.add(new QuadraticBezierCurve3(v(LEG - r, BACK), v(LEG, BACK), v(LEG, BACK + r))); way.add(new LineCurve3(v(LEG, BACK + r), v(LEG, F)));
  o.add(new Mesh(new TubeGeometry(way, 160, ROD, 18, false), zinc));
  const bump = canvasTexture(8, 32, (c) => { c.fillStyle = '#fff'; c.fillRect(0, 0, 8, 32); c.fillStyle = '#6d7076'; c.fillRect(0, 0, 8, 13); }, 1, 22);
  const thread = new MeshStandardMaterial({ map: bump, roughness: 0.35, metalness: 0.75 });
  for (const x of [LEG, -LEG]) { const m = new Mesh(new CylinderGeometry(ROD + 0.12, ROD + 0.12, 24, 24), thread); m.rotation.x = Math.PI / 2; m.position.set(x, 0, F - 12 + 0.1); o.add(m); }
  return o;
}

function nuts() { // i due dadi girano mentre si avvitano
  const o = new Group(), s = new Shape(), h = new Path(); h.absarc(0, 0, ROD + 0.1, 0, Math.PI * 2, true);
  for (let i = 0; i < 6; i++) { const a = i * Math.PI / 3; s[i ? 'lineTo' : 'moveTo'](6.1 * Math.cos(a), 6.1 * Math.sin(a)); } s.closePath(); s.holes.push(h);
  const g = new ExtrudeGeometry(s, { depth: 4.2, bevelEnabled: true, bevelThickness: 0.4, bevelSize: 0.4, bevelOffset: -0.4, bevelSegments: 1 }); g.translate(0, 0, 10.5);
  const both = [LEG, -LEG].map((x) => { const m = new Mesh(g, zinc); m.position.x = x; o.add(m); return m; });
  o.userData.bend = (k) => { for (const m of both) m.rotation.z = 0.2 + (1 - k) * Math.PI * 5; };
  return o;
}

function wires() { // scendono nella gola, passano tra le labbra e salgono nella tasca
  const o = new Group(), way = new CatmullRomCurve3([[1187, 60], [1187, 330], [1189, 372], [1212, 391], [1243, 390], [1249, 370], [1249, 348]].map((p) => mm(...p)), false, 'centripetal');
  const both = [1, -1].map((k) => { const m = new Mesh(new CylinderGeometry(1.4, 1.4, 170, 16), new MeshStandardMaterial({ color: 0xaeb4bc, roughness: 0.32, metalness: 0.8 })); m.rotation.x = Math.PI / 2; m.userData.k = k; o.add(m); return m; });
  o.userData.bend = (t) => { const p = way.getPoint(clamp(t)); for (const m of both) m.position.set(p.x * m.userData.k, p.y, -5); };
  return o;
}

export default function barretta() {
  const wrap = (inner) => { const g = new Group(), hold = new Group(); hold.scale.setScalar(S); hold.add(inner); g.add(hold); g.userData.bend = inner.userData.bend; return g; };
  const far = (a, b, d) => (t) => { const k = smooth(a, b, t); return { k, y: 0, z: d * S * (1 - k) }; };
  return {
    parts: [
      { id: 'fili', obj: wrap(wires()), at: [76 * S, -20 * S], mid: 30 * S, pose: (t) => { const k = smooth(0.66, 1, t); return { k, y: 0, z: 0, mid: (38 - 31 * k) * S }; } },
      { id: 'barretta', obj: wrap(bar()), at: [60 * S, 9 * S], mid: 8 * S, pose: far(0, 0.3, 38) },
      { id: 'dadi', obj: wrap(nuts()), at: [LEG * S, 15 * S], mid: -3 * S, pose: far(0.42, 0.7, 62) },
      { id: 'cavallotto', obj: wrap(clevis()), at: [48 * S, (BACK + 26) * S], mid: 0, pose: far(0.2, 0.48, -62) },
      { id: 'palo', obj: wrap(post()), at: [41 * S, -30 * S], mid: -56 * S, always: true, pose: () => ({ k: 1, y: 0, z: 0 }) },
    ],
    yaw: 0.6, pitch: 0.34, tilt: 0, below: 64 * S, above: 64 * S, depth: 40 * S, wide: [215, 205], column: 148,
  };
}
