<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php $q = static fn (array $o) => '?' . http_build_query(array_merge(['league' => $league, 'metric' => $metric], $o)); ?>
<div class="page-head"><h1>Full rankings</h1>
<?php if ($mine): ?><span class="pill">You: #<?= (int) $mine['rank'] ?> of <?= (int) $mine['total'] ?></span><?php endif ?></div>
<div class="card">
  <div class="tabs">
    <a class="<?= $league === 'paid' ? 'on' : '' ?>" href="<?= $q(['league' => 'paid', 'page' => 1]) ?>">Paid league</a>
    <a class="<?= $league === 'free' ? 'on' : '' ?>" href="<?= $q(['league' => 'free', 'page' => 1]) ?>">Free league</a>
    <span style="flex:1"></span>
    <a class="<?= $metric === 'score' ? 'on' : '' ?>" href="<?= $q(['metric' => 'score', 'page' => 1]) ?>">Best score</a>
    <a class="<?= $metric === 'time' ? 'on' : '' ?>" href="<?= $q(['metric' => 'time', 'page' => 1]) ?>">Longest survival</a>
    <a class="<?= $metric === 'dogs' ? 'on' : '' ?>" href="<?= $q(['metric' => 'dogs', 'page' => 1]) ?>">Dogs dodged</a>
  </div>
  <?= view('partials/board', ['rows' => $rows, 'metric' => $metric]) ?>
  <p class="small dim"><?= (int) $total ?> ranked players · page <?= (int) $page ?> of <?= (int) $pages ?></p>
  <p><?php if ($page > 1): ?><a class="btn ghost sm" href="<?= $q(['page' => $page - 1]) ?>">← Prev</a> <?php endif ?>
  <?php if ($page < $pages): ?><a class="btn ghost sm" href="<?= $q(['page' => $page + 1]) ?>">Next →</a><?php endif ?></p>
</div>
<?= $this->endSection() ?>
