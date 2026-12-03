<h1 class="auth-card__title">Criar nova senha</h1>
<?php if (!$valid): ?>
  <p class="flash flash--error">Este link expirou ou já foi usado. Os links valem por 30 minutos e funcionam uma única vez.</p>
  <p class="auth-card__links"><a href="/esqueci-senha">Pedir um novo link</a></p>
<?php else: ?>
<form method="post" action="/redefinir-senha" class="form" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <label class="field">
    <span class="field__label">Nova senha</span>
    <input type="password" name="password" autocomplete="new-password" required minlength="10" maxlength="1024" autofocus>
    <span class="field__help">Pelo menos 10 caracteres.</span>
  </label>
  <label class="field">
    <span class="field__label">Confirme a nova senha</span>
    <input type="password" name="password_confirm" autocomplete="new-password" required minlength="10" maxlength="1024">
  </label>
  <button type="submit" class="btn btn--primary btn--block">Salvar nova senha</button>
</form>
<?php endif; ?>
