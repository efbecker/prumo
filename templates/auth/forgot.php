<h1 class="auth-card__title">Esqueci minha senha</h1>
<p class="muted">Informe o e-mail da sua conta. Enviaremos um link para você criar uma nova senha.</p>
<form method="post" action="/esqueci-senha" class="form" novalidate>
  <?= csrf_field() ?>
  <label class="field">
    <span class="field__label">E-mail</span>
    <input type="email" name="email" autocomplete="email" required maxlength="254" autofocus>
  </label>
  <button type="submit" class="btn btn--primary btn--block">Enviar link</button>
</form>
<p class="auth-card__links"><a href="/login">Voltar para o login</a></p>
