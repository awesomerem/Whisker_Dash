/* Whisker Dash — small site-wide behaviours: tabs, countdowns, confirms, skin thumbnails, copy/print. */
(function () {
  'use strict';

  // ---- board tabs: <div class="boardset"> with [data-set="league:paid"] / [data-set="metric:score"] and [data-panel="paid-score"]
  document.querySelectorAll('.boardset').forEach(function (set) {
    var state = { league: set.dataset.league || 'paid', metric: set.dataset.metric || 'score' };
    function render() {
      set.querySelectorAll('[data-set]').forEach(function (b) {
        var p = b.dataset.set.split(':');
        b.classList.toggle('on', state[p[0]] === p[1]);
      });
      set.querySelectorAll('[data-panel]').forEach(function (el) { el.hidden = el.dataset.panel !== state.league + '-' + state.metric; });
    }
    set.querySelectorAll('[data-set]').forEach(function (b) {
      b.addEventListener('click', function () { var p = b.dataset.set.split(':'); state[p[0]] = p[1]; render(); });
    });
    render();
  });

  // ---- live countdowns: <span data-countdown data-expires="unix" data-now="server unix">
  var counters = document.querySelectorAll('[data-countdown]');
  if (counters.length) {
    var t0 = performance.now();
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var tick = function () {
      var elapsed = (performance.now() - t0) / 1000;
      counters.forEach(function (el) {
        var left = Math.floor(parseFloat(el.dataset.expires) - (parseFloat(el.dataset.now) + elapsed));
        if (left <= 0) { el.textContent = 'expired'; return; }
        var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
        el.textContent = (d ? d + 'd ' : '') + pad(h) + 'h ' + pad(m) + 'm ' + pad(s) + 's';
        var hrs = el.parentElement && el.parentElement.querySelector('[data-hours]');
        if (hrs) hrs.textContent = Math.ceil(left / 3600).toLocaleString();
      });
    };
    tick(); setInterval(tick, 1000);
  }

  // ---- confirm on destructive forms
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!window.confirm(f.dataset.confirm)) e.preventDefault(); });
  });
  document.querySelectorAll('button[data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) { if (!window.confirm(b.dataset.confirm)) e.preventDefault(); });
  });

  // ---- skin thumbnails: <canvas class="skin-thumb" data-skin='{"body":"#..",...}'>
  document.querySelectorAll('canvas.skin-thumb').forEach(function (cv) {
    try {
      var skin = JSON.parse(cv.dataset.skin), ctx = cv.getContext('2d');
      var scale = parseFloat(cv.dataset.scale || '1.7');
      ctx.clearRect(0, 0, cv.width, cv.height);
      window.WDCat.draw(ctx, skin, { x: cv.width / 2 - 28 * scale, y: cv.height - 12, time: 0.4, t: 0.5, scale: scale, running: false });
    } catch (e) { /* ignore */ }
  });

  // ---- copy / print helpers
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.querySelector(b.dataset.copy);
      if (el && navigator.clipboard) navigator.clipboard.writeText(el.innerText || el.value).then(function () { b.textContent = 'Copied ✓'; });
    });
  });
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });
  document.querySelectorAll('[data-download]').forEach(function (b) {
    b.addEventListener('click', function () {
      var el = document.querySelector(b.dataset.download);
      var blob = new Blob([el.innerText.trim().split(/\s+/).join('\n') + '\n'], { type: 'text/csv' });
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = b.dataset.filename || 'cards.csv'; a.click();
    });
  });

  // ---- auto-dismiss flash messages
  document.querySelectorAll('.flash[data-auto]').forEach(function (el) { setTimeout(function () { el.style.opacity = '0'; setTimeout(function () { el.remove(); }, 400); }, 7000); });
})();
