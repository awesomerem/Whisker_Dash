<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="card" style="max-width:820px;margin:0 auto">
<h1>Privacy Notice</h1>
<h3>What we keep</h3><p>Your email, display name, a password hash (never the password), your runs and scores, purchases, and chat messages. Chat messages are deleted after <?= (int) $cfg->chatRetentionDays ?> days.</p>
<h3>What is public</h3><p>Only your display name, best score, best survival time and chat messages. Your email is never shown to other players. You can hide yourself from the leaderboards in Profile → Privacy.</p>
<h3>Your controls</h3><p>You can export all of your data (JSON or CSV) and delete your account from the Profile page. Deleting removes your personal data; anonymous billing records are kept.</p>
<h3>Cookies</h3><p>One session cookie keeps you logged in and protects forms. There is no tracking or advertising.</p>
</div>
<?= $this->endSection() ?>
