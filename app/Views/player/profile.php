<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php $me = $me; $isFree = $sub['plan'] === 'free'; ?>
<div class="page-head"><div><h1><?= e($me['display_name']) ?></h1><p class="muted" style="margin:0"><?= e($me['email']) ?> · member since <?= e(wd_local($me['created_at'], 'M j, Y')) ?></p></div>
<span class="pill"><span class="badge <?= e($sub['plan']) ?>"><?= e($sub['plan_name']) ?></span> <?= e($sub['status']) ?></span></div>

<div class="grid g2">
<div class="card" id="subscription">
  <h2>Subscription</h2>
  <?php if ($sub['expires_at'] && in_array($sub['status'], ['trialing', 'active'], true)): ?>
    <div class="timer"><span data-countdown data-expires="<?= (int) $sub['expires_at'] ?>" data-now="<?= (int) $sub['now'] ?>"></span></div>
    <p class="muted"><b data-hours></b> hours left on <?= $sub['is_trial'] ? 'your free trial' : 'your ' . e($sub['plan_name']) . ' plan' ?> · ends <?= e(wd_local($sub['expires_at'])) ?> (Philippine time).<br>The clock runs whether or not you are logged in.</p>
  <?php elseif ($sub['status'] === 'grace'): ?>
    <div class="timer" style="color:var(--warn)">Grace period</div>
    <p class="muted">Paid time ended. Benefits stay on until <b><?= e(wd_local($sub['grace_ends'])) ?></b>. Redeem a card to keep going.</p>
  <?php else: ?>
    <div class="timer">Free plan</div><p class="muted">Redeem an access card to unlock unlimited runs, rankings, chat and skins.</p>
  <?php endif ?>
  <?php if ($sub['banked_seconds'] > 0): ?><p class="small">⏸ Regular time paused while Premium is active: <b><?= e(wd_left($sub['banked_seconds'])) ?></b> will resume afterwards.</p><?php endif ?>
  <?php if ($sub['queued_hours'] > 0): ?><p class="small">⏭ Queued Regular time: <b><?= (int) $sub['queued_hours'] ?> hours</b> starts when Premium ends.</p><?php endif ?>
  <p class="small dim">Your equipped skin: <?= e($skin['name']) ?> · Valid runs: <?= (int) $stats['runs'] ?> · Best score: <?= (int) $stats['best_score'] ?> · Dogs dodged: <?= (int) ($stats['dogs_total'] ?? 0) ?> · Best streak: <?= (int) ($stats['best_streak'] ?? 0) ?></p>
  <?php foreach (($badges ?? []) as $b): ?><span class="badge badge-season" title="<?= e($b['season']) ?>">🏅 <?= e($b['season']) ?> · #<?= (int) $b['rank'] ?> <?= e($b['league']) ?></span> <?php endforeach ?>
</div>

<div class="card" id="redeem">
  <h2>Redeem an access card</h2>
  <p class="muted small">Enter the 12-character code (XXXX-XXXX-XXXX). Cards add 30 days, or Paw Coins. Prototype codes — no real money.</p>
  <form method="post" action="<?= site_url('profile/redeem') ?>"><?= csrf_field() ?>
    <div class="row"><div><label for="code">Access card code</label><input id="code" name="code" type="text" class="mono" placeholder="ABCD-EFGH-JKMN" maxlength="20" autocomplete="off" required></div>
    <button class="btn" type="submit">Redeem</button></div>
  </form>
  <p class="small dim">Same-plan cards stack. A Premium card on Regular starts Premium now and pauses your Regular time. A Regular card on Premium is queued. Too many wrong codes locks redeeming for an hour.</p>
</div>
</div>

<div class="grid g2" style="margin-top:18px">
<div class="card" id="account">
  <h2>Account</h2>
  <form method="post" action="<?= site_url('profile') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="name">
    <label for="dn">Display name</label><div class="row"><input id="dn" name="display_name" type="text" value="<?= e($me['display_name']) ?>" maxlength="20" required><button class="btn sm" type="submit">Save</button></div></form>
  <form method="post" action="<?= site_url('profile') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label for="cp">Current password</label><input id="cp" name="current_password" type="password" autocomplete="current-password" required>
    <label for="np">New password</label><div class="row"><input id="np" name="new_password" type="password" autocomplete="new-password" minlength="8" required><button class="btn sm" type="submit">Change</button></div></form>
</div>
<div class="card" id="privacy">
  <h2>Privacy and data</h2>
  <form method="post" action="<?= site_url('profile') ?>"><?= csrf_field() ?><input type="hidden" name="action" value="privacy">
    <label class="check"><input type="checkbox" name="optout" value="1" <?= $me['leaderboard_optout'] ? 'checked' : '' ?>> Hide me from the public leaderboards</label>
    <button class="btn sm" type="submit">Save</button></form>
  <p style="margin-top:14px"><b>Export my data:</b>
    <a class="btn ghost sm" href="<?= site_url('profile/export?format=json') ?>">JSON</a>
    <a class="btn ghost sm" href="<?= site_url('profile/export?format=csv&table=runs') ?>">Runs CSV</a>
    <a class="btn ghost sm" href="<?= site_url('profile/export?format=csv&table=invoices') ?>">Invoices CSV</a>
    <a class="btn ghost sm" href="<?= site_url('profile/export?format=csv&table=ledger') ?>">Coins CSV</a></p>
  <details><summary class="muted" style="cursor:pointer">Delete my account…</summary>
    <form method="post" action="<?= site_url('profile/delete') ?>" data-confirm="This permanently deletes your account. Continue?"><?= csrf_field() ?>
      <label for="dp">Password</label><input id="dp" name="password" type="password" required>
      <label for="dc">Type DELETE to confirm</label><input id="dc" name="confirm" type="text" required>
      <p><button class="btn bad sm" type="submit">Delete account</button></p></form></details>
</div>
</div>

<div class="grid g2" style="margin-top:18px">
<div class="card"><h2>Invoices</h2><div class="tablewrap"><table><thead><tr><th>No.</th><th>Item</th><th class="num">Amount</th><th>Paid via</th><th>Date</th></tr></thead><tbody>
<?php if (! $invoices): ?><tr><td colspan="5" class="muted">No invoices yet.</td></tr><?php endif ?>
<?php foreach ($invoices as $i): $pay = $payments[(int) $i['id']] ?? null; ?>
<tr><td class="mono small"><?= e($i['number']) ?></td><td><?= e($i['description']) ?></td><td class="num"><?= e(wd_money($i['amount'])) ?></td><td><?= e($pay['method'] ?? '—') ?></td><td class="small"><?= e(wd_local($i['issued_at'], 'M j, Y')) ?></td></tr>
<?php endforeach ?></tbody></table></div></div>
<div class="card"><h2>Paw Coin history</h2><div class="tablewrap"><table><thead><tr><th>Date</th><th>What</th><th class="num">Coins</th><th class="num">Balance</th></tr></thead><tbody>
<?php if (! $ledger): ?><tr><td colspan="4" class="muted">No coin activity yet.</td></tr><?php endif ?>
<?php foreach ($ledger as $l): ?>
<tr><td class="small"><?= e(wd_local($l['created_at'], 'M j')) ?></td><td><?= e($l['type']) ?> <span class="dim small"><?= e($l['ref']) ?></span></td><td class="num" style="color:var(--<?= $l['amount'] >= 0 ? 'good' : 'bad' ?>)"><?= ($l['amount'] > 0 ? '+' : '') . (int) $l['amount'] ?></td><td class="num"><?= (int) $l['balance_after'] ?></td></tr>
<?php endforeach ?></tbody></table></div></div>
</div>

<div class="card" style="margin-top:18px"><h2>Game history</h2><div class="tablewrap"><table><thead><tr><th>Started</th><th class="num">Score</th><th class="num">Survived</th><th class="num">Dogs</th><th class="num">Top speed</th><th>Plan</th><th>League</th><th>Status</th></tr></thead><tbody>
<?php if (! $runs): ?><tr><td colspan="7" class="muted">No runs yet.</td></tr><?php endif ?>
<?php foreach ($runs as $r): ?>
<tr><td class="small"><?= e(wd_local($r['started_at'], 'M j, g:i A')) ?></td><td class="num"><b><?= (int) $r['score'] ?></b></td><td class="num"><?= e(wd_duration((int) $r['duration_ms'])) ?></td><td class="num"><?= (int) ($r['dogs_dodged'] ?? 0) ?></td><td class="num"><?= (int) $r['max_speed'] ?></td><td><?= e($r['plan_at_time']) ?></td><td><?= e($r['league']) ?></td><td><span class="badge <?= e($r['validation_status']) ?>"><?= e($r['validation_status']) ?></span></td></tr>
<?php endforeach ?></tbody></table></div></div>
<?= $this->endSection() ?>
