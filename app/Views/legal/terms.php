<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<div class="card" style="max-width:820px;margin:0 auto">
<h1>Terms of Service</h1>
<p class="muted">Whisker Dash is a class project (MCS 534). It is a prototype, provided as is.</p>
<h3>Accounts</h3><p>One account per email address. You must be at least <?= (int) $cfg->minAge ?> years old. Keep your password private.</p>
<h3>Plans and access time</h3>
<ul>
<li>New accounts receive a <?= (int) round($cfg->trialHours / 24) ?>-day free trial with Regular benefits. When it ends you move to Free.</li>
<li>Access cards add <?= (int) $cfg->cardHours ?> hours (30 days). Time counts down in real time whether or not you are logged in.</li>
<li>A card for the same plan adds to your current end date. A Premium card on top of Regular starts Premium now and pauses the remaining Regular time, which resumes afterwards. A Regular card on top of Premium is queued until Premium ends.</li>
<li>When paid time ends you keep your benefits for a <?= (int) $cfg->graceHours ?>-hour grace period.</li>
<li>Access cards are prototype codes with no cash value. No real payments are taken.</li>
</ul>
<h3>Skins and Paw Coins</h3><p>Skins you buy are yours permanently, but you can only use them while your plan allows it. Paw Coins have no cash value and are not refundable.</p>
<h3>Fair play</h3><p>Every run is re-played on the server. Runs that cannot be verified are not ranked. Cheating can lead to removal from the leaderboards or suspension.</p>
<h3>Chat</h3><p>Be kind. Links, spam and abuse are not allowed. Moderators may remove messages and mute or ban accounts.</p>
</div>
<?= $this->endSection() ?>
