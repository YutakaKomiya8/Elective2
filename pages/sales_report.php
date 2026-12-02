<?php
// Phase 3 — POS Sales Report
// One row per transaction_item (joined with transactions + products), newest first.
// Search by Sale ID (POST → log → redirect, PRG). Columns match PDF page 12.

$PAGE_TITLE = 'POS Sales Report';
$PAGE_KEY   = 'sales_report';

$DISCOUNT_LABEL = [
  'senior'   => 'Senior Citizen',
  'card'     => 'With Disc. Card',
  'employee' => 'Employee Disc.',
  'none'     => 'No Discount',
];

// --------------------------------------------------------------------------
// POST: log the search query, then PRG to the same page with ?q=
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $q = trim((string)($_POST['q'] ?? ''));

  // Count the matching rows FIRST so we can store result_count in the log.
  if ($q !== '') {
    $st = db()->prepare("SELECT COUNT(*) FROM transaction_items ti
                         JOIN transactions t ON t.id = ti.transaction_id
                         WHERE t.sale_id ILIKE ?");
    $st->execute(['%' . $q . '%']);
  } else {
    $st = db()->query("SELECT COUNT(*) FROM transaction_items");
  }
  $count = (int)$st->fetchColumn();

  db()->prepare("INSERT INTO report_queries (user_id, report_type, query_text, result_count) VALUES (?, 'sales', ?, ?)")
     ->execute([(int)current_user()['id'], $q ?: null, $count]);

  flash('ok', $q === '' ? "Report refreshed · {$count} line items." : "Found {$count} line item(s) for Sale ID matching “{$q}”.");
  redirect('index.php?page=sales_report' . ($q !== '' ? '&q=' . urlencode($q) : ''));
}

// --------------------------------------------------------------------------
// GET: fetch rows
// --------------------------------------------------------------------------
$q = trim((string)($_GET['q'] ?? ''));

$sql = "SELECT
          p.name                                   AS product_name,
          ti.quantity                              AS quantity,
          ti.unit_price                            AS product_price,
          (ti.line_total * t.discount_rate)        AS discount_amount,
          (ti.line_total * (1 - t.discount_rate))  AS discounted_amount,
          t.discount_type                          AS discount_type,
          t.cash_given                             AS cash_given,
          t.change_due                             AS change_due,
          t.sale_id                                AS sale_id,
          t.created_at                             AS created_at
        FROM transaction_items ti
        JOIN transactions t ON t.id = ti.transaction_id
        JOIN products     p ON p.id = ti.product_id";

if ($q !== '') {
  $sql .= " WHERE t.sale_id ILIKE ?";
  $sql .= " ORDER BY t.id DESC, ti.id ASC";
  $st = db()->prepare($sql);
  $st->execute(['%' . $q . '%']);
} else {
  $sql .= " ORDER BY t.id DESC, ti.id ASC";
  $st = db()->query($sql);
}
$rows = $st->fetchAll();

// Total number of unique transactions represented
$txIds = [];
foreach ($rows as $r) $txIds[$r['sale_id']] = true;
$txCount = count($txIds);

ob_start(); ?>

<div class="page-head page-head-row">
  <div>
    <p class="eyebrow-brand">Point of Sale</p>
    <h1 class="page-h1">POS Sales List</h1>
    <p class="page-sub">
      <?= count($rows) ?> line item<?= count($rows) === 1 ? '' : 's' ?> across <?= $txCount ?> transaction<?= $txCount === 1 ? '' : 's' ?><?php if ($q !== ''): ?> · filtered by Sale ID “<strong><?= e($q) ?></strong>” <a href="index.php?page=sales_report" class="clear-filter">clear</a><?php endif; ?>
    </p>
  </div>
  <form method="POST" action="index.php?page=sales_report" class="search-form">
    <?= csrf_field() ?>
    <label class="search-form-label" for="salesSearch">Sale Id No.</label>
    <input id="salesSearch" type="text" name="q" value="<?= e($q) ?>" placeholder="0001" autocomplete="off">
    <button type="submit" class="btn red">SEARCH</button>
  </form>
</div>

<div class="data-table-wrap">
  <table class="data-table">
    <thead>
      <tr>
        <th>Product Name</th>
        <th class="num">Quantity</th>
        <th class="num">Product Price</th>
        <th class="num">Discount Amount</th>
        <th class="num">Discounted Amount</th>
        <th>Discount Option</th>
        <th class="num">Cash Given</th>
        <th class="num">Change</th>
        <th>Sale ID</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" class="data-empty">
          <?= $q !== '' ? "No sales match Sale ID “" . e($q) . "”." : "No saved transactions yet. Save a transaction from the POS Terminal to see it here." ?>
        </td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="strong"><?= e($r['product_name']) ?></td>
          <td class="num"><?= (int)$r['quantity'] ?></td>
          <td class="num"><?= peso($r['product_price']) ?></td>
          <td class="num"><?= peso($r['discount_amount']) ?></td>
          <td class="num strong"><?= peso($r['discounted_amount']) ?></td>
          <td><?= e($DISCOUNT_LABEL[$r['discount_type']] ?? $r['discount_type']) ?></td>
          <td class="num"><?= peso($r['cash_given']) ?></td>
          <td class="num"><?= peso($r['change_due']) ?></td>
          <td class="mono"><?= e($r['sale_id']) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php if (!empty($rows)): ?>
<p class="muted" style="margin-top: var(--sp-5);">
  Each submit of the Search bar is logged to <code>report_queries</code> with the query text, your user id, and the result count — per the Phase 3 requirement.
</p>
<?php endif; ?>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
