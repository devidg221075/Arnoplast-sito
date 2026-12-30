// Scheda prodotto con modello 3D: il motore (modelli3d.js) e il pezzo (modelli3d/<nome>.js) si scaricano solo quando si tocca il pulsante.
// Senza JS, senza WebGL o senza rete restano l'immagine ferma e l'elenco dei pezzi.
(function () {
  var root = document.querySelector('[data-q3]'), src = document.currentScript.src.replace('pezzo3d.js', 'modelli3d.js');
  if (!root) return;
  var start = root.querySelector('.q3-start'), msg = root.querySelector('.q3-msg'), label = start.textContent, busy = false;
  function fail() { busy = false; start.disabled = false; start.textContent = label; msg.textContent = root.getAttribute('data-error'); }
  function run() {
    try {
      var d = root.dataset, view = window.arno3d(d.q3, root, { mount: d.mount, unmount: d.unmount, mounted: d.mounted, unmounted: d.unmounted });
      root.classList.add('is-live'); msg.textContent = '';
      root.querySelector('canvas').focus({ preventScroll: true });
      setTimeout(function () { view.go(1); }, 500);
    } catch (e) { root.classList.remove('is-live'); fail(); }
  }
  function load() {
    if (busy || root.classList.contains('is-live')) return;
    busy = true; start.disabled = true; start.textContent = root.getAttribute('data-busy');
    if (window.arno3d && window.arno3dModels && window.arno3dModels[root.getAttribute('data-q3')]) return run();
    var left = 2, list = [src, src.replace('modelli3d.js', 'modelli3d/' + root.getAttribute('data-q3') + '.js')].map(function (u) { // motore e pezzo, in quest'ordine
      var s = document.createElement('script');
      s.src = u; s.async = false;
      s.onload = function () { if (!--left) run(); };
      s.onerror = function () { list.forEach(function (x) { x.remove(); }); left = -1; fail(); };
      return s;
    });
    list.forEach(function (s) { document.head.appendChild(s); });
  }
  start.addEventListener('click', load);
  var jump = document.querySelector('[data-q3-open]');
  if (jump) jump.addEventListener('click', load);
})();
