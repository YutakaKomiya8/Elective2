<?php
// Phase 14.6 — JSON backup / restore (admin-only).
// Export: streams a single JSON file with every row of the core tables.
// Restore: accepts the same shape and replays the rows inside one DB transaction.
require_admin();

$PAGE_TITLE = 'Backup & Restore';
$PAGE_KEY   = 'backup';

// Core tables, ordered so FK parents come before children on restore.
$TABLES = [
  'users'              => ['id','employee_no','username','password_hash','first_name','middle_name','last_name','suffix','department','designation','user_type','user_status','photo_path','must_change_password'],
  'employees'          => ['id','employee_no','first_name','middle_name','last_name','suffix','date_of_birth','gender','nationality','civil_status','department','designation','qualified_dep_status','employee_status','paydate','contact_no','email','social_media','social_media_id','address_line_1','address_line_2','city_municipality','state_province','country','zip_code','picture_path','photo_upload','archived','archived_at'],
  'products'           => ['id','aisle','name','category','price','image_url','active','stock'],
  'transactions'       => ['id','sale_id','aisle','discount_type','discount_rate','subtotal','discount_amt','total','cash_given','change_due','cashier_id','created_at'],
  'transaction_items'  => ['id','transaction_id','product_id','quantity','unit_price','line_total'],
  'payroll_records'    => ['id','employee_id','paydate','basic_rate','basic_hours','basic_income','hono_rate','hono_hours','hono_income','other_rate','other_hours','other_income','sss_contribution','philhealth_contribution','pagibig_contribution','tax_contribution','sss_loan','pagibig_loan','faculty_savings_dep','faculty_savings_loan','salary_loan','other_loans','gross_income','total_deductions','net_income'],
  'user_settings'      => ['user_id','key','value'],
  'report_queries'     => ['id','user_id','report_type','query_text','result_count','created_at'],
  'audit_log'          => ['id','user_id','action','table_name','row_id','summary','created_at'],
];

// --------------------------------------------------------------------------
// Export: ?action=export (GET) — streams yubee-backup-YYYYmmdd-HHMM.json
// --------------------------------------------------------------------------
if (($_GET['action'] ?? '') === 'export') {
  while (ob_get_level() > 0) ob_end_clean();
  header('Content-Type: application/json; charset=utf-8');
  header('Content-Disposition: attachment; filename="yubee-backup-' . date('Ymd-Hi') . '.json"');
  $out = ['meta' => ['generated_at' => date('c'), 'version' => 1, 'brand' => brand_short()], 'tables' => []];
  foreach ($TABLES as $tbl => $cols) {
    try {
      $rows = db()->query("SELECT " . implode(',', $cols) . " FROM {$tbl}")->fetchAll();
    } catch (Throwable $e) { $rows = []; }
    $out['tables'][$tbl] = $rows;
  }
  echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  audit('EXPORT', '_backup', date('Ymd-Hi'), "Admin exported full JSON backup");
  exit;
}

// --------------------------------------------------------------------------
// Restore: POST file upload — wipes tables in reverse order, re-inserts rows.
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  if ($action === 'restore') {
    if (empty($_FILES['backup']['tmp_name'])) {
      flash('err', 'Pick a JSON backup file first.'); redirect('index.php?page=backup');
    }
    $raw = file_get_contents($_FILES['backup']['tmp_name']);
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
      flash('err', 'That file does not look like a Yubee JSON backup.'); redirect('index.php?page=backup');
    }
    try {
      db()->beginTransaction();
      // Wipe in reverse dependency order.
      foreach (array_reverse(array_keys($TABLES)) as $tbl) {
        db()->exec("TRUNCATE {$tbl} RESTART IDENTITY CASCADE");
      }
      $inserted = 0;
      foreach ($TABLES as $tbl => $cols) {
        $rows = $data['tables'][$tbl] ?? [];
        if (empty($rows)) continue;
        $place = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $ins = db()->prepare("INSERT INTO {$tbl} (" . implode(',', $cols) . ") VALUES $place");
        foreach ($rows as $r) {
          $vals = [];
          foreach ($cols as $c) $vals[] = $r[$c] ?? null;
          $ins->execute($vals);
          $inserted++;
        }
        // Reset the SERIAL id sequence to max(id)+1 where applicable.
        if (in_array('id', $cols, true)) {
          db()->exec("SELECT setval(pg_get_serial_sequence('{$tbl}','id'), COALESCE((SELECT MAX(id) FROM {$tbl}), 1), true)");
        }
      }
      db()->commit();
      audit('RESEED', '_backup', '', "Admin restored JSON backup · {$inserted} row(s) inserted across " . count($TABLES) . " table(s).");
      flash('ok', "Restore complete · {$inserted} row(s) inserted. You may need to re-login.");
    } catch (Throwable $e) {
      if (db()->inTransaction()) db()->rollBack();
      flash('err', 'Restore failed (nothing changed): ' . $e->getMessage());
    }
    redirect('index.php?page=backup');
  }
}

$counts = [];
foreach (array_keys($TABLES) as $tbl) {
  try { $counts[$tbl] = (int)db()->query("SELECT COUNT(*) FROM {$tbl}")->fetchColumn(); }
  catch (Throwable $e) { $counts[$tbl] = 0; }
}

ob_start(); ?>

<div class="page-head">
  <p class="eyebrow-brand">Administration</p>
  <h1 class="page-h1">Backup &amp; Restore</h1>
  <p class="page-sub">Download a JSON snapshot of every table, or restore from one. Restoring <strong>wipes</strong> existing rows first, inside a single transaction — if any insert fails nothing changes.</p>
</div>

<section class="form-section">
  <h3 class="form-section-title">Export full backup</h3>
  <p class="muted" style="margin:0 0 var(--sp-5);">
    One file holds every row across all <?= count($TABLES) ?> core tables.
    Current row counts: <?= e(implode(' · ', array_map(fn($k) => "{$k}: " . $counts[$k], array_keys($counts)))) ?>.
  </p>
  <a class="btn blue" href="index.php?page=backup&action=export">⤓ Download yubee-backup.json</a>
</section>

<section class="form-section danger-section" style="margin-top: var(--sp-6);">
  <h3 class="form-section-title">Restore from JSON <span class="badge badge-danger">destructive</span></h3>
  <p class="muted" style="margin: 0 0 var(--sp-5);">
    Upload a previously-exported <code>yubee-backup-*.json</code> file. All current rows in the core tables (users, employees, products, transactions, payroll, settings, reports, audit) will be wiped and replaced. Product images and uploaded photos on disk are not affected.
  </p>
  <form id="form-restore" method="POST" action="index.php?page=backup" enctype="multipart/form-data" class="restore-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="restore">
    <label class="field">
      <span class="field-label">Backup file (.json)</span>
      <input type="file" name="backup" accept="application/json,.json" required>
    </label>
    <div class="form-actions">
      <button type="button" class="btn red"
              data-confirm="This will wipe every row of users, employees, products, transactions, payroll, audit log, and settings, then replay the uploaded file. If anything fails nothing is changed. Proceed?"
              data-confirm-form="#form-restore">↺ Restore (wipes first)</button>
      <a class="btn-outline" href="index.php?page=settings">Cancel</a>
    </div>
  </form>
</section>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
