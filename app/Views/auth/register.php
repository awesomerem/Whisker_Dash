<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="card auth">
  <h1>Start your free trial</h1>
  <p class="muted"><?= (int) round($cfg->trialHours / 24) ?> days of Regular benefits. No card needed. One account per email.</p>
  <form method="post" action="<?= site_url('register') ?>"><?= csrf_field() ?>
    <label for="email">Email</label><input id="email" name="email" type="email" value="<?= e(old('email')) ?>" autocomplete="email" required>
    <label for="dn">Display name <span class="dim">(shown on leaderboards and chat)</span></label>
    <input id="dn" name="display_name" type="text" value="<?= e(old('display_name')) ?>" maxlength="20" required>
    <label for="pw">Password <span class="dim">(8+ characters, a letter and a number)</span></label>
    <input id="pw" name="password" type="password" autocomplete="new-password" minlength="8" required>
    <label class="check"><input type="checkbox" name="age" value="1" required> I am at least <?= (int) $cfg->minAge ?> years old.</label>
    <label class="check"><input type="checkbox" name="terms" value="1" required> I accept the <a href="<?= site_url('terms') ?>" target="_blank">Terms</a> and <a href="<?= site_url('privacy') ?>" target="_blank">Privacy Notice</a>.</label>
    <p><button class="btn" type="submit" style="width:100%">Create account</button></p>
  </form>
  <p class="muted small center">Already have an account? <a href="<?= site_url('login') ?>">Log in</a></p>
</div>
<?= $this->endSection() ?>
