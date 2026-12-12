<?php /** @var array $rows  @var string $metric */
$label = ['score' => 'Best score', 'time' => 'Longest survival', 'dogs' => 'Most dogs dodged'][$metric] ?? 'Best score'; ?>
<div class="tablewrap"><table>
<thead><tr><th>#</th><th>Player</th><th class="num"><?= e($label) ?></th><th class="num">Last played</th></tr></thead>
<tbody>
<?php if (! $rows): ?><tr><td colspan="4" class="muted">No ranked runs yet — be the first!</td></tr><?php endif ?>
<?php foreach ($rows as $i => $r): $rk = (int) ($r['rank'] ?? ($i + 1));
  $val = $metric === 'time' ? e(wd_duration((int) ($r['duration_ms'] ?? $r['best_duration_ms'] ?? 0)))
       : ($metric === 'dogs' ? (int) ($r['dogs'] ?? $r['best_dogs'] ?? 0) : (int) ($r['score'] ?? $r['best_score'] ?? 0)); ?>
<tr><td><span class="rank r<?= $rk ?>"><?= $rk ?></span></td><td><?= e($r['name'] ?? $r['display_name']) ?></td>
<td class="num"><b><?= $val ?></b></td>
<td class="num dim small"><?= e(wd_local($r['last_played'] ?? null, 'M j')) ?></td></tr>
<?php endforeach ?>
</tbody></table></div>
