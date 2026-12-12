<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="page-head"><div><h1>Skin shop</h1>
<p class="muted" style="margin:0"><?php if ($plan['buy_skins']): ?>Spend Paw Coins on skins. Skins you buy are yours forever.
<?php elseif ($sub['plan'] === 'premium'): ?>Premium includes every skin while your plan is active, so the shop is closed. Skins you already bought stay yours.
<?php else: ?>Buying skins is a Regular-plan feature. You can still see what is on offer.<?php endif ?></p></div>
<span class="pill coin">🐾 <?= number_format((int) $balance) ?> Paw Coins</span></div>

<div class="skins">
<?php foreach ($skins as $s):
  $json = e(json_encode(wd_skin($s))); ?>
  <div class="card skin <?= ! empty($s['is_special']) ? 'special ' : '' ?><?= $s['state'] === 'equipped' ? 'eq' : '' ?>">
    <?php if (! empty($s['is_special'])): ?><span class="ribbon">Special</span><?php endif ?>
    <canvas class="skin-thumb" width="190" height="140" data-skin="<?= $json ?>" data-scale="1.5"></canvas>
    <h3 style="margin:0"><?= e($s['name']) ?></h3>
    <div class="muted small"><?= $s['is_default'] ? 'Default' : ((int) $s['price_coins'] . ' Paw Coins') ?><?= ! empty($s['included']) ? ' · included with Premium' : '' ?></div>
    <?php if ($s['state'] === 'equipped'): ?><span class="badge active">Equipped</span>
    <?php elseif ($s['state'] === 'usable'): ?>
      <form method="post" action="<?= site_url('shop/equip/' . (int) $s['id']) ?>"><?= csrf_field() ?><button class="btn good sm" type="submit">Equip</button></form>
    <?php elseif ($s['state'] === 'buyable'): ?>
      <form method="post" action="<?= site_url('shop/buy/' . (int) $s['id']) ?>" data-confirm="Buy <?= e($s['name']) ?> for <?= (int) $s['price_coins'] ?> Paw Coins?"><?= csrf_field() ?><button class="btn sm" type="submit">Buy · <?= (int) $s['price_coins'] ?> 🐾</button></form>
    <?php elseif ($s['state'] === 'too_expensive'): ?><button class="btn sm" disabled>Not enough coins</button>
    <?php elseif ($s['state'] === 'locked'): ?><span class="badge">Owned · locked on <?= e($plan['name']) ?></span><span class="small dim">Redeem a Regular card to wear it again.</span>
    <?php else: ?><span class="badge">Regular plan only</span><?php endif ?>
  </div>
<?php endforeach ?>
</div>

<h2 id="powerups" style="margin-top:26px">Power-ups</h2>
<p class="muted">Available on every plan. You start each run with one of each power-up you hold (and have switched on). Slow-Mo: press <b>S</b> or tap the clock during a run.</p>
<div class="grid g2">
<?php foreach ($powerups as $p): ?>
  <div class="card powerup">
    <div class="pu-ico"><?= $p['slug'] === 'shield' ? '🛡️' : '⏱️' ?></div>
    <div style="flex:1"><h3 style="margin:0"><?= e($p['name']) ?> <span class="dim small">× <?= (int) $p['qty'] ?></span></h3>
    <div class="muted small"><?= e($p['description']) ?></div>
    <div class="row" style="margin-top:8px;align-items:center">
      <form method="post" action="<?= site_url('shop/powerup/buy/' . (int) $p['id']) ?>"><?= csrf_field() ?>
        <button class="btn sm" type="submit" <?= ((int) $p['qty'] >= (int) $powerupMax || $balance < (int) $p['price_coins']) ? 'disabled' : '' ?>>Buy · <?= (int) $p['price_coins'] ?> 🐾</button></form>
      <?php if ((int) $p['qty'] > 0): ?><form method="post" action="<?= site_url('shop/powerup/toggle/' . (int) $p['id']) ?>"><?= csrf_field() ?>
        <button class="btn ghost sm" type="submit"><?= (int) $p['equipped'] ? 'On — tap to switch off' : 'Off — tap to switch on' ?></button></form><?php endif ?>
    </div>
    <?php if ((int) $p['qty'] >= (int) $powerupMax): ?><div class="small dim">You hold the maximum (<?= (int) $powerupMax ?>).</div><?php endif ?></div>
  </div>
<?php endforeach ?>
</div>

<div class="grid g2" style="margin-top:22px">
<div class="card"><h2>Need Paw Coins?</h2><p class="muted">Coin cards (100 / 250 / 500 coins) are redeemed like access cards.</p><a class="btn" href="<?= site_url('profile#redeem') ?>">Redeem a card</a></div>
<div class="card"><h2>Recent coin activity</h2><div class="tablewrap"><table><tbody>
<?php if (! $ledger): ?><tr><td class="muted">Nothing yet.</td></tr><?php endif ?>
<?php foreach ($ledger as $l): ?><tr><td class="small"><?= e(wd_local($l['created_at'], 'M j')) ?></td><td><?= e($l['type']) ?> <span class="dim small"><?= e($l['ref']) ?></span></td><td class="num"><?= ($l['amount'] > 0 ? '+' : '') . (int) $l['amount'] ?></td></tr><?php endforeach ?>
</tbody></table></div></div>
</div>
<?= $this->endSection() ?>
