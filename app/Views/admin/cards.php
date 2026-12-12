<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Access cards</h1>
<div class="grid g2" style="margin-bottom:18px">
<div class="card"><h3>Generate a batch</h3>
  <form method="post" action="<?= site_url('admin/cards/generate') ?>"><?= csrf_field() ?>
    <label for="ty">Card type</label><select id="ty" name="type"><?php foreach ($types as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t['label']) ?> — <?= e(wd_money($t['price'])) ?></option><?php endforeach ?></select>
    <div class="row"><div><label for="qt">Quantity (1–500)</label><input id="qt" name="quantity" type="number" min="1" max="500" value="10" required></div>
    <div><label for="ex">Codes expire after (days, 0 = never)</label><input id="ex" name="expires_days" type="number" min="0" max="3650" value="0"></div></div>
    <p><button class="btn" type="submit">Generate</button></p>
    <p class="small dim">Codes are shown <b>once</b> on the next page. Only a hash is stored.</p></form></div>
<div class="card"><h3>Void a single card</h3>
  <form method="post" action="<?= site_url('admin/cards/void-code') ?>" data-confirm="Void this card?"><?= csrf_field() ?>
    <label for="vc">Code</label><input id="vc" name="code" class="mono" type="text" placeholder="ABCD-EFGH-JKMN" required><p><button class="btn bad" type="submit">Void card</button></p></form>
  <p class="small muted"><?= (int) $attempts ?> failed redemption attempts in the last 24 h.</p></div>
</div>
<div class="card" style="margin-bottom:18px"><h3>Batches</h3><div class="tablewrap"><table><thead><tr><th>#</th><th>Type</th><th class="num">Qty</th><th>Unused</th><th>Redeemed</th><th>Void</th><th>Created</th><th></th></tr></thead><tbody>
<?php if (! $batches): ?><tr><td colspan="8" class="muted">No batches yet.</td></tr><?php endif ?>
<?php foreach ($batches as $b): $c = $b['counts']; ?>
<tr><td><?= (int) $b['id'] ?></td><td><?= e($types[$b['type']]['label'] ?? $b['type']) ?></td><td class="num"><?= (int) $b['quantity'] ?></td><td><?= (int) ($c['unused'] ?? 0) ?></td><td><?= (int) ($c['redeemed'] ?? 0) ?></td><td><?= (int) ($c['void'] ?? 0) ?></td>
<td class="small"><?= e(wd_local($b['created_at'], 'M j, g:i A')) ?> · <?= e($b['creator']) ?></td>
<td><?php if (($c['unused'] ?? 0) > 0): ?><form class="inline" method="post" action="<?= site_url('admin/cards/batch/' . (int) $b['id'] . '/void') ?>" data-confirm="Void all unused cards in this batch?"><?= csrf_field() ?><button class="btn ghost sm">Void unused</button></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div></div>
<div class="card"><h3>Recent redemptions</h3><div class="tablewrap"><table><tbody>
<?php if (! $redemptions): ?><tr><td class="muted">None yet.</td></tr><?php endif ?>
<?php foreach ($redemptions as $r): ?><tr><td class="small"><?= e(wd_local($r['redeemed_at'], 'M j, g:i A')) ?></td><td><?= e($types[$r['type']]['label'] ?? $r['type']) ?></td><td class="mono small">…<?= e($r['code_hint']) ?></td><td><?= e($r['player']) ?></td></tr><?php endforeach ?></tbody></table></div></div>
<?= $this->endSection() ?>
