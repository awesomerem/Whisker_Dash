/*
 * Whisker Dash — deterministic game simulation (rules version 2).
 *
 * This file is mirrored 1:1 by app/Libraries/RunSimulator.php on the server.
 * The browser runs it live; the server re-runs it from (seed + input log + the
 * power-ups the server issued) to verify every score. Keep the two in lockstep:
 * same constants, same order of operations, same random-number draws.
 * No Math.random(), no Date, no frame time.
 *
 * Input events (per tick):  1 = jump pressed,  0 = jump released,  2 = use slow-motion.
 */
(function (root) {
  'use strict';

  var VERSION = 2;
  var TICK_RATE = 120, DT = 1 / TICK_RATE;
  var W = 900, GROUND = 330;
  var CAT = { x: 110, w: 56, h: 44 };
  var TYPES = {
    crate:  { w: 42,  h: 42 },
    cone:   { w: 36,  h: 52 },
    bush:   { w: 64,  h: 36 },
    tall:   { w: 40,  h: 74 },
    double: { w: 86,  h: 42 },
    wall:   { w: 46,  h: 140 },   // only a held (long-press) jump clears it
    car:    { w: 150, h: 54 },    // wide: needs a long, held jump
    dog:    { w: 58,  h: 40 }     // runs towards the cat
  };

  var STEP_PCT = 14.4;            // +4% of the 360 base speed per 100 points
  var SPEED_CAP = 1440;           // 400% of base
  var CAP_STEPS = 38;             // first step count at which the cap is reached
  var SLOW_TICKS = 360;           // 3 s of slow-motion
  var NEAR_PX = 8;                // clearance that counts as a near-miss
  var WASTE_X = CAT.x + CAT.w + 700;   // a jump with nothing this close is "wasted" and breaks the streak
  var RECOVER = 0.6;              // seconds a dog must be apart from other obstacles
  var SPECIAL_FROM = 4;           // seconds before walls, cars and dogs can appear

  // xorshift32 -> float in [0,1)
  function rnd(s) {
    var x = s.rng;
    x = (x ^ (x << 13)) >>> 0;
    x = (x ^ (x >>> 17)) >>> 0;
    x = (x ^ (x << 5)) >>> 0;
    s.rng = x;
    return x / 4294967296;
  }

  /** opts (all optional): shield 0|1, slow 0|1 (issued by the server); startScore/startTime are for tests only. */
  function create(seed, opts) {
    opts = opts || {};
    var s = {
      rng: seed >>> 0, tick: 0, time: 0, speed: 360, maxSpeed: 360,
      spawnTimer: 1.1, dogTimer: 0, dogDm: 0.5, nextName: 'crate',
      score: 0, scoreQ: 0, spawned: 0, streak: 0, maxStreak: 0, dogs: 0, nearMisses: 0, wasted: 0,
      shield: opts.shield ? 1 : 0, slowAvail: opts.slow ? 1 : 0, slow: 0, shieldUsed: 0, slowUsed: 0,
      y: GROUND, vy: 0, onGround: true, holding: false, jumpBuffer: 0,
      obstacles: [], dead: false, deathCause: null, fx: [], mult: 1, steps: 0
    };
    for (var i = 0; i < 4; i++) rnd(s); // warm-up
    if (opts.startScore) { s.score = opts.startScore | 0; s.scoreQ = s.score * 4; }
    if (opts.startTime) { s.time = +opts.startTime; }
    scheduleDog(s);
    s.nextName = pickType(s, 'crate');
    return s;
  }

  function overDrive(s) { return Math.max(0, Math.floor(s.score / 100) - CAP_STEPS); }

  function scheduleDog(s) {
    var over = overDrive(s);
    var lo = Math.max(2, 5 - over * 0.1), span = Math.max(3, 9 - over * 0.2);
    s.dogTimer = lo + rnd(s) * span;
    s.dogDm = 0.5 + rnd(s) * 0.5;
  }

  function isSpecial(n) { return n === 'wall' || n === 'car'; }

  function pickType(s, prev) {
    var avail = ['crate', 'cone', 'bush'];
    if (s.time >= 30) avail.push('tall');
    if (s.time >= 60) avail.push('double');
    if (s.time >= SPECIAL_FROM && !isSpecial(prev)) {
      if (rnd(s) < 0.22) return rnd(s) < 0.5 ? 'wall' : 'car';
    }
    return avail[Math.floor(rnd(s) * avail.length)];
  }

  function worldSpeed(s) { return s.speed * (s.slow > 0 ? 0.5 : 1); }

  /** Would a new obstacle (w wide, entering at x) crowd any dog already running? */
  function crowdsDog(s, x, w) {
    var v = worldSpeed(s), front = CAT.x + CAT.w;
    var enterN = (x - front) / v, exitN = (x + w - CAT.x) / v;
    for (var i = 0; i < s.obstacles.length; i++) {
      var d = s.obstacles[i];
      if (!d.dog || d.scored) continue;
      var vd = v * (1 + d.dm);
      var enterD = Math.max(0, d.x - front) / vd, exitD = (d.x + d.w - CAT.x) / vd;
      if (enterN < exitD + RECOVER && enterD < exitN + RECOVER) return true;
    }
    return false;
  }

  function crowdsRegular(s, x, w, vdm) {
    var v = worldSpeed(s), front = CAT.x + CAT.w, vd = v * (1 + vdm);
    var enterD = Math.max(0, x - front) / vd, exitD = (x + w - CAT.x) / vd;
    for (var i = 0; i < s.obstacles.length; i++) {
      var o = s.obstacles[i];
      if (o.dog || o.scored) continue;
      var enterO = Math.max(0, o.x - front) / v, exitO = (o.x + o.w - CAT.x) / v;
      if (exitO < 0) continue;
      if (enterD < exitO + RECOVER && enterO < exitD + RECOVER) return true;
    }
    return false;
  }

  function spawn(s) {
    var name = s.nextName, t = TYPES[name], x = W + 40;
    if (crowdsDog(s, x, t.w)) { s.spawnTimer = 0.15; return; }
    s.obstacles.push({ x: x, w: t.w, h: t.h, name: name, dog: false, dm: 0, scored: false, mc: 1e9 });
    s.spawned++;
    var next = pickType(s, name);
    s.nextName = next;
    var over = overDrive(s);
    var gapUp = Math.max(0.6, 1 - 0.01 * over);
    var minGap = s.speed * 0.78 * gapUp + 160;
    if (isSpecial(name) || isSpecial(next)) minGap = s.speed * 0.95 + 220;
    var hi = Math.max(50, Math.max(100, 330 - s.time * 2.5) - over * 2);
    var extra = 40 + rnd(s) * (hi - 40);
    s.spawnTimer = (minGap + extra) / s.speed;
  }

  function spawnDog(s) {
    var t = TYPES.dog, dm = s.dogDm;
    var x = W + s.speed * (1 + dm) * 0.6;       // ~0.6 s of warning before it appears
    if (crowdsRegular(s, x, t.w, dm)) { s.dogTimer = 0.2; return; }
    s.obstacles.push({ x: x, w: t.w, h: t.h, name: 'dog', dog: true, dm: dm, scored: false, mc: 1e9 });
    s.spawned++;
    s.fx.push('dog');
    scheduleDog(s);
  }

  /** Advance one tick. evs = array of input events for this tick (see top of file). */
  function step(s, evs) {
    if (s.dead) return;
    var i;
    for (i = 0; i < evs.length; i++) {
      var ev = evs[i];
      if (ev === 1) { s.jumpBuffer = 0.2; s.holding = true; }
      else if (ev === 0) { s.holding = false; if (s.vy < -380) s.vy = -380; }
      else if (ev === 2) {
        if (s.slowAvail === 1 && s.slow <= 0) { s.slowAvail = 0; s.slow = SLOW_TICKS; s.slowUsed = 1; s.fx.push('slow'); }
      }
    }
    s.tick++;
    s.time += DT;
    var steps = Math.floor(s.score / 100);
    if (steps > s.steps) { s.steps = steps; s.fx.push('speedup'); }
    s.speed = Math.min(SPEED_CAP, Math.min(900, 360 + s.time * 12) + STEP_PCT * steps);
    if (s.speed > s.maxSpeed) s.maxSpeed = s.speed;
    var ts = 1;
    if (s.slow > 0) { ts = 0.5; s.slow--; }

    if (s.jumpBuffer > 0) {
      if (s.onGround || s.y >= GROUND - 1) {
        s.vy = -880; s.onGround = false; s.jumpBuffer = 0; s.fx.push('jump');
        var useful = false;
        for (i = 0; i < s.obstacles.length; i++) {
          if (!s.obstacles[i].scored && s.obstacles[i].x <= WASTE_X) { useful = true; break; }
        }
        if (!useful) { s.streak = 0; s.mult = 1; s.wasted++; s.fx.push('wasted'); }
      } else s.jumpBuffer -= DT;
    }

    var g = (s.holding && s.vy < 0) ? 1900 : 2600;
    s.vy += g * DT;
    s.y += s.vy * DT;
    if (s.y >= GROUND) {
      if (!s.onGround) s.fx.push('land');
      s.y = GROUND; s.vy = 0; s.onGround = true;
    }

    s.spawnTimer -= DT * ts;
    if (s.spawnTimer <= 0) spawn(s);
    s.dogTimer -= DT;
    if (s.dogTimer <= 0 && s.time >= SPECIAL_FROM) spawnDog(s);

    var v = s.speed * ts;
    for (i = s.obstacles.length - 1; i >= 0; i--) {
      var o = s.obstacles[i];
      o.x -= (o.dog ? v * (1 + o.dm) : v) * DT;
      var cx1 = CAT.x + 8, cx2 = CAT.x + CAT.w - 6, cy2 = s.y - 3;
      var ox1 = o.x + 4, ox2 = o.x + o.w - 4, oy1 = GROUND - o.h + 4;
      if (cx2 > ox1 && cx1 < ox2) {
        var clear = oy1 - cy2;
        if (clear < o.mc) o.mc = clear;
        if (cy2 > oy1) {
          if (s.shield > 0) {
            s.shield--; s.shieldUsed++; s.streak = 0; s.mult = 1; s.fx.push('shield');
            s.obstacles.splice(i, 1);
            continue;
          }
          s.dead = true; s.deathCause = o.name; s.fx.push('die'); break;
        }
      }
      if (!o.scored && o.x + o.w < CAT.x + 4) {
        o.scored = true;
        var base = o.dog ? 2 : 1, gain = 1;
        if (o.mc <= NEAR_PX) { base += 1; gain = 2; s.nearMisses++; s.fx.push('near'); }
        s.streak += gain;
        if (s.streak > s.maxStreak) s.maxStreak = s.streak;
        var m = Math.min(4, Math.floor(s.streak / 10));
        s.mult = 1 + m * 0.25;
        s.scoreQ += base * (4 + m);
        s.score = Math.floor(s.scoreQ / 4);
        if (o.dog) s.dogs++;
        s.fx.push('score');
      }
      if (o.x + o.w < -20) s.obstacles.splice(i, 1);
    }
  }

  /** Run a whole recorded game headlessly. inputs = [[tick, ev], ...] sorted by tick. */
  function replay(seed, inputs, maxTicks, opts) {
    var s = create(seed, opts), k = 0, t = 0;
    maxTicks = maxTicks || 216000;
    while (!s.dead && t < maxTicks) {
      var evs = [];
      while (k < inputs.length && inputs[k][0] === t) { evs.push(inputs[k][1]); k++; }
      step(s, evs);
      s.fx.length = 0;
      t++;
    }
    return {
      dead: s.dead, ticks: s.tick, score: s.score, spawned: s.spawned, maxSpeed: Math.floor(s.maxSpeed), cause: s.deathCause,
      dogs: s.dogs, nearMisses: s.nearMisses, maxStreak: s.maxStreak, shieldUsed: s.shieldUsed, slowUsed: s.slowUsed
    };
  }

  var api = {
    VERSION: VERSION, TICK_RATE: TICK_RATE, DT: DT, W: W, GROUND: GROUND, CAT: CAT, TYPES: TYPES, SPEED_CAP: SPEED_CAP,
    create: create, step: step, replay: replay
  };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  root.WDSim = api;
})(typeof window !== 'undefined' ? window : globalThis);
