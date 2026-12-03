<?php
// Shared bootstrap: starts session, loads config/db, defines helpers.
// Every entry point requires this file first (index.php, migrate.php, etc.).

require_once __DIR__ . '/db.php';
$CONFIG = require __DIR__ . '/config.php';

session_name($CONFIG['session_name']);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// ---------- HTML escape ----------
function e(?string $s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ---------- CSRF ----------
function csrf(): string {
  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf'];
}
function csrf_field(): string {
  return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">';
}
function csrf_check(): void {
  $sent = $_POST['_csrf'] ?? '';
  if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
    http_response_code(403);
    die('CSRF token invalid. Please reload the page and try again.');
  }
}

// ---------- Flash + popbox ----------
function flash(string $level, string $text): void {
  $_SESSION['flash'] = ['level' => $level, 'text' => $text];
}
function read_flash(): ?array {
  if (empty($_SESSION['flash'])) return null;
  $f = $_SESSION['flash'];
  unset($_SESSION['flash']);
  return $f;
}
function popbox(string $text): void {
  $_SESSION['popbox'] = $text;
}
function read_popbox(): ?string {
  if (empty($_SESSION['popbox'])) return null;
  $p = $_SESSION['popbox'];
  unset($_SESSION['popbox']);
  return $p;
}

// ---------- Money + date formatting (settings-aware) ----------
// ---------- CSV download ----------
// Streams a CSV file to the browser and exits. $rows is an iterable of assoc arrays.
// $headers lets you rename / order columns; omit to use the first row's keys.
function csv_download(string $filename, iterable $rows, ?array $headers = null): void {
  while (ob_get_level() > 0) ob_end_clean();
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
  header('Pragma: no-cache');
  $out = fopen('php://output', 'w');
  // UTF-8 BOM so Excel renders accented characters correctly
  fwrite($out, "\xEF\xBB\xBF");
  $wroteHeader = false;
  foreach ($rows as $r) {
    if (!$wroteHeader) {
      $keys = $headers ? array_keys($headers) : array_keys((array)$r);
      $labels = $headers ? array_values($headers) : $keys;
      fputcsv($out, $labels);
      $wroteHeader = true;
    }
    $line = [];
    foreach (($headers ? array_keys($headers) : array_keys((array)$r)) as $k) {
      $line[] = (string)($r[$k] ?? '');
    }
    fputcsv($out, $line);
  }
  if (!$wroteHeader && $headers) fputcsv($out, array_values($headers));
  fclose($out);
  exit;
}

function peso($n): string {
  $amount = number_format((float)$n, 2, '.', ',');
  $symbol = (string)(get_setting('currency_symbol') ?: '₱');
  $format = (string)(get_setting('peso_format')     ?: 'symbol_prefix');
  if ($format === 'code_prefix')   return 'PHP ' . $amount;
  if ($format === 'symbol_suffix') return $amount . ' ' . $symbol;
  return $symbol . $amount;
}
function fmt_date(?string $d): string {
  if (!$d) return '—';
  $ts = strtotime($d);
  if (!$ts) return (string)$d;
  $fmt = (string)(get_setting('date_format') ?: 'Y-m-d');
  return date($fmt, $ts);
}

// ---------- Auth ----------
function current_user(): ?array {
  static $cached = false;
  static $user = null;
  if ($cached) return $user;
  $cached = true;
  if (empty($_SESSION['user_id'])) return null;
  $st = db()->prepare('SELECT * FROM users WHERE id = ?');
  $st->execute([$_SESSION['user_id']]);
  $user = $st->fetch() ?: null;
  return $user;
}
function require_login(): void {
  if (!current_user()) {
    header('Location: index.php?page=login');
    exit;
  }
}
function user_initials(): string {
  $u = current_user();
  if (!$u) return '—';
  $f = strtoupper(substr($u['first_name'] ?? '', 0, 1));
  $l = strtoupper(substr($u['last_name'] ?? '', 0, 1));
  return ($f . $l) ?: '•';
}

// ---------- Redirect helper ----------
function redirect(string $url): void {
  header('Location: ' . $url);
  exit;
}

// ---------- Settings ----------
function _settings_cache(): array {
  static $cache = null;
  if ($cache !== null) return $cache;
  $u = current_user();
  if (!$u) { $cache = []; return $cache; }
  try {
    $st = db()->prepare("SELECT key, value FROM user_settings WHERE user_id = ?");
    $st->execute([(int)$u['id']]);
    $cache = [];
    foreach ($st->fetchAll() as $r) $cache[$r['key']] = $r['value'];
  } catch (Throwable $e) {
    $cache = [];   // table may not exist yet before Phase 11 migration
  }
  return $cache;
}
function get_setting(string $key, $default = null) {
  $c = _settings_cache();
  return array_key_exists($key, $c) ? $c[$key] : $default;
}
function set_setting(string $key, $value): void {
  $u = current_user();
  if (!$u) return;
  db()->prepare("INSERT INTO user_settings (user_id, key, value) VALUES (?, ?, ?)
                 ON CONFLICT (user_id, key) DO UPDATE SET value = EXCLUDED.value")
    ->execute([(int)$u['id'], $key, (string)$value]);
}

// ---------- Admin guard ----------
function is_admin(): bool {
  $u = current_user();
  return $u && ($u['user_type'] ?? '') === 'admin';
}
function require_admin(): void {
  require_login();
  if (!is_admin()) {
    http_response_code(403);
    die('Admin access required.');
  }
}

// ---------- Role-based access control (Phase 11.2) ----------
function role_pages(): array {
  return [
    'admin'      => ['dashboard','pos','products','sales_report','employee_register','employee_report','payroll','payroll_report','payroll_bulk','payslip','receipt','user_account','settings','audit_log','backup','role_access','api_employees','api_search','logout','stop_impersonate','search'],
    'cashier'    => ['dashboard','pos','sales_report','receipt','api_search','logout','stop_impersonate','search'],
    'hr'         => ['dashboard','employee_register','employee_report','api_search','logout','stop_impersonate','search'],
    'accountant' => ['dashboard','payroll','payroll_report','payroll_bulk','payslip','employee_report','api_search','logout','stop_impersonate','search'],
  ];
}
function allowed_pages(): array {
  $u = current_user();
  if (!$u) return [];
  $map = role_pages();
  return $map[$u['user_type'] ?? 'cashier'] ?? $map['cashier'];
}
function can_access(string $page): bool {
  if (in_array($page, ['login','logout','stop_impersonate'], true)) return true;
  return in_array($page, allowed_pages(), true);
}
function first_allowed_page(): string {
  $pages = allowed_pages();
  $u = current_user();
  $role = $u['user_type'] ?? '';
  // Role-specific preferred landing
  $preferred = [
    'cashier'    => 'pos',
    'hr'         => 'employee_report',
    'accountant' => 'payroll',
    'admin'      => 'dashboard',
  ];
  if (!empty($preferred[$role]) && in_array($preferred[$role], $pages, true)) return $preferred[$role];
  foreach (['dashboard','pos','employee_register','payroll','sales_report','employee_report'] as $p) {
    if (in_array($p, $pages, true)) return $p;
  }
  return 'logout';
}
function role_label(string $t): string {
  return ['admin' => 'Administrator', 'hr' => 'HR', 'cashier' => 'Cashier', 'accountant' => 'Accountant'][$t] ?? ucfirst($t);
}

// ---------- Impersonation (Phase 11.2) ----------
function is_impersonating(): bool {
  return !empty($_SESSION['impersonator_id']);
}
function impersonator_user(): ?array {
  if (!is_impersonating()) return null;
  static $cache = null;
  if ($cache !== null) return $cache;
  $st = db()->prepare("SELECT id, first_name, last_name, username FROM users WHERE id = ?");
  $st->execute([(int)$_SESSION['impersonator_id']]);
  $cache = $st->fetch() ?: null;
  return $cache;
}

// ---------- Brand ----------
function brand_name(): string {
  return trim((string)(get_setting('brand_name') ?: "Yubee"));
}
function brand_short(): string {
  $n = brand_name();
  $w = explode(' ', $n);
  return $w[0] ?: "Yubee";
}
function brand_initial(): string {
  $n = brand_name();
  return strtoupper(mb_substr($n, 0, 1)) ?: 'Y';
}

// ---------- Audit log ----------
function audit(string $action, string $table, $row_id, string $summary): void {
  try {
    $u = current_user();
    if (!empty($_SESSION['impersonator_id'])) {
      $summary .= ' (impersonated by admin #' . (int)$_SESSION['impersonator_id'] . ')';
    }
    db()->prepare("INSERT INTO audit_log (user_id, action, table_name, row_id, summary) VALUES (?, ?, ?, ?, ?)")
       ->execute([$u ? (int)$u['id'] : null, strtoupper($action), $table, (string)$row_id, $summary]);
  } catch (Throwable $e) {
    // Table may not exist yet before Phase 11 migration — fail silently rather than break mutations
  }
}

// ---------- Dummy data generators ----------
function dummy_first_names(): array { return ['Juan','Maria','Jose','Ana','Pedro','Carla','Antonio','Rose','Luis','Ella','Rafael','Sofia','Marco','Isabella','Francisco','Mikaela','Danilo','Patricia','Rodel','Angelica','Beatrice','Christian','Dominic','Erika','Faith','Gabriel','Hannah','Ivan','Joanna','Kevin','Lara','Miguel','Nicole','Oscar','Paula','Quennie','Ricardo','Sheila','Tomas','Via','Winston','Yuri','Zyra']; }
function dummy_last_names(): array { return ['Santos','Cruz','Reyes','Garcia','Mendoza','Fernandez','Ramos','Dela Cruz','Aquino','Torres','Castillo','Villanueva','Bautista','Rivera','Gonzales','Flores','Domingo','Tolentino','Padilla','Navarro','Alonzo','Bernardo','Cabrera','Diaz','Enriquez','Francisco','Gutierrez','Hernandez','Ibarra','Javier','Lazaro','Macalalad','Natividad','Ocampo','Pascual','Quintos','Rosales','Salazar','Trinidad','Uy','Valencia','Yap','Zamora']; }
function dummy_departments(): array { return ['Computer Engineering','Information Technology','Accounting','Finance','Human Resources','Marketing','Sales','Operations','Logistics','Internal Medicine','Pediatrics','Nursing','Electrical Engineering','Industrial Engineering','Civil Engineering','Architecture','Education','Research & Development','Customer Service','Procurement']; }
function dummy_designations(): array { return ['Chairperson','Faculty','Admin','Chief Operating Officer','Resident','Associate Professor','Assistant Professor','Instructor','Department Head','Supervisor','Senior Officer','Officer','Analyst','Specialist','Coordinator','Associate','Manager','Director','Consultant','Intern']; }
function dummy_cavite_cities(): array { return ['Imus','Dasmariñas','Bacoor','Tagaytay','Silang','Kawit','Trece Martires','Cavite City','General Trias','Tanza','Rosario','Noveleta','Carmona','Amadeo','Indang','Mendez','Naic','Ternate','Maragondon','Alfonso']; }
function dummy_zip(): string { return str_pad((string)random_int(1000,9999), 4, '0', STR_PAD_LEFT); }
function dummy_street(): string {
  $types = ['St.','Ave.','Blvd.','Road','Lane','Drive'];
  $names = ['Rizal','Mabini','Bonifacio','Aguinaldo','Burgos','Del Pilar','Quezon','Luna','Magsaysay','Jacinto','Santos','Gomez','Lopez','Reyes','Dela Rosa'];
  return random_int(1, 999) . ' ' . $names[array_rand($names)] . ' ' . $types[array_rand($types)];
}
function dummy_pick(array $arr) { return $arr[array_rand($arr)]; }
function dummy_phone(): string { return '+63 9' . random_int(10,99) . ' ' . str_pad((string)random_int(0,999),3,'0',STR_PAD_LEFT) . ' ' . str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT); }
function dummy_unique_employee_no(): string {
  for ($i = 0; $i < 50; $i++) {
    $n = '1' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
    $st = db()->prepare("SELECT 1 FROM employees WHERE employee_no = ?");
    $st->execute([$n]);
    if (!$st->fetchColumn()) return $n;
  }
  return '1' . time();
}
function dummy_unique_username(string $first, string $last): string {
  $base = strtolower(preg_replace('/[^a-z0-9]/i','', $first) . '.' . preg_replace('/[^a-z0-9]/i','', str_replace(' ','',$last)));
  for ($i = 0; $i < 20; $i++) {
    $cand = $i === 0 ? $base : $base . '_' . ($i + 1);
    $st = db()->prepare("SELECT 1 FROM users WHERE username = ?");
    $st->execute([$cand]);
    if (!$st->fetchColumn()) return $cand;
  }
  return $base . '_' . random_int(1000, 9999);
}
