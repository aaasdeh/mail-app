<?php
$flash = $view->flash();
$displayHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? parse_url((string) $config->get('APP_URL', ''), PHP_URL_HOST) ?? 'localhost';
$displayHost = trim(explode(',', (string) $displayHost)[0]);
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>登录 - <?= e($config->get('APP_NAME', 'Mail App')) ?></title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/favicon.svg') ?>">
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="login-page">
  <section class="login-brand-panel" aria-hidden="true">
    <div class="login-brand-content">
      <span class="login-brand-word">MAIL</span>
      <span class="login-brand-word">GRAPH</span>
      <span class="login-brand-word">APP</span>
    </div>
  </section>
  <section class="login-form-panel">
    <div class="login-form-content">
      <img class="login-logo" src="/assets/mail-app-logo.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/mail-app-logo.svg') ?>" alt="">
      <main class="login-box">
        <div class="login-header">
          <div class="title-row">
            <strong class="login-title"><?= e($config->get('APP_NAME', 'Mail App')) ?></strong>
          </div>
          <span class="login-subtitle">Microsoft Graph 邮箱管理中心</span>
        </div>
        <div class="connection-box">
          <span class="label">Server</span>
          <span class="value"><?= e($displayHost) ?></span>
          <span class="hint">Local Microsoft Graph mailbox workspace</span>
        </div>
        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <form class="form" method="post" action="/login">
          <?= csrf_field() ?>
          <div class="field">
            <label for="username">用户名</label>
            <input id="username" name="username" autocomplete="username" required>
          </div>
          <div class="field">
            <label for="password">密码</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
          </div>
          <button class="btn btn-primary btn-full" type="submit">登录</button>
          <a class="auth-link" href="/setup">初始化管理员账号</a>
        </form>
      </main>
    </div>
  </section>
</body>
</html>
