<?php /** @var bool $canChat */
$cfgJson = json_encode([
    'pollUrl' => site_url('api/chat'), 'sendUrl' => site_url('api/chat'), 'reportUrl' => rtrim(site_url('api/chat'), '/') . '/{id}/report',
    'csrf' => csrf_hash(), 'csrfHeader' => config('Security')->headerName, 'canReport' => true,
], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG);
?>
<section id="chat" class="card" data-config="<?= e($cfgJson) ?>" aria-label="Global chat">
  <header>💬 Global chat <span>● live</span></header>
  <div class="chat-list" aria-live="polite"></div>
  <?php if ($canChat): ?>
  <form autocomplete="off">
    <input type="text" name="body" maxlength="<?= (int) $chatMax ?>" placeholder="Say something nice…" aria-label="Chat message">
    <button class="btn sm" type="submit">Send</button>
    <div class="chat-error" role="alert"></div>
  </form>
  <?php else: ?>
  <div class="chat-note">Chat is read-only on the Free plan. <a href="<?= site_url('profile#redeem') ?>">Redeem an access card</a> to join in.</div>
  <?php endif ?>
</section>
<script src="<?= base_url('assets/js/chat.js') ?>"></script>
