<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$cfgJson = json_encode([
    'skin' => wd_skin($skin),
    'version' => (int) $version, 'season' => $season,
    'powerups' => array_map(static fn ($p) => ['slug' => $p['slug'], 'qty' => (int) $p['qty'], 'on' => (int) $p['equipped']], $powerups),
    'ghostUrl' => site_url('api/ghost'),
    'startUrl' => site_url('api/runs/start'), 'finishUrl' => rtrim(site_url('api/runs'), '/') . '/{id}/finish',
    'csrf' => csrf_hash(), 'csrfHeader' => config('Security')->headerName,
], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG);
?>
<div class="gamebox">
  <div class="gamebar">
    <div class="hud">
      <span class="pill">Score <b id="hud-score">0</b></span><span class="pill">Time <b id="hud-time">0.0s</b></span><span class="pill">Speed <b id="hud-speed">1×</b></span><span class="pill" id="hud-combo" hidden>Combo <b id="hud-mult">×1</b></span><span class="pill" id="hud-dogs">🐕 <b>0</b></span>
    </div>
    <div class="hud">
      <span class="pill" id="runs-left"><?= $runsLeft === null ? 'Unlimited runs' : (int) $runsLeft . ' runs left today' ?></span>
      <label class="small dim" for="ghost-sel">Pace ghost</label>
      <select id="ghost-sel"><option value="off">Off</option><option value="me">My best</option><option value="top">#1 in my league</option></select>
      <span class="pill"><?= e(ucfirst($league)) ?> league · <?= e($season) ?></span>
      <button class="btn ghost sm" id="mute" type="button">🔊 Sound on</button>
    </div>
  </div>
  <div class="stage" id="stage" data-config="<?= e($cfgJson) ?>">
    <div class="pu-bar" id="pu-bar"><button type="button" id="pu-slow" hidden title="Slow-Mo (S)">⏱️ <b>S</b></button><span id="pu-shield" hidden title="Shield ready">🛡️</span></div>
    <div class="pace" id="pace" hidden></div>
    <div class="toast" id="toast"></div>
    <canvas id="game" width="900" height="400" aria-label="Whisker Dash game"></canvas>
    <div class="overlay" id="ov-start"><div class="box">
      <h2>Whisker Dash</h2>
      <p class="muted" id="start-msg">Press <b>Space</b> / <b>↑</b> or tap the screen to jump. Hold to jump higher — some obstacles need a long hold. Clear obstacles to score; it keeps getting faster!</p>
      <p><button class="btn lg go" type="button">▶ Start run</button></p>
    </div></div>
    <div class="overlay" id="ov-over" hidden><div class="box">
      <h2>Splat!</h2>
      <div class="result-grid"><div class="stat"><b class="res-score">0</b><span>Score</span></div><div class="stat"><b class="res-time">0s</b><span>Survived</span></div><div class="stat"><b class="res-dogs">0</b><span>Dogs dodged</span></div></div>
      <p class="res-bonus" hidden></p>
      <p class="muted res-note"></p>
      <p><button class="btn lg again" type="button">↻ Run again</button> <a class="btn ghost lg" href="<?= site_url('dashboard') ?>">Dashboard</a></p>
    </div></div>
    <div class="overlay" id="ov-limit" hidden><div class="box">
      <h2>Out of free runs</h2><p class="muted"></p>
      <p><a class="btn lg" href="<?= site_url('profile#redeem') ?>">Redeem an access card</a> <a class="btn ghost lg" href="<?= site_url('dashboard') ?>">Back</a></p>
    </div></div>
  </div>
  <p class="small dim center" style="margin-top:8px">Scores are verified by the server: every run is re-played from your inputs before it counts.</p>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= base_url('assets/js/sim.js?v=2') ?>"></script>
<script src="<?= base_url('assets/js/game.js?v=2') ?>"></script>
<?= $this->endSection() ?>
