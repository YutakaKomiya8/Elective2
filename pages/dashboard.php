<?php
// Phase 9 — Dashboard
// 4 stat tiles (Sales Today, Transactions Today, Employees, Products)
// + Recent Transactions (last 5) + Top Products (by qty sold).
// Everything derived from live DB queries; renders cleanly when tables are empty.

$PAGE_TITLE = 'Dashboard';
$PAGE_KEY   = 'dashboard';
$u = current_user();

// --------------------------------------------------------------------------
// Stat tile data
// --------------------------------------------------------------------------
$stats = [
  'sales_today'    => (float)db()->query("SELECT COALESCE(SUM(total), 0)  FROM transactions WHERE created_at::date = CURRENT_DATE")->fetchColumn(),
  'tx_today'       => (int)  db()->query("SELECT COUNT(*)                 FROM transactions WHERE created_at::date = CURRENT_DATE")->fetchColumn(),
  'employees'      => (int)  db()->query("SELECT COUNT(*)                 FROM employees")->fetchColumn(),
  'products'       => (int)  db()->query("SELECT COUNT(*)                 FROM products WHERE active = TRUE")->fetchColumn(),
];

// Additional context: all-time sales and the most recent paydate
$sales_all_time = (float)db()->query("SELECT COALESCE(SUM(total), 0) FROM transactions")->fetchColumn();
$tx_count       = (int)  db()->query("SELECT COUNT(*)                FROM transactions")->fetchColumn();
$payroll_count  = (int)  db()->query("SELECT COUNT(*)                FROM payroll_records")->fetchColumn();

// --------------------------------------------------------------------------
// Recent transactions (last 5)
// --------------------------------------------------------------------------
$recent = db()->query("
  SELECT t.sale_id, t.aisle, t.total, t.discount_type, t.created_at,
         u.first_name AS cashier_first, u.last_name AS cashier_last,
         (SELECT SUM(quantity) FROM transaction_items WHERE transaction_id = t.id) AS item_count
    FROM transactions t
    LEFT JOIN users u ON u.id = t.cashier_id
    ORDER BY t.id DESC
    LIMIT 5
")->fetchAll();

// --------------------------------------------------------------------------
// Top products (by qty sold)
// --------------------------------------------------------------------------
$top = db()->query("
  SELECT p.name, p.aisle, SUM(ti.quantity) AS qty, SUM(ti.line_total) AS revenue
    FROM transaction_items ti
    JOIN products p ON p.id = ti.product_id
    GROUP BY p.id, p.name, p.aisle
    ORDER BY qty DESC, revenue DESC
    LIMIT 5
")->fetchAll();

$AISLE_LABEL = [
  'games'     => 'Video Games', 'books' => 'Books', 'sports' => 'Sports',
  'computer'  => 'Computer', 'furniture' => 'Furniture',
];
$DISCOUNT_LABEL = [
  'senior' => 'Senior Citizen', 'card' => 'With Disc. Card',
  'employee' => 'Employee Disc.', 'none' => 'No Discount',
];

ob_start(); ?>

<div class="page-head page-head-row">
  <div>
    <p class="eyebrow-brand">Main</p>
    <h1 class="page-h1">Welcome, <?= e($u['first_name'] ?? 'User') ?></h1>
    <p class="page-sub">Today is <?= e(date('l, F j, Y')) ?>.</p>
  </div>
  <div class="dash-meta">
    <span class="pos-meta-pill">₱<?= number_format($sales_all_time, 2, '.', ',') ?> all-time sales</span>
    <span class="pos-meta-pill"><?= $tx_count ?> transactions</span>
    <span class="pos-meta-pill"><?= $payroll_count ?> payroll records</span>
  </div>
</div>

<!-- ============ STAT TILES ============ -->
<div class="stat-grid">
  <a class="stat-tile" href="index.php?page=sales_report">
    <p class="stat-label">Sales Today</p>
    <p class="stat-value"><?= peso($stats['sales_today']) ?></p>
    <p class="stat-sub"><?= $stats['tx_today'] ?> transaction<?= $stats['tx_today'] === 1 ? '' : 's' ?> today</p>
  </a>
  <a class="stat-tile stat-tile-brand" href="index.php?page=pos">
    <p class="stat-label">Transactions Today</p>
    <p class="stat-value"><?= number_format($stats['tx_today']) ?></p>
    <p class="stat-sub">Open POS Terminal →</p>
  </a>
  <a class="stat-tile" href="index.php?page=employee_report">
    <p class="stat-label">Employees</p>
    <p class="stat-value"><?= number_format($stats['employees']) ?></p>
    <p class="stat-sub">View directory →</p>
  </a>
  <a class="stat-tile" href="index.php?page=products">
    <p class="stat-label">Active Products</p>
    <p class="stat-value"><?= number_format($stats['products']) ?></p>
    <p class="stat-sub">Manage catalog →</p>
  </a>
</div>

<!-- ============ RECENT TRANSACTIONS + TOP PRODUCTS ============ -->
<div class="dash-grid">

  <section class="dash-card">
    <header class="dash-card-head">
      <div>
        <h2 class="dash-card-title">Recent Transactions</h2>
        <p class="dash-card-sub">Last 5 saved transactions across all aisles.</p>
      </div>
      <a href="index.php?page=sales_report" class="dash-card-link">View all →</a>
    </header>

    <?php if (empty($recent)): ?>
      <div class="dash-empty">
        <p>No transactions yet.</p>
        <p class="muted">Save a transaction from the <a href="index.php?page=pos">POS Terminal</a> and it will show up here.</p>
      </div>
    <?php else: ?>
      <ul class="recent-list">
        <?php foreach ($recent as $r): ?>
          <li class="recent-item">
            <div class="recent-main">
              <div class="recent-sale-id">#<?= e($r['sale_id']) ?></div>
              <div>
                <p class="recent-title"><?= (int)$r['item_count'] ?> item<?= (int)$r['item_count'] === 1 ? '' : 's' ?> · <?= e($AISLE_LABEL[$r['aisle']] ?? $r['aisle']) ?></p>
                <p class="recent-sub">
                  <?= e($DISCOUNT_LABEL[$r['discount_type']] ?? $r['discount_type']) ?>
                  <?php if ($r['cashier_first']): ?> · <?= e(trim("{$r['cashier_first']} {$r['cashier_last']}")) ?><?php endif; ?>
                  · <?= e(date('M j, g:i A', strtotime($r['created_at']))) ?>
                </p>
              </div>
            </div>
            <div class="recent-total"><?= peso($r['total']) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="dash-card">
    <header class="dash-card-head">
      <div>
        <h2 class="dash-card-title">Top Products</h2>
        <p class="dash-card-sub">Best sellers by units moved.</p>
      </div>
      <a href="index.php?page=products" class="dash-card-link">Catalog →</a>
    </header>

    <?php if (empty($top)): ?>
      <div class="dash-empty">
        <p>No sales data yet.</p>
        <p class="muted">As POS transactions are saved, the top sellers will rank here.</p>
      </div>
    <?php else: ?>
      <ol class="top-list">
        <?php $max = (float)$top[0]['qty'] ?: 1; foreach ($top as $i => $row): $pct = max(6, round(((float)$row['qty'] / $max) * 100)); ?>
          <li class="top-item">
            <div class="top-rank"><?= $i + 1 ?></div>
            <div class="top-main">
              <div class="top-head">
                <p class="top-name"><?= e($row['name']) ?></p>
                <p class="top-qty"><?= (int)$row['qty'] ?> sold · <?= peso($row['revenue']) ?></p>
              </div>
              <div class="top-bar"><span class="top-bar-fill" style="width: <?= $pct ?>%"></span></div>
              <p class="top-aisle"><?= e($AISLE_LABEL[$row['aisle']] ?? $row['aisle']) ?></p>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>
  </section>

</div>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
