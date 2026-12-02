<?php
// Global search — hits products, employees, transactions.
// Results are filtered to only what the current role can access.

$PAGE_TITLE = 'Search';
$PAGE_KEY   = 'search';

$q = trim((string)($_GET['q'] ?? ''));
$allowed = allowed_pages();

$productRows = [];
$employeeRows = [];
$txRows = [];
$payrollRows = [];
$userRows = [];

if ($q !== '' && mb_strlen($q) >= 2) {
  $pattern = '%' . $q . '%';

  // --- Products (visible to anyone who can access products or pos) ---
  if (in_array('products', $allowed, true) || in_array('pos', $allowed, true)) {
    $st = db()->prepare("SELECT id, aisle, name, category, price, active
                           FROM products
                          WHERE id ILIKE ? OR name ILIKE ? OR category ILIKE ? OR aisle ILIKE ?
                          ORDER BY name
                          LIMIT 15");
    $st->execute([$pattern, $pattern, $pattern, $pattern]);
    $productRows = $st->fetchAll();
  }

  // --- Employees (admin/hr/accountant) ---
  if (in_array('employee_report', $allowed, true) || in_array('employee_register', $allowed, true)) {
    $st = db()->prepare("SELECT id, employee_no, first_name, middle_name, last_name, suffix,
                                department, designation, employee_status
                           FROM employees
                          WHERE employee_no ILIKE ?
                             OR first_name  ILIKE ?
                             OR last_name   ILIKE ?
                             OR (COALESCE(first_name,'') || ' ' || COALESCE(last_name,'')) ILIKE ?
                             OR department  ILIKE ?
                             OR designation ILIKE ?
                          ORDER BY last_name, first_name
                          LIMIT 15");
    $st->execute([$pattern, $pattern, $pattern, $pattern, $pattern, $pattern]);
    $employeeRows = $st->fetchAll();
  }

  // --- POS transactions (anyone who can see sales_report or pos) ---
  if (in_array('sales_report', $allowed, true) || in_array('pos', $allowed, true)) {
    $st = db()->prepare("SELECT t.sale_id, t.aisle, t.total, t.discount_type, t.created_at,
                                u.first_name AS cashier_first, u.last_name AS cashier_last
                           FROM transactions t
                           LEFT JOIN users u ON u.id = t.cashier_id
                          WHERE t.sale_id ILIKE ? OR t.aisle ILIKE ? OR t.discount_type ILIKE ?
                          ORDER BY t.id DESC
                          LIMIT 15");
    $st->execute([$pattern, $pattern, $pattern]);
    $txRows = $st->fetchAll();
  }

  // --- Payroll records (anyone who can see payroll_report) ---
  if (in_array('payroll_report', $allowed, true)) {
    $st = db()->prepare("SELECT pr.id AS payroll_id, pr.net_income, pr.paydate,
                                e.employee_no, e.first_name, e.last_name
                           FROM payroll_records pr
                           JOIN employees e ON e.id = pr.employee_id
                          WHERE e.employee_no ILIKE ?
                             OR e.first_name  ILIKE ?
                             OR e.last_name   ILIKE ?
                          ORDER BY pr.id DESC
                          LIMIT 10");
    $st->execute([$pattern, $pattern, $pattern]);
    $payrollRows = $st->fetchAll();
  }

  // --- Users (admin only) ---
  if (in_array('user_account', $allowed, true)) {
    $st = db()->prepare("SELECT id, username, first_name, last_name, user_type, user_status, employee_no
                           FROM users
                          WHERE username ILIKE ? OR first_name ILIKE ? OR last_name ILIKE ? OR employee_no ILIKE ?
                          ORDER BY last_name, first_name
                          LIMIT 10");
    $st->execute([$pattern, $pattern, $pattern, $pattern]);
    $userRows = $st->fetchAll();
  }
}

$total = count($productRows) + count($employeeRows) + count($txRows) + count($payrollRows) + count($userRows);

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Search</p>
  <h1 class="page-h1">
    <?php if ($q === ''): ?>Search <?= e(brand_name()) ?>
    <?php else: ?>Results for “<?= e($q) ?>”<?php endif; ?>
  </h1>
  <p class="page-sub">
    <?php if ($q === ''): ?>
      Type at least 2 characters and press Enter. Results pull from everything your role can access.
    <?php elseif (mb_strlen($q) < 2): ?>
      Type at least 2 characters to search.
    <?php else: ?>
      <?= $total ?> match<?= $total === 1 ? '' : 'es' ?> across products, employees, transactions, payroll, and users.
    <?php endif; ?>
  </p>
</div>

<?php if ($q === '' || mb_strlen($q) < 2): ?>
  <div class="placeholder-card">
    <p class="placeholder-eyebrow">Search tips</p>
    <h2 class="placeholder-title">What you can search for</h2>
    <ul class="placeholder-list">
      <li><strong>Products</strong> — SKU, name, category, aisle</li>
      <li><strong>Employees</strong> — number, name, department, designation</li>
      <li><strong>POS Sales</strong> — sale ID, aisle, discount type</li>
      <li><strong>Payroll</strong> — employee name or number</li>
      <li><strong>Users</strong> — username, name, employee number</li>
    </ul>
  </div>
<?php elseif ($total === 0): ?>
  <div class="placeholder-card">
    <p class="placeholder-eyebrow">No results</p>
    <h2 class="placeholder-title">Nothing matched “<?= e($q) ?>”</h2>
    <p class="placeholder-body">Try a different spelling, a shorter term, or an employee number instead of a name.</p>
  </div>
<?php else: ?>

<?php if ($productRows): ?>
<section class="search-group">
  <header class="search-group-head">
    <h2 class="search-group-title">Products <span class="badge badge-muted"><?= count($productRows) ?></span></h2>
    <a class="dash-card-link" href="index.php?page=products">All products →</a>
  </header>
  <div class="data-table-wrap">
    <table class="data-table">
      <thead><tr><th>SKU</th><th>Name</th><th>Aisle</th><th>Category</th><th class="num">Price</th><th>Status</th><th class="actions">Open</th></tr></thead>
      <tbody>
      <?php foreach ($productRows as $p): ?>
        <tr>
          <td class="mono"><?= e($p['id']) ?></td>
          <td class="strong"><?= e($p['name']) ?></td>
          <td><?= e($p['aisle']) ?></td>
          <td class="muted-cell"><?= e((string)$p['category']) ?></td>
          <td class="num strong"><?= peso($p['price']) ?></td>
          <td><?= $p['active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-muted">Inactive</span>' ?></td>
          <td class="actions">
            <?php if (in_array('products', $allowed, true)): ?>
              <a class="btn-icon" href="index.php?page=products&edit=<?= e($p['id']) ?>" title="Edit">✎</a>
            <?php endif; ?>
            <?php if (in_array('pos', $allowed, true)): ?>
              <a class="btn-icon" href="index.php?page=pos&aisle=<?= e($p['aisle']) ?>" title="Open in POS">▦</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($employeeRows): ?>
<section class="search-group">
  <header class="search-group-head">
    <h2 class="search-group-title">Employees <span class="badge badge-muted"><?= count($employeeRows) ?></span></h2>
    <a class="dash-card-link" href="index.php?page=employee_report">All employees →</a>
  </header>
  <div class="data-table-wrap">
    <table class="data-table">
      <thead><tr><th>Employee No.</th><th>Full Name</th><th>Department</th><th>Designation</th><th>Status</th><th class="actions">Open</th></tr></thead>
      <tbody>
      <?php foreach ($employeeRows as $r):
        $mi = $r['middle_name'] ? ' ' . mb_substr($r['middle_name'], 0, 1) . '.' : '';
        $sfx = $r['suffix'] ? ' ' . $r['suffix'] : '';
        $name = trim("{$r['first_name']}{$mi} {$r['last_name']}{$sfx}");
      ?>
        <tr>
          <td class="mono"><?= e($r['employee_no']) ?></td>
          <td class="strong"><?= e($name) ?></td>
          <td><?= e((string)$r['department']) ?></td>
          <td class="muted-cell"><?= e((string)$r['designation']) ?></td>
          <td><?= $r['employee_status'] ? '<span class="badge badge-success">' . e($r['employee_status']) . '</span>' : '—' ?></td>
          <td class="actions">
            <?php if (in_array('employee_register', $allowed, true)): ?>
              <a class="btn-icon" href="index.php?page=employee_register&edit=<?= (int)$r['id'] ?>" title="Edit">✎</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($txRows): ?>
<section class="search-group">
  <header class="search-group-head">
    <h2 class="search-group-title">POS Transactions <span class="badge badge-muted"><?= count($txRows) ?></span></h2>
    <a class="dash-card-link" href="index.php?page=sales_report">All sales →</a>
  </header>
  <div class="data-table-wrap">
    <table class="data-table">
      <thead><tr><th>Sale ID</th><th>Aisle</th><th>Discount</th><th>Cashier</th><th class="num">Total</th><th>When</th></tr></thead>
      <tbody>
      <?php foreach ($txRows as $t): ?>
        <tr>
          <td class="mono"><?= e($t['sale_id']) ?></td>
          <td><?= e($t['aisle']) ?></td>
          <td><?= e($t['discount_type']) ?></td>
          <td><?= e(trim(($t['cashier_first'] ?? '') . ' ' . ($t['cashier_last'] ?? '')) ?: '—') ?></td>
          <td class="num strong"><?= peso($t['total']) ?></td>
          <td class="muted-cell" style="white-space:nowrap"><?= e(date('Y-m-d H:i', strtotime($t['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($payrollRows): ?>
<section class="search-group">
  <header class="search-group-head">
    <h2 class="search-group-title">Payroll Records <span class="badge badge-muted"><?= count($payrollRows) ?></span></h2>
    <a class="dash-card-link" href="index.php?page=payroll_report">All payroll →</a>
  </header>
  <div class="data-table-wrap">
    <table class="data-table">
      <thead><tr><th>Payroll #</th><th>Employee</th><th>Employee No.</th><th class="num">Net Income</th><th>Paydate</th><th class="actions">Open</th></tr></thead>
      <tbody>
      <?php foreach ($payrollRows as $pr): ?>
        <tr>
          <td class="mono">#<?= (int)$pr['payroll_id'] ?></td>
          <td class="strong"><?= e(trim($pr['first_name'] . ' ' . $pr['last_name'])) ?></td>
          <td class="mono"><?= e($pr['employee_no']) ?></td>
          <td class="num strong"><?= peso($pr['net_income']) ?></td>
          <td class="muted-cell"><?= e($pr['paydate']) ?></td>
          <td class="actions">
            <?php if (in_array('payroll', $allowed, true)): ?>
              <a class="btn-icon" href="index.php?page=payroll&edit=<?= (int)$pr['payroll_id'] ?>" title="Open in Payroll">✎</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php if ($userRows): ?>
<section class="search-group">
  <header class="search-group-head">
    <h2 class="search-group-title">User Accounts <span class="badge badge-muted"><?= count($userRows) ?></span></h2>
    <a class="dash-card-link" href="index.php?page=user_account">All users →</a>
  </header>
  <div class="data-table-wrap">
    <table class="data-table">
      <thead><tr><th>Username</th><th>Full Name</th><th>Role</th><th>Employee No.</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($userRows as $u): ?>
        <tr>
          <td class="mono"><?= e($u['username']) ?></td>
          <td class="strong"><?= e(trim($u['first_name'] . ' ' . $u['last_name'])) ?></td>
          <td><?= e(role_label($u['user_type'])) ?></td>
          <td class="mono"><?= e((string)$u['employee_no']) ?: '—' ?></td>
          <td><?= $u['user_status'] === 'active' ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-muted">Inactive</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?php endif; $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
