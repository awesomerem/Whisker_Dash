<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Overview</h1>
<?php if ($alerts['reports'] || $alerts['flagged']): ?>
<div class="flash error"><?php if ($alerts['reports']): ?><a href="<?= site_url('admin/chat') ?>"><?= (int) $alerts['reports'] ?> open chat report(s)</a> <?php endif ?>
<?php if ($alerts['flagged']): ?>· <a href="<?= site_url('admin/runs?status=flagged') ?>"><?= (int) $alerts['flagged'] ?> flagged run(s) to review</a><?php endif ?></div>
<?php endif ?>
<div class="grid g4" style="margin-bottom:18px">
  <div class="stat"><b><?= (int) $cards['players'] ?></b><span>Active players</span></div>
  <div class="stat"><b><?= (int) $cards['trial'] ?></b><span>On free trial</span></div>
  <div class="stat"><b><?= (int) $cards['grace'] ?></b><span>In grace period</span></div>
  <div class="stat"><b><?= (int) $cards['active24'] ?></b><span>Logged in (24 h)</span></div>
  <div class="stat"><b><?= (int) $cards['runs'] ?></b><span>Runs today</span></div>
  <div class="stat"><b><?= (int) $cards['redeemed'] ?></b><span>Cards redeemed (month)</span></div>
  <div class="stat"><b><?= e(wd_money($cards['revenue'])) ?></b><span>Card value redeemed</span></div>
  <div class="stat"><b><?= (int) array_sum($mix) ?></b><span>Players by plan: F <?= (int) $mix['free'] ?> · R <?= (int) $mix['regular'] ?> · P <?= (int) $mix['premium'] ?></span></div>
</div>
<?php $max = static fn (array $a) => max(1, ...$a); $mr = $max($runsPerDay); $ms = $max($signups); ?>
<div class="grid g2">
  <div class="card"><h3>Runs per day (14 days)</h3><div class="bars"><?php foreach ($runsPerDay as $i => $v): ?><div title="<?= e($days[$i]) ?>: <?= (int) $v ?>" style="height:<?= max(2, (int) round($v / $mr * 100)) ?>%"></div><?php endforeach ?></div>
    <div class="legend"><span><?= e($days[0]) ?></span><span style="flex:1"></span><span><?= e(end($days)) ?></span></div></div>
  <div class="card"><h3>New sign-ups (14 days)</h3><div class="bars"><?php foreach ($signups as $i => $v): ?><div class="b2" title="<?= e($days[$i]) ?>: <?= (int) $v ?>" style="height:<?= max(2, (int) round($v / $ms * 100)) ?>%"></div><?php endforeach ?></div>
    <div class="legend"><span><?= e($days[0]) ?></span><span style="flex:1"></span><span><?= e(end($days)) ?></span></div></div>
</div>
<?= $this->endSection() ?>
