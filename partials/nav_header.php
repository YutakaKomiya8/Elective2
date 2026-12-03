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
      <span class="nav-store-name"><?= e(brand_short()) ?></span>
      <span class="nav-store-caret">▾</span>
    </div>
    <div class="nav-avatar-wrap">
      <button type="button" class="nav-avatar" id="navAvatarBtn"
              aria-haspopup="menu" aria-expanded="false"
              title="<?= e(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))) ?>">
        <?= e(user_initials()) ?>
      </button>
      <div class="nav-avatar-menu" id="navAvatarMenu" role="menu" hidden>
        <div class="nav-avatar-head">
          <p class="nav-avatar-name"><?= e(trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''))) ?></p>
          <p class="nav-avatar-sub"><?= e($u['username'] ?? '') ?> · <?= e(role_label($u['user_type'] ?? '')) ?></p>
        </div>
        <?php if (can_access('user_account')): ?>
          <a role="menuitem" href="index.php?page=user_account" class="nav-avatar-item">◉ My Account</a>
        <?php endif; ?>
        <?php if (can_access('settings')): ?>
          <a role="menuitem" href="index.php?page=settings" class="nav-avatar-item">⚙ Settings</a>
        <?php endif; ?>
        <button type="button" role="menuitem" class="nav-avatar-item"
                data-kbd-shortcuts aria-haspopup="dialog">⌨ Keyboard shortcuts <span class="nav-kbd">?</span></button>
        <div class="nav-avatar-sep"></div>
        <button type="button" role="menuitem" class="nav-avatar-item nav-avatar-danger"
                data-confirm="End your session? You'll be returned to the login page."
                data-confirm-form="#form-logout">⇥ Log out</button>
      </div>
    </div>
  </div>
</header>
