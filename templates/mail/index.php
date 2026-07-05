<?php
$accountCount = count($accounts);
$messageCount = count($messages);
ob_start();
?>
<form class="toolbar" method="get" action="/mail">
  <input type="hidden" name="account_id" value="<?= (int) $selectedId ?>">
  <input class="search-input" name="q" value="<?= e($query) ?>" placeholder="搜索邮件">
  <button class="btn btn-secondary" type="submit">
    <?= icon('search') ?>
    搜索
  </button>
  <?php if ($query !== ''): ?><a class="btn btn-link" href="/mail?account_id=<?= (int) $selectedId ?>">清除</a><?php endif; ?>
</form>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="stats-grid stats-grid-compact">
  <article class="stat-card stat-card-large">
    <span class="stat-icon">
      <?= icon('mail-stack') ?>
    </span>
    <span class="stat-value"><?= (int) $messageCount ?></span>
    <span class="stat-label">当前邮件</span>
    <span class="stat-hint"><?= $account ? e($account['email']) : '请选择邮箱账号' ?></span>
  </article>
  <article class="stat-card">
    <span class="stat-icon muted">
      <?= icon('accounts') ?>
    </span>
    <span class="stat-value"><?= (int) $accountCount ?></span>
    <span class="stat-label">邮箱账号</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon <?= $query !== '' ? 'success' : 'muted' ?>">
      <?= icon('filter') ?>
    </span>
    <span class="stat-value"><?= $query !== '' ? 'ON' : 'OFF' ?></span>
    <span class="stat-label">搜索过滤</span>
  </article>
</section>

<div class="mail-layout">
  <section class="panel panel-elevated">
    <div class="panel-header">
      <div>
        <h2 class="panel-title">邮箱</h2>
        <div class="panel-subtitle">选择一个账号读取收件箱。</div>
      </div>
      <?php if ($auth->isAdmin()): ?>
        <a class="btn btn-secondary btn-sm" href="/accounts/new">
          <?= icon('mail-plus') ?>
          添加
        </a>
      <?php endif; ?>
    </div>
    <div class="account-list">
      <?php foreach ($accounts as $item): ?>
        <a class="account-item <?= (int) $item['id'] === (int) $selectedId ? 'active' : '' ?>" href="/mail?account_id=<?= (int) $item['id'] ?>">
          <span class="account-icon">
            <?= icon('mail') ?>
          </span>
          <span class="account-copy">
            <strong><?= e($item['display_name'] ?: $item['email']) ?></strong>
            <span class="meta"><?= e($item['email']) ?></span>
          </span>
          <span class="account-state">
            <?php if ($item['status'] === 'error'): ?>
              <span class="badge badge-warning">异常</span>
            <?php else: ?>
              <span class="badge badge-ok">正常</span>
            <?php endif; ?>
          </span>
        </a>
      <?php endforeach; ?>
      <?php if (!$accounts): ?>
        <div class="empty-state"><?= $auth->isAdmin() ? '先添加一个邮箱账号。' : '管理员还没有给你分配邮箱账号。' ?></div>
      <?php endif; ?>
    </div>
  </section>

  <section class="panel panel-elevated">
    <div class="panel-header">
      <div>
        <h2 class="panel-title"><?= $account ? e($account['email']) : '邮件列表' ?></h2>
        <div class="panel-subtitle"><?= $query !== '' ? '当前搜索：' . e($query) : '最近邮件与正文预览。' ?></div>
      </div>
      <div class="panel-actions">
        <?php if ($account): ?>
          <a class="btn btn-secondary btn-sm" href="/mail?account_id=<?= (int) $account['id'] ?>">
            <?= icon('refresh') ?>
            刷新
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($error): ?>
      <div class="panel-body">
        <div class="alert alert-error"><?= e($error) ?></div>
      </div>
    <?php elseif (!$account): ?>
      <div class="empty-state">请选择邮箱账号。</div>
    <?php elseif (!$messages): ?>
      <div class="empty-state">没有找到邮件。</div>
    <?php else: ?>
      <div class="message-list">
        <?php foreach ($messages as $message): ?>
          <?php
            $from = $message['from']['emailAddress']['name'] ?? $message['from']['emailAddress']['address'] ?? '';
            $subject = $message['subject'] ?: '(无主题)';
          ?>
          <a class="message-row <?= empty($message['isRead']) ? 'unread' : '' ?>" href="/mail/view?account_id=<?= (int) $account['id'] ?>&message_id=<?= urlencode($message['id']) ?>">
            <span class="sender"><?= e($from) ?></span>
            <span>
              <span class="subject"><?= e($subject) ?><?= !empty($message['hasAttachments']) ? ' · 附件' : '' ?></span>
              <span class="preview"><?= e($message['bodyPreview'] ?? '') ?></span>
            </span>
            <span class="date"><?= e(format_date($message['receivedDateTime'] ?? '')) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
