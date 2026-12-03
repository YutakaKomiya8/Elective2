<?php
// Bulk payroll run. Admin/accountant pick a paydate + default rates, preview
// rows for every active employee (checkbox per row), then commit — each selected
// employee gets a new payroll_records row in one transaction.

$PAGE_TITLE = 'Bulk Payroll Run';
$PAGE_KEY   = 'payroll_bulk';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? 'preview');
  $paydate = trim((string)($_POST['paydate'] ?? date('Y-m-d')));
  if (!DateTime::createFromFormat('Y-m-d', $paydate)) {
    flash('err', 'Invalid paydate.'); redirect('index.php?page=payroll_bulk');
  }

  if ($action === 'commit') {
    $emp_ids  = array_map('intval', (array)($_POST['emp_id'] ?? []));
    $included = array_flip(array_map('intval', (array)($_POST['include'] ?? [])));
    $rates    = (array)($_POST['rate']  ?? []);
    $hours    = (array)($_POST['hours'] ?? []);
    $sss      = (array)($_POST['sss']   ?? []);
    $ph       = (array)($_POST['ph']    ?? []);
    $pag      = (array)($_POST['pag']   ?? []);
    $tax      = (array)($_POST['tax']   ?? []);

    $saved = 0; $skipped = 0;
    try {
      db()->beginTransaction();
      $ins = db()->prepare("INSERT INTO payroll_records (
          employee_id, paydate,
          basic_rate, basic_hours, basic_income,
          sss_contribution, philhealth_contribution, pagibig_contribution, tax_contribution,
          gross_income, total_deductions, net_income
        ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
      foreach ($emp_ids as $eid) {
        if (!isset($included[$eid])) { $skipped++; continue; }
        $r = (float)($rates[$eid] ?? 0);
        $h = (float)($hours[$eid] ?? 0);
        $basic = $r * $h;
        $d_sss = (float)($sss[$eid] ?? 0);
        $d_ph  = (float)($ph[$eid]  ?? 0);
        $d_pag = (float)($pag[$eid] ?? 0);
        $d_tax = (float)($tax[$eid] ?? 0);
        $deductions = $d_sss + $d_ph + $d_pag + $d_tax;
        $net   = $basic - $deductions;
        $ins->execute([$eid, $paydate, $r, $h, $basic, $d_sss, $d_ph, $d_pag, $d_tax, $basic, $deductions, $net]);
        $saved++;
      }
      db()->commit();
      audit('INSERT', 'payroll_records', 'bulk', "Bulk payroll run for {$paydate}: {$saved} record(s), {$skipped} skipped.");
      flash('ok', "Bulk payroll complete · {$saved} record(s) saved · {$skipped} skipped.");
    } catch (Throwable $ex) {
      if (db()->inTransaction()) db()->rollBack();
      flash('err', 'Bulk payroll failed: ' . $ex->getMessage());
    }
    redirect('index.php?page=payroll_report');
  }

  // "preview" (default) just carries the paydate + defaults into the preview GET
  $defaults = [
    'rate'  => (float)($_POST['default_rate']  ?? 500),
    'hours' => (float)($_POST['default_hours'] ?? 160),
    'sss'   => (float)($_POST['default_sss']   ?? 1500),
    'ph'    => (float)($_POST['default_ph']    ?? 500),
    'pag'   => (float)($_POST['default_pag']   ?? 300),
    'tax'   => (float)($_POST['default_tax']   ?? 2500),
  ];
  $_SESSION['payroll_bulk'] = ['paydate' => $paydate, 'defaults' => $defaults];
  redirect('index.php?page=payroll_bulk&step=preview');
}

$step = (string)($_GET['step'] ?? 'setup');
$ctx  = $_SESSION['payroll_bulk'] ?? null;

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Payroll</p>
  <h1 class="page-h1">Bulk Payroll Run</h1>
  <p class="page-sub">
    Pick a paydate and baseline rates, review the preview table (uncheck anyone you want to skip), then commit to insert one payroll record per selected active employee.
  </p>
</div>

<?php if ($step === 'setup' || !$ctx): ?>
  <form method="POST" action="index.php?page=payroll_bulk" class="multi-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="preview">

    <section class="form-section">
      <h3 class="form-section-title">Run settings</h3>
      <div class="form-grid form-grid-2">
        <label class="field"><span class="field-label">Paydate <span class="req">*</span></span>
          <input type="date" name="paydate" required value="<?= e(date('Y-m-d')) ?>">
        </label>
      </div>
    </section>

    <section class="form-section">
      <h3 class="form-section-title">Baseline income</h3>
      <div class="form-grid form-grid-2">
        <label class="field"><span class="field-label">Basic rate / hour</span>
          <input type="number" step="0.01" min="0" name="default_rate" value="500">
        </label>
        <label class="field"><span class="field-label">Hours per cutoff</span>
          <input type="number" step="0.01" min="0" name="default_hours" value="160">
        </label>
      </div>
    </section>

    <section class="form-section">
      <h3 class="form-section-title">Baseline deductions</h3>
      <div class="form-grid form-grid-4">
        <label class="field"><span class="field-label">SSS</span>
          <input type="number" step="0.01" min="0" name="default_sss" value="1500"></label>
        <label class="field"><span class="field-label">PhilHealth</span>
          <input type="number" step="0.01" min="0" name="default_ph" value="500"></label>
        <label class="field"><span class="field-label">Pag-IBIG</span>
          <input type="number" step="0.01" min="0" name="default_pag" value="300"></label>
        <label class="field"><span class="field-label">Income Tax</span>
          <input type="number" step="0.01" min="0" name="default_tax" value="2500"></label>
      </div>
    </section>

    <div class="form-actions">
      <button type="submit" class="btn blue">Preview run →</button>
      <a class="btn-outline" href="index.php?page=payroll_report">Cancel</a>
    </div>
  </form>

<?php else:
  // preview step: list every active employee with the defaults pre-filled
  $emps = db()->query("SELECT id, employee_no, first_name, last_name, department, designation
                         FROM employees WHERE archived = FALSE
                         ORDER BY last_name, first_name")->fetchAll();
  $d = $ctx['defaults']; $paydate = $ctx['paydate'];
?>
  <form id="formBulkPayroll" method="POST" action="index.php?page=payroll_bulk" class="multi-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="commit">
    <input type="hidden" name="paydate" value="<?= e($paydate) ?>">

    <p class="muted">Paydate: <strong><?= e($paydate) ?></strong> · <?= count($emps) ?> active employee(s). Uncheck anyone to skip.</p>

    <div class="data-table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th style="width:36px"><input type="checkbox" id="chkAll" checked></th>
            <th>Employee</th>
            <th class="num">Rate</th>
            <th class="num">Hours</th>
            <th class="num">SSS</th>
            <th class="num">PhilHealth</th>
            <th class="num">Pag-IBIG</th>
            <th class="num">Tax</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($emps)): ?>
            <tr><td colspan="8" class="data-empty">No active employees to include.</td></tr>
          <?php else: foreach ($emps as $e): ?>
            <tr>
              <td>
                <input type="hidden" name="emp_id[]" value="<?= (int)$e['id'] ?>">
                <input type="checkbox" name="include[]" value="<?= (int)$e['id'] ?>" class="chkRow" checked>
              </td>
              <td>
                <div class="strong"><?= e(trim($e['first_name'].' '.$e['last_name'])) ?></div>
                <div class="muted" style="font-size:11px"><?= e($e['employee_no']) ?> · <?= e($e['department']) ?> · <?= e($e['designation']) ?></div>
              </td>
              <td class="num"><input type="number" step="0.01" min="0" name="rate[<?= (int)$e['id'] ?>]"  value="<?= e((string)$d['rate']) ?>"  style="width:90px;text-align:right"></td>
              <td class="num"><input type="number" step="0.01" min="0" name="hours[<?= (int)$e['id'] ?>]" value="<?= e((string)$d['hours']) ?>" style="width:80px;text-align:right"></td>
              <td class="num"><input type="number" step="0.01" min="0" name="sss[<?= (int)$e['id'] ?>]"   value="<?= e((string)$d['sss']) ?>"   style="width:90px;text-align:right"></td>
              <td class="num"><input type="number" step="0.01" min="0" name="ph[<?= (int)$e['id'] ?>]"    value="<?= e((string)$d['ph']) ?>"    style="width:90px;text-align:right"></td>
              <td class="num"><input type="number" step="0.01" min="0" name="pag[<?= (int)$e['id'] ?>]"   value="<?= e((string)$d['pag']) ?>"   style="width:90px;text-align:right"></td>
              <td class="num"><input type="number" step="0.01" min="0" name="tax[<?= (int)$e['id'] ?>]"   value="<?= e((string)$d['tax']) ?>"   style="width:90px;text-align:right"></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div class="form-actions">
      <button type="button" class="btn blue"
              data-confirm="Commit this bulk payroll run? One new payroll_records row will be inserted per checked employee."
              data-confirm-form="#formBulkPayroll">✓ Commit run</button>
      <a class="btn-outline" href="index.php?page=payroll_bulk">← Change settings</a>
    </div>
  </form>

  <script>
    (function(){
      var all = document.getElementById('chkAll');
      if (!all) return;
      all.addEventListener('change', function(){
        document.querySelectorAll('.chkRow').forEach(function(c){ c.checked = all.checked; });
      });
    })();
  </script>
<?php endif; ?>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
