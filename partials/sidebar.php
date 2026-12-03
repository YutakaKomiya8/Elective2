<?php
// Sidebar — matches the Figma Sidebar component (light theme, orange active pill).
// Active state is driven by $PAGE_KEY from the page file.

$NAV = [
  ['section' => 'Main',             'items' => [
    ['key' => 'dashboard',          'label' => 'Dashboard',            'icon' => '⌂'],
  ]],
  ['section' => 'Point of Sale',    'items' => [
    ['key' => 'pos',                'label' => 'POS Terminal',         'icon' => '▦'],
    ['key' => 'products',           'label' => 'Products',             'icon' => '⊞'],
    ['key' => 'sales_report',       'label' => 'POS Sales Report',     'icon' => '⇡'],
  ]],
  ['section' => 'Human Resources',  'items' => [
    ['key' => 'employee_register',  'label' => 'Employee Registration','icon' => '◐'],
    ['key' => 'employee_report',    'label' => 'Employee Report',      'icon' => '☰'],
  ]],
  ['section' => 'Payroll',          'items' => [
    ['key' => 'payroll',            'label' => 'Payroll',              'icon' => '₱'],
    ['key' => 'payroll_bulk',       'label' => 'Bulk Payroll Run',     'icon' => '⇶'],
    ['key' => 'payroll_report',     'label' => 'Payroll Report',       'icon' => '☰'],
  ]],
  ['section' => 'Administration',   'items' => array_filter([
    ['key' => 'user_account',       'label' => 'User Account',         'icon' => '◉'],
    is_admin() ? ['key' => 'settings',    'label' => 'Settings',           'icon' => '⚙'] : null,
    is_admin() ? ['key' => 'role_access', 'label' => 'Role Access',        'icon' => '⎒'] : null,
    is_admin() ? ['key' => 'audit_log',   'label' => 'Audit Log',          'icon' => '⎙'] : null,
    is_admin() ? ['key' => 'backup',      'label' => 'Backup &amp; Restore','icon' => '⇅'] : null,
  ])],
  ['section' => 'Session',          'items' => [
    ['key' => 'logout',             'label' => 'Logout',               'icon' => '⇥'],
  ]],
];
?>
<aside class="app-sidebar">
  <div class="sidebar-brand">
    <div class="sidebar-brand-mark">
      <?php if (stripos(brand_name(), 'yubee') !== false): ?>
        <img src="assets/img/yubee-logo.svg" alt="<?= e(brand_short()) ?> logo" width="36" height="36">
      <?php else: ?>
        <?= e(brand_initial()) ?>
      <?php endif; ?>
    </div>
    <div class="sidebar-brand-text">
      <div class="sidebar-brand-name"><?= e(brand_short()) ?></div>
      <div class="sidebar-brand-sub"><?= e(trim(preg_replace('/^' . preg_quote(brand_short(), '/') . '\s*/', '', brand_name())) ?: 'Business Suite') ?></div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <?php foreach ($NAV as $group):
      // Filter out items the user's role can't access. If every item is filtered,
      // skip the section header too so empty sections don't appear.
      $visible = array_values(array_filter($group['items'], function ($it) {
        return $it && can_access($it['key']);
      }));
      if (empty($visible)) continue; ?>
      <div class="nav-section"><?= e($group['section']) ?></div>
      <?php foreach ($visible as $it): $active = ($PAGE_KEY ?? '') === $it['key']; ?>
        <?php if ($it['key'] === 'logout'): ?>
          <button type="button" class="nav-item nav-item-button"
                  data-confirm="End your session? You'll be returned to the login page."
                  data-confirm-form="#form-logout">
            <span class="nav-icon"><?= e($it['icon']) ?></span>
            <span class="nav-label"><?= e($it['label']) ?></span>
          </button>
        <?php else: ?>
          <a class="nav-item<?= $active ? ' active' : '' ?>" href="index.php?page=<?= e($it['key']) ?>">
            <span class="nav-icon"><?= e($it['icon']) ?></span>
            <span class="nav-label"><?= e($it['label']) ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    <?php endforeach; ?>
  </nav>
</aside>
