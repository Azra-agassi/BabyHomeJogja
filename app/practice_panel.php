<?php
declare(strict_types=1);
$guide = practice_guide($user['role']);
$key = $_SESSION['practice_step'] ?? 'pick';
$step = $guide[$key];
$keys = array_keys($guide);
$position = $step['number'] - 1;
$previous = $keys[$position - 1] ?? null;
$next = $keys[$position + 1] ?? null;
$guideUrl = fn(string $target) => base_url('index.php?guide=' . $target);
$visiblePage = $page;
?>
<div class="practice-shade" aria-hidden="true" hidden><i></i><i></i><i></i><i></i></div>
<aside class="practice-panel card" data-practice-panel aria-label="Petunjuk latihan">
  <script type="application/json" data-practice-data><?= json_encode([
      'steps' => $guide, 'step' => $key, 'page' => $visiblePage, 'mode' => $mode,
      'url' => $guideUrl(''), 'stepAction' => base_url('index.php?do=practice.step'),
      'csrf' => csrf_token(), 'events' => $_SESSION['practice_events'] ?? [],
  ], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
  <div class="practice-panel-top">
    <div><div class="practice-panel-label">Mode Latihan</div><p data-practice-progress><?= e($step['chapter']) ?> · <?= $step['number'] ?>/<?= count($guide) ?></p></div>
    <button class="btn btn-sm btn-ghost" type="button" data-practice-collapse aria-expanded="true" aria-controls="practice-instructions">Ringkas</button>
  </div>
  <div id="practice-instructions">
    <h2 data-practice-title><?= e($step['title']) ?></h2>
    <p data-practice-text><?= e($step['text']) ?></p>
    <p data-practice-done class="practice-done" role="status" hidden>✓ Sudah dicoba</p>
    <a data-practice-sample href="<?= e(base_url('assets/practice-sample.png')) ?>" download <?= $key === 'photo' ? '' : 'hidden' ?>>Unduh foto contoh</a>
    <details class="practice-chapters">
      <summary>Pilih bab</summary>
      <?php $__chapter = null; foreach ($guide as $id => $candidate): ?>
        <?php if ($__chapter === $candidate['chapter']) { continue; } $__chapter = $candidate['chapter']; ?>
        <a href="<?= e($guideUrl($id)) ?>" data-practice-nav="<?= e($id) ?>" data-practice-chapter="<?= e($__chapter) ?>" <?= $__chapter === $step['chapter'] ? 'aria-current="step"' : '' ?>><?= e($__chapter) ?></a>
      <?php endforeach; ?>
    </details>
  </div>
  <div class="practice-panel-actions">
    <a class="btn btn-sm" data-practice-prev href="<?= e($guideUrl($previous ?? $key)) ?>" <?= $previous ? '' : 'hidden' ?>>Sebelumnya</a>
    <a class="btn btn-sm btn-primary" data-practice-next href="<?= e($guideUrl($next ?? $key)) ?>" <?= $next ? '' : 'hidden' ?>>Lanjut</a>
    <form method="post" action="<?= e(base_url('index.php?do=practice.end')) ?>">
      <?= csrf_field() ?>
      <button class="btn btn-sm <?= $next ? 'btn-ghost' : 'btn-primary' ?>" type="submit" data-practice-end><?= $next ? 'Keluar latihan' : 'Selesai' ?></button>
    </form>
  </div>
</aside>
