<?php
$me   = $me ?? null;
$path = trim(service('request')->getUri()->getPath(), '/');
$on   = static fn (string $p) => $path === $p ? ' on' : '';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= csrf_hash() ?>">
<title><?= e($title ?? 'Whisker Dash') ?></title>
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<nav class="nav"><div class="wrap">
  <a class="brand" href="<?= $me ? site_url($me['role'] === 'platform_admin' ? 'admin' : 'dashboard') : site_url('/') ?>">🐾 Whisker<span>Dash</span></a>
  <a class="link<?= $on('leaderboard') ?>" href="<?= site_url('leaderboard') ?>">Leaderboards</a>
  <?php if ($me && $me['role'] !== 'platform_admin'): ?>
    <a class="link<?= $on('dashboard') ?>" href="<?= site_url('dashboard') ?>">Dashboard</a>
    <a class="link<?= $on('play') ?>" href="<?= site_url('play') ?>">Play</a>
    <a class="link<?= $on('shop') ?>" href="<?= site_url('shop') ?>">Shop</a>
    <a class="link<?= $on('profile') ?>" href="<?= site_url('profile') ?>">Profile</a>
  <?php elseif ($me): ?>
    <a class="link" href="<?= site_url('admin') ?>">Admin console</a>
  <?php endif ?>
  <span class="sp"></span>
  <?php if ($me): ?>
    <?php if ($navSub): ?><span class="pill"><span class="badge <?= e($navSub['plan']) ?>"><?= e($navSub['plan_name']) ?></span><?= $navSub['is_trial'] ? ' trial' : '' ?></span><?php endif ?>
    <?php if ($me['role'] !== 'platform_admin'): ?><span class="pill coin" title="Paw Coins">🐾 <?= number_format((int) $navCoins) ?></span><?php endif ?>
    <form method="post" action="<?= site_url('logout') ?>"><?= csrf_field() ?><button class="btn ghost sm" type="submit">Log out</button></form>
  <?php else: ?>
    <a class="link<?= $on('login') ?>" href="<?= site_url('login') ?>">Log in</a>
    <a class="btn sm" href="<?= site_url('register') ?>">Start free trial</a>
  <?php endif ?>
</div></nav>
<main id="main" class="page"><div class="wrap">
  <?= view('partials/flash') ?>
  <?= $this->renderSection('content') ?>
</div></main>
<footer><div class="wrap">Whisker Dash — a class project (MCS 534). Access cards are free prototype codes; no real money is used. ·
  <a href="<?= site_url('terms') ?>">Terms</a> · <a href="<?= site_url('privacy') ?>">Privacy</a></div></footer>
<script src="<?= base_url('assets/js/cat.js?v=2') ?>"></script>
<script src="<?= base_url('assets/js/app.js?v=2') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
