<?php
// JSON autosuggest endpoint for the User Account employee picker.
// Returns up to 10 matches by employee_no, first_name, last_name, or full name.
// Each row includes `has_account` so the widget can dim employees already linked.

require_admin();
header('Content-Type: application/json; charset=utf-8');

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) { echo json_encode([]); exit; }

$pattern = '%' . $q . '%';
$prefix  = $q . '%';

$st = db()->prepare("
  SELECT
    e.employee_no, e.first_name, e.middle_name, e.last_name, e.suffix,
    e.department, e.designation,
    EXISTS(SELECT 1 FROM users u WHERE u.employee_no = e.employee_no) AS has_account
  FROM employees e
  WHERE e.archived = FALSE
    AND (e.employee_no ILIKE ?
      OR e.first_name  ILIKE ?
      OR e.last_name   ILIKE ?
      OR (COALESCE(e.first_name,'') || ' ' || COALESCE(e.last_name,'')) ILIKE ?)
  ORDER BY e.first_name, e.last_name
  LIMIT 10
");
$st->execute([$pattern, $prefix, $prefix, $pattern]);

echo json_encode($st->fetchAll());
exit;
