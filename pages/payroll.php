<?php
// Phase 6 — Payroll (PDF page 5)
// Session-backed draft: Search loads an employee; GROSS INCOME / NET INCOME
// recompute; SAVE inserts a new payroll_records row; UPDATE edits the row
// currently being edited; NEW clears the whole draft.

$PAGE_TITLE = 'Payroll';
$PAGE_KEY   = 'payroll';

// --------------------------------------------------------------------------
// Draft helpers
// --------------------------------------------------------------------------
$INCOME_KEYS = [
  'basic_rate','basic_hours','hono_rate','hono_hours','other_rate','other_hours',
];
$DEDUCTION_KEYS = [
  'sss_contribution','philhealth_contribution','pagibig_contribution','tax_contribution',
  'sss_loan','pagibig_loan','faculty_savings_dep','faculty_savings_loan','salary_loan','other_loans',
];
$NUMERIC_KEYS = array_merge($INCOME_KEYS, $DEDUCTION_KEYS);

$fresh_draft = function () use ($NUMERIC_KEYS): array {
  $d = ['editing_id' => null, 'employee' => null, 'show_gross' => false, 'show_net' => false];
  foreach ($NUMERIC_KEYS as $k) $d[$k] = '';
  return $d;
};
$num = fn ($v): float => is_numeric($v) ? (float)$v : 0.0;

$totals = function (array $d) use ($num): array {
  $basic = $num($d['basic_rate']) * $num($d['basic_hours']);
  $hono  = $num($d['hono_rate'])  * $num($d['hono_hours']);
  $other = $num($d['other_rate']) * $num($d['other_hours']);
  $gross = $basic + $hono + $other;
  $ded   = $num($d['sss_contribution']) + $num($d['philhealth_contribution']) + $num($d['pagibig_contribution']) + $num($d['tax_contribution'])
         + $num($d['sss_loan']) + $num($d['pagibig_loan']) + $num($d['faculty_savings_dep']) + $num($d['faculty_savings_loan']) + $num($d['salary_loan']) + $num($d['other_loans']);
  return ['basic' => $basic, 'hono' => $hono, 'other' => $other, 'gross' => $gross, 'deductions' => $ded, 'net' => $gross - $ded];
};

if (!isset($_SESSION['payroll_draft'])) $_SESSION['payroll_draft'] = $fresh_draft();

// --------------------------------------------------------------------------
// Load-for-edit via ?edit=<id> (used by Payroll Report in Phase 7)
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit'])) {
  $editId = (int)$_GET['edit'];
  $st = db()->prepare("SELECT pr.*, e.*, pr.id AS payroll_id, e.id AS emp_id
                       FROM payroll_records pr
                       JOIN employees e ON e.id = pr.employee_id
                       WHERE pr.id = ?");
  $st->execute([$editId]);
  $rec = $st->fetch();
  if ($rec) {
    $draft = $fresh_draft();
    $draft['editing_id'] = $editId;
    foreach ($NUMERIC_KEYS as $k) $draft[$k] = $rec[$k];
    $draft['employee'] = [
      'id' => $rec['emp_id'], 'employee_no' => $rec['employee_no'],
      'first_name' => $rec['first_name'], 'middle_name' => $rec['middle_name'],
      'last_name' => $rec['last_name'], 'suffix' => $rec['suffix'],
      'civil_status' => $rec['civil_status'], 'qualified_dep_status' => $rec['qualified_dep_status'],
      'paydate' => $rec['paydate'], 'employee_status' => $rec['employee_status'],
      'designation' => $rec['designation'], 'department' => $rec['department'],
    ];
    $draft['show_gross'] = $draft['show_net'] = true;
    $_SESSION['payroll_draft'] = $draft;
    flash('ok', "Loaded payroll record #{$editId} for editing.");
    redirect('index.php?page=payroll');
  } else {
    flash('err', "Payroll record #{$editId} not found.");
    redirect('index.php?page=payroll');
  }
}

// --------------------------------------------------------------------------
// POST
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $d = $_SESSION['payroll_draft'];

  // Absorb numeric inputs on every POST
  foreach ($NUMERIC_KEYS as $k) {
    if (array_key_exists($k, $_POST)) {
      $v = trim((string)$_POST[$k]);
      $d[$k] = ($v === '' ? '' : (is_numeric($v) ? (float)$v : $v));
    }
  }

  if ($action === 'search') {
    $en = trim((string)($_POST['employee_no'] ?? ''));
    if ($en === '') {
      flash('err', 'Enter an Employee Number to search.');
    } else {
      $st = db()->prepare("SELECT id, employee_no, first_name, middle_name, last_name, suffix,
                                  civil_status, qualified_dep_status, paydate, employee_status,
                                  designation, department, archived
                           FROM employees WHERE employee_no = ?");
      $st->execute([$en]);
      $emp = $st->fetch();
      if (!$emp) {
        $d = $fresh_draft();
        flash('err', "No employee found with number '{$en}'.");
      } elseif (!empty($emp['archived'])) {
        $d = $fresh_draft();
        flash('err', "Employee '{$en}' is archived. Restore them from Employee Report first to run new payroll.");
      } else {
        // Reset any stale draft values, then load this employee.
        $d = $fresh_draft();
        $d['employee'] = $emp;

        // If a payroll record already exists for this employee, prefill the
        // income / deduction fields from the most recent one and switch into
        // edit mode so UPDATE targets that row.
        $pr = db()->prepare("SELECT * FROM payroll_records
                             WHERE employee_id = ?
                             ORDER BY paydate DESC NULLS LAST, id DESC
                             LIMIT 1");
        $pr->execute([$emp['id']]);
        $rec = $pr->fetch();
        if ($rec) {
          $d['editing_id'] = (int)$rec['id'];
          foreach ($NUMERIC_KEYS as $k) $d[$k] = $rec[$k];
          $d['show_gross'] = true;
          $d['show_net']   = true;
          flash('ok', "Loaded {$emp['first_name']} {$emp['last_name']} · existing payroll record #{$rec['id']} prefilled.");
        } else {
          flash('ok', "Loaded employee {$emp['first_name']} {$emp['last_name']}. No prior payroll — enter values and SAVE.");
        }
      }
    }
  }
  elseif ($action === 'new') {
    $d = $fresh_draft();
    flash('ok', 'New payroll draft started.');
  }
  elseif ($action === 'dummy') {
    if (!$d['employee']) {
      flash('err', 'Search for an employee first, then press Fill with dummy data.');
    } else {
      $d['basic_rate']  = random_int(300, 800);
      $d['basic_hours'] = random_int(120, 160);
      $has_hono  = random_int(0, 1) === 1;
      $d['hono_rate']   = $has_hono ? random_int(100, 300) : 0;
      $d['hono_hours']  = $has_hono ? random_int(10, 30)   : 0;
      $has_other = random_int(0, 4) === 0;
      $d['other_rate']  = $has_other ? random_int(100, 200) : 0;
      $d['other_hours'] = $has_other ? random_int(5, 15)    : 0;
      $d['sss_contribution']        = 1500;
      $d['philhealth_contribution'] = 500;
      $d['pagibig_contribution']    = 300;
      $d['tax_contribution']        = random_int(2000, 3000);
      $d['sss_loan']            = random_int(0, 1) ? random_int(500, 2000) : 0;
      $d['pagibig_loan']        = random_int(0, 1) ? random_int(300, 1500) : 0;
      $d['faculty_savings_dep'] = 0;
      $d['faculty_savings_loan']= 0;
      $d['salary_loan']         = random_int(0, 1) ? random_int(500, 2000) : 0;
      $d['other_loans']         = 0;
      // Do NOT auto-reveal Gross/Net — user must press GROSS INCOME / NET INCOME
      $d['show_gross'] = false;
      $d['show_net']   = false;
      flash('ok', 'Filled payroll with dummy values. Press GROSS INCOME and NET INCOME to compute.');
    }
  }
  elseif ($action === 'compute_gross') {
    // GROSS INCOME button → compute and display Gross only
    $d['show_gross'] = true;
    flash('ok', 'Gross Income computed.');
  }
  elseif ($action === 'compute_net') {
    // NET INCOME button → compute and display Net only
    $d['show_net'] = true;
    flash('ok', 'Net Income computed.');
  }
  elseif ($action === 'save') {
    if (!$d['employee']) {
      flash('err', 'Search for an employee first.');
    } else {
      try {
        $t = $totals($d);
        $pd = $d['employee']['paydate'] ?: date('Y-m-d');
        db()->prepare("INSERT INTO payroll_records (
            employee_id, paydate,
            basic_rate, basic_hours, basic_income,
            hono_rate, hono_hours, hono_income,
            other_rate, other_hours, other_income,
            sss_contribution, philhealth_contribution, pagibig_contribution, tax_contribution,
            sss_loan, pagibig_loan, faculty_savings_dep, faculty_savings_loan, salary_loan, other_loans,
            gross_income, total_deductions, net_income
          ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
          ->execute([
            $d['employee']['id'], $pd,
            $num($d['basic_rate']), $num($d['basic_hours']), $t['basic'],
            $num($d['hono_rate']),  $num($d['hono_hours']),  $t['hono'],
            $num($d['other_rate']), $num($d['other_hours']), $t['other'],
            $num($d['sss_contribution']), $num($d['philhealth_contribution']), $num($d['pagibig_contribution']), $num($d['tax_contribution']),
            $num($d['sss_loan']), $num($d['pagibig_loan']), $num($d['faculty_savings_dep']), $num($d['faculty_savings_loan']), $num($d['salary_loan']), $num($d['other_loans']),
            $t['gross'], $t['deductions'], $t['net'],
          ]);
        audit('INSERT', 'payroll_records', (string)db()->lastInsertId('payroll_records_id_seq'),
              "Payroll saved for {$d['employee']['first_name']} {$d['employee']['last_name']} · Net " . peso($t['net']));
        popbox('Payroll record saved successfully');
        $d = $fresh_draft();
      } catch (Throwable $e) {
        flash('err', 'Save failed: ' . $e->getMessage());
      }
    }
  }
  elseif ($action === 'update') {
    if (!$d['editing_id'] || !$d['employee']) {
      flash('err', 'Nothing to update — SAVE creates a new record. To edit, open from Payroll Report.');
    } else {
      try {
        $t = $totals($d);
        $pd = $d['employee']['paydate'] ?: date('Y-m-d');
        db()->prepare("UPDATE payroll_records SET
            paydate=?,
            basic_rate=?, basic_hours=?, basic_income=?,
            hono_rate=?, hono_hours=?, hono_income=?,
            other_rate=?, other_hours=?, other_income=?,
            sss_contribution=?, philhealth_contribution=?, pagibig_contribution=?, tax_contribution=?,
            sss_loan=?, pagibig_loan=?, faculty_savings_dep=?, faculty_savings_loan=?, salary_loan=?, other_loans=?,
            gross_income=?, total_deductions=?, net_income=?, updated_at=NOW()
            WHERE id=?")
          ->execute([
            $pd,
            $num($d['basic_rate']), $num($d['basic_hours']), $t['basic'],
            $num($d['hono_rate']),  $num($d['hono_hours']),  $t['hono'],
            $num($d['other_rate']), $num($d['other_hours']), $t['other'],
            $num($d['sss_contribution']), $num($d['philhealth_contribution']), $num($d['pagibig_contribution']), $num($d['tax_contribution']),
            $num($d['sss_loan']), $num($d['pagibig_loan']), $num($d['faculty_savings_dep']), $num($d['faculty_savings_loan']), $num($d['salary_loan']), $num($d['other_loans']),
            $t['gross'], $t['deductions'], $t['net'],
            $d['editing_id'],
          ]);
        audit('UPDATE', 'payroll_records', (string)$d['editing_id'], "Updated payroll record #{$d['editing_id']} · Net " . peso($t['net']));
        flash('ok', "Updated payroll record #{$d['editing_id']}.");
        $d = $fresh_draft();
      } catch (Throwable $e) {
        flash('err', 'Update failed: ' . $e->getMessage());
      }
    }
  }

  $_SESSION['payroll_draft'] = $d;
  redirect('index.php?page=payroll');
}

// --------------------------------------------------------------------------
// Render
// --------------------------------------------------------------------------
$d   = $_SESSION['payroll_draft'];
$emp = $d['employee'];
$t   = $totals($d);
$v   = fn ($k) => $d[$k] === '' ? '' : (string)$d[$k];
$roVal = fn ($n) => peso($n);

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Payroll</p>
  <h1 class="page-h1">Payroll</h1>
  <p class="page-sub">Search for an employee, enter rates / hours / deductions, press GROSS and NET to compute, then SAVE.</p>
</div>

<form method="POST" action="index.php?page=payroll" class="payroll-form multi-form" autocomplete="off">
  <?= csrf_field() ?>

  <h2 class="form-page-title">SE-RI'S CHOICE PAYROLL</h2>

  <div class="payroll-grid">

    <!-- ==================== LEFT COLUMN ==================== -->
    <div class="payroll-col">

      <section class="form-section">
        <h3 class="form-section-title">Employee Basic Info</h3>
        <div class="payroll-emp-row">
          <div class="payroll-emp-photo" aria-hidden="true"><span>👤</span></div>
          <div class="emp-fields">
            <div class="field autosuggest">
              <span class="field-label">Employee Number</span>
              <div class="autosuggest-wrap">
                <div class="input-with-btn">
                  <input type="text" name="employee_no" id="payroll-emp-picker"
                         value="<?= e($emp['employee_no'] ?? '') ?>"
                         placeholder="Type a name or employee no."
                         autocomplete="off"
                         data-autosuggest="employees"
                         data-fill-targets="employee_no">
                  <button type="submit" name="action" value="search" class="btn red" formnovalidate>SEARCH</button>
                </div>
                <div class="autosuggest-menu" id="payroll-emp-picker-menu" hidden></div>
              </div>
              <span class="field-hint">Pick a suggestion and press SEARCH to load the employee. If a payroll record already exists, its income and deductions are prefilled.</span>
            </div>
            <label class="field">
              <span class="field-label">Department</span>
              <input type="text" value="<?= e($emp['department'] ?? '') ?>" readonly>
            </label>
          </div>
        </div>
      </section>

      <section class="form-section">
        <h3 class="form-section-title">Basic Income</h3>
        <div class="income-row">
          <label class="field"><span class="field-label">Rate / Hour</span><input type="number" step="0.01" min="0" name="basic_rate" value="<?= e($v('basic_rate')) ?>"></label>
          <label class="field"><span class="field-label">No. of Hours / Cut Off</span><input type="number" step="0.01" min="0" name="basic_hours" value="<?= e($v('basic_hours')) ?>"></label>
          <label class="field"><span class="field-label">Income / Cut Off</span><input type="text" value="<?= $roVal($t['basic']) ?>" readonly></label>
        </div>
      </section>

      <section class="form-section">
        <h3 class="form-section-title">Honorarium Income</h3>
        <div class="income-row">
          <label class="field"><span class="field-label">Rate / Hour</span><input type="number" step="0.01" min="0" name="hono_rate" value="<?= e($v('hono_rate')) ?>"></label>
          <label class="field"><span class="field-label">No. of Hours / Cut Off</span><input type="number" step="0.01" min="0" name="hono_hours" value="<?= e($v('hono_hours')) ?>"></label>
          <label class="field"><span class="field-label">Income / Cut Off</span><input type="text" value="<?= $roVal($t['hono']) ?>" readonly></label>
        </div>
      </section>

      <section class="form-section">
        <h3 class="form-section-title">Other Income</h3>
        <div class="income-row">
          <label class="field"><span class="field-label">Rate / Hour</span><input type="number" step="0.01" min="0" name="other_rate" value="<?= e($v('other_rate')) ?>"></label>
          <label class="field"><span class="field-label">No. of Hours / Cut Off</span><input type="number" step="0.01" min="0" name="other_hours" value="<?= e($v('other_hours')) ?>"></label>
          <label class="field"><span class="field-label">Income / Cut Off</span><input type="text" value="<?= $roVal($t['other']) ?>" readonly></label>
        </div>
      </section>

      <section class="form-section summary-section">
        <h3 class="form-section-title">Summary Income</h3>
        <div class="form-grid form-grid-2">
          <div class="summary-tile">
            <p class="summary-label">GROSS INCOME</p>
            <p class="summary-value"><?= $d['show_gross'] ? $roVal($t['gross']) : '—' ?></p>
          </div>
          <div class="summary-tile summary-tile-brand">
            <p class="summary-label">NET INCOME</p>
            <p class="summary-value"><?= $d['show_net'] ? $roVal($t['net']) : '—' ?></p>
          </div>
        </div>
      </section>
    </div>

    <!-- ==================== RIGHT COLUMN ==================== -->
    <div class="payroll-col">

      <section class="form-section">
        <h3 class="form-section-title">Employee Identity</h3>
        <div class="form-grid form-grid-2">
          <label class="field"><span class="field-label">Firstname</span><input type="text" value="<?= e($emp['first_name'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Middle Name</span><input type="text" value="<?= e($emp['middle_name'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Surname</span><input type="text" value="<?= e($emp['last_name'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Civil Status</span><input type="text" value="<?= e($emp['civil_status'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Qualified Dependents Status</span><input type="text" value="<?= e($emp['qualified_dep_status'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Paydate</span><input type="text" value="<?= e($emp['paydate'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Employee Status</span><input type="text" value="<?= e($emp['employee_status'] ?? '') ?>" readonly></label>
          <label class="field"><span class="field-label">Designation</span><input type="text" value="<?= e($emp['designation'] ?? '') ?>" readonly></label>
        </div>
      </section>

      <section class="form-section">
        <h3 class="form-section-title">Regular Deductions</h3>
        <div class="form-grid form-grid-2">
          <label class="field"><span class="field-label">SSS Contribution</span><input type="number" step="0.01" min="0" name="sss_contribution" value="<?= e($v('sss_contribution')) ?>"></label>
          <label class="field"><span class="field-label">PhilHealth Contribution</span><input type="number" step="0.01" min="0" name="philhealth_contribution" value="<?= e($v('philhealth_contribution')) ?>"></label>
          <label class="field"><span class="field-label">Pagibig Contribution</span><input type="number" step="0.01" min="0" name="pagibig_contribution" value="<?= e($v('pagibig_contribution')) ?>"></label>
          <label class="field"><span class="field-label">Income Tax Contribution</span><input type="number" step="0.01" min="0" name="tax_contribution" value="<?= e($v('tax_contribution')) ?>"></label>
        </div>
      </section>

      <section class="form-section">
        <h3 class="form-section-title">Other Deductions</h3>
        <div class="form-grid form-grid-2">
          <label class="field"><span class="field-label">SSS Loan</span><input type="number" step="0.01" min="0" name="sss_loan" value="<?= e($v('sss_loan')) ?>"></label>
          <label class="field"><span class="field-label">Pagibig Loan</span><input type="number" step="0.01" min="0" name="pagibig_loan" value="<?= e($v('pagibig_loan')) ?>"></label>
          <label class="field"><span class="field-label">Faculty Savings Deposit</span><input type="number" step="0.01" min="0" name="faculty_savings_dep" value="<?= e($v('faculty_savings_dep')) ?>"></label>
          <label class="field"><span class="field-label">Faculty Savings Loan</span><input type="number" step="0.01" min="0" name="faculty_savings_loan" value="<?= e($v('faculty_savings_loan')) ?>"></label>
          <label class="field"><span class="field-label">Salary Loan</span><input type="number" step="0.01" min="0" name="salary_loan" value="<?= e($v('salary_loan')) ?>"></label>
          <label class="field"><span class="field-label">Other Loans</span><input type="number" step="0.01" min="0" name="other_loans" value="<?= e($v('other_loans')) ?>"></label>
        </div>
      </section>

      <section class="form-section summary-section">
        <h3 class="form-section-title">Deduction Summary</h3>
        <div class="summary-tile summary-tile-danger">
          <p class="summary-label">TOTAL DEDUCTIONS</p>
          <p class="summary-value"><?= $roVal($t['deductions']) ?></p>
        </div>
      </section>
    </div>
  </div>

  <!-- ==================== BUTTONS ==================== -->
  <div class="form-actions payroll-actions">
    <button type="submit" name="action" value="compute_gross" class="btn teal" formnovalidate>GROSS INCOME</button>
    <button type="submit" name="action" value="compute_net"   class="btn teal" formnovalidate>NET INCOME</button>
    <button type="submit" name="action" value="save"          class="btn blue">SAVE</button>
    <button type="submit" name="action" value="update"        class="btn dark" <?= $d['editing_id'] ? '' : 'disabled title="Load a record from Payroll Report to edit"' ?>>UPDATE<?= $d['editing_id'] ? ' #' . e($d['editing_id']) : '' ?></button>
    <button type="submit" name="action" value="new"           class="btn amber" formnovalidate>NEW</button>
    <?php if (get_setting('show_dummy_buttons', '1') === '1'): ?>
      <button type="submit" name="action" value="dummy"       class="btn amber" formnovalidate title="Requires an employee loaded">🎲 Fill with dummy data</button>
    <?php endif; ?>
  </div>

  <?php if ($emp): ?>
    <p class="muted" style="margin-top: var(--sp-5);">
      Working on <strong><?= e(trim($emp['first_name'] . ' ' . $emp['last_name'])) ?></strong>
      (<?= e($emp['employee_no']) ?>)<?= $d['editing_id'] ? ' · editing payroll record #' . e($d['editing_id']) : ' · new record' ?>.
    </p>
  <?php else: ?>
    <p class="muted" style="margin-top: var(--sp-5);">
      No employee loaded. Enter an Employee Number above and press SEARCH.
    </p>
  <?php endif; ?>
</form>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
