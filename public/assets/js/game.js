/* Whisker Dash — game client (rules v2). Runs WDSim at a fixed 120 ticks/s, records every input as [tick, 1|0|2],
   and sends the log to the server, which replays it (with the power-ups it issued) and decides the real score. */
(function () {
  'use strict';
  var stage = document.getElementById('stage');
  if (!stage) return;
  var cfg = JSON.parse(stage.dataset.config);
  var cv = document.getElementById('game'), ctx = cv.getContext('2d');
  var S = window.WDSim, W = S.W, GROUND = S.GROUND, H = cv.height;
  var ui = {
    start: document.getElementById('ov-start'), over: document.getElementById('ov-over'), limit: document.getElementById('ov-limit'),
    score: document.getElementById('hud-score'), time: document.getElementById('hud-time'), speed: document.getElementById('hud-speed'),
    msg: document.getElementById('start-msg'), left: document.getElementById('runs-left'), mute: document.getElementById('mute'),
    combo: document.getElementById('hud-combo'), mult: document.getElementById('hud-mult'), dogs: document.querySelector('#hud-dogs b'),
    puSlow: document.getElementById('pu-slow'), puShield: document.getElementById('pu-shield'), pace: document.getElementById('pace'),
    toast: document.getElementById('toast'), ghostSel: document.getElementById('ghost-sel')
  };
  var ghost = null, gsim = null, ghostInputs = [], gk = 0, toastT = 0, flash = 0, simOpts = {};
  try { if (ui.ghostSel && localStorage.getItem('wd_ghost')) ui.ghostSel.value = localStorage.getItem('wd_ghost'); } catch (e) { /* storage unavailable */ }
  if (ui.ghostSel) ui.ghostSel.addEventListener('change', function () { try { localStorage.setItem('wd_ghost', ui.ghostSel.value); } catch (e) { /* ignore */ } });
  function say(text, color) { ui.toast.textContent = text; ui.toast.style.color = color || '#fff'; ui.toast.classList.add('on'); toastT = 0.9; }

  var state = 'idle';           // idle | loading | running | over
  var sim = null, run = null, inputs = [], pending = [], acc = 0, last = 0, raf = 0, clock = 0, shake = 0;
  var particles = [], bgOff = 0, muted = false, audio = null;
  var best = 0;

  // ---------- sound (tiny, optional) ----------
  function beep(f, d, type, vol) {
    if (muted) return;
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)();
      var o = audio.createOscillator(), g = audio.createGain();
      o.type = type || 'square'; o.frequency.value = f; g.gain.value = vol || 0.04;
      o.connect(g); g.connect(audio.destination); o.start();
      g.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + d); o.stop(audio.currentTime + d);
    } catch (e) { /* no audio */ }
  }
  var sfx = { jump: function () { beep(520, .12, 'square'); }, score: function () { beep(880, .08, 'triangle', .05); }, die: function () { beep(110, .4, 'sawtooth', .06); }, land: function () { },
    dog: function () { beep(300, .1, 'sawtooth', .06); setTimeout(function () { beep(240, .12, 'sawtooth', .06); }, 120); }, near: function () { beep(1200, .06, 'triangle', .05); },
    slow: function () { beep(180, .5, 'sine', .07); }, shield: function () { beep(660, .25, 'sine', .07); } };
  ui.mute.addEventListener('click', function () { muted = !muted; ui.mute.textContent = muted ? '🔇 Sound off' : '🔊 Sound on'; });

  // ---------- input ----------
  function press() { if (state === 'running') pending.push(1); }
  function release() { if (state === 'running') pending.push(0); }
  function useSlow() { if (state === 'running' && sim && sim.slowAvail === 1 && sim.slow <= 0) pending.push(2); }
  if (ui.puSlow) ui.puSlow.addEventListener('pointerdown', function (e) { e.preventDefault(); e.stopPropagation(); useSlow(); });
  document.addEventListener('keydown', function (e) {
    if (e.code === 'KeyS' && !e.repeat && !(e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.tagName))) { useSlow(); return; }
    if (e.code === 'Space' || e.code === 'ArrowUp' || e.code === 'KeyW') {
      if (e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
      e.preventDefault();
      if (e.repeat) return;
      if (state === 'running') press();
      else if (state === 'idle' || state === 'over') begin();
    }
  });
  document.addEventListener('keyup', function (e) { if (e.code === 'Space' || e.code === 'ArrowUp' || e.code === 'KeyW') release(); });
  stage.addEventListener('pointerdown', function (e) { if (e.target.closest('button,a')) return; e.preventDefault(); press(); });
  window.addEventListener('pointerup', release);
  window.addEventListener('pointercancel', release);

  // ---------- network ----------
  function api(url, body) {
    var h = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    h[cfg.csrfHeader] = cfg.csrf;
    return fetch(url, { method: 'POST', headers: h, body: JSON.stringify(body || {}), credentials: 'same-origin' })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); });
  }

  function begin() {
    if (state === 'loading' || state === 'running') return;
    state = 'loading';
    ui.msg.textContent = 'Getting ready…';
    api(cfg.startUrl, { version: S.VERSION }).then(function (res) {
      if (!res.ok) {
        state = 'idle';
        ui.over.hidden = true; ui.start.hidden = true; ui.limit.hidden = false;
        ui.limit.querySelector('h2').textContent = res.j.code === 'outdated' ? 'Please refresh' : 'Out of free runs';
        ui.limit.querySelector('p').textContent = res.j.error || 'Could not start a run.';
        ui.limit.querySelectorAll('a').forEach(function (a, i) { a.hidden = !res.j.upgrade && i === 0; });
        return;
      }
      run = res.j; simOpts = { shield: run.powerups && run.powerups.shield ? 1 : 0, slow: run.powerups && run.powerups.slow ? 1 : 0 };
      sim = S.create(run.seed, simOpts); inputs = []; pending = []; acc = 0; particles = []; shake = 0; flash = 0;
      ui.puSlow.hidden = !simOpts.slow; ui.puSlow.disabled = false; ui.puShield.hidden = !simOpts.shield;
      startGhost();
      if (run.runs_left !== null && ui.left) ui.left.textContent = run.runs_left + ' run' + (run.runs_left === 1 ? '' : 's') + ' left today';
      ui.start.hidden = true; ui.over.hidden = true; ui.limit.hidden = true;
      state = 'running'; last = performance.now(); cancelAnimationFrame(raf); raf = requestAnimationFrame(frame);
    }).catch(function () { state = 'idle'; ui.msg.textContent = 'Network problem. Press Space to try again.'; });
  }

  function startGhost() {
    ghost = null; gsim = null; ghostInputs = []; gk = 0; ui.pace.hidden = true;
    var src = ui.ghostSel ? ui.ghostSel.value : 'off';
    if (src === 'off' || !cfg.ghostUrl) return;
    fetch(cfg.ghostUrl + '?source=' + encodeURIComponent(src), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ghost || j.version !== S.VERSION || state !== 'running') return;
        ghost = j.ghost; ghostInputs = ghost.inputs || [];
        gsim = S.create(ghost.seed, ghost.opts || {});
        // catch the ghost up to the live run (the fetch took a moment)
        while (gsim.tick < sim.tick && !gsim.dead) ghostStep();
        ui.pace.hidden = false;
      }).catch(function () { /* the ghost is optional */ });
  }
  function ghostStep() {
    var evs = [];
    while (gk < ghostInputs.length && ghostInputs[gk][0] === gsim.tick) { evs.push(ghostInputs[gk][1]); gk++; }
    S.step(gsim, evs); gsim.fx.length = 0;
  }
  function paceText() {
    if (!gsim) return;
    var d = sim.score - gsim.score, who = (ghost.name || 'Ghost');
    ui.pace.className = 'pace ' + (d >= 0 ? 'ahead' : 'behind');
    ui.pace.textContent = '👻 ' + who + ': ' + gsim.score + (gsim.dead ? ' (out)' : '') + ' · ' + (d >= 0 ? '+' : '') + d;
  }

  function finish() {
    state = 'over';
    var payload = { token: run.token, score: sim.score, ticks: sim.tick, inputs: inputs };
    ui.over.hidden = false;
    var box = ui.over.querySelector('.box');
    box.querySelector('h2').textContent = 'Splat! 💥';
    box.querySelector('.res-score').textContent = sim.score;
    box.querySelector('.res-time').textContent = (sim.tick / S.TICK_RATE).toFixed(1) + 's';
    box.querySelector('.res-note').textContent = 'Checking your run with the server…';
    box.querySelector('.res-dogs').textContent = sim.dogs;
    box.querySelector('.res-bonus').hidden = true;
    ui.puSlow.hidden = true; ui.puShield.hidden = true; ui.pace.hidden = true;
    box.querySelector('.again').disabled = true;
    api(cfg.finishUrl.replace('{id}', run.id), payload).then(function (res) {
      var again = box.querySelector('.again'); again.disabled = false;
      if (!res.ok) { box.querySelector('.res-note').textContent = res.j.error || 'Could not save the run.'; return; }
      var r = res.j;
      box.querySelector('.res-score').textContent = r.score;
      box.querySelector('.res-time').textContent = r.duration;
      if (r.dogs !== undefined) box.querySelector('.res-dogs').textContent = r.dogs;
      var bonus = box.querySelector('.res-bonus');
      if (r.valid && r.bonus > 0) { bonus.textContent = '+' + r.bonus + ' 🐾'; bonus.hidden = false; }
      var note = r.valid ? '' : (r.message || 'Run not verified.');
      if (r.valid) {
        note = r.new_best ? '🏆 New personal best!' : 'Best so far: ' + Math.max(r.previous_best, r.score);
        if (r.rank) note += ' · You are #' + r.rank.rank + ' of ' + r.rank.total + ' in the ' + r.league + ' league.';
        else note += ' · Upgrade to Regular to see your rank.';
      }
      box.querySelector('.res-note').textContent = note;
      if (r.valid && r.score > best) best = r.score;
    }).catch(function () { box.querySelector('.again').disabled = false; box.querySelector('.res-note').textContent = 'Network problem — your run could not be saved.'; });
  }
  ui.over.querySelector('.again').addEventListener('click', function (e) { e.preventDefault(); begin(); });
  ui.start.querySelector('.go').addEventListener('click', function (e) { e.preventDefault(); begin(); });

  // ---------- loop ----------
  function frame(now) {
    if (state !== 'running') { render(); return; }
    var dt = Math.min(0.1, (now - last) / 1000); last = now; acc += dt; clock += dt;
    while (acc >= S.DT && !sim.dead) {
      var evs = pending; pending = [];
      for (var i = 0; i < evs.length; i++) inputs.push([sim.tick, evs[i]]);
      S.step(sim, evs);
      if (gsim && !gsim.dead) ghostStep();
      for (var k = 0; k < sim.fx.length; k++) {
        var f = sim.fx[k];
        if (sfx[f]) sfx[f]();
        if (f === 'die') shake = 14;
        if (f === 'near') say('Close call! +1', '#ffd166');
        else if (f === 'wasted' && sim.maxStreak > 4) say('Streak lost', '#ff8a8a');
        else if (f === 'dog') say('🐕 Dog incoming!', '#ff9a3d');
        else if (f === 'shield') { say('Shield broke!', '#4cc9f0'); flash = 0.3; ui.puShield.hidden = true; }
        else if (f === 'slow') { say('Slow-mo!', '#4cc9f0'); ui.puSlow.disabled = true; }
        else if (f === 'speedup') flash = 0.18;
        if (f === 'land') for (var p = 0; p < 4; p++) particles.push({ x: S.CAT.x + 20, y: GROUND, vx: -60 - Math.random() * 80, vy: -30 - Math.random() * 50, life: .35 });
      }
      sim.fx.length = 0;
      acc -= S.DT;
    }
    bgOff = (bgOff + sim.speed * dt * (sim.slow > 0 ? 0.5 : 1)) % 100000;
    if (toastT > 0) { toastT -= dt; if (toastT <= 0) ui.toast.classList.remove('on'); }
    if (flash > 0) flash -= dt;
    paceText();
    render();
    if (sim.dead) { setTimeout(finish, 450); state = 'dying'; raf = requestAnimationFrame(frame); return; }
    raf = requestAnimationFrame(frame);
  }
  // when "dying" keep drawing the crash for a moment
  var origFrame = frame;
  frame = function (now) { if (state === 'dying') { shake *= 0.9; render(); raf = requestAnimationFrame(frame); return; } origFrame(now); };

  // ---------- drawing ----------
  var stars = []; for (var si = 0; si < 40; si++) stars.push([Math.random() * W, Math.random() * 200, Math.random() * 1.6 + .4]);
  function obstacle(o) {
    var x = o.x, y = GROUND - o.h, w = o.w, h = o.h;
    if (o.name === 'crate') { ctx.fillStyle = '#b57a3c'; ctx.fillRect(x, y, w, h); ctx.strokeStyle = '#7a4d1f'; ctx.lineWidth = 3; ctx.strokeRect(x + 1.5, y + 1.5, w - 3, h - 3); ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x + w, y + h); ctx.moveTo(x + w, y); ctx.lineTo(x, y + h); ctx.stroke(); }
    else if (o.name === 'cone') { ctx.fillStyle = '#ff7a1a'; ctx.beginPath(); ctx.moveTo(x + w / 2, y); ctx.lineTo(x + w, y + h); ctx.lineTo(x, y + h); ctx.closePath(); ctx.fill(); ctx.fillStyle = '#fff'; ctx.fillRect(x + w * .25, y + h * .45, w * .5, 6); ctx.fillStyle = '#c85a00'; ctx.fillRect(x - 3, y + h - 5, w + 6, 5); }
    else if (o.name === 'bush') { ctx.fillStyle = '#2f9e57'; ctx.beginPath(); ctx.arc(x + w * .28, y + h * .6, h * .5, 0, 7); ctx.arc(x + w * .55, y + h * .45, h * .55, 0, 7); ctx.arc(x + w * .8, y + h * .65, h * .45, 0, 7); ctx.fill(); ctx.fillStyle = '#42c06f'; ctx.beginPath(); ctx.arc(x + w * .5, y + h * .35, 6, 0, 7); ctx.fill(); }
    else if (o.name === 'tall') { ctx.fillStyle = '#6f5bd1'; ctx.fillRect(x, y, w, h); ctx.fillStyle = '#8e7cf0'; ctx.fillRect(x + 4, y + 4, 8, h - 8); ctx.fillStyle = '#ffd166'; for (var r = 0; r < 3; r++) ctx.fillRect(x + w - 16, y + 10 + r * 20, 9, 9); }
    else if (o.name === 'wall') {
      ctx.fillStyle = '#9b4f3a'; ctx.fillRect(x, y, w, h); ctx.strokeStyle = '#5d2a1c'; ctx.lineWidth = 2;
      for (var wy = y; wy < y + h; wy += 20) { ctx.beginPath(); ctx.moveTo(x, wy); ctx.lineTo(x + w, wy); ctx.stroke(); var off = ((wy - y) / 20) % 2 ? w / 2 : w / 4; ctx.beginPath(); ctx.moveTo(x + off, wy); ctx.lineTo(x + off, wy + 20); ctx.stroke(); }
      ctx.fillStyle = '#c0705a'; ctx.fillRect(x - 3, y - 5, w + 6, 7);
    }
    else if (o.name === 'car') {
      ctx.fillStyle = '#d62839'; ctx.beginPath(); ctx.roundRect(x, y + 16, w, h - 16 - 8, 8); ctx.fill();
      ctx.beginPath(); ctx.roundRect(x + 30, y, w - 66, 24, 9); ctx.fill();
      ctx.fillStyle = '#bde0fe'; ctx.beginPath(); ctx.roundRect(x + 38, y + 4, 28, 14, 4); ctx.roundRect(x + 72, y + 4, 28, 14, 4); ctx.fill();
      ctx.fillStyle = '#ffe66d'; ctx.fillRect(x + w - 8, y + 24, 8, 8);
      ctx.fillStyle = '#222'; [x + 30, x + w - 34].forEach(function (cx) { ctx.beginPath(); ctx.arc(cx, GROUND - 8, 11, 0, 7); ctx.fill(); }); ctx.fillStyle = '#999'; [x + 30, x + w - 34].forEach(function (cx) { ctx.beginPath(); ctx.arc(cx, GROUND - 8, 4, 0, 7); ctx.fill(); });
    }
    else if (o.name === 'dog') {
      var t = clock * 22, lg = Math.sin(t) * 7;
      ctx.save(); ctx.translate(x, GROUND); // dog faces left (it runs towards the cat)
      ctx.strokeStyle = '#5a3a1e'; ctx.lineWidth = 6; ctx.lineCap = 'round';
      ctx.beginPath(); ctx.moveTo(14, -10); ctx.lineTo(14 + lg, 0); ctx.moveTo(44, -10); ctx.lineTo(44 - lg, 0); ctx.moveTo(20, -10); ctx.lineTo(20 - lg, 0); ctx.moveTo(38, -10); ctx.lineTo(38 + lg, 0); ctx.stroke();
      ctx.fillStyle = '#8a5a2e'; ctx.beginPath(); ctx.ellipse(30, -20, 24, 11, 0, 0, 7); ctx.fill();
      ctx.beginPath(); ctx.arc(8, -28, 11, 0, 7); ctx.fill();
      ctx.fillStyle = '#5a3a1e'; ctx.beginPath(); ctx.moveTo(10, -36); ctx.lineTo(20, -32); ctx.lineTo(16, -22); ctx.closePath(); ctx.fill();
      ctx.fillStyle = '#222'; ctx.beginPath(); ctx.arc(-1, -26, 3, 0, 7); ctx.arc(5, -31, 1.8, 0, 7); ctx.fill();
      ctx.strokeStyle = '#8a5a2e'; ctx.lineWidth = 5; ctx.beginPath(); ctx.moveTo(53, -24); ctx.quadraticCurveTo(62, -34 + lg, 56, -40); ctx.stroke();
      ctx.restore();
    }
    else { ctx.fillStyle = '#b57a3c'; ctx.fillRect(x, y, w / 2 - 2, h); ctx.fillRect(x + w / 2 + 2, y, w / 2 - 2, h); ctx.strokeStyle = '#7a4d1f'; ctx.lineWidth = 3; ctx.strokeRect(x + 1.5, y + 1.5, w / 2 - 5, h - 3); ctx.strokeRect(x + w / 2 + 3.5, y + 1.5, w / 2 - 5, h - 3); }
  }
  var PALETTES = [['#2b1f5c', '#6a4aa5'], ['#0f2b4a', '#2a7ab0'], ['#3a1c3f', '#c0476b'], ['#103a2e', '#3aa37a'], ['#2a2a2a', '#8a6a3a'], ['#1b0e3a', '#5b2fb0']];
  function render() {
    var s = sim || { speed: 360, time: 0, y: GROUND, vy: 0, onGround: true, obstacles: [], score: 0, tick: 0, dead: false };
    ctx.save();
    if (shake > .5) { ctx.translate((Math.random() - .5) * shake, (Math.random() - .5) * shake); }
    var pal = PALETTES[Math.floor((s.score || 0) / 300) % PALETTES.length];
    var g = ctx.createLinearGradient(0, 0, 0, GROUND); g.addColorStop(0, pal[0]); g.addColorStop(1, pal[1]);
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = 'rgba(255,255,255,.7)'; stars.forEach(function (st) { ctx.fillRect(st[0], st[1], st[2], st[2]); });
    ctx.fillStyle = '#fff3c4'; ctx.beginPath(); ctx.arc(760, 70, 32, 0, 7); ctx.fill(); ctx.fillStyle = 'rgba(42,31,92,.25)'; ctx.beginPath(); ctx.arc(750, 62, 28, 0, 7); ctx.fill();
    // hills (parallax)
    ctx.fillStyle = '#3d2c78'; for (var i = -1; i < 4; i++) { var hx = i * 380 - (bgOff * .15) % 380; ctx.beginPath(); ctx.moveTo(hx, GROUND); ctx.quadraticCurveTo(hx + 190, GROUND - 120, hx + 380, GROUND); ctx.fill(); }
    ctx.fillStyle = '#4b3896'; for (i = -1; i < 5; i++) { var hx2 = i * 260 - (bgOff * .3) % 260; ctx.beginPath(); ctx.moveTo(hx2, GROUND); ctx.quadraticCurveTo(hx2 + 130, GROUND - 60, hx2 + 260, GROUND); ctx.fill(); }
    // ground
    ctx.fillStyle = '#2a8f56'; ctx.fillRect(0, GROUND, W, 14); ctx.fillStyle = '#5a3d2b'; ctx.fillRect(0, GROUND + 14, W, H - GROUND);
    ctx.fillStyle = 'rgba(0,0,0,.25)'; for (i = 0; i < 20; i++) { var gx = ((i * 60 - bgOff) % 1200 + 1200) % 1200 - 60; ctx.fillRect(gx, GROUND + 28 + (i % 3) * 10, 22, 4); }
    s.obstacles.forEach(function (o) {
      if (o.dog && o.x > W - 10) { // warning arrow at the right edge while the dog is still off-screen
        ctx.fillStyle = 'rgba(255,90,60,' + (0.55 + 0.4 * Math.sin(clock * 20)) + ')';
        ctx.beginPath(); ctx.moveTo(W - 8, GROUND - 40); ctx.lineTo(W - 34, GROUND - 54); ctx.lineTo(W - 34, GROUND - 26); ctx.closePath(); ctx.fill();
        ctx.fillStyle = '#fff'; ctx.font = 'bold 18px sans-serif'; ctx.fillText('!', W - 30, GROUND - 33);
      } else obstacle(o);
    });
    particles.forEach(function (p) { p.x += p.vx * .016; p.y += p.vy * .016; p.life -= .016; ctx.fillStyle = 'rgba(255,255,255,' + Math.max(0, p.life * 2) + ')'; ctx.fillRect(p.x, p.y, 4, 4); });
    particles = particles.filter(function (p) { return p.life > 0; });
    WDCat.draw(ctx, cfg.skin, { x: S.CAT.x, y: s.y, t: (s.time || 0) * (s.speed / 28), time: clock, air: !s.onGround, vy: s.vy, dead: s.dead, running: state === 'running' });
    if (s.shield > 0) { ctx.strokeStyle = 'rgba(76,201,240,.85)'; ctx.lineWidth = 3; ctx.beginPath(); ctx.arc(S.CAT.x + 30, s.y - 28, 42, 0, 7); ctx.stroke(); ctx.fillStyle = 'rgba(76,201,240,.12)'; ctx.fill(); }
    if (s.slow > 0) { ctx.fillStyle = 'rgba(76,201,240,.14)'; ctx.fillRect(0, 0, W, H); }
    if (flash > 0) { ctx.fillStyle = 'rgba(255,255,255,' + Math.min(0.25, flash) + ')'; ctx.fillRect(0, 0, W, H); }
    ctx.restore();
    ui.score.textContent = s.score;
    if (ui.dogs) ui.dogs.textContent = s.dogs || 0;
    if (ui.combo) { ui.combo.hidden = !(s.mult > 1); if (s.mult > 1) ui.mult.textContent = '×' + s.mult; }
    ui.time.textContent = (s.time || 0).toFixed(1) + 's';
    ui.speed.textContent = Math.round(s.speed / 360 * 100) / 100 + '×';
  }
  render();
  (function idle() { if (state === 'idle') { clock += 0.016; render(); } requestAnimationFrame(idle); })();
})();
