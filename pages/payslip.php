<?php
// Printable payslip. Opens in a new tab; auto-triggers the browser print dialog.
// Loads one payroll_record joined with its employee, then renders with
// inline print-friendly CSS so it fits an A4/Letter page without the app shell.

$PAGE_KEY = 'payslip';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) { http_response_code(400); echo 'Missing payroll id.'; exit; }

$st = db()->prepare("
  SELECT pr.*, e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix,
         e.department, e.designation, e.employee_status, e.civil_status,
         e.qualified_dep_status, e.address_line_1, e.address_line_2,
         e.city_municipality, e.state_province
    FROM payroll_records pr
    JOIN employees e ON e.id = pr.employee_id
   WHERE pr.id = ?");
$st->execute([$id]);
$r = $st->fetch();
if (!$r) { http_response_code(404); echo 'Payroll record not found.'; exit; }

$fullname = trim("{$r['first_name']} " . ($r['middle_name'] ? substr($r['middle_name'],0,1).'. ' : '') . "{$r['last_name']}" . ($r['suffix'] ? " {$r['suffix']}" : ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Payslip · <?= e($fullname) ?> · <?= e($r['paydate']) ?></title>
  <style>
    * { box-sizing: border-box; }
    body { font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif; color: #1F2432; background: #F3F4F6; margin: 0; padding: 24px; }
    .slip { max-width: 760px; margin: 0 auto; background: #fff; border: 1px solid #E2E4E8; border-radius: 12px; padding: 36px 40px; }
    .slip-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #1F2432; padding-bottom: 16px; margin-bottom: 20px; }
    .slip-brand { font-weight: 800; font-size: 22px; letter-spacing: -0.3px; }
    .slip-brand small { display:block; font-weight: 500; font-size: 11px; color: #6B7280; letter-spacing: 0.05em; text-transform: uppercase; }
    .slip-meta { text-align: right; font-size: 12px; color: #6B7280; }
    .slip-meta strong { display: block; color: #1F2432; font-size: 13px; }
    h2 { font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #6B7280; margin: 20px 0 8px; font-weight: 700; }
    .emp-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 4px 24px; font-size: 13px; }
    .emp-grid div { display: flex; justify-content: space-between; border-bottom: 1px dotted #E2E4E8; padding: 4px 0; }
    .emp-grid span.lbl { color: #6B7280; }
    .emp-grid span.val { font-weight: 600; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th, td { padding: 6px 8px; text-align: left; border-bottom: 1px solid #E2E4E8; }
    th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.06em; color: #6B7280; font-weight: 700; }
    td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
    .totals-row td { font-weight: 800; border-top: 2px solid #1F2432; border-bottom: none; padding-top: 10px; }
    .summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 20px; }
    .summary-tile { background: #F9FAFB; border: 1px solid #E2E4E8; border-radius: 10px; padding: 14px; }
    .summary-tile .lbl { font-size: 10px; text-transform: uppercase; letter-spacing: 0.08em; color: #6B7280; font-weight: 700; margin: 0 0 4px; }
    .summary-tile .val { font-size: 20px; font-weight: 800; margin: 0; letter-spacing: -0.3px; }
    .summary-tile.net .val { color: #FD7E14; }
    .slip-foot { margin-top: 28px; padding-top: 16px; border-top: 1px dashed #E2E4E8; display: flex; justify-content: space-between; font-size: 11px; color: #6B7280; }
    .sign-line { margin-top: 44px; display: grid; grid-template-columns: 1fr 1fr; gap: 48px; font-size: 12px; }
    .sign-line div { border-top: 1px solid #1F2432; padding-top: 6px; text-align: center; color: #6B7280; }
    .actions { max-width: 760px; margin: 0 auto 14px; display: flex; gap: 8px; justify-content: flex-end; }
    .actions button, .actions a {
      background: #FD7E14; color: #fff; border: none; border-radius: 8px;
      padding: 8px 16px; font: inherit; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none;
    }
    .actions a.alt { background: #fff; color: #1F2432; border: 1px solid #E2E4E8; }
    @media print {
      body { background: #fff; padding: 0; }
      .slip { border: none; border-radius: 0; box-shadow: none; max-width: none; padding: 20px 24px; }
      .actions { display: none; }
      @page { size: A4; margin: 14mm; }
    }
  </style>
</head>
<body>
  <div class="actions">
    <a class="alt" href="index.php?page=payroll_report">← Back to list</a>
    <button type="button" onclick="window.print()">🖨 Print / Save PDF</button>
  </div>

  <article class="slip">
    <header class="slip-head">
      <div>
        <div class="slip-brand"><?= e(brand_short()) ?><small>Payslip</small></div>
      </div>
      <div class="slip-meta">
        <strong>Payroll #<?= (int)$r['id'] ?></strong>
        Paydate: <?= e(fmt_date($r['paydate'])) ?><br>
        Generated: <?= e(date('Y-m-d H:i')) ?>
      </div>
    </header>

    <h2>Employee</h2>
    <div class="emp-grid">
      <div><span class="lbl">Name</span><span class="val"><?= e($fullname) ?></span></div>
      <div><span class="lbl">Employee No.</span><span class="val"><?= e($r['employee_no']) ?></span></div>
      <div><span class="lbl">Department</span><span class="val"><?= e((string)$r['department']) ?></span></div>
      <div><span class="lbl">Designation</span><span class="val"><?= e((string)$r['designation']) ?></span></div>
      <div><span class="lbl">Status</span><span class="val"><?= e((string)$r['employee_status']) ?></span></div>
      <div><span class="lbl">Civil Status</span><span class="val"><?= e((string)$r['civil_status']) ?></span></div>
      <div><span class="lbl">Dependents</span><span class="val"><?= e((string)$r['qualified_dep_status']) ?></span></div>
      <div><span class="lbl">Address</span><span class="val"><?= e(trim(($r['city_municipality'] ?: '') . ($r['state_province'] ? ', ' . $r['state_province'] : ''))) ?></span></div>
    </div>

    <h2>Income</h2>
    <table>
      <thead><tr><th>Component</th><th class="num">Rate</th><th class="num">Hours</th><th class="num">Amount</th></tr></thead>
      <tbody>
        <tr><td>Basic</td>      <td class="num"><?= peso($r['basic_rate']) ?></td><td class="num"><?= e(rtrim(rtrim((string)$r['basic_hours'],'0'),'.')) ?: '0' ?></td><td class="num"><?= peso($r['basic_income']) ?></td></tr>
        <tr><td>Honorarium</td> <td class="num"><?= peso($r['hono_rate']) ?></td> <td class="num"><?= e(rtrim(rtrim((string)$r['hono_hours'],'0'),'.')) ?: '0' ?></td><td class="num"><?= peso($r['hono_income']) ?></td></tr>
        <tr><td>Other</td>      <td class="num"><?= peso($r['other_rate']) ?></td><td class="num"><?= e(rtrim(rtrim((string)$r['other_hours'],'0'),'.')) ?: '0' ?></td><td class="num"><?= peso($r['other_income']) ?></td></tr>
        <tr class="totals-row"><td colspan="3">Gross Income</td><td class="num"><?= peso($r['gross_income']) ?></td></tr>
      </tbody>
    </table>

    <h2>Deductions</h2>
    <table>
      <tbody>
        <tr><td>SSS Contribution</td>        <td class="num"><?= peso($r['sss_contribution']) ?></td>
            <td>Pag-IBIG Contribution</td>    <td class="num"><?= peso($r['pagibig_contribution']) ?></td></tr>
        <tr><td>PhilHealth Contribution</td> <td class="num"><?= peso($r['philhealth_contribution']) ?></td>
            <td>Income Tax</td>               <td class="num"><?= peso($r['tax_contribution']) ?></td></tr>
        <tr><td>SSS Loan</td>                <td class="num"><?= peso($r['sss_loan']) ?></td>
            <td>Pag-IBIG Loan</td>            <td class="num"><?= peso($r['pagibig_loan']) ?></td></tr>
        <tr><td>Faculty Savings Deposit</td> <td class="num"><?= peso($r['faculty_savings_dep']) ?></td>
            <td>Faculty Savings Loan</td>     <td class="num"><?= peso($r['faculty_savings_loan']) ?></td></tr>
        <tr><td>Salary Loan</td>             <td class="num"><?= peso($r['salary_loan']) ?></td>
            <td>Other Loans</td>              <td class="num"><?= peso($r['other_loans']) ?></td></tr>
        <tr class="totals-row"><td colspan="3">Total Deductions</td><td class="num"><?= peso($r['total_deductions']) ?></td></tr>
      </tbody>
    </table>

    <div class="summary">
      <div class="summary-tile"><p class="lbl">Gross</p><p class="val"><?= peso($r['gross_income']) ?></p></div>
      <div class="summary-tile"><p class="lbl">Deductions</p><p class="val"><?= peso($r['total_deductions']) ?></p></div>
      <div class="summary-tile net"><p class="lbl">Net Pay</p><p class="val"><?= peso($r['net_income']) ?></p></div>
    </div>

    <div class="sign-line">
      <div>Employee signature</div>
      <div>Authorized signatory</div>
    </div>

    <footer class="slip-foot">
      <span>This is a system-generated payslip from <?= e(brand_short()) ?>.</span>
      <span>Record ID: <?= (int)$r['id'] ?> · <?= e(date('Y-m-d H:i')) ?></span>
    </footer>
  </article>

  <script>
    // Auto-open print dialog once content is ready. User can cancel if they just want to view.
    window.addEventListener('load', function () { setTimeout(function () { try { window.print(); } catch(e) {} }, 300); });
  </script>
</body>
</html>
