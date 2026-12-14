<div id="timer-root" class="vt-root" data-config-id="timer-config">
  <noscript><p class="card">O relógio de espera precisa de JavaScript ativado.</p></noscript>
</div>
<script type="application/json" id="timer-config"><?= json_for_html($config) ?></script>
<script type="module" src="<?= e(asset('js/timer/VisualTimer.js')) ?>"></script>
