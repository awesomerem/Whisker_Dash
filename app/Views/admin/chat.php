<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<h1>Chat moderation</h1>
<div class="card" style="margin-bottom:18px"><h3>Open reports (<?= count($reports) ?>)</h3><div class="tablewrap"><table><thead><tr><th>Message</th><th>Author</th><th>Reported by</th><th></th></tr></thead><tbody>
<?php if (! $reports): ?><tr><td colspan="4" class="muted">No open reports. 🎉</td></tr><?php endif ?>
<?php foreach ($reports as $r): ?><tr><td><?= (int) $r['hidden'] ? '<i class="dim">[removed]</i>' : e($r['body']) ?></td><td><?= e($r['display_name']) ?></td><td class="small"><?= e($r['reporter']) ?></td>
<td style="white-space:nowrap"><?php if (! (int) $r['hidden']): ?><form class="inline" method="post" action="<?= site_url('admin/chat/' . (int) $r['message_id'] . '/hide') ?>"><?= csrf_field() ?><button class="btn bad sm">Remove</button></form><?php endif ?>
<form class="inline" method="post" action="<?= site_url('admin/chat/reports/' . (int) $r['id'] . '/dismiss') ?>"><?= csrf_field() ?><button class="btn ghost sm">Dismiss</button></form></td></tr><?php endforeach ?></tbody></table></div></div>

<div class="card" style="margin-bottom:18px"><h3>Latest messages</h3><p class="small muted">Remove any message at any time. Removed messages show as "removed by moderator" for everyone.</p>
<div class="tablewrap"><table><thead><tr><th>When</th><th>Player</th><th>Message</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($messages as $m): ?>
<tr><td class="small dim"><?= e(wd_local($m['created_at'], 'M j g:i A')) ?></td><td><?= e($m['display_name']) ?><?= (int) ($m['chat_banned'] ?? 0) ? ' <span class="badge suspended">banned</span>' : '' ?></td>
<td><?= (int) $m['hidden'] ? '<i class="dim">[removed]</i>' : e($m['body']) ?></td>
<td style="white-space:nowrap"><?php if (! (int) $m['hidden']): ?><form class="inline" method="post" action="<?= site_url('admin/chat/' . (int) $m['id'] . '/hide') ?>"><?= csrf_field() ?><button class="btn bad sm">Delete</button></form><?php endif ?>
<?php if ($m['user_id']): ?>
<form class="inline" method="post" action="<?= site_url('admin/chat/user/' . (int) $m['user_id'] . '/mute') ?>"><?= csrf_field() ?><input type="hidden" name="minutes" value="10"><button class="btn ghost sm">Mute 10m</button></form>
<?php if ((int) ($m['chat_banned'] ?? 0)): ?><form class="inline" method="post" action="<?= site_url('admin/chat/user/' . (int) $m['user_id'] . '/unban') ?>"><?= csrf_field() ?><button class="btn ghost sm">Unban</button></form>
<?php else: ?><form class="inline" method="post" action="<?= site_url('admin/chat/user/' . (int) $m['user_id'] . '/ban') ?>" data-confirm="Ban this player from chat?"><?= csrf_field() ?><button class="btn ghost sm">Ban</button></form><?php endif ?>
<?php endif ?></td></tr><?php endforeach ?></tbody></table></div></div>

<div class="card"><h3>Moderation log</h3><div class="tablewrap"><table><tbody>
<?php foreach ($log as $l): ?><tr><td class="small dim"><?= e(wd_local($l['created_at'], 'M j g:i A')) ?></td><td><?= e($l['admin_name']) ?></td><td><?= e($l['action']) ?></td><td class="small dim"><?= e($l['target_type']) ?> #<?= (int) $l['target_id'] ?> <?= e($l['detail']) ?></td></tr><?php endforeach ?></tbody></table></div></div>
<?= $this->endSection() ?>
