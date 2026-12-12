<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="card auth center">
  <h1>Check your email</h1>
  <p class="muted">We sent a verification link to <b><?= e($email) ?></b>. Click it, then log in.</p>
  <?php if (! empty($devLink)): ?><p class="flash info small">Local mode: no mail server is configured, so here is your link: <br><a href="<?= e($devLink) ?>">Verify my email</a></p><?php endif ?>
</div>
<?= $this->endSection() ?>
