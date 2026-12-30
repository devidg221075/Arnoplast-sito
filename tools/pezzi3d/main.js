// Pezzi che si girano e si smontano nelle schede prodotto: scena, comandi ed etichette comuni a tutti i modelli.
// `npm run build` in questa cartella scrive site/static/js/modelli3d.js (il motore) e modelli3d/<nome>.js (i pezzi), che pezzo3d.js carica
// solo quando il visitatore lo chiede.
import {
  WebGLRenderer, Scene, PerspectiveCamera, PMREMGenerator, DirectionalLight, Vector3, PCFSoftShadowMap, NeutralToneMapping, Color,
} from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { clamp, smooth } from './comune.js';

// ---------- scena
function start(build, root, txt) {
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

  const model = build(), parts = model.parts;
  for (const p of parts) {
    scene.add(p.obj); p.mats = [];
    p.obj.traverse((o) => { if (o.isMesh) { o.castShadow = o.receiveShadow = true; o.material = o.material.clone(); p.mats.push(o.material); } });
    p.btn = root.querySelector(`[data-part="${p.id}"]`);
    if (!p.btn) continue; // testata di categoria: solo il pezzo, senza elenco ne' etichette
    p.lab = document.createElement('span');
    p.lab.className = 'q3-label'; p.lab.innerHTML = `<b>${p.btn.dataset.n}</b><i>${p.btn.querySelector('span').textContent}</i>`; labels.append(p.lab);
  }

  const still = matchMedia('(prefers-reduced-motion: reduce)');
  const slider = root.querySelector('input[type=range]'), play = root.querySelector('.q3-play');
  let t = 1, yaw = model.yaw, pitch = model.pitch, picked = null, queued = false, anim = 0, width = 0, height = 0;
  const v = new Vector3(), right = new Vector3();

  function draw() {
    queued = false;
    let lo = 1e9, hi = -1e9;
    for (const p of parts) {
      const o = p.pose(t); p.k = o.k; p.mid = o.mid ?? p.mid; p.r = o.r ?? p.r; p.obj.position.set(0, o.y, o.z);
      p.obj.userData.bend?.(o.k);
      lo = Math.min(lo, p.obj.position.y); hi = Math.max(hi, p.obj.position.y);
    }
    lo -= model.below; hi += typeof model.above === 'function' ? model.above(t) : model.above; // una funzione se in mezzo al movimento serve piu' spazio in alto
    const pitch2 = clamp(pitch + model.tilt * smooth(0.5, 1, t), 0.02, 1.3);
    // inquadratura: segue l'altezza del gruppo, senza tagliare i fili in larghezza
    const tan = Math.tan(camera.fov * Math.PI / 360), mid = (lo + hi) / 2, half = (hi - lo) / 2 * Math.cos(pitch2) + model.depth * Math.sin(pitch2) + 22;
    const wide = model.wide[width > 620 ? 0 : 1], dist = Math.max(half / tan, wide / (tan * camera.aspect)) + 90;
    camera.position.set(Math.sin(yaw) * Math.cos(pitch2) * dist, mid + Math.sin(pitch2) * dist, Math.cos(yaw) * Math.cos(pitch2) * dist);
    camera.lookAt(0, mid, 0); camera.updateMatrixWorld();
    sun.position.set(-420, mid + 700, 520); sun.target.position.set(0, mid, 0); sun.target.updateMatrixWorld();
    renderer.render(scene, camera);
    right.setFromMatrixColumn(camera.matrixWorld, 0);
    for (const p of parts) {
      if (!p.lab) continue;
      const at = p.obj.position;
      const spot = typeof p.at === 'function' ? p.at(right) : p.at; // una funzione se il punto dipende da come e' girato il modello
      if (spot) v.set(spot[0], at.y + p.mid, at.z + spot[1]); else v.set(0, at.y + p.mid, at.z).addScaledVector(right, p.r); // at: punto preciso del pezzo (x, z)
      v.project(camera);
      const open = p.always ? 1 : 1 - smooth(0, 0.55, p.k);
      const px = (v.x + 1) / 2 * width, py = (1 - v.y) / 2 * height;
      let lx = px; // su schermi larghi: nomi in colonna, con una linea fino al pezzo
      if (width > 560) { v.set(0, at.y + p.mid, at.z).addScaledVector(right, model.column).project(camera); lx = Math.max(px, (v.x + 1) / 2 * width); }
      p.lab.style.setProperty('--len', `${Math.max(0, lx - px - 4).toFixed(1)}px`);
      p.lab.style.transform = `translate(${lx.toFixed(1)}px,${py.toFixed(1)}px) translateY(-50%)`;
      p.lab.style.opacity = picked === p ? 1 : open * (t > 0.97 ? 0 : 1);
      p.lab.classList.toggle('on', picked === p);
    }
  }
  const ask = () => { if (!queued) { queued = true; requestAnimationFrame(draw); } };
  let goal = 0;
  const next = () => (anim ? 1 - goal : t > 0.5 ? 0 : 1); // cosa fa il pulsante adesso
  function set(x) {
    t = clamp(x);
    if (slider) slider.value = Math.round(t * 100);
    slider?.setAttribute('aria-valuetext', t > 0.98 ? txt.mounted : t < 0.02 ? txt.unmounted : `${Math.round(t * 100)}%`);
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
  function intro() { // testata: si apre, fa un giro e si richiude, in meno di 5 secondi
    if (still.matches) return;
    const t0 = performance.now(), y0 = yaw;
    goal = 1;
    const step = (now) => {
      const s = (now - t0) / 1000;
      anim = s < 4.7 ? requestAnimationFrame(step) : 0;
      const w = smooth(0.2, 4.7, s); yaw = y0 - (model.swing ? model.swing * Math.sin(Math.PI * w) : 2 * Math.PI * w); // swing: va e torna, per i pezzi piatti che di taglio sparirebbero
      set(1 - smooth(0.2, 2, s) + smooth(2.7, 4.6, s));
    };
    cancelAnimationFrame(anim); anim = requestAnimationFrame(step);
  }
  play.addEventListener('click', () => go(next()));
  slider?.addEventListener('input', () => { cancelAnimationFrame(anim); anim = 0; set(slider.value / 100); });

  function pick(p) {
    picked = picked === p ? null : p;
    for (const q of parts) { q.btn.setAttribute('aria-pressed', q === picked); for (const m of q.mats) { m.emissive = new Color(q === picked ? 0xe30613 : 0); m.emissiveIntensity = 0.55; } }
    if (picked && t > 0.5 && !picked.stay) go(0); else ask();
  }
  parts.forEach((p) => p.btn?.addEventListener('click', () => pick(p)));

  // rotazione: trascinamento; in verticale il dito scorre la pagina
  let drag = null;
  canvas.addEventListener('pointerdown', (e) => {
    if (!slider && anim) go(1); drag = [e.clientX, e.clientY]; canvas.setPointerCapture(e.pointerId); });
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
  return { set, go, intro, view: (y, p) => { yaw = y; pitch = p; ask(); } };
}

window.arno3d = (id, root, txt) => start(window.arno3dModels[id], root, txt); // i modelli si registrano da soli: modelli3d/<nome>.js
