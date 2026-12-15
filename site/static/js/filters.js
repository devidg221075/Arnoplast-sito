/* Filtri della pagina famiglia: materiale (qualsiasi tra quelli scelti) e tipo (idem); tra i due gruppi vale "e".
   Lo stato sta nell'indirizzo (?m=PA,PP&t=spare), cosi' un link filtrato si puo' copiare. Senza JavaScript le schede restano tutte. */
(function () {
  var bar = document.querySelector('[data-pfilter]');
  var grid = document.querySelector('.pgrid');
  if (!bar || !grid) return;
  var cards = Array.prototype.slice.call(grid.children);
  var total = parseInt(bar.getAttribute('data-total'), 10) || cards.length;
  var status = bar.querySelector('[data-status]');
  var reset = bar.querySelector('[data-reset]');
  var chips = Array.prototype.slice.call(bar.querySelectorAll('.pchip'));
  var sel = { m: [], t: [] };

  function read() {
    var q = new URLSearchParams(location.search);
    ['m', 't'].forEach(function (g) {
      var allowed = chips.filter(function (c) { return c.parentNode.getAttribute('data-group') === g; })
        .map(function (c) { return c.getAttribute('data-value'); });
      sel[g] = (q.get(g) || '').split(',').filter(function (v) { return allowed.indexOf(v) >= 0; });
    });
  }
  function write() {
    var q = new URLSearchParams(location.search);
    ['m', 't'].forEach(function (g) { if (sel[g].length) q.set(g, sel[g].join(',')); else q.delete(g); });
    var s = q.toString().replace(/%2C/gi, ',');
    try { history.replaceState(null, '', location.pathname + (s ? '?' + s : '') + location.hash); } catch (e) { /* ignora */ }
  }
  function matches(card, g) {
    if (!sel[g].length) return true;
    var have = (card.getAttribute('data-' + g) || '').split(' ');
    return sel[g].some(function (v) { return have.indexOf(v) >= 0; });
  }
  function apply() {
    var n = 0;
    cards.forEach(function (c) {
      var ok = matches(c, 'm') && matches(c, 't');
      c.hidden = !ok;
      if (ok) n++;
    });
    chips.forEach(function (c) {
      c.setAttribute('aria-pressed', sel[c.parentNode.getAttribute('data-group')].indexOf(c.getAttribute('data-value')) >= 0 ? 'true' : 'false');
    });
    var active = sel.m.length + sel.t.length > 0;
    reset.hidden = !active;
    status.textContent = !active ? '' : n === 0 ? bar.getAttribute('data-none')
      : bar.getAttribute('data-count').replace('{n}', n).replace('{total}', total);
  }
  bar.addEventListener('click', function (e) {
    var chip = e.target.closest ? e.target.closest('.pchip') : null;
    if (chip) {
      var g = chip.parentNode.getAttribute('data-group'), v = chip.getAttribute('data-value'), i = sel[g].indexOf(v);
      if (i >= 0) sel[g].splice(i, 1); else sel[g].push(v);
    } else if (e.target === reset) {
      sel = { m: [], t: [] };
    } else return;
    write(); apply();
  });
  read(); apply();
})();
