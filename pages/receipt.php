<?php
// Thermal-printer-friendly receipt for one POS transaction.
// URL: ?page=receipt&sale_id=0001 — standalone page (no app shell), auto-print.

$PAGE_KEY = 'receipt';

$sale_id = trim((string)($_GET['sale_id'] ?? ''));
if ($sale_id === '') { http_response_code(400); echo 'Missing sale_id.'; exit; }

$st = db()->prepare("
  SELECT t.*, u.first_name AS cashier_first, u.last_name AS cashier_last
    FROM transactions t
    LEFT JOIN users u ON u.id = t.cashier_id
   WHERE t.sale_id = ? LIMIT 1");
$st->execute([$sale_id]);
$t = $st->fetch();
if (!$t) { http_response_code(404); echo 'Sale not found.'; exit; }

$st2 = db()->prepare("
  SELECT ti.*, p.name AS product_name
    FROM transaction_items ti
    JOIN products p ON p.id = ti.product_id
   WHERE ti.transaction_id = ?
   ORDER BY ti.id ASC");
$st2->execute([$t['id']]);
$items = $st2->fetchAll();

$DISCOUNT_LABEL = ['senior'=>'Senior Citizen','card'=>'Disc. Card','employee'=>'Employee','none'=>'No Discount'];
$AISLE_LABEL    = ['games'=>'Video Games','books'=>'Books','sports'=>'Sports','computer'=>'Computer','furniture'=>'Furniture'];
$cashier = trim(($t['cashier_first'] ?? '') . ' ' . ($t['cashier_last'] ?? '')) ?: '—';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Receipt · <?= e($sale_id) ?></title>
  <style>
    * { box-sizing: border-box; }
    body { font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace; color: #1F2432; background: #F3F4F6; margin: 0; padding: 24px; }
    .actions { max-width: 320px; margin: 0 auto 14px; display: flex; gap: 8px; justify-content: flex-end; }
    .actions a, .actions button {
      background: #FD7E14; color: #fff; border: none; border-radius: 6px;
      padding: 8px 14px; font: inherit; font-weight: 700; font-size: 12px; cursor: pointer; text-decoration: none;
    }
    .actions a.alt { background: #fff; color: #1F2432; border: 1px solid #E2E4E8; }
    .receipt {
      width: 320px; margin: 0 auto; background: #fff; padding: 20px 18px;
      border-radius: 8px; box-shadow: 0 10px 30px -14px rgba(0,0,0,.2);
    }
    .brand { text-align: center; }
    .brand h1 { margin: 0; font-size: 18px; font-weight: 800; font-family: Inter, system-ui, sans-serif; letter-spacing: -0.2px; }
    .brand p  { margin: 2px 0 0; font-size: 11px; color: #6B7280; }
    hr { border: none; border-top: 1px dashed #9CA3AF; margin: 12px 0; }
    .meta, .items, .totals { font-size: 12px; }
    .meta div { display: flex; justify-content: space-between; margin-bottom: 2px; }
    .meta span.lbl { color: #6B7280; }
    table { width: 100%; border-collapse: collapse; }
    .items td { padding: 2px 0; vertical-align: top; }
    .items td.n  { text-align: right; width: 32px; }
    .items td.a  { text-align: right; width: 72px; font-variant-numeric: tabular-nums; }
    .items td.name { word-break: break-word; }
    .items tr.line td { padding-bottom: 6px; }
    .items tr.sub td { color: #6B7280; font-size: 11px; padding-top: 0; }
    .totals div { display: flex; justify-content: space-between; margin: 2px 0; font-variant-numeric: tabular-nums; }
    .totals .big { font-size: 15px; font-weight: 800; margin-top: 4px; padding-top: 6px; border-top: 1px solid #1F2432; }
    .totals .big span:last-child { color: #FD7E14; }
    .foot { text-align: center; font-size: 11px; color: #6B7280; margin-top: 12px; }
    .foot strong { display: block; color: #1F2432; font-size: 12px; }
    @media print {
      body { background: #fff; padding: 0; }
      .actions { display: none; }
      .receipt { box-shadow: none; border-radius: 0; width: 72mm; padding: 6mm 4mm; }
      @page { size: 72mm auto; margin: 0; }
    }
  </style>
</head>
<body>
  <div class="actions">
    <a class="alt" href="index.php?page=sales_report">← Back</a>
    <button type="button" onclick="window.print()">🖨 Print</button>
  </div>

  <div class="receipt">
    <div class="brand">
      <h1><?= e(brand_short()) ?></h1>
      <p><?= e($AISLE_LABEL[$t['aisle']] ?? $t['aisle']) ?> Terminal</p>
      <p><?= e(date('Y-m-d H:i', strtotime($t['created_at']))) ?></p>
    </div>
    <hr>

    <div class="meta">
      <div><span class="lbl">Sale ID</span><span><strong>#<?= e($t['sale_id']) ?></strong></span></div>
      <div><span class="lbl">Cashier</span><span><?= e($cashier) ?></span></div>
      <div><span class="lbl">Discount</span><span><?= e($DISCOUNT_LABEL[$t['discount_type']] ?? $t['discount_type']) ?></span></div>
    </div>
    <hr>

    <table class="items">
      <?php foreach ($items as $it): ?>
        <tr class="line">
          <td class="n"><?= (int)$it['quantity'] ?>×</td>
          <td class="name"><?= e($it['product_name']) ?></td>
          <td class="a"><?= peso($it['line_total']) ?></td>
        </tr>
        <tr class="sub">
          <td></td>
          <td>@ <?= peso($it['unit_price']) ?></td>
          <td></td>
        </tr>
      <?php endforeach; ?>
    </table>
    <hr>

    <div class="totals">
      <div><span>Subtotal</span><span><?= peso($t['subtotal']) ?></span></div>
      <div><span>Discount (<?= number_format((float)$t['discount_rate']*100, 0) ?>%)</span><span>-<?= peso($t['discount_amt']) ?></span></div>
      <div class="big"><span>TOTAL</span><span><?= peso($t['total']) ?></span></div>
      <div style="margin-top:8px"><span>Cash Given</span><span><?= peso($t['cash_given']) ?></span></div>
      <div><span>Change</span><span><?= peso($t['change_due']) ?></span></div>
    </div>

    <hr>
    <div class="foot">
      <strong>Thank you for shopping!</strong>
      Keep this receipt for returns and exchanges.<br>
      <?= e(brand_short()) ?> · <?= e(date('Y-m-d H:i:s')) ?>
    </div>
  </div>

  <script>
    window.addEventListener('load', function () { setTimeout(function () { try { window.print(); } catch(e) {} }, 300); });
  </script>
</body>
</html>
