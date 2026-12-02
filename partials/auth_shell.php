<?php
// Centered-card layout for /login (and any future unauthenticated pages).
// Pages set $PAGE_TITLE and $CONTENT, then include this file.
$PAGE_TITLE = $PAGE_TITLE ?? "Sign in";
$CONTENT    = $CONTENT    ?? '';
$flash      = read_flash();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($PAGE_TITLE) ?> · SE-RI'S Choice</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="auth-body">
  <div class="auth-wrap">
    <?= $CONTENT ?>
  </div>
  <?php require __DIR__ . '/toast.php'; ?>
</body>
</html>
