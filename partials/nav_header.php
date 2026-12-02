<?php $u = current_user(); $q_val = $_GET['q'] ?? ''; ?>
<header class="app-nav">
  <div class="nav-left">
    <button type="button" class="nav-menu-btn" aria-label="Toggle sidebar">‹</button>
    <form method="GET" action="index.php" class="nav-search" role="search" autocomplete="off">
      <input type="hidden" name="page" value="search">
      <span class="nav-search-icon">⌕</span>
      <input type="text" name="q" value="<?= e((string)$q_val) ?>"
             placeholder="Search products, employees, sale IDs…"
             aria-label="Search" id="globalSearch"
             aria-autocomplete="list" aria-controls="globalSearchMenu">
      <span class="nav-kbd">⏎</span>
      <div class="nav-search-menu" id="globalSearchMenu" hidden role="listbox" aria-label="Search suggestions"></div>
    </form>
  </div>
  <div class="nav-right">
    <div class="nav-store">
      <span class="nav-store-dot"></span>
      <span class="nav-store-name">SE-RI'S Store</span>
      <span class="nav-store-caret">▾</span>
    </div>
    <div class="nav-avatar" title="<?= e(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? '')) ?>">
      <?= e(user_initials()) ?>
    </div>
  </div>
</header>
