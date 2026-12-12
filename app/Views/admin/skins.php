<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Skin catalog</h1>
<div class="grid g2">
<div class="card"><h3><?= $edit ? 'Edit skin' : 'Add a skin' ?></h3>
<form method="post" action="<?= site_url('admin/skins/save') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
  <label for="sn">Name</label><input id="sn" name="name" type="text" maxlength="40" value="<?= e($edit['name'] ?? '') ?>" required>
  <label for="sl">Slug</label><input id="sl" name="slug" type="text" value="<?= e($edit['slug'] ?? '') ?>" placeholder="auto from name">
  <div class="row"><div><label for="pc">Price (Paw Coins)</label><input id="pc" name="price_coins" type="number" min="0" value="<?= (int) ($edit['price_coins'] ?? 100) ?>"></div>
  <div><label for="ac">Accessory</label><select id="ac" name="accessory"><?php foreach ($accessories as $a): ?><option <?= ($edit['accessory'] ?? 'none') === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach ?></select></div></div>
  <div class="row"><div><label for="c1">Body</label><input id="c1" name="body" type="color" value="<?= e($edit['body'] ?? '#f0913a') ?>"></div>
  <div><label for="c2">Dark</label><input id="c2" name="dark" type="color" value="<?= e($edit['dark'] ?? '#c96f1e') ?>"></div>
  <div><label for="c3">Cream</label><input id="c3" name="cream" type="color" value="<?= e($edit['cream'] ?? '#fff1de') ?>"></div></div>
  <div class="row"><div><label for="c4">Patch colour (optional)</label><input id="c4" name="patch" type="color" value="<?= e($edit['patch'] ?? '#ff9a3d') ?>"></div>
  <div><label class="check"><input type="checkbox" name="bulky" value="1" <?= ! empty($edit['bulky']) ? 'checked' : '' ?>> Bulky body</label>
  <label class="check"><input type="checkbox" name="is_special" value="1" <?= ! empty($edit['is_special']) ? 'checked' : '' ?>> "Special" ribbon</label>
  <label class="check"><input type="checkbox" name="clear_patch" value="1"> No patch</label></div></div>
  <label class="check"><input type="checkbox" name="is_active" value="1" <?= ! $edit || $edit['is_active'] ? 'checked' : '' ?>> Visible in the shop</label>
  <p><button class="btn" type="submit">Save skin</button> <?php if ($edit): ?><a class="btn ghost" href="<?= site_url('admin/skins') ?>">Cancel</a><?php endif ?></p></form></div>
<div class="card"><h3>All skins</h3><div class="tablewrap"><table><thead><tr><th></th><th>Name</th><th class="num">Price</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($skins as $s): ?><tr><td><canvas class="skin-thumb" width="90" height="70" data-scale=".8" data-skin="<?= e(json_encode(wd_skin($s))) ?>"></canvas></td>
<td><?= e($s['name']) ?> <?= (int) $s['is_default'] ? '<span class="badge">default</span>' : '' ?></td><td class="num"><?= (int) $s['price_coins'] ?></td><td><?= (int) $s['is_active'] ? '<span class="badge active">active</span>' : '<span class="badge">hidden</span>' ?></td>
<td><a class="btn ghost sm" href="?edit=<?= (int) $s['id'] ?>">Edit</a></td></tr><?php endforeach ?></tbody></table></div></div>
</div>
<?= $this->endSection() ?>
