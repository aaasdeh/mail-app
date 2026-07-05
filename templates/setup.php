<?php $flash = $view->flash(); ?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>初始化 - <?= e($config->get('APP_NAME', 'Mail App')) ?></title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/favicon.svg') ?>">
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body class="login-page">
  <section class="login-brand-panel" aria-hidden="true">
    <div class="login-brand-content">
      <span class="login-brand-word">SET</span>
      <span class="login-brand-word">MAIL</span>
      <span class="login-brand-word">APP</span>
    </div>
  </section>
  <section class="login-form-panel">
    <div class="login-form-content">
      <img class="login-logo" src="/assets/mail-app-logo.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/mail-app-logo.svg') ?>" alt="">
      <main class="login-box">
        <div class="login-header">
          <div class="title-row">
            <strong class="login-title">初始化后台</strong>
          </div>
          <span class="login-subtitle">创建管理员账号</span>
        </div>
        <div class="connection-box">
          <span class="label">Workspace</span>
          <span class="value"><?= e($config->get('APP_NAME', 'Mail App')) ?></span>
          <span class="hint">SQLite + local encrypted mailbox tokens</span>
        </div>
        <?php if ($flash): ?>
          <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <form class="form" method="post" action="/setup">
          <?= csrf_field() ?>
          <div class="field">
            <label for="username">管理员用户名</label>
            <input id="username" name="username" required>
          </div>
          <div class="field">
            <label for="password">管理员密码</label>
            <input id="password" name="password" type="password" required minlength="10">
            <small>至少 10 位。</small>
          </div>
          <button class="btn btn-primary btn-full" type="submit">创建管理员</button>
        </form>
      </main>
    </div>
  </section>
</body>
</html>
