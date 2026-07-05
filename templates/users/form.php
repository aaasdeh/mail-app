<?php
$isEdit = is_array($user);
$selectedMap = array_fill_keys(array_map('intval', $selectedAccountIds), true);
ob_start();
?>
<a class="btn btn-secondary" href="/users">
  <?= icon('arrow-left') ?>
  返回
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="panel panel-elevated">
  <div class="panel-header">
    <div>
      <h2 class="panel-title"><?= $isEdit ? '编辑普通用户' : '添加普通用户' ?></h2>
      <div class="panel-subtitle">设置登录账号，并勾选他可以查看的邮箱。</div>
    </div>
  </div>
  <div class="panel-body">
    <form class="form" method="post" action="<?= e($action) ?>">
      <?= csrf_field() ?>
      <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
      <?php endif; ?>

      <div class="grid-2">
        <div class="field">
          <label for="username">用户名</label>
          <input id="username" name="username" value="<?= e($user['username'] ?? '') ?>" autocomplete="username" required>
        </div>
        <div class="field">
          <label for="password"><?= $isEdit ? '新密码' : '登录密码' ?></label>
          <input id="password" name="password" type="password" autocomplete="new-password" <?= $isEdit ? '' : 'required' ?>>
          <small><?= $isEdit ? '不修改密码可以留空。' : '至少 6 位。' ?></small>
        </div>
      </div>

      <div class="field">
        <label>分配邮箱账号</label>
        <?php if ($accounts): ?>
          <div class="assignment-list">
            <?php foreach ($accounts as $account): ?>
              <?php $accountId = (int) $account['id']; ?>
              <label class="assignment-item">
                <span class="check-row">
                  <input type="checkbox" name="account_ids[]" value="<?= $accountId ?>" <?= isset($selectedMap[$accountId]) ? 'checked' : '' ?>>
                  <span>
                    <strong><?= e($account['display_name'] ?: $account['email']) ?></strong>
                    <span class="meta"><?= e($account['email']) ?></span>
                  </span>
                </span>
                <?php if (($account['status'] ?? '') === 'error'): ?>
                  <span class="badge badge-warning">异常</span>
                <?php elseif (($account['status'] ?? '') === 'pending_token'): ?>
                  <span class="badge badge-muted">待更新Token</span>
                <?php else: ?>
                  <span class="badge badge-ok">正常</span>
                <?php endif; ?>
              </label>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state">还没有可分配的邮箱账号，请先由管理员添加邮箱。</div>
        <?php endif; ?>
      </div>

      <div class="toolbar">
        <button class="btn btn-primary" type="submit">
          <?= icon('check') ?>
          保存
        </button>
        <a class="btn btn-secondary" href="/users">取消</a>
      </div>
    </form>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
