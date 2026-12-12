<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Batch #<?= (int) $batchId ?> generated</h1>
<div class="flash error">Copy or print these codes now. They are stored hashed and <b>cannot be shown again</b>.</div>
<p><?= count($codes) ?> × <b><?= e($type['label']) ?></b> (<?= e(wd_money($type['price'])) ?> each)<?= $expires ? ' · codes expire ' . e($expires) : '' ?></p>
<p class="no-print"><button class="btn" type="button" data-copy="#codes">Copy all</button> <button class="btn ghost" type="button" data-print>Print</button>
<button class="btn ghost" type="button" data-download="#codes" data-filename="whiskerdash-batch-<?= (int) $batchId ?>.csv">Download CSV</button> <a class="btn ghost" href="<?= site_url('admin/cards') ?>">Done</a></p>
<div class="codes" id="codes"><?php foreach ($codes as $c): ?><div><?= e($c) ?></div><?php endforeach ?></div>
<?= $this->endSection() ?>
