<?php
// Front controller: ?page=<key> → includes the matching file.
// Default → dashboard (requires login). /login and /logout handled by auth/.

require_once __DIR__ . '/bootstrap.php';

$page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : 'dashboard';

// --- Public routes (no auth required) ---
if ($page === 'login')  { require __DIR__ . '/auth/login.php';  exit; }
if ($page === 'logout') { require __DIR__ . '/auth/logout.php'; exit; }

// --- Authenticated routes ---
require_login();

// --- Stop impersonation (handled inline — needs session access) ---
if ($page === 'stop_impersonate') {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!empty($_SESSION['impersonator_id'])) {
      $admin_id = (int)$_SESSION['impersonator_id'];
      $target   = current_user();
      $_SESSION['user_id'] = $admin_id;
      unset($_SESSION['impersonator_id']);
      audit('IMPERSONATE_STOP', 'users', (string)($target['id'] ?? ''), "Admin stopped impersonating " . ($target['username'] ?? 'user'));
      flash('ok', 'Returned to your admin session.');
      redirect('index.php?page=user_account');
    }
  }
  redirect('index.php?page=dashboard');
}

// --- Forced password change (Phase 14.3) ---
// When admin resets a password, must_change_password is TRUE. Force the user
// through a minimal change form before anything else. Logout and the change
// itself stay reachable.
if ($page !== 'logout' && !empty(current_user()['must_change_password'])) {
  if (!($page === 'user_account' && ($_POST['action'] ?? '') === 'change_password')) {
    require __DIR__ . '/auth/force_password.php';
    exit;
  }
}

// --- Role-based access guard ---
if (!can_access($page)) {
  flash('err', 'You do not have access to that page.');
  redirect('index.php?page=' . first_allowed_page());
}

$routes = [
  'dashboard'           => __DIR__ . '/pages/dashboard.php',
  'pos'                 => __DIR__ . '/pages/pos.php',
  'products'            => __DIR__ . '/pages/products.php',
  'sales_report'        => __DIR__ . '/pages/sales_report.php',
  'employee_register'   => __DIR__ . '/pages/employee_register.php',
  'employee_report'     => __DIR__ . '/pages/employee_report.php',
  'payroll'             => __DIR__ . '/pages/payroll.php',
  'payroll_report'      => __DIR__ . '/pages/payroll_report.php',
  'payslip'             => __DIR__ . '/pages/payslip.php',
  'receipt'             => __DIR__ . '/pages/receipt.php',
  'payroll_bulk'        => __DIR__ . '/pages/payroll_bulk.php',
  'backup'              => __DIR__ . '/pages/backup.php',
  'role_access'         => __DIR__ . '/pages/role_access.php',
  'user_account'        => __DIR__ . '/pages/user_account.php',
  'settings'            => __DIR__ . '/pages/settings.php',
  'audit_log'           => __DIR__ . '/pages/audit_log.php',
  'api_employees'       => __DIR__ . '/pages/api_employees.php',
  'api_search'          => __DIR__ . '/pages/api_search.php',
  'search'              => __DIR__ . '/pages/search.php',
];

if (!isset($routes[$page])) {
  http_response_code(404);
  $page = 'dashboard';
}

// Each page file defines $PAGE_TITLE and renders content into an output buffer,
// then includes layout.php. See pages/dashboard.php for the template.
require $routes[$page];
