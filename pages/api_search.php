<?php
// JSON suggestions for the nav header global search.
// Returns up to ~15 items grouped by type, filtered by the current role's access.

require_login();
header('Content-Type: application/json; charset=utf-8');

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { echo json_encode(['items' => [], 'q' => $q]); exit; }

$allowed = allowed_pages();
$pattern = '%' . $q . '%';
$items = [];

// Products
if (in_array('products', $allowed, true) || in_array('pos', $allowed, true)) {
  $st = db()->prepare("SELECT id, aisle, name, category, price
                         FROM products
                        WHERE active = TRUE
                          AND (id ILIKE ? OR name ILIKE ? OR category ILIKE ?)
                        ORDER BY name LIMIT 5");
  $st->execute([$pattern, $pattern, $pattern]);
  foreach ($st->fetchAll() as $p) {
    $href = in_array('products', $allowed, true)
      ? 'index.php?page=products&edit=' . urlencode($p['id'])
      : 'index.php?page=pos&aisle=' . urlencode($p['aisle']);
    $items[] = [
      'type'  => 'product',
      'label' => $p['name'],
      'sub'   => $p['id'] . ' · ' . $p['aisle'] . ' · ₱' . number_format((float)$p['price'], 2),
      'icon'  => '⊞',
      'href'  => $href,
    ];
  }
}

// Employees
if (in_array('employee_report', $allowed, true) || in_array('employee_register', $allowed, true)) {
  $st = db()->prepare("SELECT id, employee_no, first_name, last_name, department, designation
                         FROM employees
                        WHERE employee_no ILIKE ?
                           OR first_name  ILIKE ?
                           OR last_name   ILIKE ?
                           OR (COALESCE(first_name,'') || ' ' || COALESCE(last_name,'')) ILIKE ?
                        ORDER BY last_name LIMIT 5");
  $st->execute([$pattern, $pattern, $pattern, $pattern]);
  foreach ($st->fetchAll() as $e) {
    $href = in_array('employee_register', $allowed, true)
      ? 'index.php?page=employee_register&edit=' . (int)$e['id']
      : 'index.php?page=employee_report&q=' . urlencode($e['employee_no']);
    $items[] = [
      'type'  => 'employee',
      'label' => trim($e['first_name'] . ' ' . $e['last_name']),
      'sub'   => $e['employee_no'] . ' · ' . ($e['department'] ?: '—') . ' · ' . ($e['designation'] ?: '—'),
      'icon'  => '◐',
      'href'  => $href,
    ];
  }
}

// POS transactions
if (in_array('sales_report', $allowed, true) || in_array('pos', $allowed, true)) {
  $st = db()->prepare("SELECT sale_id, aisle, total, created_at
                         FROM transactions
                        WHERE sale_id ILIKE ? OR aisle ILIKE ?
                        ORDER BY id DESC LIMIT 5");
  $st->execute([$pattern, $pattern]);
  foreach ($st->fetchAll() as $t) {
    $items[] = [
      'type'  => 'transaction',
      'label' => 'Sale #' . $t['sale_id'],
      'sub'   => $t['aisle'] . ' · ₱' . number_format((float)$t['total'], 2) . ' · ' . date('M j, g:i A', strtotime($t['created_at'])),
      'icon'  => '⇡',
      'href'  => 'index.php?page=sales_report&q=' . urlencode($t['sale_id']),
    ];
  }
}

// Payroll records
if (in_array('payroll_report', $allowed, true)) {
  $st = db()->prepare("SELECT pr.id, pr.net_income, pr.paydate, e.employee_no, e.first_name, e.last_name
                         FROM payroll_records pr
                         JOIN employees e ON e.id = pr.employee_id
                        WHERE e.employee_no ILIKE ? OR e.first_name ILIKE ? OR e.last_name ILIKE ?
                        ORDER BY pr.id DESC LIMIT 5");
  $st->execute([$pattern, $pattern, $pattern]);
  foreach ($st->fetchAll() as $pr) {
    $items[] = [
      'type'  => 'payroll',
      'label' => 'Payroll #' . $pr['id'] . ' — ' . trim($pr['first_name'] . ' ' . $pr['last_name']),
      'sub'   => $pr['employee_no'] . ' · Net ₱' . number_format((float)$pr['net_income'], 2) . ' · ' . $pr['paydate'],
      'icon'  => '₱',
      'href'  => in_array('payroll', $allowed, true)
        ? 'index.php?page=payroll&edit=' . (int)$pr['id']
        : 'index.php?page=payroll_report&q=' . urlencode($pr['employee_no']),
    ];
  }
}

// Users (admin only)
if (in_array('user_account', $allowed, true)) {
  $st = db()->prepare("SELECT username, first_name, last_name, user_type
                         FROM users
                        WHERE username ILIKE ? OR first_name ILIKE ? OR last_name ILIKE ?
                        ORDER BY last_name LIMIT 5");
  $st->execute([$pattern, $pattern, $pattern]);
  foreach ($st->fetchAll() as $u) {
    $items[] = [
      'type'  => 'user',
      'label' => trim($u['first_name'] . ' ' . $u['last_name']),
      'sub'   => '@' . $u['username'] . ' · ' . ucfirst($u['user_type']),
      'icon'  => '◉',
      'href'  => 'index.php?page=user_account',
    ];
  }
}

echo json_encode(['items' => $items, 'q' => $q]);
exit;
