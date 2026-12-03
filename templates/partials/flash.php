<?php if (!empty($flash)): ?>
  <div class="flash-stack" role="status" aria-live="polite">
    <?php foreach ($flash as $f): ?>
      <p class="flash flash--<?= e($f['type']) ?>"><?= e($f['message']) ?></p>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
