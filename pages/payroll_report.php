<?php
// Phase 7 — Payroll Report (PDF page 12 "Employee's Payroll List")
// Columns: Employee Number · Employee Name · Basic Income · Honorarium Income ·
//          Other Income · Gross Income · Total Deduction · Net Income · Paydate
// Search by Employee Number (POST → log → PRG). Edit button hands off to
// Payroll (?page=payroll&edit=<id>) which loads the record into the draft.

$PAGE_TITLE = 'Payroll Report';
$PAGE_KEY   = 'payroll_report';

// --------------------------------------------------------------------------
// POST: delete payroll record OR log search
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? 'search');

  if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    try {
      $st = db()->prepare("SELECT pr.id, pr.net_income, pr.paydate, e.first_name, e.last_name, e.employee_no
                            FROM payroll_records pr
                            JOIN employees e ON e.id = pr.employee_id
                           WHERE pr.id = ?");
      $st->execute([$id]);
      $rec = $st->fetch();
      if (!$rec) {
        flash('err', 'Payroll record not found.');
      } else {
        db()->prepare("DELETE FROM payroll_records WHERE id = ?")->execute([$id]);
        audit('DELETE', 'payroll_records', (string)$id,
              "Deleted payroll #$id for {$rec['first_name']} {$rec['last_name']} ({$rec['employee_no']}) · Net " . peso($rec['net_income']) . " · Paydate " . $rec['paydate']);
        flash('ok', "Deleted payroll record #$id for {$rec['first_name']} {$rec['last_name']}.");
      }
    } catch (Throwable $e) {
      flash('err', 'Delete failed: ' . $e->getMessage());
    }
    redirect('index.php?page=payroll_report');
  }

  // Default: search
  $q = trim((string)($_POST['q'] ?? ''));

  if ($q !== '') {
    $st = db()->prepare("SELECT COUNT(*) FROM payroll_records pr
                         JOIN employees e ON e.id = pr.employee_id
                         WHERE e.employee_no ILIKE ?");
    $st->execute(['%' . $q . '%']);
  } else {
    $st = db()->query("SELECT COUNT(*) FROM payroll_records");
  }
  $count = (int)$st->fetchColumn();

  db()->prepare("INSERT INTO report_queries (user_id, report_type, query_text, result_count) VALUES (?, 'payroll', ?, ?)")
     ->execute([(int)current_user()['id'], $q ?: null, $count]);

  flash('ok', $q === '' ? "Report refreshed · {$count} payroll record(s)." : "Found {$count} payroll record(s) with Employee No. matching “{$q}”.");
  redirect('index.php?page=payroll_report' . ($q !== '' ? '&q=' . urlencode($q) : ''));
}

// --------------------------------------------------------------------------
// GET: fetch rows (+ optional CSV export)
// --------------------------------------------------------------------------
$q = trim((string)($_GET['q'] ?? ''));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  $sqlx = "SELECT e.employee_no, e.first_name, e.middle_name, e.last_name,
                  pr.basic_income, pr.hono_income, pr.other_income,
                  pr.gross_income, pr.total_deductions, pr.net_income, pr.paydate
             FROM payroll_records pr
             JOIN employees e ON e.id = pr.employee_id";
  if ($q !== '') { $sqlx .= " WHERE e.employee_no ILIKE ? ORDER BY pr.id DESC"; $sx = db()->prepare($sqlx); $sx->execute(['%'.$q.'%']); }
  else           { $sqlx .= " ORDER BY pr.id DESC"; $sx = db()->query($sqlx); }
  csv_download('yubee-payroll-' . date('Ymd-Hi') . '.csv', $sx->fetchAll(), [
    'employee_no'      => 'Employee Number',
    'first_name'       => 'First Name',
    'middle_name'      => 'Middle Name',
    'last_name'        => 'Last Name',
    'basic_income'     => 'Basic Income',
    'hono_income'      => 'Honorarium Income',
    'other_income'     => 'Other Income',
    'gross_income'     => 'Gross Income',
    'total_deductions' => 'Total Deductions',
    'net_income'       => 'Net Income',
    'paydate'          => 'Paydate',
  ]);
}

$sql = "SELECT
          pr.id              AS payroll_id,
          e.employee_no      AS employee_no,
          e.first_name, e.middle_name, e.last_name, e.suffix,
          pr.basic_income, pr.hono_income, pr.other_income,
          pr.gross_income, pr.total_deductions, pr.net_income,
          pr.paydate, pr.created_at
        FROM payroll_records pr
        JOIN employees e ON e.id = pr.employee_id";
if ($q !== '') {
  $sql .= " WHERE e.employee_no ILIKE ?";
  $sql .= " ORDER BY pr.id DESC";
  $st = db()->prepare($sql);
  $st->execute(['%' . $q . '%']);
} else {
  $sql .= " ORDER BY pr.id DESC";
  $st = db()->query($sql);
}
$rows = $st->fetchAll();

$fullname = function (array $r): string {
  $mi = $r['middle_name'] ? ' ' . mb_substr($r['middle_name'], 0, 1) . '.' : '';
  $sfx = $r['suffix'] ? ' ' . $r['suffix'] : '';
  return trim("{$r['first_name']}{$mi} {$r['last_name']}{$sfx}");
};

$fmt_date = function (?string $d): string {
  if (!$d) return '—';
  $ts = strtotime($d);
  return $ts ? date('Y-m-d', $ts) : $d;
};

ob_start(); ?>

<div class="page-head page-head-row">
  <div>
    <p class="eyebrow-brand">Payroll</p>
    <h1 class="page-h1">Employee's Payroll List</h1>
    <p class="page-sub">
      <?= count($rows) ?> payroll record<?= count($rows) === 1 ? '' : 's' ?><?php if ($q !== ''): ?> · filtered by Employee No. “<strong><?= e($q) ?></strong>” <a href="index.php?page=payroll_report" class="clear-filter">clear</a><?php endif; ?>
    </p>
  </div>
  <div class="report-actions">
    <form method="POST" action="index.php?page=payroll_report" class="search-form">
      <?= csrf_field() ?>
      <label class="search-form-label" for="payrollSearch">Employee Number</label>
      <input id="payrollSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="10001000" autocomplete="off">
      <button type="submit" class="btn red">SEARCH</button>
    </form>
    <a class="btn-outline" href="index.php?page=payroll_report&amp;export=csv<?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>" title="Download the current view as a CSV file">⤓ Export CSV</a>
  </div>
</div>

<div class="data-table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Employee Number</th>
        <th>Employee Name</th>
        <th class="num">Basic Income</th>
        <th class="num">Honorarium Income</th>
        <th class="num">Other Income</th>
        <th class="num">Gross Income</th>
        <th class="num">Total Deduction</th>
        <th class="num">Net Income</th>
        <th>Paydate</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="10" class="data-empty">
          <?= $q !== ''
              ? "No payroll records match Employee No. “" . e($q) . "”."
              : "No payroll records yet. Open " . '<a href="index.php?page=payroll">Payroll</a>' . " to compute and save the first one." ?>
        </td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['employee_no']) ?></td>
          <td class="strong"><?= e($fullname($r)) ?></td>
          <td class="num"><?= peso($r['basic_income']) ?></td>
          <td class="num"><?= peso($r['hono_income']) ?></td>
          <td class="num"><?= peso($r['other_income']) ?></td>
          <td class="num strong"><?= peso($r['gross_income']) ?></td>
          <td class="num"><?= peso($r['total_deductions']) ?></td>
          <td class="num strong"><?= peso($r['net_income']) ?></td>
          <td class="muted-cell"><?= e($fmt_date($r['paydate'])) ?></td>
          <td class="actions">
            <a class="btn-icon" href="index.php?page=payroll&edit=<?= (int)$r['payroll_id'] ?>" title="Edit payroll record">✎</a>
            <a class="btn-icon" href="index.php?page=payslip&id=<?= (int)$r['payroll_id'] ?>" target="_blank" title="Printable payslip">🧾</a>
            <button type="button" class="btn-icon btn-icon-danger" title="Delete payroll record"
                    data-confirm="Delete payroll record #<?= (int)$r['payroll_id'] ?> for <?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?> (<?= e($r['employee_no']) ?>)? Net income <?= peso($r['net_income']) ?>. This cannot be undone."
                    data-confirm-form="#form-del-payroll-<?= (int)$r['payroll_id'] ?>">🗑</button>
            <form id="form-del-payroll-<?= (int)$r['payroll_id'] ?>" method="POST" action="index.php?page=payroll_report" style="display:none">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['payroll_id'] ?>">
            </form>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php if (!empty($rows)): ?>
<p class="muted" style="margin-top: var(--sp-5);">
  Click the ✎ pencil on any row to load that record into the Payroll page for editing — the UPDATE button becomes enabled there. Each submit of the Search bar is logged to <code>report_queries</code>.
</p>
<?php endif; ?>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
