<div id="game-root" class="game-root" data-config-id="game-config">
  <noscript><p class="card">Este jogo precisa de JavaScript ativado.</p></noscript>
</div>
<script type="application/json" id="game-config"><?= json_for_html($config) ?></script>
<script type="module" src="<?= e(asset('js/games/' . $script)) ?>"></script>
