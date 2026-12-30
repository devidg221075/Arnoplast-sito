// Testata di categoria: a pagina caricata scarica il modello, che si apre, gira e si richiude una volta sola; poi si gira a mano.
// Con movimento ridotto o risparmio dati il modello arriva solo se si tocca l'immagine. Se qualcosa manca, resta l'immagine.
(function () {
  var root = document.querySelector('[data-h3]'), src = document.currentScript.src.replace('hero3d.js', 'modelli3d.js'), busy = false;
  if (!root) return;
  function run(intro) {
    try {
      var d = root.dataset, view = window.arno3d(d.h3, root, { mount: d.mount, unmount: d.unmount });
      view.set(1);
      requestAnimationFrame(function () { requestAnimationFrame(function () { root.classList.add('is-live'); if (intro) view.intro(); }); });
    } catch (e) { root.classList.remove('is-live'); }
  }
  function load(intro) {
    if (busy) return;
    busy = true;
    if (window.arno3d && window.arno3dModels && window.arno3dModels[root.getAttribute('data-h3')]) return run(intro);
    var left = 2;
    [src, src.replace('modelli3d.js', 'modelli3d/' + root.getAttribute('data-h3') + '.js')].forEach(function (u) { // motore e pezzo, in quest'ordine
      var s = document.createElement('script');
      s.src = u; s.async = false; s.onload = function () { if (!--left) run(intro); };
      document.head.appendChild(s);
    });
  }
  var calm = matchMedia('(prefers-reduced-motion: reduce)').matches || (navigator.connection && navigator.connection.saveData);
  if (calm) { root.querySelector('img').addEventListener('click', function () { load(false); }); return; }
  function idle() { (window.requestIdleCallback || setTimeout)(function () { load(true); }); }
  if (document.readyState === 'complete') idle(); else addEventListener('load', idle);
})();
