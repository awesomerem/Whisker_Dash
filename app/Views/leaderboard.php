<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="page-head"><div><h1>Leaderboards</h1><p class="muted"><?= e($season['name'] ?? '') ?> · Top 10 in each league. Only server-verified runs count.</p></div>
<?php if (! $me): ?><a class="btn" href="<?= site_url('register') ?>">Join the race</a><?php endif ?></div>
<div class="card"><?= view('partials/boardset', ['boards' => $boards]) ?></div>
<?= $this->endSection() ?>
