<?php /** @var array $boards  @var string $default */ $default = $default ?? 'paid'; ?>
<div class="boardset" data-league="<?= e($default) ?>" data-metric="score">
  <div class="tabs">
    <button type="button" data-set="league:paid">Paid league</button><button type="button" data-set="league:free">Free league</button>
    <span style="flex:1"></span>
    <button type="button" data-set="metric:score">Best score</button><button type="button" data-set="metric:time">Longest survival</button><button type="button" data-set="metric:dogs">Dogs dodged</button>
  </div>
  <?php foreach (['paid', 'free'] as $lg): foreach (['score', 'time', 'dogs'] as $mt): ?>
    <div data-panel="<?= $lg ?>-<?= $mt ?>"><?= view('partials/board', ['rows' => $boards[$lg][$mt] ?? [], 'metric' => $mt]) ?></div>
  <?php endforeach; endforeach ?>
</div>
