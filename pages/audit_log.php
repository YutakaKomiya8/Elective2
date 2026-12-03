<?php
// Phase 11 — Audit Log viewer. Admin-only.
require_admin();

$PAGE_TITLE = 'Audit Log';
$PAGE_KEY   = 'audit_log';

// POST search (logged to report_queries)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $q = trim((string)($_POST['q'] ?? ''));
  $sql = "SELECT COUNT(*) FROM audit_log a LEFT JOIN users u ON u.id = a.user_id";
  if ($q !== '') {
    $st = db()->prepare($sql . " WHERE a.summary ILIKE ? OR a.table_name ILIKE ? OR upper(a.action) = upper(?)");
    $st->execute(['%'.$q.'%','%'.$q.'%', $q]);
  } else {
    $st = db()->query($sql);
  }
  $count = (int)$st->fetchColumn();
  db()->prepare("INSERT INTO report_queries (user_id, report_type, query_text, result_count) VALUES (?, 'audit', ?, ?)")
     ->execute([(int)current_user()['id'], $q ?: null, $count]);
  flash('ok', $q === '' ? "Report refreshed · {$count} entries." : "Found {$count} entry/entries matching “{$q}”.");
  redirect('index.php?page=audit_log' . ($q !== '' ? '&q=' . urlencode($q) : ''));
}

$q    = trim((string)($_GET['q'] ?? ''));

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  $sqlx = "SELECT a.created_at, a.action, a.table_name, a.row_id, a.summary,
                  u.username AS actor, u.first_name, u.last_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.user_id";
  if ($q !== '') { $sqlx .= " WHERE a.summary ILIKE ? OR a.table_name ILIKE ? OR upper(a.action) = upper(?) ORDER BY a.id DESC";
                   $sx = db()->prepare($sqlx); $sx->execute(['%'.$q.'%','%'.$q.'%', $q]); }
  else           { $sqlx .= " ORDER BY a.id DESC"; $sx = db()->query($sqlx); }
  csv_download('yubee-audit-' . date('Ymd-Hi') . '.csv', $sx->fetchAll(), [
    'created_at' => 'When',
    'actor'      => 'Actor Username',
    'first_name' => 'First Name',
    'last_name'  => 'Last Name',
    'action'     => 'Action',
    'table_name' => 'Table',
    'row_id'     => 'Row',
    'summary'    => 'Summary',
  ]);
}

$page = max(1, (int)($_GET['pg'] ?? 1));
$per  = 50;
$off  = ($page - 1) * $per;

$sqlBase = "SELECT a.id, a.action, a.table_name, a.row_id, a.summary, a.created_at,
                   u.username AS actor_username, u.first_name AS actor_first, u.last_name AS actor_last
              FROM audit_log a LEFT JOIN users u ON u.id = a.user_id";

if ($q !== '') {
  $st = db()->prepare($sqlBase . " WHERE a.summary ILIKE ? OR a.table_name ILIKE ? OR upper(a.action) = upper(?)
                                    ORDER BY a.id DESC LIMIT $per OFFSET $off");
  $st->execute(['%'.$q.'%','%'.$q.'%', $q]);
  $cst = db()->prepare("SELECT COUNT(*) FROM audit_log WHERE summary ILIKE ? OR table_name ILIKE ? OR upper(action) = upper(?)");
  $cst->execute(['%'.$q.'%','%'.$q.'%', $q]);
} else {
  $st  = db()->query($sqlBase . " ORDER BY a.id DESC LIMIT $per OFFSET $off");
  $cst = db()->query("SELECT COUNT(*) FROM audit_log");
}
$rows  = $st->fetchAll();
$total = (int)$cst->fetchColumn();
$pages = max(1, (int)ceil($total / $per));

ob_start(); ?>

<div class="page-head page-head-row">
  <div>
    <p class="eyebrow-brand">Administration</p>
    <h1 class="page-h1">Audit Log</h1>
    <p class="page-sub">
      <?= $total ?> entry/entries<?php if ($q !== ''): ?> · filtered by “<strong><?= e($q) ?></strong>” <a href="index.php?page=audit_log" class="clear-filter">clear</a><?php endif; ?>
      <?php if ($pages > 1): ?> · page <?= $page ?> of <?= $pages ?><?php endif; ?>
    </p>
  </div>
  <div class="report-actions">
    <form method="POST" action="index.php?page=audit_log" class="search-form">
      <?= csrf_field() ?>
      <label class="search-form-label" for="auditSearch">Filter</label>
      <input id="auditSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="INSERT / products / Dota" autocomplete="off">
      <button type="submit" class="btn red">SEARCH</button>
    </form>
    <a class="btn-outline" href="index.php?page=audit_log&amp;export=csv<?= $q !== '' ? '&amp;q=' . urlencode($q) : '' ?>" title="Download the current view as a CSV file">⤓ Export CSV</a>
  </div>
</div>

<div class="data-table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>When</th>
        <th>Who</th>
        <th>Action</th>
        <th>Table</th>
        <th>Row</th>
        <th>Summary</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="data-empty">
          <?= $q !== '' ? "No audit entries match “" . e($q) . "”." : "No audit entries yet. Any INSERT / UPDATE / DELETE on products, employees, payroll, users, or transactions will appear here." ?>
        </td></tr>
      <?php else: foreach ($rows as $r):
        $actor = $r['actor_first'] ? trim("{$r['actor_first']} {$r['actor_last']}") : ($r['actor_username'] ?: 'system');
        $klass = match ($r['action']) {
          'INSERT'  => 'badge-success',
          'UPDATE'  => 'badge-warning',
          'DELETE'  => 'badge-danger',
          'RESEED'  => 'badge-danger',
          default   => 'badge-muted',
        };
      ?>
        <tr>
          <td class="mono" style="white-space:nowrap"><?= e(date('Y-m-d H:i:s', strtotime($r['created_at']))) ?></td>
          <td class="strong"><?= e($actor) ?></td>
          <td><span class="badge <?= $klass ?>"><?= e($r['action']) ?></span></td>
          <td class="mono"><?= e($r['table_name']) ?></td>
          <td class="mono"><?= e((string)$r['row_id']) ?></td>
          <td class="muted-cell"><?= e((string)$r['summary']) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php if ($pages > 1): ?>
<div class="pager" style="margin-top: var(--sp-5); display:flex; gap: var(--sp-3); justify-content: center;">
  <?php $qs = $q !== '' ? '&q=' . urlencode($q) : ''; ?>
  <?php if ($page > 1): ?><a class="btn-outline" href="index.php?page=audit_log&pg=<?= $page-1 ?><?= $qs ?>">← Previous</a><?php endif; ?>
  <span class="muted" style="align-self: center;">Page <?= $page ?> of <?= $pages ?></span>
  <?php if ($page < $pages): ?><a class="btn-outline" href="index.php?page=audit_log&pg=<?= $page+1 ?><?= $qs ?>">Next →</a><?php endif; ?>
</div>
<?php endif; ?>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
