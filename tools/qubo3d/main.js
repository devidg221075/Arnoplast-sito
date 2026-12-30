// Copripalo Qubo che si gira e si smonta (scheda prodotto). Sorgente: `npm run build` in questa cartella scrive
// site/static/js/qubo3d.js, che pezzo3d.js carica solo quando il visitatore lo chiede.
import {
  WebGLRenderer, Scene, PerspectiveCamera, PMREMGenerator, DirectionalLight, Group, Mesh, MeshStandardMaterial,
  BufferGeometry, Float32BufferAttribute, LatheGeometry, CylinderGeometry, BoxGeometry, ExtrudeGeometry,
  Shape, Path, Vector2, Vector3, CanvasTexture, RepeatWrapping, SRGBColorSpace, DoubleSide, PCFSoftShadowMap, NeutralToneMapping, Color,
} from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';

// Unità: millimetri. Ingombro del copripalo dal disegno quotato del catalogo (120 x 115 x 160).
// Il resto (viteria, scanalature, spessori) è stimato a occhio da disegno esploso e foto.
const W = 120, D = 115, H = 160, EDGE = 114, P = 2.6;
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const smooth = (a, b, v) => { const t = clamp((v - a) / (b - a)); return t * t * (3 - 2 * t); };

// ---------- materiali
const black = new MeshStandardMaterial({ color: 0x1a1b1d, roughness: 0.48, metalness: 0, side: DoubleSide });
const rubber = new MeshStandardMaterial({ color: 0x1d1e20, roughness: 0.6 });
const zinc = new MeshStandardMaterial({ color: 0xc9ccd0, roughness: 0.3, metalness: 0.95 });
const steel = new MeshStandardMaterial({ color: 0xb4b8bd, roughness: 0.38, metalness: 0.9 });

function canvasTexture(size, draw) {
  const c = document.createElement('canvas'); c.width = c.height = size;
  draw(c.getContext('2d'), size);
  const t = new CanvasTexture(c); t.colorSpace = SRGBColorSpace; t.wrapS = t.wrapT = RepeatWrapping; t.anisotropy = 8;
  return t;
}
let seed = 7; const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
const concrete = new MeshStandardMaterial({ color: 0xb4b2ae, roughness: 0.95, map: canvasTexture(512, (g, s) => {
  g.fillStyle = '#b9b5ab'; g.fillRect(0, 0, s, s);
  for (let i = 0; i < 2600; i++) {
    const r = rnd() * rnd() * 6 + 0.6;
    g.fillStyle = ['#7f7c75', '#a5a197', '#d2cec4', '#45433f'][Math.floor(rnd() * 4)]; g.globalAlpha = 0.25 + rnd() * 0.6;
    g.beginPath(); g.ellipse(rnd() * s, rnd() * s, r, r * (0.6 + rnd() * 0.4), rnd() * 3, 0, 7); g.fill();
  }
}) });

// ---------- copripalo: griglia parametrica (contorno arrotondato x altezza)
function outline(n) { // rettangolo arrotondato, punti a passo costante, con u = posizione sulla faccia (-1..1)
  const r = 24, a = W / 2 - r, b = D / 2 - r, arc = Math.PI * r / 2, L = 4 * a + 4 * b + 4 * arc, pts = [];
  const seg = [ // [lunghezza, punto(t), faccia]
    [2 * b, (t) => [W / 2, -b + t, (-b + t) / (D / 2)]], [arc, (t) => [a + r * Math.cos(t / r), b + r * Math.sin(t / r), null]],
    [2 * a, (t) => [a - t, D / 2, (a - t) / (W / 2)]], [arc, (t) => [-a - r * Math.sin(t / r), b + r * Math.cos(t / r), null]],
    [2 * b, (t) => [-W / 2, b - t, (b - t) / (D / 2)]], [arc, (t) => [-a - r * Math.cos(t / r), -b - r * Math.sin(t / r), null]],
    [2 * a, (t) => [-a + t, -D / 2, (-a + t) / (W / 2)]], [arc, (t) => [a + r * Math.sin(t / r), -b - r * Math.cos(t / r), null]],
  ];
  for (let i = 0; i < n; i++) {
    let s = (i / n) * L, k = 0;
    while (s > seg[k][0]) s -= seg[k++][0];
    pts.push(seg[k][1](s));
  }
  return pts;
}
function capGeometry() {
  const N = 720, base = outline(N), rows = [];
  for (let i = 0; i <= 46; i++) rows.push({ y: (EDGE - 1.5) * (i / 46), body: true });
  const dome = 110;
  for (let i = 0; i <= dome; i++) { // calotta: superellisse
    const a = (i / dome) * Math.PI / 2;
    rows.push({ y: EDGE + (H - EDGE) * Math.sin(a) ** (2 / P), k: Math.max(0.004, Math.cos(a) ** (2 / P)) });
  }
  const pos = [], idx = [];
  for (const row of rows) {
    const h = row.y / EDGE, k = row.body ? 0.785 + 0.19 * h : row.k;
    for (const [bx, bz, u] of base) {
      let x = bx * k, z = bz * k, y = row.y;
      if (row.body && u !== null) { // scanalature: larghe in alto, a punta in basso
        const hw = 0.012 + 0.1 * h, dep = 6.2 * smooth(0.02, 1, h);
        let d = 0;
        for (const c of [-0.57, -0.19, 0.19, 0.57]) d = Math.max(d, 1 - smooth(hw * 0.72, hw, Math.abs(u - c)));
        const len = Math.abs(bx) === W / 2 ? [Math.sign(bx), 0] : [0, Math.sign(bz)];
        x -= len[0] * d * dep; z -= len[1] * d * dep;
      }
      if (!row.body) { // sedi a croce dei fili e foro centrale
        const floor = 154.6, w = 5.2, r = Math.hypot(x, z);
        const ch = (q) => floor + 9 * smooth(w * 0.72, w * 1.35, Math.abs(q));
        y = Math.min(y, ch(x), ch(z));
        if (r < 15) y = Math.min(y, floor + 6 * smooth(12.5, 15, r));
        if (r < 6.8) y -= 14 * (1 - smooth(6, 6.8, r));
      }
      pos.push(x, y, z);
    }
  }
  for (let j = 0; j < rows.length - 1; j++) for (let i = 0; i < N; i++) {
    const a = j * N + i, b = j * N + (i + 1) % N;
    idx.push(a, a + N, b, b, a + N, b + N);
  }
  const g = new BufferGeometry();
  g.setAttribute('position', new Float32BufferAttribute(pos, 3)); g.setIndex(idx); g.computeVertexNormals();
  return g;
}

// ---------- viteria
const v2 = (a) => a.map(([x, y]) => new Vector2(x, y));
function washer() {
  return new LatheGeometry(v2([[6.6, 0], [21, 0], [22.6, 0.6], [23.4, 2], [23.4, 4], [22.6, 5.4], [21, 6], [8, 6], [6.6, 5], [6.6, 0]]), 72);
}
function hex(af, h, hole = 0) {
  const s = new Shape(), R = af / Math.sqrt(3);
  for (let i = 0; i < 6; i++) s[i ? 'lineTo' : 'moveTo'](R * Math.cos(i * Math.PI / 3), R * Math.sin(i * Math.PI / 3));
  s.closePath();
  if (hole) { const p = new Path(); p.absarc(0, 0, hole, 0, Math.PI * 2, true); s.holes.push(p); }
  const g = new ExtrudeGeometry(s, { depth: h - 1.4, bevelEnabled: true, bevelSize: 0.8, bevelThickness: 0.7, bevelOffset: -0.8, bevelSegments: 2, curveSegments: 32 });
  g.rotateX(-Math.PI / 2); g.translate(0, 0.7, 0); return g;
}
function bolt() {
  const g = new Group(), prof = [[0, -40], [4.6, -40], [5.6, -38.6]];
  for (let y = -38; y < -1; y += 1.6) prof.push([5.9, y], [5, y + 0.8]);
  prof.push([5.9, 0]);
  g.add(new Mesh(new LatheGeometry(v2(prof), 40), zinc), new Mesh(hex(18, 8), zinc));
  const c = new Mesh(new CylinderGeometry(7, 7.6, 0.8, 40), zinc); c.position.y = 8.1; g.add(c);
  return g;
}
function plate() {
  const s = new Shape(), a = 16, k = 4.5;
  [[-a + k, -a], [a - k, -a], [a, -a + k], [a, a - k], [a - k, a], [-a + k, a], [-a, a - k], [-a, -a + k]].forEach(([x, y], i) => s[i ? 'lineTo' : 'moveTo'](x, y));
  s.closePath(); const p = new Path(); p.absarc(0, 0, 6.6, 0, 7, true); s.holes.push(p);
  const g = new ExtrudeGeometry(s, { depth: 2.2, bevelEnabled: true, bevelSize: 0.4, bevelThickness: 0.4, bevelOffset: -0.4, bevelSegments: 2, curveSegments: 32 });
  g.rotateX(-Math.PI / 2); g.translate(0, 0.4, 0);
  const o = new Group(); o.add(new Mesh(g, zinc));
  for (const [x, z] of [[14.8, 6], [-14.8, -6]]) { const t = new Mesh(new BoxGeometry(2.4, 5, 10), zinc); t.position.set(x, -1.6, z); o.add(t); }
  return o;
}
function insert() {
  const s = new Shape(), a = 17;
  s.moveTo(-a, -a); s.lineTo(a, -a); s.lineTo(a, a); s.lineTo(-a, a); s.closePath();
  for (const [x, y, r] of [[0, 0, 6], [11.5, 11.5, 2], [-11.5, 11.5, 2], [11.5, -11.5, 2], [-11.5, -11.5, 2]]) { const p = new Path(); p.absarc(x, y, r, 0, 7, true); s.holes.push(p); }
  const g = new ExtrudeGeometry(s, { depth: 2, bevelEnabled: false, curveSegments: 24 }); g.rotateX(-Math.PI / 2);
  const o = new Group(); o.add(new Mesh(g, zinc)); const n = new Mesh(hex(19, 9, 6), zinc); n.position.y = 2; o.add(n); return o;
}
// filo: tubo dritto quando è smontato, gira attorno alla vite quando è montato
function wire(len) {
  const g = new CylinderGeometry(2.4, 2.4, len, 14, 120); g.rotateZ(Math.PI / 2);
  const m = new Mesh(g, steel), z0 = g.attributes.position.array.slice();
  m.userData.bend = (k) => {
    const p = g.attributes.position;
    for (let i = 0; i < p.count; i++) p.array[i * 3 + 2] = z0[i * 3 + 2] + 8.6 * k * Math.exp(-((z0[i * 3] / 13) ** 2));
    p.needsUpdate = true;
  };
  return m;
}
function net() { // fili veri (prisma sottile), così la maglia resta nitida anche da lontano
  const w = 270, d = 150, step = 7, n = 64, r = 0.62, p0 = [], idx = [], off = [[0, r], [r * 0.87, -r / 2], [-r * 0.87, -r / 2]];
  const strand = (at) => {
    const s0 = p0.length / 3;
    for (let i = 0; i <= n; i++) for (const o of off) p0.push(...at(i / n, o));
    for (let i = 0; i < n; i++) for (let k = 0; k < 3; k++) {
      const q = s0 + i * 3 + k, e = s0 + i * 3 + (k + 1) % 3; idx.push(q, e, q + 3, e, e + 3, q + 3);
    }
  };
  for (let x = -w / 2; x <= w / 2; x += step) strand((t, [a, b]) => [x + a, b, (t - 0.5) * d]);
  for (let z = -d / 2; z <= d / 2; z += step) strand((t, [a, b]) => [(t - 0.5) * w, b, z + a]);
  const g = new BufferGeometry(), pos = new Float32BufferAttribute(p0, 3);
  g.setAttribute('position', pos); g.setIndex(idx); g.computeVertexNormals();
  const m = new Mesh(g, new MeshStandardMaterial({ color: 0x3b4043, roughness: 0.8, side: DoubleSide }));
  m.frustumCulled = false;
  m.userData.bend = (k) => { // ondulata da sola, tesa tra le due rondelle quando è montata
    for (let i = 0; i < pos.count; i++) {
      const x = p0[i * 3], z = p0[i * 3 + 2];
      pos.array[i * 3 + 1] = p0[i * 3 + 1] + (1 - k) * 9 * Math.sin(x / 34) - k * 0.00055 * Math.max(0, Math.hypot(x, z) - 24) ** 2;
    }
    pos.needsUpdate = true;
  };
  return m;
}

// ---------- scena
function start(root, txt) {
  const stage = root.querySelector('.q3-stage'), canvas = stage.querySelector('canvas'), labels = stage.querySelector('.q3-labels');
  const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true });
  renderer.toneMapping = NeutralToneMapping; renderer.toneMappingExposure = 1.05;
  renderer.shadowMap.enabled = true; renderer.shadowMap.type = PCFSoftShadowMap;
  const scene = new Scene(), camera = new PerspectiveCamera(24, 1, 100, 8000);
  const pm = new PMREMGenerator(renderer), room = new RoomEnvironment();
  scene.environment = pm.fromScene(room, 0.03).texture; scene.environmentIntensity = 0.85; pm.dispose();
  const sun = new DirectionalLight(0xffffff, 2.4); sun.position.set(-420, 760, 520); sun.castShadow = true;
  sun.shadow.mapSize.set(2048, 2048); sun.shadow.radius = 4; sun.shadow.bias = -0.0006; sun.shadow.normalBias = 0.6;
  Object.assign(sun.shadow.camera, { left: -260, right: 260, top: 420, bottom: -420, near: 100, far: 2200 }); scene.add(sun, sun.target);

  const pole = new Mesh(new BoxGeometry(80, 150, 75), concrete), cap = new Group();
  cap.add(new Mesh(capGeometry(), black));
  const dot = new Mesh(new CylinderGeometry(2.6, 2.6, 0.5, 24), concrete); // foro laterale visibile in foto
  dot.rotation.x = Math.PI / 2; dot.position.set(0, 13, D / 2 * (0.785 + 0.19 * 13 / EDGE) + 0.02); cap.add(dot);
  const w1 = wire(330), w2 = wire(330); w2.rotation.y = Math.PI / 2;
  // id, oggetto, quota da montato, spostamento da smontato, raggio per l'etichetta, [inizio, fine] del montaggio
  const parts = [
    ['palo', pole, 40, -205, 58, 0, 0.2], ['copripalo', cap, 0, 0, 78, 0, 0.2], ['inserto', insert(), 138, -172, 26, 0, 0.14],
    ['colmo', w1, 157.2, 46, 60, 0.16, 0.36], ['rondella1', new Mesh(washer(), rubber), 160, 80, 28, 0.28, 0.48], ['rete', net(), 166.6, 112, 118, 0.4, 0.6],
    ['rondella2', new Mesh(washer(), rubber), 167.2, 146, 28, 0.52, 0.72], ['trasversale', w2, 175.8, 174, 60, 0.64, 0.82], ['piastrina', plate(), 178.4, 200, 22, 0.74, 0.9],
    ['vite', bolt(), 181.4, 252, 14, 0.82, 1],
  ].map(([id, obj, y, off, r, a, b]) => {
    scene.add(obj);
    const mats = [];
    obj.traverse((o) => { if (o.isMesh) { o.castShadow = o.receiveShadow = true; o.material = o.material.clone(); mats.push(o.material); } });
    const btn = root.querySelector(`[data-part="${id}"]`), lab = document.createElement('span');
    lab.className = 'q3-label'; lab.innerHTML = `<b>${btn.dataset.n}</b><i>${btn.dataset.short || btn.querySelector('span').textContent}</i>`; labels.append(lab);
    return { id, obj, y, off, r, a, b, mats, btn, lab };
  });

  const still = matchMedia('(prefers-reduced-motion: reduce)');
  const slider = root.querySelector('input[type=range]'), play = root.querySelector('.q3-play');
  let t = 1, yaw = 0.72, pitch = 0.36, picked = null, queued = false, anim = 0, width = 0, height = 0;
  const v = new Vector3(), right = new Vector3();

  function draw() {
    queued = false;
    let lo = 1e9, hi = -1e9;
    for (const p of parts) {
      const k = smooth(p.a, p.b, t); p.k = k; p.obj.position.y = p.y + p.off * (1 - k);
      p.obj.userData.bend?.(k);
      lo = Math.min(lo, p.obj.position.y); hi = Math.max(hi, p.obj.position.y);
    }
    lo = parts[0].obj.position.y - 75; hi += 14;
    // inquadratura: segue l'altezza del gruppo, senza tagliare i fili in larghezza
    const tan = Math.tan(camera.fov * Math.PI / 360), mid = (lo + hi) / 2, half = (hi - lo) / 2 * Math.cos(pitch) + 62 * Math.sin(pitch) + 22;
    const wide = width > 620 ? 175 : 152, dist = Math.max(half / tan, wide / (tan * camera.aspect)) + 90;
    camera.position.set(Math.sin(yaw) * Math.cos(pitch) * dist, mid + Math.sin(pitch) * dist, Math.cos(yaw) * Math.cos(pitch) * dist);
    camera.lookAt(0, mid, 0); camera.updateMatrixWorld();
    sun.position.set(-420, mid + 700, 520); sun.target.position.set(0, mid, 0); sun.target.updateMatrixWorld();
    renderer.render(scene, camera);
    right.setFromMatrixColumn(camera.matrixWorld, 0);
    for (const p of parts) {
      const mid2 = p.id === 'copripalo' ? 70 : p.id === 'vite' ? 4 : 0, side = p.id === 'inserto' ? 26 : p.r;
      v.set(0, p.obj.position.y + mid2, 0).addScaledVector(right, side).project(camera);
      const open = p.id === 'copripalo' ? 1 : 1 - smooth(0, 0.55, p.k);
      const px = (v.x + 1) / 2 * width;
      let lx = px; // su schermi larghi: nomi in colonna, con una linea fino al pezzo
      if (width > 560) { v.set(0, p.obj.position.y + mid2, 0).addScaledVector(right, 150).project(camera); lx = Math.max(px, (v.x + 1) / 2 * width); }
      p.lab.style.setProperty('--len', `${Math.max(0, lx - px - 4).toFixed(1)}px`);
      p.lab.style.transform = `translate(${lx.toFixed(1)}px,${((1 - v.y) / 2 * height).toFixed(1)}px) translateY(-50%)`;
      p.lab.style.opacity = picked === p ? 1 : open * (t > 0.97 ? 0 : 1);
      p.lab.classList.toggle('on', picked === p);
    }
  }
  const ask = () => { if (!queued) { queued = true; requestAnimationFrame(draw); } };
  let goal = 0;
  const next = () => (anim ? 1 - goal : t > 0.5 ? 0 : 1); // cosa fa il pulsante adesso
  function set(x) {
    t = clamp(x); slider.value = Math.round(t * 100);
    slider.setAttribute('aria-valuetext', t > 0.98 ? txt.mounted : t < 0.02 ? txt.unmounted : `${Math.round(t * 100)}%`);
    play.textContent = next() ? txt.mount : txt.unmount; ask();
  }
  function go(to, ms = 3800) {
    cancelAnimationFrame(anim); anim = 0; goal = to;
    if (still.matches) return set(to);
    const from = t, t0 = performance.now(), dur = Math.max(400, ms * Math.abs(to - from));
    const step = (now) => {
      const q = clamp((now - t0) / dur); anim = q < 1 ? requestAnimationFrame(step) : 0;
      set(from + (to - from) * q);
    };
    anim = requestAnimationFrame(step);
  }
  play.addEventListener('click', () => go(next()));
  slider.addEventListener('input', () => { cancelAnimationFrame(anim); anim = 0; set(slider.value / 100); });

  function pick(p) {
    picked = picked === p ? null : p;
    for (const q of parts) { q.btn.setAttribute('aria-pressed', q === picked); for (const m of q.mats) { m.emissive = new Color(q === picked ? 0xe30613 : 0); m.emissiveIntensity = 0.55; } }
    if (picked && t > 0.5 && !['palo', 'copripalo'].includes(picked.id)) go(0); else ask();
  }
  parts.forEach((p) => p.btn.addEventListener('click', () => pick(p)));

  // rotazione: trascinamento; in verticale il dito scorre la pagina
  let drag = null;
  canvas.addEventListener('pointerdown', (e) => { drag = [e.clientX, e.clientY]; canvas.setPointerCapture(e.pointerId); });
  canvas.addEventListener('pointermove', (e) => {
    if (!drag) return;
    yaw -= (e.clientX - drag[0]) * 0.009; if (e.pointerType === 'mouse') pitch = clamp(pitch + (e.clientY - drag[1]) * 0.006, 0.02, 1.3);
    drag = [e.clientX, e.clientY]; ask();
  });
  for (const n of ['pointerup', 'pointercancel']) canvas.addEventListener(n, () => { drag = null; });
  canvas.addEventListener('keydown', (e) => {
    const k = { ArrowLeft: [-0.15, 0], ArrowRight: [0.15, 0], ArrowUp: [0, 0.1], ArrowDown: [0, -0.1] }[e.key];
    if (k) { e.preventDefault(); yaw += k[0]; pitch = clamp(pitch + k[1], 0.02, 1.3); ask(); }
  });
  new ResizeObserver(() => {
    width = stage.clientWidth; height = stage.clientHeight; camera.aspect = width / height; camera.updateProjectionMatrix();
    renderer.setPixelRatio(Math.min(devicePixelRatio, 2)); renderer.setSize(width, height, false); ask();
  }).observe(stage);
  set(0);
  return { set, go, view: (y, p) => { yaw = y; pitch = p; ask(); } };
}

window.arnoQubo3d = start;
