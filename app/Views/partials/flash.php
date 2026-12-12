<?php $ok = session()->getFlashdata('success'); $err = session()->getFlashdata('error'); $errs = session()->getFlashdata('errors'); ?>
<?php if ($ok): ?><div class="flash success" data-auto role="status"><?= e($ok) ?></div><?php endif ?>
<?php if ($err): ?><div class="flash error" role="alert"><?= e($err) ?></div><?php endif ?>
<?php if (is_array($errs) && $errs): ?><div class="flash error" role="alert">Please fix the following:<ul><?php foreach ($errs as $m): ?><li><?= e($m) ?></li><?php endforeach ?></ul></div><?php endif ?>
