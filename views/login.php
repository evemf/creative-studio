<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Acceder · Eveliax Studio</title>
<link rel="stylesheet" href="fonts/fonts.css"><link rel="stylesheet" href="login.css?v=2"><script src="login.js?v=1" defer></script><script src="hormigas-fondo.js?v=1" defer></script></head>
<body class="auth-page auth-ants"><canvas class="auth-ants-canvas" aria-hidden="true"></canvas><main class="auth-shell"><div class="auth-card" data-hormigas-evitar>
<header class="auth-header"><img src="studio-eveliax.webp" alt="Eveliax Creative Studio" class="auth-logo"><h1>Accede a tu estudio</h1></header>
<form method="post" class="auth-form">
<?php token();?><input type="hidden" name="action" value="login">
<?php if($error):?><p class="auth-alert" role="alert"><?=h($error)?></p><?php endif;?>
<label for="login-email">Correo electrónico</label>
<input id="login-email" name="email" type="email" autocomplete="username" required value="<?=h(is_string($_POST['email']??null)?$_POST['email']:'')?>">
<label for="login-password">Contraseña</label>
<div class="auth-password"><input id="login-password" name="password" type="password" autocomplete="current-password" required>
<button class="auth-reveal" type="button" aria-controls="login-password" aria-label="Mostrar contraseña" aria-pressed="false" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/><path class="auth-eye-off" d="M4 4l16 16"/></svg></button></div>
<div class="auth-help"><a href="recover.php">¿Has olvidado tu contraseña?</a></div>
<button class="auth-submit" type="submit">Entrar <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></button>
</form></div><footer class="auth-footer">Eveliax Creative Studio</footer></main><button class="auth-ants-toggle" type="button" aria-pressed="false" hidden>Pausar hormigas</button></body></html>
