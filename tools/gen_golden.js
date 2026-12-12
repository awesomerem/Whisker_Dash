// Generates bot-played runs with the browser simulation (sim.js) so the PHP replay can be checked against them.
// Usage: node tools/gen_golden.js > tests/_support/golden_runs.json
const Sim = require('../public/assets/js/sim.js');
const { play } = require('./solver.js');

function pack(seed, opts, inputs) {
  const x = Sim.replay(seed, inputs, 216000, opts);
  return {
    seed, opts: opts || {}, inputs,
    result: { dead: x.dead, ticks: x.ticks, score: x.score, spawned: x.spawned, max_speed: x.maxSpeed, cause: x.cause,
      dogs: x.dogs, near_misses: x.nearMisses, max_streak: x.maxStreak, shield_used: x.shieldUsed, slow_used: x.slowUsed },
  };
}
const runs = [];
runs.push(pack(12345, {}, []));                                          // idle cat dies on the first obstacle
// careful bots that play for a while, then stop (dying on different obstacle types and speeds)
for (const [seed, stop] of [[9001, 2500], [9002, 5200], [9003, 9000], [9004, 16000], [9005, 30000], [9006, 7000], [9007, 12000]]) {
  const r = play(seed, {}, 60000, { stopAt: stop }); runs.push(pack(seed, {}, r.inputs));
}
// full-length survivors (hit every code path: combos, near misses, dogs, walls, cars)
for (const seed of [1, 987654321, 424242, 2147483000]) { const r = play(seed, {}, 24000); runs.push(pack(seed, {}, r.inputs)); }
// tap-only bots: short hops die on walls, cars and tall obstacles
for (const seed of [6101, 6102, 6103, 6104]) { const r = play(seed, {}, 60000, { holds: [8] }); runs.push(pack(seed, {}, r.inputs)); }
// power-ups: a shield soaks one hit; slow-motion is used mid-run
for (const seed of [7001, 7002, 7003]) { const r = play(seed, { shield: 1 }, 60000, { stopAt: 6000 }); runs.push(pack(seed, { shield: 1 }, r.inputs)); }
for (const seed of [7101, 7102, 7103]) { const r = play(seed, { slow: 1 }, 60000, { stopAt: 6000, useSlow: true, slowAt: 5 }); runs.push(pack(seed, { slow: 1 }, r.inputs)); }
{ const r = play(7201, { shield: 1, slow: 1 }, 60000, { stopAt: 9000, useSlow: true, slowAt: 20 }); runs.push(pack(7201, { shield: 1, slow: 1 }, r.inputs)); }
// extreme speeds and the "overdrive" phase (test-only start options)
for (const [seed, st, sc] of [[8001, 120, 1500], [8002, 300, 3800], [8003, 400, 6500], [8004, 600, 12000]]) {
  const o = { startTime: st, startScore: sc }; const r = play(seed, o, 7000, { stopAt: 5000 }); runs.push(pack(seed, o, r.inputs));
}
process.stdout.write(JSON.stringify(runs));
