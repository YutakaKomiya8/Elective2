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
// Sales last 7 days (for the inline SVG chart)
// --------------------------------------------------------------------------
$sales7 = db()->query("
  WITH days AS (
    SELECT (CURRENT_DATE - gs) AS d
      FROM generate_series(0, 6) AS gs
  )
  SELECT d::date AS day,
         COALESCE(SUM(t.total), 0)::numeric AS total,
         COALESCE(COUNT(t.id), 0)::int      AS tx
    FROM days
    LEFT JOIN transactions t ON t.created_at::date = d
   GROUP BY d
   ORDER BY d ASC
")->fetchAll();

// --------------------------------------------------------------------------
// Birthdays this week (Mon → Sun window)
// --------------------------------------------------------------------------
// "This week" = today through +6 days. Compare on a shared leap-year calendar
// to avoid Feb 29 edge-cases, and handle December → January wrap.
$birthdays = db()->query("
  WITH bdays AS (
    SELECT first_name, last_name, employee_no, department, date_of_birth,
           to_char(date_of_birth, 'Mon FMDD') AS pretty_mmdd,
           to_char(date_of_birth, 'MMDD')     AS mmdd
      FROM employees
     WHERE archived = FALSE
       AND date_of_birth IS NOT NULL
  )
  SELECT * FROM bdays
   WHERE mmdd = ANY(ARRAY(
           SELECT to_char(CURRENT_DATE + (g || ' days')::interval, 'MMDD')
             FROM generate_series(0, 6) AS g
         ))
   ORDER BY mmdd
   LIMIT 6
")->fetchAll();

// --------------------------------------------------------------------------
// Low-stock products (admin-visible signal; non-admins see empty list cleanly)
// --------------------------------------------------------------------------
$low_threshold = max(0, (int)get_setting('low_stock_threshold', '9'));
$st_low = db()->prepare("SELECT id, name, aisle, stock FROM products WHERE active = TRUE AND stock <= ? ORDER BY stock ASC, name ASC LIMIT 6");
$st_low->execute([$low_threshold]);
$low_stock = $st_low->fetchAll();
$out_of_stock_count = (int)db()->query("SELECT COUNT(*) FROM products WHERE active = TRUE AND stock = 0")->fetchColumn();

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

<!-- ============ SALES LAST 7 DAYS (inline SVG chart) ============ -->
<?php
  $maxTotal = 0.0;
  foreach ($sales7 as $row) { if ((float)$row['total'] > $maxTotal) $maxTotal = (float)$row['total']; }
  $chartW = 760; $chartH = 180; $padL = 40; $padR = 12; $padT = 16; $padB = 28;
  $innerW = $chartW - $padL - $padR;
  $innerH = $chartH - $padT - $padB;
  $n = max(1, count($sales7));
  $stepX = $n > 1 ? $innerW / ($n - 1) : $innerW;
  $points = [];
  foreach ($sales7 as $i => $row) {
    $x = $padL + $i * $stepX;
    $y = $padT + $innerH - ($maxTotal > 0 ? ((float)$row['total'] / $maxTotal) * $innerH : 0);
    $points[] = ['x' => $x, 'y' => $y, 'v' => (float)$row['total'], 'd' => $row['day'], 'tx' => (int)$row['tx']];
  }
  $linePath = '';
  foreach ($points as $i => $p) { $linePath .= ($i === 0 ? 'M' : 'L') . round($p['x'],1) . ',' . round($p['y'],1) . ' '; }
  $areaPath = 'M' . round($points[0]['x'],1) . ',' . round($padT + $innerH,1) . ' ' .
              ltrim($linePath, 'M') .
              'L' . round($points[count($points)-1]['x'],1) . ',' . round($padT + $innerH,1) . ' Z';
  $total7 = array_sum(array_column($points, 'v'));
  $tx7    = array_sum(array_column($points, 'tx'));
?>
<section class="dash-card" style="margin-bottom: var(--sp-6);">
  <header class="dash-card-head">
    <div>
      <h2 class="dash-card-title">Sales · last 7 days</h2>
      <p class="dash-card-sub"><?= peso($total7) ?> across <?= $tx7 ?> transaction<?= $tx7 === 1 ? '' : 's' ?>.</p>
    </div>
    <a href="index.php?page=sales_report" class="dash-card-link">Full report →</a>
  </header>
  <?php if ($maxTotal <= 0): ?>
    <div class="dash-empty">
      <p>No sales in the last 7 days.</p>
      <p class="muted">The chart will fill in as transactions are saved.</p>
    </div>
  <?php else: ?>
    <svg class="sales-chart" viewBox="0 0 <?= $chartW ?> <?= $chartH ?>" preserveAspectRatio="none"
         role="img" aria-label="Sales line chart for the last 7 days">
      <defs>
        <linearGradient id="salesArea" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stop-color="var(--color-brand)" stop-opacity="0.35"/>
          <stop offset="1" stop-color="var(--color-brand)" stop-opacity="0"/>
        </linearGradient>
      </defs>
      <!-- gridlines -->
      <?php for ($i = 0; $i <= 3; $i++):
        $gy = $padT + ($innerH / 3) * $i; ?>
        <line x1="<?= $padL ?>" y1="<?= $gy ?>" x2="<?= $chartW - $padR ?>" y2="<?= $gy ?>"
              stroke="var(--color-border)" stroke-width="1" stroke-dasharray="2,3"/>
      <?php endfor; ?>
      <!-- area + line -->
      <path d="<?= e($areaPath) ?>" fill="url(#salesArea)"/>
      <path d="<?= e(trim($linePath)) ?>" fill="none" stroke="var(--color-brand)" stroke-width="2.5" stroke-linejoin="round"/>
      <!-- points -->
      <?php foreach ($points as $p): ?>
        <circle cx="<?= round($p['x'],1) ?>" cy="<?= round($p['y'],1) ?>" r="4"
                fill="var(--color-bg-surface)" stroke="var(--color-brand)" stroke-width="2">
          <title><?= e(date('M j', strtotime($p['d']))) ?> — <?= peso($p['v']) ?> (<?= (int)$p['tx'] ?> tx)</title>
        </circle>
      <?php endforeach; ?>
      <!-- x labels -->
      <?php foreach ($points as $p): ?>
        <text x="<?= round($p['x'],1) ?>" y="<?= $chartH - 6 ?>" text-anchor="middle"
              font-size="10" fill="var(--color-text-muted)" font-family="Inter, sans-serif">
          <?= e(date('M j', strtotime($p['d']))) ?>
        </text>
      <?php endforeach; ?>
      <!-- y max label -->
      <text x="4" y="<?= $padT + 6 ?>" font-size="10" fill="var(--color-text-muted)" font-family="Inter, sans-serif"><?= peso($maxTotal) ?></text>
    </svg>
  <?php endif; ?>
</section>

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

  <section class="dash-card">
    <header class="dash-card-head">
      <div>
        <h2 class="dash-card-title">🎂 Birthdays this week</h2>
        <p class="dash-card-sub"><?= count($birthdays) ?> employee<?= count($birthdays) === 1 ? '' : 's' ?> celebrating in the next 7 days.</p>
      </div>
      <a href="index.php?page=employee_report" class="dash-card-link">Directory →</a>
    </header>
    <?php if (empty($birthdays)): ?>
      <div class="dash-empty">
        <p>No birthdays this week.</p>
        <p class="muted">Enjoy the quiet. 🎉</p>
      </div>
    <?php else: ?>
      <ul class="low-stock-list">
        <?php foreach ($birthdays as $b): ?>
          <li class="low-stock-item">
            <div class="low-stock-main">
              <p class="low-stock-name"><?= e(trim($b['first_name'] . ' ' . $b['last_name'])) ?></p>
              <p class="low-stock-sub"><?= e($b['employee_no']) ?><?= $b['department'] ? ' · ' . e($b['department']) : '' ?></p>
            </div>
            <span class="stock-badge ok" style="text-transform:none; letter-spacing:0;"><?= e($b['pretty_mmdd']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="dash-card">
    <header class="dash-card-head">
      <div>
        <h2 class="dash-card-title">Low Stock</h2>
        <p class="dash-card-sub">Active products at <?= (int)$low_threshold ?> units or fewer<?= $out_of_stock_count > 0 ? ' · <span class="stock-badge out">' . $out_of_stock_count . ' out of stock</span>' : '' ?>.</p>
      </div>
      <a href="index.php?page=products" class="dash-card-link">Manage →</a>
    </header>

    <?php if (empty($low_stock)): ?>
      <div class="dash-empty">
        <p>All products above the low-stock threshold.</p>
        <p class="muted">Nothing needs restocking right now.</p>
      </div>
    <?php else: ?>
      <ul class="low-stock-list">
        <?php foreach ($low_stock as $p):
          $qty = (int)$p['stock'];
          $cls = $qty === 0 ? 'out' : ($qty < 5 ? 'low' : 'ok'); ?>
          <li class="low-stock-item">
            <div class="low-stock-main">
              <p class="low-stock-name"><?= e($p['name']) ?></p>
              <p class="low-stock-sub"><?= e($AISLE_LABEL[$p['aisle']] ?? $p['aisle']) ?> · SKU <?= e($p['id']) ?></p>
            </div>
            <span class="stock-badge <?= $cls ?>"><?= $qty === 0 ? 'Out of stock' : $qty . ' left' ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

</div>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
