<?php
// Phase 5 — Employee Report (PDF page 12 "Company Employee's List")
// Columns: Employee Number · Employee Name · Date of Birth · Qual. Dependents ·
//          Civil Status · Department · Designation · Employee Status
// Search by Employee Number (POST → log → PRG).

$PAGE_TITLE = 'Employee Report';
$PAGE_KEY   = 'employee_report';

// --------------------------------------------------------------------------
// POST: delete employee OR log search
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? 'search');

  if ($action === 'delete' || $action === 'archive' || $action === 'unarchive') {
    $id = (int)($_POST['id'] ?? 0);
    try {
      $st = db()->prepare("SELECT employee_no, first_name, last_name, archived FROM employees WHERE id = ?");
      $st->execute([$id]);
      $emp = $st->fetch();
      if (!$emp) { flash('err', 'Employee not found.'); redirect('index.php?page=employee_report'); }

      if ($action === 'unarchive') {
        db()->prepare("UPDATE employees SET archived = FALSE, archived_at = NULL WHERE id = ?")->execute([$id]);
        audit('UPDATE', 'employees', $emp['employee_no'], "Restored archived employee {$emp['first_name']} {$emp['last_name']}");
        flash('ok', "Restored {$emp['first_name']} {$emp['last_name']}.");
        redirect('index.php?page=employee_report' . (!empty($_GET['show']) ? '&show=' . urlencode($_GET['show']) : ''));
      }

      // Decide between hard-delete and soft-archive based on FK presence.
      $pc = db()->prepare("SELECT COUNT(*) FROM payroll_records WHERE employee_id = ?");
      $pc->execute([$id]);
      $payrollCount = (int)$pc->fetchColumn();

      if ($action === 'archive' || $payrollCount > 0) {
        db()->prepare("UPDATE employees SET archived = TRUE, archived_at = NOW() WHERE id = ?")->execute([$id]);
        audit('UPDATE', 'employees', $emp['employee_no'],
              "Archived employee {$emp['first_name']} {$emp['last_name']} ({$emp['employee_no']})" . ($payrollCount ? " · {$payrollCount} payroll record(s) preserved" : ''));
        flash('ok', "Archived {$emp['first_name']} {$emp['last_name']}." . ($payrollCount ? " Payroll history kept intact." : ''));
      } else {
        db()->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
        audit('DELETE', 'employees', $emp['employee_no'], "Deleted employee {$emp['first_name']} {$emp['last_name']} ({$emp['employee_no']})");
        flash('ok', "Employee {$emp['first_name']} {$emp['last_name']} deleted.");
      }
    } catch (Throwable $e) {
      flash('err', 'Operation failed: ' . $e->getMessage());
    }
    redirect('index.php?page=employee_report');
  }

  // Default: search
  $q = trim((string)($_POST['q'] ?? ''));

  if ($q !== '') {
    $st = db()->prepare("SELECT COUNT(*) FROM employees WHERE employee_no ILIKE ?");
    $st->execute(['%' . $q . '%']);
  } else {
    $st = db()->query("SELECT COUNT(*) FROM employees");
  }
  $count = (int)$st->fetchColumn();

  db()->prepare("INSERT INTO report_queries (user_id, report_type, query_text, result_count) VALUES (?, 'employee', ?, ?)")
     ->execute([(int)current_user()['id'], $q ?: null, $count]);

  flash('ok', $q === '' ? "Report refreshed · {$count} employees." : "Found {$count} employee(s) with Employee No. matching “{$q}”.");
  redirect('index.php?page=employee_report' . ($q !== '' ? '&q=' . urlencode($q) : ''));
}

// --------------------------------------------------------------------------
// GET: fetch rows (and optional CSV export)
// --------------------------------------------------------------------------
$q = trim((string)($_GET['q'] ?? ''));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  $sqlx = "SELECT employee_no, first_name, middle_name, last_name, suffix,
                  date_of_birth, qualified_dep_status, civil_status,
                  department, designation, employee_status, email, contact_no
             FROM employees";
  if ($q !== '') { $sqlx .= " WHERE employee_no ILIKE ? ORDER BY last_name, first_name"; $sx = db()->prepare($sqlx); $sx->execute(['%'.$q.'%']); }
  else           { $sqlx .= " ORDER BY last_name, first_name"; $sx = db()->query($sqlx); }
  csv_download('yubee-employees-' . date('Ymd-Hi') . '.csv', $sx->fetchAll(), [
    'employee_no'          => 'Employee Number',
    'first_name'           => 'First Name',
    'middle_name'          => 'Middle Name',
    'last_name'            => 'Last Name',
    'suffix'               => 'Suffix',
    'date_of_birth'        => 'Date of Birth',
    'qualified_dep_status' => 'Qualified Dependents',
    'civil_status'         => 'Civil Status',
    'department'           => 'Department',
    'designation'          => 'Designation',
    'employee_status'      => 'Employee Status',
    'email'                => 'Email',
    'contact_no'           => 'Contact No.',
  ]);
}

$show = (string)($_GET['show'] ?? 'active'); // active | archived | all
if (!in_array($show, ['active','archived','all'], true)) $show = 'active';

$sql = "SELECT
          id, employee_no, first_name, middle_name, last_name, suffix,
          date_of_birth, qualified_dep_status, civil_status,
          department, designation, employee_status, archived
        FROM employees";
$where = [];
$args  = [];
if ($show === 'active')   { $where[] = "archived = FALSE"; }
if ($show === 'archived') { $where[] = "archived = TRUE"; }
if ($q !== '')            { $where[] = "employee_no ILIKE ?"; $args[] = '%'.$q.'%'; }
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY last_name, first_name";
$st = db()->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();
$archived_count = (int)db()->query("SELECT COUNT(*) FROM employees WHERE archived = TRUE")->fetchColumn();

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
    <p class="eyebrow-brand">Human Resources</p>
    <h1 class="page-h1">Company Employee's List</h1>
    <p class="page-sub">
      <?= count($rows) ?> <?= $show === 'archived' ? 'archived ' : ($show === 'all' ? '' : 'active ') ?>employee<?= count($rows) === 1 ? '' : 's' ?><?php if ($q !== ''): ?> · filtered by Employee No. “<strong><?= e($q) ?></strong>” <a href="index.php?page=employee_report" class="clear-filter">clear</a><?php endif; ?>
      <?php if ($archived_count > 0): ?>
        · <a href="index.php?page=employee_report&amp;show=<?= $show === 'archived' ? 'active' : 'archived' ?>" class="clear-filter"><?= $show === 'archived' ? '← back to active' : "view {$archived_count} archived" ?></a>
      <?php endif; ?>
    </p>
  </div>
  <div class="report-actions">
    <form method="POST" action="index.php?page=employee_report" class="search-form">
      <?= csrf_field() ?>
      <label class="search-form-label" for="empSearch">Employee Number</label>
      <input id="empSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="10001000" autocomplete="off">
      <button type="submit" class="btn red">SEARCH</button>
    </form>
    <a class="btn-outline" href="index.php?page=employee_report&amp;export=csv<?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>" title="Download the current view as a CSV file">⤓ Export CSV</a>
  </div>
</div>

<div class="data-table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Employee Number</th>
        <th>Employee Name</th>
        <th>Date of Birth</th>
        <th>Qual. Dependents</th>
        <th>Civil Status</th>
        <th>Department</th>
        <th>Designation</th>
        <th>Employee Status</th>
        <th class="actions">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" class="data-empty">
          <?= $q !== ''
              ? "No employees match Employee No. “" . e($q) . "”."
              : "No employees registered yet. Open " . '<a href="index.php?page=employee_register">Employee Registration</a>' . " to add the first one." ?>
        </td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['employee_no']) ?></td>
          <td class="strong"><?= e($fullname($r)) ?></td>
          <td class="muted-cell"><?= e($fmt_date($r['date_of_birth'])) ?></td>
          <td><?= e((string)$r['qualified_dep_status']) ?></td>
          <td><?= e((string)$r['civil_status']) ?></td>
          <td><?= e((string)$r['department']) ?></td>
          <td class="muted-cell"><?= e((string)$r['designation']) ?></td>
          <td>
            <?php $s = (string)$r['employee_status']; $klass = 'badge-muted';
              if ($s === 'Permanent')    $klass = 'badge-success';
              elseif ($s === 'Contractual' || $s === 'Part Time') $klass = 'badge-warning';
              elseif ($s === 'Probationary' || $s === 'Resident') $klass = 'badge-muted'; ?>
            <?php if ($s === ''): ?>—<?php else: ?><span class="badge <?= $klass ?>"><?= e($s) ?></span><?php endif; ?>
          </td>
          <td class="actions">
            <?php if (!empty($r['archived'])): ?>
              <span class="badge badge-muted" title="Hidden from active lists">archived</span>
              <button type="button" class="btn-icon" title="Restore to active list"
                      data-confirm="Restore <?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?> (<?= e($r['employee_no']) ?>) to the active employee list?"
                      data-confirm-form="#form-unarch-emp-<?= (int)$r['id'] ?>">↩</button>
              <form id="form-unarch-emp-<?= (int)$r['id'] ?>" method="POST" action="index.php?page=employee_report" style="display:none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="unarchive">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              </form>
            <?php else: ?>
              <a class="btn-icon" href="index.php?page=employee_register&edit=<?= (int)$r['id'] ?>" title="Edit this employee">✎</a>
              <button type="button" class="btn-icon" title="Archive (keeps payroll history)"
                      data-confirm="Archive <?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?> (<?= e($r['employee_no']) ?>)? They will be hidden from active lists but payroll history is preserved."
                      data-confirm-form="#form-arch-emp-<?= (int)$r['id'] ?>">📦</button>
              <form id="form-arch-emp-<?= (int)$r['id'] ?>" method="POST" action="index.php?page=employee_report" style="display:none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="archive">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              </form>
              <button type="button" class="btn-icon btn-icon-danger" title="Delete permanently (only possible with no payroll history)"
                      data-confirm="Delete employee <?= e(trim($r['first_name'] . ' ' . $r['last_name'])) ?> (<?= e($r['employee_no']) ?>)? If they have payroll records they will be archived instead. This cannot be undone."
                      data-confirm-form="#form-del-emp-<?= (int)$r['id'] ?>">🗑</button>
              <form id="form-del-emp-<?= (int)$r['id'] ?>" method="POST" action="index.php?page=employee_report" style="display:none">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php if (!empty($rows)): ?>
<p class="muted" style="margin-top: var(--sp-5);">
  Each submit of the Search bar is logged to <code>report_queries</code> with the query text, your user id, and the result count — per the Phase 5 requirement.
</p>
<?php endif; ?>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
