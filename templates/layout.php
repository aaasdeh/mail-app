<?php
$flash = $view->flash();
$appName = $config->get('APP_NAME', 'Mail App');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$isAccounts = str_starts_with($path, '/accounts');
$isUsers = str_starts_with($path, '/users');
$isMail = str_starts_with($path, '/mail') || $path === '/';
$isAdmin = $auth->isAdmin();
$section = ($isAccounts || $isUsers) ? 'Control' : 'Operate';
$subtitle = $isAccounts ? 'OAuth 邮箱凭据与状态维护' : 'Microsoft Graph 收件箱与搜索';
$subtitle = 'Microsoft Graph 收件箱与搜索';
if ($isAccounts) {
    $subtitle = 'OAuth 邮箱凭据与状态维护';
} elseif ($isUsers) {
    $subtitle = '普通用户与邮箱权限分配';
}
$refreshHref = $path . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
$displayHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '127.0.0.1:8080';
$displayHost = trim(explode(',', (string) $displayHost)[0]);
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? $appName) ?> - <?= e($appName) ?></title>
  <link rel="icon" type="image/svg+xml" href="/assets/favicon.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/favicon.svg') ?>">
  <link rel="stylesheet" href="/assets/app.css?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/app.css') ?>">
</head>
<body>
  <div class="app-shell" data-shell>
    <div class="top-gradient-blur" aria-hidden="true"></div>

    <header class="main-header">
      <button class="sidebar-toggle-floating" type="button" data-sidebar-collapse title="收起/展开侧栏" aria-label="收起/展开侧栏">
        <?= icon('chevron-left') ?>
      </button>
      <div class="mobile-sidebar-actions">
        <button class="btn btn-ghost icon-btn mobile-menu-btn" type="button" data-mobile-menu title="打开导航" aria-label="打开导航">
          <?= icon('menu') ?>
        </button>
      </div>
      <div class="header-actions floating-actions">
        <a class="btn btn-ghost icon-btn" href="<?= e($refreshHref) ?>" title="刷新当前页" aria-label="刷新当前页">
          <?= icon('refresh') ?>
        </a>
        <div class="theme-menu" data-theme-menu>
          <button class="btn btn-ghost icon-btn" type="button" data-theme-toggle title="切换主题" aria-label="切换主题" aria-haspopup="menu" aria-expanded="false">
            <?= icon('theme-auto', '', 'data-theme-button-icon="auto"') ?>
            <?= icon('theme-white', '', 'data-theme-button-icon="white"') ?>
            <?= icon('theme-light', '', 'data-theme-button-icon="light"') ?>
            <?= icon('theme-dark', '', 'data-theme-button-icon="dark"') ?>
          </button>
          <div class="notification entering theme-menu-popover" data-theme-popover role="menu" aria-label="切换主题" hidden>
            <button class="theme-card" type="button" data-theme-option="auto" role="menuitemradio" aria-checked="false">
              <span class="theme-card-preview theme-preview-auto"><span class="theme-card-header"></span><span class="theme-card-body"><span class="theme-card-sidebar"></span><span class="theme-card-content"><span class="theme-card-line"></span><span class="theme-card-line short"></span></span></span></span>
              <span class="theme-card-label">自动</span>
            </button>
            <button class="theme-card" type="button" data-theme-option="white" role="menuitemradio" aria-checked="false">
              <span class="theme-card-preview theme-preview-white"><span class="theme-card-header"></span><span class="theme-card-body"><span class="theme-card-sidebar"></span><span class="theme-card-content"><span class="theme-card-line"></span><span class="theme-card-line short"></span></span></span></span>
              <span class="theme-card-label">纯白</span>
            </button>
            <button class="theme-card" type="button" data-theme-option="light" role="menuitemradio" aria-checked="false">
              <span class="theme-card-preview theme-preview-light"><span class="theme-card-header"></span><span class="theme-card-body"><span class="theme-card-sidebar"></span><span class="theme-card-content"><span class="theme-card-line"></span><span class="theme-card-line short"></span></span></span></span>
              <span class="theme-card-label">浅色</span>
            </button>
            <button class="theme-card" type="button" data-theme-option="dark" role="menuitemradio" aria-checked="false">
              <span class="theme-card-preview theme-preview-dark"><span class="theme-card-header"></span><span class="theme-card-body"><span class="theme-card-sidebar"></span><span class="theme-card-content"><span class="theme-card-line"></span><span class="theme-card-line short"></span></span></span></span>
              <span class="theme-card-label">深色</span>
            </button>
          </div>
        </div>
        <form method="post" action="/logout">
          <?= csrf_field() ?>
          <button class="btn btn-ghost icon-btn" type="submit" title="退出登录" aria-label="退出登录">
            <?= icon('logout') ?>
          </button>
        </form>
      </div>
    </header>

    <div class="main-body">
      <button class="sidebar-backdrop" type="button" data-sidebar-close aria-label="关闭导航"></button>
      <aside class="sidebar">
        <a class="sidebar-brand" href="/mail" title="<?= e($appName) ?>">
          <img class="sidebar-brand-logo" src="/assets/mail-app-logo.svg?v=<?= (int) @filemtime(dirname(__DIR__) . '/public/assets/mail-app-logo.svg') ?>" alt="">
          <span class="sidebar-brand-title"><?= e($appName) ?></span>
        </a>
        <nav class="nav-section" aria-label="主导航">
          <div class="nav-group">
            <div class="nav-group-label">Operate</div>
            <a class="nav-item <?= $isMail ? 'active' : '' ?>" href="/mail">
              <span class="nav-icon">
                <?= icon('mail-stack') ?>
              </span>
              <span class="nav-text">
                <span class="nav-label">邮件中心</span>
                <span class="nav-meta">收件箱 / 搜索</span>
              </span>
            </a>
          </div>
          <?php if ($isAdmin): ?>
          <div class="nav-group">
            <div class="nav-group-label">Control</div>
            <a class="nav-item <?= $isAccounts ? 'active' : '' ?>" href="/accounts">
              <span class="nav-icon">
                <?= icon('accounts') ?>
              </span>
              <span class="nav-text">
                <span class="nav-label">邮箱账号</span>
                <span class="nav-meta">Token / Client ID</span>
              </span>
            </a>
            <a class="nav-item <?= $isUsers ? 'active' : '' ?>" href="/users">
              <span class="nav-icon">
                <?= icon('users') ?>
              </span>
              <span class="nav-text">
                <span class="nav-label">用户管理</span>
                <span class="nav-meta">账号 / 分配</span>
              </span>
            </a>
          </div>
          <?php endif; ?>
          <div class="nav-group nav-group-bottom">
            <div class="nav-group-label">Session</div>
            <div class="session-card">
              <span class="status-dot connected"></span>
              <span>
                <strong><?= e($displayHost) ?></strong>
                <small>本机运行中</small>
              </span>
            </div>
            <div class="user-chip">
              <span class="user-avatar"><?= e(substr($auth->userName() ?: 'A', 0, 1)) ?></span>
              <span><?= e($auth->userName()) ?></span>
            </div>
          </div>
        </nav>
      </aside>

      <div class="content">
        <main class="main-content">
          <section class="page-hero">
            <div class="hero-watermark" aria-hidden="true"><?= e($section) ?></div>
            <div class="hero-copy">
              <span class="hero-kicker"><?= e($section) ?></span>
              <h1><?= e($title ?? $appName) ?></h1>
              <p><?= e($subtitle) ?></p>
            </div>
            <?php if (!empty($topbar ?? '')): ?>
              <div class="page-actions"><?= $topbar ?></div>
            <?php endif; ?>
          </section>
          <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
          <?php endif; ?>
          <?= $content ?>
        </main>
      </div>
    </div>
  </div>
  <script src="/assets/app.js"></script>
</body>
</html>



