// Plays a run with the lookahead solver. usage: node bot.js <seed> [stopAtTick] [optsJson]
// prints {inputs, score, ticks} ready to POST to /api/runs/{id}/finish
const { play } = require('./solver.js');
const seed = parseInt(process.argv[2]), stopAt = parseInt(process.argv[3] || '900');
const opts = process.argv[4] ? JSON.parse(process.argv[4]) : {};
const r = play(seed, opts, 60000, { stopAt });
console.log(JSON.stringify({ inputs: r.inputs, score: r.result.score, ticks: r.result.ticks }));
