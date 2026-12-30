import { MeshStandardMaterial, CanvasTexture, SRGBColorSpace, RepeatWrapping } from 'three';

export const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
export const smooth = (a, b, v) => { const t = clamp((v - a) / (b - a)); return t * t * (3 - 2 * t); };

export function canvasTexture(w, h, paint, rx, ry) {
  const c = document.createElement('canvas'); c.width = w; c.height = h; paint(c.getContext('2d'));
  const t = new CanvasTexture(c); t.wrapS = t.wrapT = RepeatWrapping; t.repeat.set(rx, ry); t.anisotropy = 8; t.colorSpace = SRGBColorSpace; return t;
}
export function cordMaterial(rx, ry) { // corda elastica nera con i segnafili rossi
  const map = canvasTexture(64, 64, (g) => {
    g.fillStyle = '#17181a'; g.fillRect(0, 0, 64, 64); g.lineWidth = 5;
    for (const [c, d] of [['#303236', 1], ['#0b0b0c', -1]]) { g.strokeStyle = c; for (let i = -64; i < 128; i += 16) { g.beginPath(); g.moveTo(i, d > 0 ? 0 : 64); g.lineTo(i + 64, d > 0 ? 64 : 0); g.stroke(); } }
    g.fillStyle = '#d3121c'; g.fillRect(6, 10, 15, 8);
  }, rx, ry);
  return new MeshStandardMaterial({ map, roughness: 0.85 });
}
