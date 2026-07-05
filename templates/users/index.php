<?php
$totalCount = count($users);
$adminCount = count(array_filter($users, fn ($user) => ($user['role'] ?? '') === 'admin'));
$normalCount = max(0, $totalCount - $adminCount);
ob_start();
?>
<a class="btn btn-primary" href="/users/new">
  <?= icon('plus') ?>
  添加普通用户
</a>
<?php $topbar = ob_get_clean(); ?>

<?php ob_start(); ?>
<section class="stats-grid stats-grid-compact">
  <article class="stat-card stat-card-large">
    <span class="stat-icon">
      <?= icon('users') ?>
    </span>
    <span class="stat-value"><?= (int) $totalCount ?></span>
    <span class="stat-label">系统用户</span>
    <span class="stat-hint">管理员创建，普通用户只读邮件</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon success">
      <?= icon('check') ?>
    </span>
    <span class="stat-value"><?= (int) $normalCount ?></span>
    <span class="stat-label">普通用户</span>
  </article>
  <article class="stat-card">
    <span class="stat-icon muted">
      <?= icon('accounts') ?>
    </span>
    <span class="stat-value"><?= (int) $accountCount ?></span>
    <span class="stat-label">可分配邮箱</span>
  </article>
</section>

<section class="panel panel-elevated">
  <div class="panel-header">
    <div>
      <h2 class="panel-title">用户管理</h2>
      <div class="panel-subtitle">普通用户只能查看管理员分配给他的邮箱账号，不能添加、导入或更新邮箱。</div>
    </div>
    <span class="pill"><?= (int) $totalCount ?> users</span>
  </div>
  <div class="table-wrap">
    <table class="records-table">
      <thead>
        <tr>
          <th>用户</th>
          <th>角色</th>
          <th>分配邮箱</th>
          <th>最近登录</th>
          <th>操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $user): ?>
          <tr>
            <td>
              <div class="account-name">
                <strong><?= e($user['username']) ?></strong>
                <span class="meta">创建于 <?= e(format_date($user['created_at'] ?? '')) ?></span>
              </div>
            </td>
            <td>
              <?php if (($user['role'] ?? '') === 'admin'): ?>
                <span class="badge badge-ok">管理员</span>
              <?php else: ?>
                <span class="badge badge-muted">普通用户</span>
              <?php endif; ?>
            </td>
            <td><?= (int) ($user['account_count'] ?? 0) ?></td>
            <td><?= e(format_date($user['last_login_at'] ?? '')) ?></td>
            <td>
              <?php if (($user['role'] ?? '') === 'admin'): ?>
                <span class="meta">管理员默认可查看全部邮箱</span>
              <?php else: ?>
                <div class="actions">
                  <a class="btn btn-secondary btn-sm" href="/users/edit?id=<?= (int) $user['id'] ?>">
                    <?= icon('edit') ?>
                    编辑
                  </a>
                  <form method="post" action="/users/delete">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $user['id'] ?>">
                    <button class="btn btn-danger btn-sm" data-confirm="确认删除这个普通用户？" type="submit">
                      <?= icon('trash') ?>
                      删除
                    </button>
                  </form>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$users): ?>
          <tr><td colspan="5"><div class="empty-state">还没有用户。</div></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php
$content = ob_get_clean();
require dirname(__DIR__) . '/layout.php';
