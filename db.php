<?php
// PDO factory — returns a singleton Postgres connection using credentials from config.php.

function db(): PDO {
  static $pdo = null;
  if ($pdo instanceof PDO) return $pdo;
  $cfg = require __DIR__ . '/config.php';
  $d = $cfg['db'];
  $dsn = "pgsql:host={$d['host']};port={$d['port']};dbname={$d['name']}";
  $pdo = new PDO($dsn, $d['user'], $d['pass'], [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
  ]);
  return $pdo;
}
