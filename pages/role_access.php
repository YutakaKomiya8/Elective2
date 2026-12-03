<?php
// Phase 14.7 — Role capability viewer. Read-only matrix of role × page from
// bootstrap.php::role_pages(). Diagnostic page, admin-only.
require_admin();

$PAGE_TITLE = 'Role Access Matrix';
$PAGE_KEY   = 'role_access';

$roles = role_pages();
$ROLE_LABEL = ['admin'=>'Administrator','cashier'=>'Cashier','hr'=>'HR','accountant'=>'Accountant'];

// Collect every page key that appears in any role + add any extra routed pages.
$all_pages = [];
foreach ($roles as $pages) foreach ($pages as $p) $all_pages[$p] = true;
ksort($all_pages);

$PAGE_LABEL = [
  'dashboard'          => 'Dashboard',
  'pos'                => 'POS Terminal',
  'products'           => 'Products',
  'sales_report'       => 'POS Sales Report',
  'employee_register'  => 'Employee Registration',
  'employee_report'    => 'Employee Report',
  'payroll'            => 'Payroll',
  'payroll_bulk'       => 'Bulk Payroll Run',
  'payroll_report'     => 'Payroll Report',
  'payslip'            => 'Payslip (printable)',
  'receipt'            => 'POS Receipt (printable)',
  'user_account'       => 'User Account',
  'settings'           => 'Settings',
  'audit_log'          => 'Audit Log',
  'backup'             => 'Backup & Restore',
  'role_access'        => 'Role Access Matrix',
  'api_employees'      => 'API · Employees',
  'api_search'         => 'API · Global search',
  'search'             => 'Global Search',
  'logout'             => 'Logout',
  'stop_impersonate'   => 'Stop Impersonating',
];

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Administration</p>
  <h1 class="page-h1">Role Access Matrix</h1>
  <p class="page-sub">
    What each role can reach, pulled live from <code>role_pages()</code> in <code>bootstrap.php</code>.
    A ✓ means pages pass <code>can_access()</code> for that role; a — means a request to that URL is redirected with a "no access" toast.
  </p>
</div>

<div class="data-table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Page</th>
        <th>Key</th>
        <?php foreach ($roles as $role => $_): ?>
          <th class="num"><?= e($ROLE_LABEL[$role] ?? ucfirst($role)) ?></th>
        <?php endforeach; ?>
      </tr>
    </thead>
    <tbody>
      <?php foreach (array_keys($all_pages) as $pk):
        $label = $PAGE_LABEL[$pk] ?? ucwords(str_replace('_',' ', $pk));
      ?>
        <tr>
          <td class="strong"><?= e($label) ?></td>
          <td class="mono"><?= e($pk) ?></td>
          <?php foreach ($roles as $role => $allowed):
            $ok = in_array($pk, $allowed, true); ?>
            <td class="num" style="font-size: 16px; color: <?= $ok ? '#1E874B' : 'var(--color-text-muted)' ?>">
              <?= $ok ? '✓' : '—' ?>
            </td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<p class="muted" style="margin-top: var(--sp-5);">
  To change access: edit <code>role_pages()</code> in <code>bootstrap.php</code> — one line per role. Everything else (sidebar filtering, URL guard, login landing) picks it up automatically.
</p>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
