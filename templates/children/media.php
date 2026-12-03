<section class="page-header">
  <div>
    <h1>Fotos e voz de <?= e($child['display_name']) ?></h1>
    <p class="muted">Troque as ilustrações por fotos reais do dia a dia (a mochila, o estojo, os blocos de vocês) e grave comandos curtos com a sua voz.
       Tudo fica privado: só a sua conta consegue ver e ouvir.</p>
  </div>
  <a class="btn" href="/painel">Voltar ao painel</a>
</section>

<p class="muted">As atividades que você criou recebem fotos e voz direto no editor, em <a href="/conteudos">Criar atividades</a>.</p>

<?php foreach ($groups as $group): ?>
<section class="card">
  <h2><?= e($group['title']) ?></h2>
  <div class="media-grid">
    <?php foreach ($group['items'] as $step):
        $mi = $step + [
            'key'      => $step['mediaKey'],
            'img'      => $items[$step['mediaKey']]['image'] ?? null,
            'aud'      => $items[$step['mediaKey']]['audio'] ?? null,
            'endpoint' => '/criancas/' . (int) $child['id'] . '/midias',
        ];
        require dirname(__DIR__) . '/partials/media_item.php';
    endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<meta name="csrf-token" content="<?= e(\Prumo\Core\Csrf::token()) ?>">
