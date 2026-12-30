// Hero in tappe "dall'impianto al pezzo" (pagina Agricoltura): la scena resta ferma (sticky, tour.css) e lo scorrimento
// passa da una foto all'altra con dissolvenza e lieve avvicinamento; i punti seguono i pezzi nella foto.
// Script classico senza dipendenze (funziona anche da file://). Con prefers-reduced-motion: reduce, o sotto i
// 500 px di altezza, non fa nulla: le tappe sono blocchi uno sotto l'altro. Le foto dopo la prima si caricano dopo l'evento load.
(function () {
  'use strict';
  var root = document.querySelector('[data-tour]');
  if (!root || !window.matchMedia) return;
  var all = function (sel, el) { return [].slice.call((el || root).querySelectorAll(sel)); };
  var stage = root.querySelector('.tour-stage'), dots = all('.tour-dots button');
  var steps = all('.tour-step').map(function (el) {
    return { el: el, ph: el.querySelector('.tour-ph'), pic: el.querySelector('picture'), txt: el.querySelector('.tour-txt'),
      spots: all('.tour-spot', el).map(function (a) { return { el: a, at: a.getAttribute('data-at').split(',').map(Number) }; }) };
  });
  var n = steps.length;
  var on = matchMedia('(prefers-reduced-motion: no-preference) and (min-height: 500px)'), tall = matchMedia('(max-aspect-ratio: 4/5)');
  var clamp = function (v) { return Math.min(1, Math.max(0, v)); };
  var cur = -1, raf = 0;

  function reset() { // movimento ridotto o telefono girato in orizzontale: si torna ai blocchi di tour.css
    cur = -1;
    steps.forEach(function (s) {
      s.txt.inert = false;
      s.ph.removeAttribute('style');
      s.pic.removeAttribute('style');
    });
  }

  function draw() {
    raf = 0;
    if (!on.matches) return reset();
    var r = root.getBoundingClientRect(), w = stage.clientWidth, h = stage.clientHeight;
    var top = parseFloat(getComputedStyle(stage).top) || 0;
    var x = clamp((top - r.top) / (r.height - h)) * (n - 1), now = Math.round(x);
    if (now !== cur) {
      cur = now;
      steps.forEach(function (s, i) { s.el.classList.toggle('is-on', i === cur); s.txt.inert = i !== cur; });
      dots.forEach(function (b, i) { if (i === cur) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current'); });
    }
    var ratio = tall.matches ? 0.5 : 16 / 9, iw = Math.max(w, h * ratio), ih = iw / ratio, k = tall.matches ? 2 : 0;
    steps.forEach(function (s, i) {
      var d = x - i, zoom = 1 + 0.16 * Math.max(0, d) + 0.05 * (1 - Math.min(1, Math.abs(d)));
      s.ph.style.opacity = i ? clamp((d + 0.62) / 0.24) : 1;
      s.ph.style.visibility = d < -0.7 || (d > 0.75 && i < n - 1) ? 'hidden' : 'visible';
      s.pic.style.transform = 'scale(' + zoom.toFixed(4) + ')';
      s.spots.forEach(function (p) {
        var near = i === cur && Math.abs(d) < 0.3;
        p.el.classList.toggle('is-on', near);
        if (!near) return;
        var px = w / 2 + (p.at[k] - 0.5) * iw * zoom, py = h / 2 + (p.at[k + 1] - 0.5) * ih * zoom;
        p.width = p.width || p.el.firstElementChild.offsetWidth + 28;
        // Etichetta a destra del punto; a sinistra se uscirebbe dallo schermo o coprirebbe il punto seguente.
        var crowded = s.spots.some(function (o) {
          var dx = (o.at[k] - p.at[k]) * iw * zoom, dy = (o.at[k + 1] - p.at[k + 1]) * ih * zoom;
          return o !== p && dx > 0 && dx < p.width + 110 && Math.abs(dy) < 32;
        });
        var left = (crowded || px + p.width > w - 12) && px > p.width, tight = !left && px + p.width > w - 12;
        p.el.classList.toggle('is-left', left);
        p.el.firstElementChild.style.cssText = tight ? 'white-space:normal;max-width:' + (w - px - 32) + 'px' : '';
        p.el.style.opacity = clamp((0.3 - Math.abs(d)) / 0.12);
        p.el.style.transform = 'translate(' + px.toFixed(1) + 'px,' + py.toFixed(1) + 'px)';
      });
    });
  }
  function ask() { if (!raf) raf = requestAnimationFrame(draw); }

  function ready() { steps.forEach(function (s) { s.el.classList.add('is-ready'); }); }
  if (document.readyState === 'complete') ready();
  else window.addEventListener('load', ready);

  dots.forEach(function (b, i) {
    b.addEventListener('click', function () {
      var r = root.getBoundingClientRect(), top = parseFloat(getComputedStyle(stage).top) || 0;
      window.scrollTo({ top: window.scrollY + r.top - top + i / (n - 1) * (r.height - stage.clientHeight), behavior: 'smooth' });
    });
  });
  window.addEventListener('scroll', ask, { passive: true });
  window.addEventListener('resize', ask);
  if (on.addEventListener) { on.addEventListener('change', ask); tall.addEventListener('change', ask); }
  draw();
})();
