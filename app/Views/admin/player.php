<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="page-head"><div><h1><?= e($u['display_name']) ?></h1><p class="muted" style="margin:0"><?= e($u['email']) ?> · joined <?= e(wd_local($u['created_at'], 'M j, Y')) ?> · last login <?= e(wd_local($u['last_login_at'])) ?></p></div>
<div><span class="badge <?= e($state['plan']) ?>"><?= e($state['plan_name']) ?></span> <span class="badge <?= e($state['status']) ?>"><?= e($state['status']) ?></span> <?= $tenant['status'] === 'suspended' ? '<span class="badge suspended">suspended</span>' : '' ?></div></div>
<div class="grid g4" style="margin-bottom:18px">
  <div class="stat"><b><?= (int) $stats['best_score'] ?></b><span>Best score</span></div><div class="stat"><b><?= e(wd_duration($stats['best_ms'])) ?></b><span>Longest run</span></div>
  <div class="stat"><b><?= (int) $stats['runs'] ?></b><span>Valid runs</span></div><div class="stat"><b><?= (int) $tenant['coin_balance'] ?></b><span>Paw Coins</span></div>
</div>
<div class="card" style="margin-bottom:18px"><h3>Account status</h3>
  <p class="small muted">Plan ends: <?= $state['expires_at'] ? e(wd_local($state['expires_at'])) : '—' ?> · banked <?= e(wd_left($state['banked_seconds'])) ?> · queued <?= (int) $state['queued_hours'] ?> h</p>
  <form method="post" action="<?= site_url('admin/players/' . (int) $u['id'] . '/status') ?>" class="row"><?= csrf_field() ?>
    <div><label for="rs">Reason (logged)</label><input id="rs" name="reason" type="text" maxlength="120"></div>
    <?php if ($tenant['status'] === 'suspended'): ?><button class="btn good" name="action" value="reactivate">Reactivate</button>
    <?php else: ?><button class="btn bad" name="action" value="suspend" data-confirm="Suspend this player?">Suspend</button><?php endif ?></form>
  <form method="post" action="<?= site_url('admin/chat/user/' . (int) $u['id'] . '/hideall') ?>" style="margin-top:8px" data-confirm="Remove all of this player's chat messages?"><?= csrf_field() ?><button class="btn ghost sm">Remove all their chat messages</button></form></div>
<div class="grid g2">
<div class="card"><h3>Recent runs</h3><div class="tablewrap"><table><thead><tr><th>When</th><th class="num">Score</th><th class="num">Time</th><th>Status</th></tr></thead><tbody>
<?php foreach ($runs as $r): ?><tr><td class="small"><?= e(wd_local($r['started_at'], 'M j, g:i A')) ?></td><td class="num"><?= (int) $r['score'] ?></td><td class="num"><?= e(wd_duration((int) $r['duration_ms'])) ?></td><td><span class="badge <?= e($r['validation_status']) ?>"><?= e($r['validation_status']) ?></span></td></tr><?php endforeach ?></tbody></table></div></div>
<div class="card"><h3>Invoices</h3><div class="tablewrap"><table><tbody>
<?php if (! $invoices): ?><tr><td class="muted">None.</td></tr><?php endif ?>
<?php foreach ($invoices as $i): ?><tr><td class="mono small"><?= e($i['number']) ?></td><td><?= e($i['description']) ?></td><td class="num"><?= e(wd_money($i['amount'])) ?></td></tr><?php endforeach ?></tbody></table></div></div>
<div class="card"><h3>Coin ledger</h3><div class="tablewrap"><table><tbody>
<?php foreach ($ledger as $l): ?><tr><td class="small"><?= e(wd_local($l['created_at'], 'M j')) ?></td><td><?= e($l['type']) ?></td><td class="num"><?= ($l['amount'] > 0 ? '+' : '') . (int) $l['amount'] ?></td><td class="num dim"><?= (int) $l['balance_after'] ?></td></tr><?php endforeach ?></tbody></table></div>
  <h3 style="margin-top:14px">Owned skins</h3><p class="small"><?= $skins ? e(implode(', ', array_column($skins, 'name'))) : 'None bought.' ?></p></div>
<div class="card"><h3>Chat and moderation</h3>
<?php foreach ($chat as $m): ?><div class="small"><span class="dim"><?= e(wd_local($m['created_at'], 'M j g:i A')) ?></span> <?= (int) $m['hidden'] ? '<i class="dim">[removed]</i>' : e($m['body']) ?></div><?php endforeach ?>
<?php if (! $chat): ?><p class="muted small">No messages.</p><?php endif ?>
<?php foreach ($modlog as $m): ?><div class="small dim">⚖ <?= e($m['action']) ?> · <?= e(wd_local($m['created_at'], 'M j')) ?></div><?php endforeach ?></div>
</div>
<?= $this->endSection() ?>
