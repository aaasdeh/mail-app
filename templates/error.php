<?php ob_start(); ?>
<section class="panel">
  <div class="panel-body">
    <div class="alert alert-error"><?= e($message ?? '请求处理失败。') ?></div>
  </div>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
