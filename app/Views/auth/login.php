<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="card auth">
  <h1>Welcome back</h1>
  <form method="post" action="<?= site_url('login') ?>"><?= csrf_field() ?>
    <label for="email">Email</label><input id="email" name="email" type="email" value="<?= e(old('email')) ?>" autocomplete="email" required autofocus>
    <label for="pw">Password</label><input id="pw" name="password" type="password" autocomplete="current-password" required>
    <p style="margin-top:18px"><button class="btn" type="submit" style="width:100%">Log in</button></p>
  </form>
  <p class="muted small center">New here? <a href="<?= site_url('register') ?>">Start your 7-day free trial</a></p>
</div>
<?= $this->endSection() ?>
