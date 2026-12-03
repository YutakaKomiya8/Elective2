<?php
// Phase 11 — Settings page. Per-user preferences + admin-only Reset/Seed.
require_admin();

$PAGE_TITLE = 'Settings';
$PAGE_KEY   = 'settings';

$SETTING_KEYS = [
  'show_dummy_buttons', 'theme', 'brand_name', 'default_landing',
  'auto_logout_min', 'density', 'confirm_unsaved',
  'peso_format', 'currency_symbol', 'date_format',
  'paydate_default', 'low_stock_threshold',
];
$DEFAULTS = [
  'show_dummy_buttons' => '1',
  'theme'              => 'light',
  'brand_name'         => "Yubee",
  'default_landing'    => 'dashboard',
  'auto_logout_min'    => '0',           // 0 = never
  'density'            => 'comfortable', // comfortable | compact
  'confirm_unsaved'    => '1',
  'peso_format'        => 'symbol_prefix',
  'currency_symbol'    => '₱',
  'date_format'        => 'Y-m-d',
  'paydate_default'    => 'next_15',     // next_15 | next_eom | blank
  'low_stock_threshold'=> '9',
];

// --------------------------------------------------------------------------
// POST handlers
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? 'save');

  if ($action === 'save') {
    foreach ($SETTING_KEYS as $k) {
      $v = $_POST[$k] ?? null;
      if ($k === 'show_dummy_buttons' || $k === 'confirm_unsaved') $v = isset($_POST[$k]) ? '1' : '0';
      if ($v === null) continue;
      set_setting($k, (string)$v);
    }
    flash('ok', 'Settings saved.');
    audit('UPDATE', 'user_settings', (string)current_user()['id'], 'Updated personal settings');
    redirect('index.php?page=settings');
  }

  if ($action === 'reset_defaults') {
    foreach ($SETTING_KEYS as $k) set_setting($k, (string)$DEFAULTS[$k]);
    flash('ok', 'Settings reset to defaults.');
    redirect('index.php?page=settings');
  }

  if ($action === 'seed_demo') {
    try {
      $pdo = db();
      $pdo->beginTransaction();
      $me  = (int)current_user()['id'];

      // Wipe transactional data (keep products catalog + me)
      $pdo->exec("DELETE FROM transaction_items");
      $pdo->exec("DELETE FROM transactions");
      $pdo->exec("DELETE FROM payroll_records");
      $pdo->exec("DELETE FROM report_queries");
      $pdo->exec("DELETE FROM audit_log");
      $pdo->exec("DELETE FROM employees");
      $pdo->prepare("DELETE FROM users WHERE id <> ?")->execute([$me]);
      $pdo->exec("ALTER SEQUENCE sale_id_seq RESTART WITH 1");

      // Seed 10 employees
      $empIds = [];
      for ($i = 0; $i < 10; $i++) {
        $fn = dummy_pick(dummy_first_names());
        $ln = dummy_pick(dummy_last_names());
        $en = dummy_unique_employee_no();
        $st = $pdo->prepare("INSERT INTO employees (
            employee_no, first_name, middle_name, last_name,
            date_of_birth, gender, nationality, civil_status,
            department, designation, qualified_dep_status, employee_status, paydate,
            contact_no, email, address_line_1, city_municipality, state_province, country, zip_code
          ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) RETURNING id");
        $dob = date('Y-m-d', strtotime("-" . random_int(22, 55) . " years"));
        $pd  = date('Y-m-d');
        $st->execute([
          $en, $fn, dummy_pick(dummy_last_names()), $ln,
          $dob, dummy_pick(['Male','Female']), 'Filipino', dummy_pick(['Single','Married','Widowed']),
          dummy_pick(dummy_departments()), dummy_pick(dummy_designations()),
          dummy_pick(['S or ME1','S2 or ME2','S3 or ME3','ME4']),
          dummy_pick(['Permanent','Contractual','Part Time']),
          $pd, dummy_phone(), strtolower($fn[0] . $ln) . '@seri.ph',
          random_int(100, 999) . ' Rizal Ave', dummy_pick(dummy_cavite_cities()), 'Cavite', 'Philippines', (string)random_int(4100, 4199),
        ]);
        $empIds[] = (int)$st->fetchColumn();
      }

      // 1 payroll record per employee
      foreach ($empIds as $eid) {
        $br = random_int(300, 800); $bh = random_int(120, 160); $bi = $br * $bh;
        $hr = random_int(0, 1) ? random_int(100, 300) : 0; $hh = $hr ? random_int(10, 30) : 0; $hi = $hr * $hh;
        $sss = 1500; $ph = 500; $pg = 300; $tx = random_int(2000, 3000);
        $sl  = random_int(0, 1) ? random_int(500, 2000) : 0;
        $gross = $bi + $hi;
        $ded   = $sss + $ph + $pg + $tx + $sl;
        $net   = $gross - $ded;
        $pdo->prepare("INSERT INTO payroll_records (
            employee_id, paydate,
            basic_rate, basic_hours, basic_income,
            hono_rate, hono_hours, hono_income,
            sss_contribution, philhealth_contribution, pagibig_contribution, tax_contribution,
            salary_loan,
            gross_income, total_deductions, net_income
          ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
          ->execute([$eid, date('Y-m-d'), $br, $bh, $bi, $hr, $hh, $hi, $sss, $ph, $pg, $tx, $sl, $gross, $ded, $net]);
      }

      // 20 POS transactions across 5 aisles
      $products = $pdo->query("SELECT id, aisle, price FROM products WHERE active = TRUE")->fetchAll();
      $byAisle = [];
      foreach ($products as $p) { $byAisle[$p['aisle']][] = $p; }
      $aisles = array_keys($byAisle);
      $discountTypes = ['senior' => 0.20, 'card' => 0.10, 'employee' => 0.10, 'none' => 0.00];
      for ($t = 0; $t < 20; $t++) {
        $aisle = $aisles[array_rand($aisles)];
        $pool  = $byAisle[$aisle];
        $picks = [];
        $n = random_int(1, 4);
        for ($i = 0; $i < $n; $i++) { $picks[] = $pool[array_rand($pool)]; }
        $subtotal = 0;
        $items = [];
        foreach ($picks as $p) {
          $q = random_int(1, 3);
          $items[$p['id']] = ($items[$p['id']] ?? 0) + $q;
        }
        foreach ($items as $pid => $q) {
          foreach ($pool as $p) if ($p['id'] === $pid) { $subtotal += $p['price'] * $q; break; }
        }
        $dt = array_rand($discountTypes);
        $rate = $discountTypes[$dt];
        $discAmt = $subtotal * $rate;
        $total = $subtotal - $discAmt;
        $cash = ceil(($total + random_int(100, 1000)) / 100) * 100;
        $change = $cash - $total;
        $sale_id = sprintf('%04d', (int)$pdo->query("SELECT nextval('sale_id_seq')")->fetchColumn());
        $txSt = $pdo->prepare("INSERT INTO transactions (sale_id, aisle, discount_type, discount_rate, subtotal, discount_amt, total, cash_given, change_due, cashier_id)
                                VALUES (?,?,?,?,?,?,?,?,?,?) RETURNING id");
        $txSt->execute([$sale_id, $aisle, $dt, $rate, $subtotal, $discAmt, $total, $cash, $change, $me]);
        $txId = (int)$txSt->fetchColumn();
        foreach ($items as $pid => $q) {
          $pr = null; foreach ($pool as $p) if ($p['id'] === $pid) { $pr = $p['price']; break; }
          $pdo->prepare("INSERT INTO transaction_items (transaction_id, product_id, quantity, unit_price, line_total) VALUES (?,?,?,?,?)")
             ->execute([$txId, $pid, $q, $pr, $pr * $q]);
        }
      }

      $pdo->commit();
      audit('RESEED', 'all', '*', "Reseeded demo data: 10 employees, 10 payroll records, 20 POS transactions");
      flash('ok', 'Demo data reseeded (10 employees, 10 payroll records, 20 POS transactions).');
    } catch (Throwable $e) {
      if (db()->inTransaction()) db()->rollBack();
      flash('err', 'Reseed failed: ' . $e->getMessage());
    }
    redirect('index.php?page=settings');
  }
}

// Current values (with defaults)
$cur = [];
foreach ($SETTING_KEYS as $k) $cur[$k] = get_setting($k, $DEFAULTS[$k]);

// Counts for the reseed section
$counts = [
  'users'       => (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn(),
  'employees'   => (int)db()->query("SELECT COUNT(*) FROM employees")->fetchColumn(),
  'payroll'     => (int)db()->query("SELECT COUNT(*) FROM payroll_records")->fetchColumn(),
  'transactions'=> (int)db()->query("SELECT COUNT(*) FROM transactions")->fetchColumn(),
];

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Administration</p>
  <h1 class="page-h1">Settings</h1>
  <p class="page-sub">Preferences are saved per user. Admins also see Reset &amp; Reseed demo data below.</p>
</div>

<form method="POST" action="index.php?page=settings" class="settings-form multi-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">

  <section class="form-section">
    <h3 class="form-section-title">Form helpers</h3>
    <label class="checkbox-field">
      <input type="checkbox" name="show_dummy_buttons" value="1" <?= $cur['show_dummy_buttons'] === '1' ? 'checked' : '' ?>>
      <span><strong>Show "Fill with dummy data" buttons</strong> on Employee Registration, Payroll, and User Account — useful during development, hide for a clean demo.</span>
    </label>
    <label class="checkbox-field">
      <input type="checkbox" name="confirm_unsaved" value="1" <?= $cur['confirm_unsaved'] === '1' ? 'checked' : '' ?>>
      <span><strong>Confirm before leaving a form with unsaved changes</strong> (Employee Registration, Payroll, User Account).</span>
    </label>
  </section>

  <section class="form-section">
    <h3 class="form-section-title">Appearance</h3>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">Theme</span>
        <select name="theme">
          <option value="light" <?= $cur['theme']==='light'?'selected':'' ?>>Light</option>
          <option value="dark"  <?= $cur['theme']==='dark'?'selected':'' ?>>Dark</option>
          <option value="auto"  <?= $cur['theme']==='auto'?'selected':'' ?>>Auto (match OS)</option>
        </select>
      </label>
      <label class="field"><span class="field-label">Density</span>
        <select name="density">
          <option value="comfortable" <?= $cur['density']==='comfortable'?'selected':'' ?>>Comfortable</option>
          <option value="compact"     <?= $cur['density']==='compact'?'selected':'' ?>>Compact</option>
        </select>
      </label>
      <label class="field field-wide"><span class="field-label">System brand name</span>
        <input type="text" name="brand_name" value="<?= e((string)$cur['brand_name']) ?>" maxlength="80">
        <span class="field-hint">Shown in the sidebar brand mark, login card, and page titles.</span>
      </label>
    </div>
  </section>

  <section class="form-section">
    <h3 class="form-section-title">Session</h3>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">Default landing page after login</span>
        <select name="default_landing">
          <option value="dashboard"       <?= $cur['default_landing']==='dashboard'?'selected':'' ?>>Dashboard</option>
          <option value="pos"             <?= $cur['default_landing']==='pos'?'selected':'' ?>>POS Terminal</option>
          <option value="sales_report"    <?= $cur['default_landing']==='sales_report'?'selected':'' ?>>POS Sales Report</option>
          <option value="employee_report" <?= $cur['default_landing']==='employee_report'?'selected':'' ?>>Employee Report</option>
          <option value="payroll_report"  <?= $cur['default_landing']==='payroll_report'?'selected':'' ?>>Payroll Report</option>
          <option value="products"        <?= $cur['default_landing']==='products'?'selected':'' ?>>Products</option>
        </select>
      </label>
      <label class="field"><span class="field-label">Auto-logout after idle</span>
        <select name="auto_logout_min">
          <option value="0"  <?= $cur['auto_logout_min']==='0'?'selected':'' ?>>Never</option>
          <option value="15" <?= $cur['auto_logout_min']==='15'?'selected':'' ?>>15 minutes</option>
          <option value="30" <?= $cur['auto_logout_min']==='30'?'selected':'' ?>>30 minutes</option>
          <option value="60" <?= $cur['auto_logout_min']==='60'?'selected':'' ?>>60 minutes</option>
        </select>
      </label>
    </div>
  </section>

  <section class="form-section">
    <h3 class="form-section-title">Formatting</h3>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">Currency format</span>
        <select name="peso_format">
          <option value="symbol_prefix" <?= $cur['peso_format']==='symbol_prefix'?'selected':'' ?>>₱1,299.00</option>
          <option value="code_prefix"   <?= $cur['peso_format']==='code_prefix'?'selected':'' ?>>PHP 1,299.00</option>
          <option value="symbol_suffix" <?= $cur['peso_format']==='symbol_suffix'?'selected':'' ?>>1,299.00 ₱</option>
        </select>
      </label>
      <label class="field"><span class="field-label">Currency symbol</span>
        <select name="currency_symbol">
          <?php foreach (['₱','$','€','¥','£','₫'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $cur['currency_symbol']===$s?'selected':'' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field"><span class="field-label">Date format</span>
        <select name="date_format">
          <option value="Y-m-d" <?= $cur['date_format']==='Y-m-d'?'selected':'' ?>>2026-12-01</option>
          <option value="d/m/Y" <?= $cur['date_format']==='d/m/Y'?'selected':'' ?>>01/12/2026</option>
          <option value="m/d/Y" <?= $cur['date_format']==='m/d/Y'?'selected':'' ?>>12/01/2026</option>
          <option value="F j, Y" <?= $cur['date_format']==='F j, Y'?'selected':'' ?>>December 1, 2026</option>
        </select>
      </label>
    </div>
  </section>

  <section class="form-section">
    <h3 class="form-section-title">HR &amp; Inventory Defaults</h3>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">Default paydate for new employees</span>
        <select name="paydate_default">
          <option value="blank"    <?= $cur['paydate_default']==='blank'?'selected':'' ?>>Leave blank</option>
          <option value="next_15"  <?= $cur['paydate_default']==='next_15'?'selected':'' ?>>Next 15th of the month</option>
          <option value="next_eom" <?= $cur['paydate_default']==='next_eom'?'selected':'' ?>>Next end-of-month</option>
          <option value="today"    <?= $cur['paydate_default']==='today'?'selected':'' ?>>Today</option>
        </select>
        <span class="field-hint">Prefills the Paydate field on Employee Registration (new records only; edits keep the stored value).</span>
      </label>
      <label class="field"><span class="field-label">Low-stock threshold</span>
        <input type="number" name="low_stock_threshold" min="0" max="999" value="<?= e((string)$cur['low_stock_threshold']) ?>">
        <span class="field-hint">Products at or below this stock level appear on the Dashboard's Low Stock widget.</span>
      </label>
    </div>
  </section>

  <div class="form-actions">
    <button type="submit" class="btn blue">Save Settings</button>
    <button type="submit" name="action" value="reset_defaults" class="btn-outline" formnovalidate>Reset to Defaults</button>
  </div>
</form>

<!-- =============== DANGER ZONE: Reseed =============== -->
<section class="form-section danger-section" style="margin-top: var(--sp-7);">
  <h3 class="form-section-title">Reset &amp; Reseed Demo Data <span class="badge badge-danger">destructive</span></h3>
  <p class="muted" style="margin: 0 0 var(--sp-5);">
    Current data: <strong><?= $counts['users'] ?></strong> user(s) ·
    <strong><?= $counts['employees'] ?></strong> employee(s) ·
    <strong><?= $counts['payroll'] ?></strong> payroll record(s) ·
    <strong><?= $counts['transactions'] ?></strong> transaction(s).
  </p>
  <p class="muted" style="margin: 0 0 var(--sp-5);">
    Clicking Reset will wipe <code>employees</code>, <code>payroll_records</code>, <code>transactions</code>, <code>transaction_items</code>, <code>report_queries</code>, <code>audit_log</code>, and every user except you.
    Then reseed with 10 random Filipino employees, 1 payroll record each, and 20 varied POS transactions. Product catalog stays intact.
  </p>
  <button type="button" class="btn red"
          data-confirm="This wipes every employee, payroll record, saved transaction, audit log entry, and non-admin user. Reseed with fresh demo data?"
          data-confirm-form="#form-seed">
    🗘 Reset &amp; Reseed Demo Data
  </button>
  <form id="form-seed" method="POST" action="index.php?page=settings" style="display:none">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="seed_demo">
  </form>
</section>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
