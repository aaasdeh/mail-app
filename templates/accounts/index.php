<?php
$totalCount = count($accounts);
$activeCount = count(array_filter($accounts, fn ($account) => ($account['status'] ?? '') === 'active'));
$errorCount = count(array_filter($accounts, fn ($account) => ($account['status'] ?? '') === 'error'));
$uncheckedCount = max(0, $totalCount - $activeCount - $errorCount);
ob_start();
?>
<a class="btn btn-primary" href="/accounts/new">
  <?= icon('mail-plus') ?>
  添加邮箱
</a>
<a class="btn btn-secondary" href="/accounts/import">
  <?= icon('import') ?>
  批量导入
</a>
<form class="inline-export-form" method="post" action="/accounts/export">
  <?= csrf_field() ?>
  <input class="vault-password-input" name="vault_password" type="password" autocomplete="new-password" placeholder="加密包密码" required>
  <button class="btn btn-secondary" type="submit">
    <?= icon('export') ?>
    导出加密包
  </button>
</form>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="stats-grid">
  <article class="stat-card stat-card-large">
    <span class="stat-icon">
      <?= icon('accounts') ?>
    </span>
    <span class="stat-value"><?= (int) $totalCount ?></span>
    <span class="stat-label">邮箱账号</span>
    <span class="stat-hint">Microsoft Graph OAuth 连接</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon success">
      <?= icon('check') ?>
    </span>
    <span class="stat-value"><?= (int) $activeCount ?></span>
    <span class="stat-label">状态正常</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon danger">
      <?= icon('warning') ?>
    </span>
    <span class="stat-value"><?= (int) $errorCount ?></span>
    <span class="stat-label">需要处理</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon muted">
      <?= icon('clock') ?>
    </span>
    <span class="stat-value"><?= (int) $uncheckedCount ?></span>
    <span class="stat-label">待检查</span>
  </article>
</section>

<section class="panel oauth-redirect-panel">
  <div class="oauth-redirect-copy">
    <span class="badge badge-muted">OAuth Redirect URI</span>
    <strong><?= e($oauthRedirectUri ?? '') ?></strong>
  </div>
  <span class="meta">微软注册应用里的 Redirect URI 需要和这里完全一致；也可以在编辑账号里单独覆盖。</span>
</section>

<section class="panel panel-elevated">
  <div class="panel-header">
    <div>
      <h2 class="panel-title">邮箱账号</h2>
      <div class="panel-subtitle">保存邮箱、Client ID、Refresh Token 与最近连接状态。</div>
    </div>
    <span class="pill"><?= (int) $totalCount ?> total</span>
  </div>
  <div class="table-wrap">
    <table class="records-table accounts-table">
      <thead>
        <tr>
          <th>邮箱</th>
          <th>租户</th>
          <th>状态</th>
          <th>最近检查</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($accounts as $account): ?>
          <tr>
            <td>
              <div class="account-name">
                <strong><?= e($account['display_name'] ?: $account['email']) ?></strong>
                <span class="meta"><?= e($account['email']) ?></span>
                <span class="secret-chip-list">
                  <?php if (!empty($account['password_enc'])): ?>
                    <span class="secret-chip">密码 <b>••••••••</b></span>
                  <?php endif; ?>
                  <?php if (!empty($account['client_secret_enc'])): ?>
                    <span class="secret-chip">Client Secret <b>••••••••</b></span>
                  <?php endif; ?>
                  <?php if (($account['status'] ?? '') === 'pending_token'): ?>
                    <span class="secret-chip pending">Token 待登录应用</span>
                  <?php elseif (!empty($account['refresh_token_enc'])): ?>
                    <span class="secret-chip">Refresh Token <b>••••••••</b></span>
                  <?php endif; ?>
                </span>
                <?php if (false): ?>
                  <span class="account-password-row" data-copy-row>
                    <span class="account-password-label">邮箱密码</span>
                    <?php if (!empty($passwordInfo['error'])): ?>
                      <span class="account-password-value muted"><?= e($passwordInfo['error']) ?></span>
                    <?php else: ?>
                      <code class="account-password-value" data-copy-text><?= e($passwordInfo['value']) ?></code>
                      <button class="copy-mini-btn" type="button" data-copy-trigger>复制</button>
                    <?php endif; ?>
                  </span>
                <?php endif; ?>
                <?php if (!empty($account['last_error'])): ?>
                  <span class="meta"><?= e($account['last_error']) ?></span>
                <?php endif; ?>
              </div>
            </td>
            <td><?= e($account['tenant']) ?></td>
            <td>
              <?php if ($account['status'] === 'active'): ?>
                <span class="badge badge-ok">正常</span>
              <?php elseif ($account['status'] === 'pending_token'): ?>
                <span class="badge badge-muted">待更新Token</span>
              <?php elseif ($account['status'] === 'error'): ?>
                <span class="badge badge-warning">异常</span>
              <?php else: ?>
                <span class="badge badge-muted"><?= e($account['status']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e(format_date($account['last_checked_at'] ?? '')) ?></td>
            <td>
              <div class="actions">
                <a class="btn btn-secondary btn-sm" href="/mail?account_id=<?= (int) $account['id'] ?>">
                  <?= icon('eye') ?>
                  看邮件
                </a>
                <a class="btn btn-secondary btn-sm" href="/accounts/edit?id=<?= (int) $account['id'] ?>">
                  <?= icon('edit') ?>
                  编辑
                </a>
                <a class="btn btn-primary btn-sm" href="/accounts/oauth/device/start?id=<?= (int) $account['id'] ?>">
                  <?= icon('external') ?>
                  登录应用
                </a>
                <a class="btn btn-secondary btn-sm hidden-callback-action" href="#">
                  <?= icon('plus') ?>
                  回调登录
                </a>
                <a class="btn btn-secondary btn-sm hidden-callback-action" href="#" target="_blank" rel="noopener">
                  <?= icon('oauth') ?>
                  OAuth检查
                </a>
                <a class="btn btn-secondary btn-sm" href="/accounts/renew?id=<?= (int) $account['id'] ?>">
                  <?= icon('sync') ?>
                  手动Token
                </a>
                <form method="post" action="/accounts/test">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                  <button class="btn btn-secondary btn-sm" type="submit">
                    <?= icon('sliders') ?>
                    测解密
                  </button>
                </form>
                <form method="post" action="/accounts/delete">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= (int) $account['id'] ?>">
                  <button class="btn btn-danger btn-sm" data-confirm="确认删除这个邮箱账号？" type="submit">
                    <?= icon('trash') ?>
                    删除
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$accounts): ?>
          <tr><td colspan="5"><div class="empty-state">还没有邮箱账号。</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
