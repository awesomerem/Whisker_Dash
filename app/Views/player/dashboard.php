<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php $skinJson = e(json_encode(wd_skin($skin))); ?>
<div class="dash">
<div>
  <?php if ($sub['status'] === 'grace'): ?>
    <div class="flash info">Your paid time ended. You keep your benefits until <b><?= e(wd_local($sub['grace_ends'])) ?></b>. <a href="<?= site_url('profile#redeem') ?>">Redeem a card</a> to continue.</div>
  <?php elseif ($sub['is_trial']): ?>
    <div class="flash info">Free trial: <b data-countdownwrap><span data-countdown data-expires="<?= (int) $sub['expires_at'] ?>" data-now="<?= (int) $sub['now'] ?>"></span></b> left of Regular benefits.</div>
  <?php elseif ($sub['plan'] === 'free'): ?>
    <div class="flash info">You are on the Free plan. Redeem a Regular or Premium access card for unlimited runs, rankings and chat. <a href="<?= site_url('profile#redeem') ?>">Redeem now</a></div>
  <?php endif ?>

  <div class="card playcta">
    <canvas class="skin-thumb" width="150" height="120" data-skin="<?= $skinJson ?>" data-scale="1.3"></canvas>
    <div style="flex:1;min-width:200px">
      <h2 style="margin:0">Ready to run, <?= e($me['display_name']) ?>?</h2>
      <p class="muted" style="margin:.2em 0 .8em">Wearing: <?= e($skin['name']) ?><?= $runsLeft !== null ? ' · ' . (int) $runsLeft . ' free runs left today' : ' · unlimited runs' ?></p>
      <a class="btn lg<?= $runsLeft === 0 ? ' off' : '' ?>" href="<?= site_url('play') ?>">▶ Play</a>
    </div>
  </div>

  <div class="grid g4" style="margin:18px 0;grid-template-columns:repeat(auto-fit,minmax(130px,1fr))">
    <div class="stat"><b><?= number_format($stats['best_score']) ?></b><span>Best score</span></div>
    <div class="stat"><b><?= e(wd_duration($stats['best_ms'])) ?></b><span>Longest run</span></div>
    <div class="stat"><b><?= number_format($stats['runs']) ?></b><span>Valid runs</span></div>
    <div class="stat"><b><?= number_format((int) ($stats['dogs_total'] ?? 0)) ?></b><span>Dogs dodged (total)</span></div>
    <div class="stat"><b><?= $ranks && $ranks['score'] ? '#' . (int) $ranks['score']['rank'] : '—' ?></b><span><?= $ranks ? 'Your score rank' : 'Rank (Regular+)' ?></span></div>
  </div>

  <div class="card" style="margin-bottom:18px">
    <div class="page-head" style="margin-bottom:6px"><h2 style="margin:0">Leaderboards <span class="dim small">· <?= e($season['name'] ?? '') ?></span></h2><?php if ($plan['full_rankings']): ?><a class="btn ghost sm" href="<?= site_url('rankings') ?>">Full rankings →</a><?php endif ?></div>
    <?= view('partials/boardset', ['boards' => $boards, 'default' => $plan['league']]) ?>
  </div>

  <div class="card">
    <h2>Your recent runs</h2>
    <div class="tablewrap"><table><thead><tr><th>When</th><th class="num">Score</th><th class="num">Survived</th><th>Result</th></tr></thead><tbody>
    <?php if (! $recent): ?><tr><td colspan="4" class="muted">No runs yet — hit Play!</td></tr><?php endif ?>
    <?php foreach ($recent as $r): ?>
      <tr><td><?= e(wd_local($r['started_at'], 'M j, g:i A')) ?></td><td class="num"><b><?= (int) $r['score'] ?></b></td><td class="num"><?= e(wd_duration((int) $r['duration_ms'])) ?></td>
      <td><span class="badge <?= e($r['validation_status']) ?>"><?= e($r['validation_status']) ?></span></td></tr>
    <?php endforeach ?></tbody></table></div>
  </div>
</div>
<div class="sticky"><?= view('partials/chat', ['canChat' => $canChat, 'chatMax' => $chatMax]) ?></div>
</div>
<?= $this->endSection() ?>
