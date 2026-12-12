<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Seasons</h1>
<div class="grid g2">
<div class="card"><h2><?= e($active['name']) ?> <span class="badge active">active</span></h2>
  <p class="muted small">Started <?= e(wd_local($active['starts_at'], 'M j, Y')) ?>. Only runs under the current rules count toward the season boards.</p>
  <h3>Current top 3</h3>
  <?php foreach (['paid' => 'Paid league', 'free' => 'Free league'] as $lg => $label): ?>
    <p class="small" style="margin:.6em 0 .2em"><b><?= e($label) ?></b></p>
    <?php if (! $podium[$lg]): ?><p class="dim small">No ranked runs yet.</p><?php endif ?>
    <?php foreach ($podium[$lg] as $i => $r): ?><div><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span> <?= e($r['display_name']) ?> <b><?= (int) $r['best_score'] ?></b></div><?php endforeach ?>
  <?php endforeach ?>
</div>
<div class="card"><h2>End this season</h2>
  <p class="muted small">Records the top 3 of each league as season winners (badge on their profile), optionally grants an exclusive skin, clears the leaderboards and opens the next season. This cannot be undone.</p>
  <form method="post" action="<?= site_url('admin/seasons/end') ?>"><?= csrf_field() ?>
    <label for="nn">Next season name</label><input id="nn" name="next_name" type="text" maxlength="60" required placeholder="Season 2">
    <label for="sk">Exclusive skin for the winners (optional)</label>
    <select id="sk" name="skin_id"><option value="0">— none —</option><?php foreach ($skins as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach ?></select>
    <label for="cf">Type END to confirm</label><input id="cf" name="confirm" type="text" autocomplete="off" required>
    <p><button class="btn bad" type="submit">End season &amp; start next</button></p></form>
</div>
</div>
<div class="card" style="margin-top:18px"><h2>History</h2>
<?php if (! $past): ?><p class="muted">No season has ended yet.</p><?php endif ?>
<?php foreach ($past as $s): ?>
  <h3><?= e($s['name']) ?> <span class="dim small"><?= e(wd_local($s['starts_at'], 'M j, Y')) ?> – <?= e(wd_local($s['ends_at'], 'M j, Y')) ?></span></h3>
  <div class="tablewrap"><table><thead><tr><th>League</th><th>Rank</th><th>Player</th><th>Skin awarded</th></tr></thead><tbody>
  <?php foreach ($s['awards'] as $a): ?><tr><td><?= e($a['league']) ?></td><td>#<?= (int) $a['rank'] ?></td><td><?= e($a['player']) ?></td><td><?= e($a['skin'] ?? '—') ?></td></tr><?php endforeach ?>
  </tbody></table></div>
<?php endforeach ?>
</div>
<?= $this->endSection() ?>
