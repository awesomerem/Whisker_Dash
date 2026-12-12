<?= $this->extend('layouts/admin') ?>
<?= $this->section('content') ?>
<div class="page-head"><h1>Runs <span class="dim small">(<?= (int) $total ?>)</span></h1>
<div class="tabs"><?php foreach (['' => 'All', 'flagged' => 'Flagged (' . (int) $flagged . ')', 'valid' => 'Valid', 'rejected' => 'Rejected'] as $k => $lbl): ?><a class="<?= $status === $k ? 'on' : '' ?>" href="?status=<?= e($k) ?>"><?= e($lbl) ?></a><?php endforeach ?></div></div>
<div class="card"><div class="tablewrap"><table><thead><tr><th>#</th><th>Player</th><th>When</th><th class="num">Score</th><th class="num">Time</th><th class="num">Speed</th><th class="num">Dogs</th><th class="num">Combo</th><th>League</th><th>Status</th><th>Note</th><th></th></tr></thead><tbody>
<?php if (! $rows): ?><tr><td colspan="12" class="muted">Nothing here.</td></tr><?php endif ?>
<?php foreach ($rows as $r): ?>
<tr><td class="dim"><?= (int) $r['id'] ?></td><td><?php if ($r['user_id']): ?><a href="<?= site_url('admin/players/' . (int) $r['user_id']) ?>"><?= e($r['display_name']) ?></a><?php else: ?>—<?php endif ?></td>
<td class="small"><?= e(wd_local($r['started_at'], 'M j, g:i A')) ?></td><td class="num"><b><?= (int) $r['score'] ?></b></td><td class="num"><?= e(wd_duration((int) $r['duration_ms'])) ?></td><td class="num"><?= (int) $r['max_speed'] ?></td><td class="num"><?= (int) $r['dogs_dodged'] ?></td><td class="num small" title="near-misses / best streak"><?= (int) $r['near_misses'] ?> / <?= (int) $r['max_streak'] ?></td>
<td><?= e($r['league']) ?></td><td><span class="badge <?= e($r['validation_status']) ?>"><?= e($r['validation_status']) ?></span></td><td class="small dim" style="max-width:260px"><?= e($r['validation_note']) ?></td>
<td style="white-space:nowrap"><?php if ($r['status'] === 'finished'): ?>
<form method="post" action="<?= site_url('admin/runs/' . (int) $r['id'] . '/decide') ?>" class="inline"><?= csrf_field() ?>
<?php if ($r['validation_status'] !== 'valid'): ?><button class="btn good sm" name="action" value="approve">Approve</button><?php endif ?>
<?php if ($r['validation_status'] !== 'rejected'): ?><button class="btn bad sm" name="action" value="reject">Reject</button><?php endif ?></form><?php endif ?></td></tr>
<?php endforeach ?></tbody></table></div>
<p class="small dim">Page <?= (int) $page ?> of <?= (int) $pages ?>
<?php if ($page > 1): ?> · <a href="?status=<?= e($status) ?>&page=<?= $page - 1 ?>">← Prev</a><?php endif ?><?php if ($page < $pages): ?> · <a href="?status=<?= e($status) ?>&page=<?= $page + 1 ?>">Next →</a><?php endif ?></p></div>
<?= $this->endSection() ?>
