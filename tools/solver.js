// Lookahead bot used by the tests. It plays the browser simulation (sim.js) like a perfect-reaction player:
// when an obstacle gets close it tries several jump lengths on a cloned game and picks one that survives.
// Used to (1) prove obstacle layouts are winnable and (2) generate replay logs for the PHP parity check.
const Sim = require('../public/assets/js/sim.js');

function clone(s) { return structuredClone(s); }

function threat(s) {
  // nearest obstacle still ahead of (or overlapping) the cat, with the time it needs to reach the cat's front
  let best = null;
  const front = Sim.CAT.x + Sim.CAT.w, v = s.speed * (s.slow > 0 ? 0.5 : 1);
  for (const o of s.obstacles) {
    if (o.scored || o.x + o.w < Sim.CAT.x) continue;
    const vo = o.dog ? v * (1 + o.dm) : v;
    const t = Math.max(0, o.x - front) / vo;
    if (!best || t < best.t) best = { o, t };
  }
  return best;
}

// default (rollout) policy: jump with a long hold as soon as something is about to arrive
function policyStep(s, st) {
  const evs = [];
  if (st.release === s.tick) { evs.push(0); st.release = -1; }
  if (st.release < 0 && s.onGround && s.jumpBuffer <= 0) {
    const th = threat(s);
    if (th && th.t < 0.30) { evs.push(1); st.release = s.tick + 52; }
  }
  Sim.step(s, evs); s.fx.length = 0;
}

function survives(s0, st0, firstEvs, horizon) {
  const s = clone(s0), st = { release: st0.release };
  const t0 = s.tick;
  Sim.step(s, firstEvs); s.fx.length = 0;
  if (firstEvs.includes(1)) st.release = t0 + (firstEvs.hold || 52);
  while (!s.dead && s.tick - t0 < horizon) policyStep(s, st);
  return !s.dead;
}

/** Play until death or maxTicks. opts as for Sim.create; useSlow: press slow-motion once when it gets hard. */
function play(seed, opts, maxTicks, o2) {
  o2 = o2 || {};
  const s = Sim.create(seed, opts), log = [], st = { release: -1 };
  let slowArmed = !!(opts && opts.slow) && o2.useSlow;
  let failures = 0;
  while (!s.dead && s.tick < maxTicks) {
    const evs = [], t = s.tick;
    if (st.release === t) { evs.push(0); log.push([t, 0]); st.release = -1; }
    if (slowArmed && s.score >= (o2.slowAt || 8)) { evs.push(2); log.push([t, 2]); slowArmed = false; }
    if (st.release < 0 && s.onGround && s.jumpBuffer <= 0 && !(o2.stopAt && t >= o2.stopAt)) {
      const th = threat(s);
      if (th && th.t < 0.55) {
        const lens = o2.holds || [10, 16, 24, 34, 46, 60];
        let chosen = null;
        for (const h of lens) {
          const probe = [1]; probe.hold = h;
          // simulate: press now, release after h ticks (the rollout policy handles later obstacles)
          const c = clone(s), cs = { release: t + h };
          const t0 = c.tick;
          Sim.step(c, [1]); c.fx.length = 0;
          while (!c.dead && c.tick - t0 < 150) policyStep(c, cs);
          if (!c.dead) { chosen = h; break; }
        }
        if (chosen !== null && (th.t < 0.30 || chosen !== null)) {
          // only commit near the last moment so wide/held jumps line up; earlier ticks keep probing
          if (th.t < 0.30 || o2.eager) { evs.push(1); log.push([t, 1]); st.release = t + chosen; }
        } else if (th.t < 0.04) failures++;
      }
    }
    Sim.step(s, evs); s.fx.length = 0;
  }
  const r = Sim.replay(seed, log, maxTicks, opts);
  return { seed, opts: opts || {}, inputs: log, result: r, botDied: s.dead, botScore: s.score, cause: s.deathCause };
}

module.exports = { play, threat, clone };
