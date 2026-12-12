<?php $path = trim(service('request')->getUri()->getPath(), '/'); $on = static fn (string $p) => ($p === 'admin' ? $path === 'admin' : str_starts_with($path, $p)) ? ' on' : ''; ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="<?= csrf_hash() ?>">
<title><?= e($title ?? 'Admin') ?> — Whisker Dash admin</title>
<link rel="stylesheet" href="<?= base_url('assets/css/app.css') ?>">
</head>
<body>
<div class="admin-shell">
<aside class="side">
  <a class="brand" href="<?= site_url('admin') ?>">🐾 Whisker<span>Dash</span> <span class="badge admin">Admin</span></a>
  <a class="link<?= $on('admin') ?>" href="<?= site_url('admin') ?>">Overview</a>
  <a class="link<?= $on('admin/players') ?>" href="<?= site_url('admin/players') ?>">Players</a>
  <a class="link<?= $on('admin/runs') ?>" href="<?= site_url('admin/runs') ?>">Runs</a>
  <a class="link<?= $on('admin/chat') ?>" href="<?= site_url('admin/chat') ?>">Chat moderation</a>
  <a class="link<?= $on('admin/cards') ?>" href="<?= site_url('admin/cards') ?>">Access cards</a>
  <a class="link<?= $on('admin/skins') ?>" href="<?= site_url('admin/skins') ?>">Skin catalog</a>
  <a class="link<?= $on('admin/seasons') ?>" href="<?= site_url('admin/seasons') ?>">Seasons</a>
  <a class="link<?= $on('admin/system') ?>" href="<?= site_url('admin/system') ?>">System</a>
  <hr style="border:0;border-top:1px solid var(--line);margin:14px 0">
  <a class="link" href="<?= site_url('leaderboard') ?>">Public leaderboard ↗</a>
  <div class="small dim" style="padding:8px 12px"><?= e($me['display_name']) ?></div>
  <form method="post" action="<?= site_url('logout') ?>" style="padding:0 12px"><?= csrf_field() ?><button class="btn ghost sm" type="submit">Log out</button></form>
</aside>
<div class="main">
  <?= view('partials/flash') ?>
  <?= $this->renderSection('content') ?>
</div>
</div>
<script src="<?= base_url('assets/js/cat.js?v=2') ?>"></script>
<script src="<?= base_url('assets/js/app.js?v=2') ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
