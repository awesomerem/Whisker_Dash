<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="page-head"><h1>Players <span class="dim small">(<?= (int) $total ?>)</span></h1></div>
<form method="get" class="card flat row" style="margin-bottom:14px">
  <div><label for="q">Search email or name</label><input id="q" type="search" name="q" value="<?= e($q) ?>"></div>
  <div><label for="pl">Plan</label><select id="pl" name="plan"><option value="">All</option><?php foreach (['free', 'regular', 'premium'] as $p): ?><option <?= $plan === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach ?></select></div>
  <div><label for="st">Account</label><select id="st" name="status"><option value="">All</option><option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option></select></div>
  <button class="btn" type="submit">Filter</button>
</form>
<div class="card"><div class="tablewrap"><table><thead><tr><th>Player</th><th>Email</th><th>Plan</th><th>Ends</th><th class="num">Coins</th><th>Last login</th><th></th></tr></thead><tbody>
<?php if (! $rows): ?><tr><td colspan="7" class="muted">No players match.</td></tr><?php endif ?>
<?php foreach ($rows as $r): $st = $r['state']; ?>
<tr><td><a href="<?= site_url('admin/players/' . (int) $r['id']) ?>"><?= e($r['display_name']) ?></a> <?= $r['tenant_status'] === 'suspended' ? '<span class="badge suspended">suspended</span>' : '' ?></td>
<td class="small"><?= e($r['email']) ?></td>
<td><span class="badge <?= e($st['plan']) ?>"><?= e($st['plan_name']) ?></span> <span class="badge <?= e($st['status']) ?>"><?= e($st['status']) ?></span></td>
<td class="small"><?= $st['expires_at'] ? e(wd_local($st['expires_at'], 'M j, Y g:i A')) : '—' ?></td>
<td class="num"><?= (int) $r['coin_balance'] ?></td><td class="small"><?= e(wd_local($r['last_login_at'], 'M j, g:i A')) ?></td>
<td><a class="btn ghost sm" href="<?= site_url('admin/players/' . (int) $r['id']) ?>">Open</a></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="small dim">Page <?= (int) $page ?> of <?= (int) $pages ?>
<?php $qs = static fn (int $p) => '?' . http_build_query(['q' => $q, 'plan' => $plan, 'status' => $status, 'page' => $p]); ?>
<?php if ($page > 1): ?> · <a href="<?= $qs($page - 1) ?>">← Prev</a><?php endif ?><?php if ($page < $pages): ?> · <a href="<?= $qs($page + 1) ?>">Next →</a><?php endif ?></p></div>
<?= $this->endSection() ?>
