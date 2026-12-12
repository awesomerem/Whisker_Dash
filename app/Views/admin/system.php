<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>System</h1>
<div class="grid g2" style="margin-bottom:18px">
<div class="card"><h3>Health</h3><table><tbody><?php foreach ($health as $k => $v): ?><tr><th><?= e($k) ?></th><td><?= e($v) ?></td></tr><?php endforeach ?></tbody></table></div>
<div class="card"><h3>Row counts</h3><table><tbody><?php foreach ($tables as $k => $v): ?><tr><th><?= e($k) ?></th><td class="num"><?= number_format((int) $v) ?></td></tr><?php endforeach ?></tbody></table></div>
</div>
<div class="card" style="margin-bottom:18px"><h3>Plan rules (from <span class="mono">app/Config/Plans.php</span>)</h3><div class="tablewrap"><table><thead><tr><th>Plan</th><th>Price</th><th>Runs/day</th><th>League</th><th>Buy skins</th><th>All skins</th><th>Chat post</th><th>Rankings</th></tr></thead><tbody>
<?php foreach ($plans->plans as $p): ?><tr><td><?= e($p['name']) ?></td><td><?= e(wd_money($p['price'])) ?></td><td><?= $p['runs_per_day'] ?? '∞' ?></td><td><?= e($p['league']) ?></td><td><?= $p['buy_skins'] ? '✓' : '–' ?></td><td><?= $p['all_skins'] ? '✓' : '–' ?></td><td><?= $p['chat_post'] ? '✓' : '–' ?></td><td><?= $p['full_rankings'] ? '✓' : '–' ?></td></tr><?php endforeach ?></tbody></table></div>
<p class="small dim">Trial <?= (int) $plans->trialHours ?> h · grace <?= (int) $plans->graceHours ?> h · card <?= (int) $plans->cardHours ?> h · chat retention <?= (int) $plans->chatRetentionDays ?> days.</p></div>
<div class="grid g2"><div class="card"><h3>Latest app log</h3><pre class="log"><?= e($errors) ?></pre></div><div class="card"><h3>Mail log (local mode)</h3><pre class="log"><?= e($mail) ?></pre></div></div>
<?= $this->endSection() ?>
