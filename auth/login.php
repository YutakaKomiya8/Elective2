<?php
// Login page. Available at ?page=login via the front controller.

if (current_user()) { redirect('index.php?page=dashboard'); }

$error = null;
$username_value = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $username = trim((string)($_POST['username'] ?? ''));
  $password = (string)($_POST['password'] ?? '');
  $username_value = $username;

  if ($username === '' || $password === '') {
    $error = 'Username and password are required.';
  } else {
    $st = db()->prepare("SELECT id, password_hash, user_status FROM users WHERE username = ? LIMIT 1");
    $st->execute([$username]);
    $row = $st->fetch();
    if ($row && $row['user_status'] === 'active' && password_verify($password, $row['password_hash'])) {
      session_regenerate_id(true);
      $_SESSION['user_id'] = (int)$row['id'];
      flash('ok', 'Welcome back');
      // Honor the user's "default_landing" setting, but respect role access.
      // If the preferred page isn't in the role's allowed list, fall back to the first one that is.
      $landing = (string)(get_setting('default_landing') ?: 'dashboard');
      if (!can_access($landing)) $landing = first_allowed_page();
      redirect('index.php?page=' . $landing);
    }
    $error = 'Invalid username or password.';
  }
}

ob_start(); ?>
<div class="auth-card">
  <div class="auth-brand">
    <div class="auth-brand-mark auth-brand-mark-logo">
      <?php if (stripos(brand_name(), 'yubee') !== false): ?>
        <img src="assets/img/yubee-logo.svg" alt="<?= e(brand_short()) ?> logo" width="56" height="56">
      <?php else: ?>
        <?= e(strtoupper(substr(brand_short(), 0, 1))) ?>
      <?php endif; ?>
    </div>
    <h1 class="auth-title"><?= e(brand_short()) ?><br><span>Web Application</span></h1>
  </div>

  <form method="POST" novalidate class="auth-form">
    <?= csrf_field() ?>
    <?php if ($error): ?>
      <div class="auth-error"><?= e($error) ?></div>
    <?php endif; ?>

    <label class="field">
      <span class="field-label">Username</span>
      <input type="text" name="username" value="<?= e($username_value) ?>" autocomplete="username" required autofocus>
    </label>
    <label class="field">
      <span class="field-label">Password</span>
      <input type="password" name="password" autocomplete="current-password" required>
    </label>

    <button type="submit" class="btn blue btn-block">LOG IN</button>

    <a href="#" class="auth-forgot" onclick="return false;">Forgot Password?</a>
  </form>

  <p class="auth-footer">© <?= date('Y') ?> SE-RI'S Choice Enterprise</p>
</div>
<?php $CONTENT = ob_get_clean();
$PAGE_TITLE = 'Sign in';
require __DIR__ . '/../partials/auth_shell.php';
