<?php
// CLI migration runner. Usage: php migrate.php
// - Creates the seris_bms database if it does not exist (connects to "postgres" as admin).
// - Applies every .sql file in migrations/ in filename order, once each (tracked in _migrations table).
// - Seeds a default admin user (username=admin, password=admin123) on first run.

$cfg = require __DIR__ . '/config.php';
$d = $cfg['db'];

// --- 1. Ensure database exists ------------------------------------------------
try {
  $admin = new PDO("pgsql:host={$d['host']};port={$d['port']};dbname=postgres", $d['user'], $d['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  ]);
  $exists = $admin->query("SELECT 1 FROM pg_database WHERE datname = " . $admin->quote($d['name']))->fetchColumn();
  if (!$exists) {
    $admin->exec("CREATE DATABASE \"{$d['name']}\"");
    echo "âœ“ Created database {$d['name']}\n";
  } else {
    echo "â€¢ Database {$d['name']} already exists\n";
  }
} catch (PDOException $ex) {
  fwrite(STDERR, "âœ— Could not connect to Postgres admin DB. Check config.php credentials.\n   {$ex->getMessage()}\n");
  exit(1);
}

// --- 2. Connect to app database ----------------------------------------------
require_once __DIR__ . '/db.php';
$pdo = db();

// --- 3. Apply pending migrations ---------------------------------------------
$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

// Ensure migrations tracking table exists before querying it
$pdo->exec("CREATE TABLE IF NOT EXISTS _migrations (
  id SERIAL PRIMARY KEY, filename TEXT UNIQUE NOT NULL, ran_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
)");

$done = $pdo->query("SELECT filename FROM _migrations")->fetchAll(PDO::FETCH_COLUMN);
$done = array_flip($done);

$applied = 0;
foreach ($files as $path) {
  $name = basename($path);
  if (isset($done[$name])) { echo "â€¢ Skipping $name (already applied)\n"; continue; }
  $sql = file_get_contents($path);
  try {
    $pdo->beginTransaction();
    $pdo->exec($sql);
    $pdo->prepare("INSERT INTO _migrations (filename) VALUES (?)")->execute([$name]);
    $pdo->commit();
    echo "âœ“ Applied $name\n";
    $applied++;
  } catch (PDOException $ex) {
    $pdo->rollBack();
    fwrite(STDERR, "âœ— Migration $name failed:\n   {$ex->getMessage()}\n");
    exit(1);
  }
}
if ($applied === 0) echo "â€¢ No new migrations to apply.\n";

// --- 4. Seed default admin user ----------------------------------------------
$count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($count === 0) {
  $hash = password_hash('admin123', PASSWORD_BCRYPT);
  $pdo->prepare("INSERT INTO users (username, password_hash, first_name, last_name, user_type)
                 VALUES (?, ?, ?, ?, ?)")
      ->execute(['admin', $hash, 'Taka', 'Admin', 'admin']);
  echo "âœ“ Seeded default admin â†’ username: admin, password: admin123\n";
} else {
  echo "â€¢ Users table already has $count row(s); skipping seed.\n";
}

echo "\nDone. Start the server with:\n   php -S localhost:9000 -t site\nand open http://127.0.0.1:9000/?page=login\n";

