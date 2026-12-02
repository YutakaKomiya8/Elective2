<?php
// Logout. POST + CSRF destroys the session. GET renders a fallback
// confirmation page (for direct URL access or when JS is off — the primary
// flow is the global confirm modal wired up in layout.php).

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $_SESSION = [];
  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
  }
  session_destroy();
  header('Location: index.php?page=login');
  exit;
}

// GET fallback: render centered confirmation card
$u = current_user();
if (!$u) { header('Location: index.php?page=login'); exit; }

ob_start(); ?>
<div class="auth-card">
  <div class="auth-brand">
    <div class="auth-brand-mark"><?= e(strtoupper(substr($u['first_name'] ?? '?', 0, 1))) ?></div>
    <h1 class="auth-title">You're still signed in<br><span>Head back to the dashboard, or end your session.</span></h1>
  </div>

  <div class="auth-form">
    <a href="index.php?page=<?= e(first_allowed_page()) ?>" class="btn blue btn-block">← Go to Dashboard</a>

    <form method="POST" action="index.php?page=logout" style="margin-top: var(--sp-5);">
      <?= csrf_field() ?>
      <button type="submit" class="btn-outline btn-block">Log out instead</button>
    </form>
  </div>

  <p class="auth-footer">Signed in as <?= e(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))) ?></p>
</div>
<?php $CONTENT = ob_get_clean();
$PAGE_TITLE = 'Log out';
require __DIR__ . '/../partials/auth_shell.php';
