<?php
// Phase 8 — User Account (PDF page 6)
// Top: small list of all users with a Load button per row.
// Below: User Account Information form. Update (orange) · Delete (amber, with
// confirm modal) · Cancel (outline, reverts in-form edits by reloading the
// row from DB). Password+Confirm are re-hashed only when both are provided
// and match; left blank, the current hash is preserved.

$PAGE_TITLE = 'User Account';
$PAGE_KEY   = 'user_account';

$USER_TYPES    = ['admin' => 'Admin', 'cashier' => 'Cashier', 'hr' => 'HR', 'accountant' => 'Accountant'];
$USER_STATUSES = ['active' => 'Active', 'inactive' => 'Inactive'];

$fresh_draft = function (string $mode = 'idle'): array {
  return [
    'mode'        => $mode,              // idle | create | edit
    'editing_id'  => null,
    'first_name'  => '', 'middle_name' => '', 'last_name' => '', 'suffix' => '',
    'department'  => '', 'designation' => '',
    'username'    => '',
    'user_type'   => 'cashier',
    'user_status' => 'active',
    'employee_no' => '',
  ];
};
if (!isset($_SESSION['user_account_draft'])) $_SESSION['user_account_draft'] = $fresh_draft();

$load_user_into_draft = function (int $id) use ($fresh_draft): ?array {
  $st = db()->prepare("SELECT id, first_name, middle_name, last_name, suffix, department, designation,
                              username, user_type, user_status, employee_no
                       FROM users WHERE id = ?");
  $st->execute([$id]);
  $u = $st->fetch();
  if (!$u) return null;
  $d = $fresh_draft('edit');
  $d['editing_id']  = (int)$u['id'];
  $d['first_name']  = (string)$u['first_name'];
  $d['middle_name'] = (string)$u['middle_name'];
  $d['last_name']   = (string)$u['last_name'];
  $d['suffix']      = (string)$u['suffix'];
  $d['department']  = (string)$u['department'];
  $d['designation'] = (string)$u['designation'];
  $d['username']    = (string)$u['username'];
  $d['user_type']   = (string)$u['user_type'];
  $d['user_status'] = (string)$u['user_status'];
  $d['employee_no'] = (string)$u['employee_no'];
  return $d;
};

$errors = [];

// --------------------------------------------------------------------------
// POST
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');
  $me_id  = (int)(current_user()['id'] ?? 0);

  if ($action === 'load') {
    $id = (int)($_POST['id'] ?? 0);
    $d = $load_user_into_draft($id);
    if ($d) {
      $_SESSION['user_account_draft'] = $d;
      flash('ok', "Loaded user '{$d['username']}' for editing.");
    } else {
      flash('err', 'User not found.');
    }
    redirect('index.php?page=user_account');
  }

  if ($action === 'impersonate') {
    if (!is_admin() || is_impersonating()) {
      flash('err', 'Impersonation requires an admin session.');
      redirect('index.php?page=user_account');
    }
    $id = (int)($_POST['id'] ?? 0);
    $me = (int)current_user()['id'];
    if ($id === 0 || $id === $me) {
      flash('err', 'Pick another user to impersonate.');
      redirect('index.php?page=user_account');
    }
    $st = db()->prepare("SELECT id, username, user_type, user_status FROM users WHERE id = ?");
    $st->execute([$id]);
    $target = $st->fetch();
    if (!$target || $target['user_status'] !== 'active') {
      flash('err', 'Target user not found or inactive.');
      redirect('index.php?page=user_account');
    }
    // Audit BEFORE session swap so the actor is recorded as the admin, not the target.
    audit('IMPERSONATE', 'users', (string)$target['id'], "Admin began impersonating '{$target['username']}' ({$target['user_type']})");
    $_SESSION['impersonator_id'] = $me;
    $_SESSION['user_id']         = (int)$target['id'];
    flash('ok', "Now viewing as '{$target['username']}'. Press Stop impersonating in the orange banner to return.");
    // Redirect to the target role's first allowed page (clean session reset)
    redirect('index.php?page=' . first_allowed_page());
  }

  if ($action === 'reset_password') {
    if (!is_admin()) { flash('err', 'Only admins can reset passwords.'); redirect('index.php?page=user_account'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id === $me_id) { flash('err', "Reset your own password from your account form, not from the list."); redirect('index.php?page=user_account'); }
    $st = db()->prepare("SELECT id, username FROM users WHERE id = ?");
    $st->execute([$id]);
    $target = $st->fetch();
    if (!$target) { flash('err', 'User not found.'); redirect('index.php?page=user_account'); }
    $temp = 'Yubee' . random_int(1000, 9999);
    $hash = password_hash($temp, PASSWORD_BCRYPT);
    db()->prepare("UPDATE users SET password_hash = ?, must_change_password = TRUE WHERE id = ?")
       ->execute([$hash, $id]);
    audit('UPDATE', 'users', $target['username'], "Admin reset password for '{$target['username']}' (temp issued; must change at next login)");
    flash('ok', "Temp password for '{$target['username']}': {$temp} — share it securely. The user will be forced to change it at next login.");
    redirect('index.php?page=user_account');
  }

  if ($action === 'change_password') {
    // User flow: force new password after must_change_password = TRUE
    $me = current_user();
    $np = (string)($_POST['new_password'] ?? '');
    $cp = (string)($_POST['confirm_password'] ?? '');
    if (strlen($np) < 6)     { flash('err', 'Password must be at least 6 characters.'); redirect('index.php?page=user_account'); }
    if ($np !== $cp)          { flash('err', 'Password and confirmation do not match.'); redirect('index.php?page=user_account'); }
    $hash = password_hash($np, PASSWORD_BCRYPT);
    db()->prepare("UPDATE users SET password_hash = ?, must_change_password = FALSE WHERE id = ?")
       ->execute([$hash, (int)$me['id']]);
    audit('UPDATE', 'users', $me['username'], "User changed their password after admin-initiated reset.");
    flash('ok', 'Password changed. You can continue using the app.');
    redirect('index.php?page=dashboard');
  }

  if ($action === 'new') {
    $_SESSION['user_account_draft'] = $fresh_draft('create');
    flash('ok', 'Creating a new user account. Fill in the fields and press Save.');
    redirect('index.php?page=user_account#form');
  }

  if ($action === 'dummy') {
    // Only meaningful in create mode — switch into create if idle/edit
    $d = $fresh_draft('create');
    $fn = dummy_pick(dummy_first_names());
    $ln = dummy_pick(dummy_last_names());
    $d['first_name']  = $fn;
    $d['middle_name'] = dummy_pick(dummy_last_names());
    $d['last_name']   = $ln;
    $d['department']  = dummy_pick(dummy_departments());
    $d['designation'] = dummy_pick(dummy_designations());
    $d['username']    = dummy_unique_username($fn, $ln);
    $d['user_type']   = ['cashier','cashier','cashier','cashier','cashier','cashier','hr','hr','hr','admin'][array_rand(['a','b','c','d','e','f','g','h','i','j'])];
    $d['user_status'] = 'active';
    $d['employee_no'] = '';
    $_SESSION['user_account_draft'] = $d;
    // Dummy password — flash it so the admin can copy before Save (hashing destroys the plaintext)
    $pw = 'Password' . random_int(1000, 9999);
    $_SESSION['user_account_dummy_pw'] = $pw;
    flash('ok', "Dummy password: {$pw} — copy it now before pressing Save (it will be hashed).");
    redirect('index.php?page=user_account#form');
  }

  if ($action === 'create') {
    $d = $fresh_draft('create');
    foreach (['first_name','middle_name','last_name','suffix','department','designation','username','employee_no','user_type','user_status'] as $k) {
      if (array_key_exists($k, $_POST)) $d[$k] = trim((string)$_POST[$k]);
    }

    if ($d['first_name'] === '') $errors['first_name'] = 'First name is required.';
    if ($d['last_name']  === '') $errors['last_name']  = 'Last name is required.';
    if ($d['username']   === '' || !preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $d['username'])) {
      $errors['username'] = 'Username is required (3–40 chars: letters, numbers, ._-).';
    }
    if (!isset($USER_TYPES[$d['user_type']]))      $errors['user_type']   = 'Pick a user type.';
    if (!isset($USER_STATUSES[$d['user_status']])) $errors['user_status'] = 'Pick a user status.';

    $pw  = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password_confirm'] ?? '');
    if ($pw === '' || $pw2 === '') {
      $errors['password'] = 'Password is required when creating a new account.';
    } elseif ($pw !== $pw2) {
      $errors['password_confirm'] = 'Passwords do not match.';
    } elseif (strlen($pw) < 6) {
      $errors['password'] = 'Password must be at least 6 characters.';
    }

    // Optional: if an employee_no is given, verify it exists in employees so the
    // account is linked to a real employee record.
    if ($d['employee_no'] !== '') {
      $st = db()->prepare("SELECT 1 FROM employees WHERE employee_no = ?");
      $st->execute([$d['employee_no']]);
      if (!$st->fetchColumn()) {
        $errors['employee_no'] = "No employee found with number '{$d['employee_no']}'. Leave blank or register the employee first.";
      }
    }

    if ($errors) {
      $_SESSION['user_account_draft']  = $d;
      $_SESSION['user_account_errors'] = $errors;
      flash('err', 'Please fix the highlighted errors.');
    } else {
      try {
        $hash = password_hash($pw, PASSWORD_BCRYPT);
        db()->prepare("INSERT INTO users (
            employee_no, username, password_hash,
            first_name, middle_name, last_name, suffix,
            department, designation, user_type, user_status
          ) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
          ->execute([
            $d['employee_no'] ?: null, $d['username'], $hash,
            $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['suffix'] ?: null,
            $d['department'] ?: null, $d['designation'] ?: null,
            $d['user_type'], $d['user_status'],
          ]);
        // Load the newly created user back into the draft so admin can continue editing
        $newId = (int)db()->lastInsertId('users_id_seq');
        $_SESSION['user_account_draft'] = $load_user_into_draft($newId) ?? $fresh_draft();
        audit('INSERT', 'users', (string)$newId, "Created user '{$d['username']}' ({$d['user_type']})");
        popbox("User account '{$d['username']}' created successfully");
      } catch (PDOException $e) {
        if ((int)$e->getCode() === 23505) {
          $errors['username'] = "Username '{$d['username']}' is already taken.";
          $_SESSION['user_account_draft']  = $d;
          $_SESSION['user_account_errors'] = $errors;
          flash('err', 'Please fix the highlighted errors.');
        } else {
          flash('err', 'Create failed: ' . $e->getMessage());
        }
      }
    }
    redirect('index.php?page=user_account' . ($errors ? '#form' : ''));
  }

  if ($action === 'cancel') {
    $cur = $_SESSION['user_account_draft'];
    if (!empty($cur['editing_id'])) {
      // Was editing → re-load from DB to discard in-form edits
      $d = $load_user_into_draft((int)$cur['editing_id']);
      if ($d) $_SESSION['user_account_draft'] = $d;
    } else {
      // Was creating or idle → clear to idle
      $_SESSION['user_account_draft'] = $fresh_draft('idle');
    }
    // No flash — Cancel is silent per the master prompt's UX contract
    redirect('index.php?page=user_account');
  }

  if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? ($_SESSION['user_account_draft']['editing_id'] ?? 0));
    if ($id === 0) {
      flash('err', 'Nothing to delete.');
    } elseif ($id === $me_id) {
      flash('err', 'You cannot delete the account you are logged in with.');
    } else {
      try {
        db()->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        $_SESSION['user_account_draft'] = $fresh_draft();
        audit('DELETE', 'users', (string)$id, "Deleted user id=$id");
        flash('ok', "User deleted.");
      } catch (PDOException $e) {
        // Foreign-key violation (e.g. referenced by transactions.cashier_id) → soft-deactivate
        if ((int)$e->getCode() === 23503) {
          db()->prepare("UPDATE users SET user_status = 'inactive' WHERE id = ?")->execute([$id]);
          audit('UPDATE', 'users', (string)$id, "Soft-deactivated user id=$id (has saved transactions)");
          flash('ok', "User has saved transactions; marked Inactive instead of deleting.");
        } else {
          flash('err', 'Delete failed: ' . $e->getMessage());
        }
      }
    }
    redirect('index.php?page=user_account');
  }

  if ($action === 'update') {
    // Absorb form values into draft
    $d = $_SESSION['user_account_draft'];
    foreach (['first_name','middle_name','last_name','suffix','department','designation','username','employee_no','user_type','user_status'] as $k) {
      if (array_key_exists($k, $_POST)) $d[$k] = trim((string)$_POST[$k]);
    }

    // Validate
    if (empty($d['editing_id'])) {
      $errors['general'] = 'Load a user from the list before updating.';
    }
    if ($d['first_name'] === '') $errors['first_name'] = 'First name is required.';
    if ($d['last_name']  === '') $errors['last_name']  = 'Last name is required.';
    if ($d['username']   === '' || !preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $d['username'])) {
      $errors['username'] = 'Username is required (3–40 chars: letters, numbers, ._-).';
    }
    if (!isset($USER_TYPES[$d['user_type']]))     $errors['user_type']   = 'Pick a user type.';
    if (!isset($USER_STATUSES[$d['user_status']])) $errors['user_status'] = 'Pick a user status.';

    // Password rules: both empty → keep; both filled and matching → re-hash; else error.
    $pw  = (string)($_POST['password'] ?? '');
    $pw2 = (string)($_POST['password_confirm'] ?? '');
    $rehash = null;
    if ($pw !== '' || $pw2 !== '') {
      if ($pw === '' || $pw2 === '') {
        $errors['password'] = 'Enter the new password in both fields to change it.';
      } elseif ($pw !== $pw2) {
        $errors['password_confirm'] = 'Passwords do not match.';
      } elseif (strlen($pw) < 6) {
        $errors['password'] = 'New password must be at least 6 characters.';
      } else {
        $rehash = password_hash($pw, PASSWORD_BCRYPT);
      }
    }

    // Self-demote / self-deactivate safeguard
    if (empty($errors) && $d['editing_id'] === $me_id) {
      if ($d['user_type'] !== 'admin' || $d['user_status'] !== 'active') {
        $errors['general'] = 'You cannot demote or deactivate the account you are logged in with.';
      }
    }

    if ($errors) {
      $_SESSION['user_account_draft']  = $d;
      $_SESSION['user_account_errors'] = $errors;
      flash('err', 'Please fix the highlighted errors.');
    } else {
      try {
        if ($rehash !== null) {
          db()->prepare("UPDATE users SET
              first_name=?, middle_name=?, last_name=?, suffix=?, department=?, designation=?,
              username=?, user_type=?, user_status=?, employee_no=?, password_hash=?, updated_at=NOW()
              WHERE id=?")
            ->execute([
              $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['suffix'] ?: null,
              $d['department'] ?: null, $d['designation'] ?: null,
              $d['username'], $d['user_type'], $d['user_status'], $d['employee_no'] ?: null,
              $rehash, (int)$d['editing_id'],
            ]);
        } else {
          db()->prepare("UPDATE users SET
              first_name=?, middle_name=?, last_name=?, suffix=?, department=?, designation=?,
              username=?, user_type=?, user_status=?, employee_no=?, updated_at=NOW()
              WHERE id=?")
            ->execute([
              $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['suffix'] ?: null,
              $d['department'] ?: null, $d['designation'] ?: null,
              $d['username'], $d['user_type'], $d['user_status'], $d['employee_no'] ?: null,
              (int)$d['editing_id'],
            ]);
        }
        $_SESSION['user_account_draft'] = $load_user_into_draft((int)$d['editing_id']) ?? $d;
        audit('UPDATE', 'users', (string)$d['editing_id'], "Updated user '{$d['username']}' ({$d['user_type']})" . ($rehash ? ' · password changed' : ''));
        flash('ok', 'User account updated.');
      } catch (PDOException $e) {
        if ((int)$e->getCode() === 23505) {
          $errors['username'] = "Username '{$d['username']}' is already taken.";
          $_SESSION['user_account_draft']  = $d;
          $_SESSION['user_account_errors'] = $errors;
          flash('err', 'Please fix the highlighted errors.');
        } else {
          flash('err', 'Update failed: ' . $e->getMessage());
        }
      }
    }
    redirect('index.php?page=user_account' . ($errors ? '#form' : ''));
  }
}

// --------------------------------------------------------------------------
// Render
// --------------------------------------------------------------------------
$d      = $_SESSION['user_account_draft'];
$errors = $_SESSION['user_account_errors'] ?? [];
unset($_SESSION['user_account_errors']);
$users = db()->query("SELECT id, employee_no, first_name, last_name, username, user_type, user_status
                      FROM users ORDER BY user_status, last_name, first_name")->fetchAll();
$me_id = (int)(current_user()['id'] ?? 0);

ob_start(); ?>

<div class="page-head page-head-row">
  <div>
    <p class="eyebrow-brand">Administration</p>
    <h1 class="page-h1">User Account</h1>
    <p class="page-sub">Load a user to edit, or press <strong>New</strong> to create an account for an employee.</p>
  </div>
  <div class="page-head-actions">
    <form method="POST" action="index.php?page=user_account">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="new">
      <button type="submit" class="btn amber">＋ New Account</button>
    </form>
  </div>
</div>

<!-- ============ USER LIST ============ -->
<div class="data-table-wrap" style="margin-bottom: var(--sp-7);">
  <table class="data-table">
    <thead>
      <tr>
        <th>Employee No.</th>
        <th>Full Name</th>
        <th>Username</th>
        <th>User Type</th>
        <th>Status</th>
        <th class="actions">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): $is_editing = ((int)$d['editing_id'] === (int)$u['id']); ?>
        <tr<?= $is_editing ? ' class="row-active"' : '' ?>>
          <td class="mono"><?= e((string)$u['employee_no']) ?: '—' ?></td>
          <td class="strong">
            <?= e(trim("{$u['first_name']} {$u['last_name']}")) ?>
            <?php if ((int)$u['id'] === $me_id): ?> <span class="badge badge-muted">you</span><?php endif; ?>
            <?php if (empty($u['employee_no'])): ?> <span class="badge badge-warning" title="This account is not linked to an employee record">no employee link</span><?php endif; ?>
          </td>
          <td class="mono"><?= e($u['username']) ?></td>
          <td><?= e($USER_TYPES[$u['user_type']] ?? $u['user_type']) ?></td>
          <td>
            <?php if ($u['user_status'] === 'active'): ?><span class="badge badge-success">Active</span>
            <?php else: ?><span class="badge badge-muted">Inactive</span><?php endif; ?>
          </td>
          <td class="actions">
            <form method="POST" action="index.php?page=user_account" style="display:inline-block; margin-right: 4px;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="load">
              <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button type="submit" class="btn-outline" style="height:30px; padding: 0 var(--sp-4); font-size: 12px;">Load</button>
            </form>
            <?php if ((int)$u['id'] !== $me_id && $u['user_status'] === 'active'): ?>
              <form method="POST" action="index.php?page=user_account" style="display:inline-block">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="impersonate">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button type="submit" class="btn teal" style="height:30px; padding: 0 var(--sp-4); font-size: 12px;"
                        title="Log in as this user to see what they see">👁 Impersonate</button>
              </form>
            <?php endif; ?>
            <?php if (is_admin() && (int)$u['id'] !== $me_id): ?>
              <form id="form-reset-<?= (int)$u['id'] ?>" method="POST" action="index.php?page=user_account" style="display:inline-block">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button type="button" class="btn-outline" style="height:30px; padding: 0 var(--sp-4); font-size: 12px;"
                        data-confirm="Reset password for '<?= e($u['username']) ?>'? A temporary password will be generated and shown once — share it securely. The user will be forced to change it at next login."
                        data-confirm-form="#form-reset-<?= (int)$u['id'] ?>"
                        title="Generate a temporary password">🔑 Reset</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- ============ USER ACCOUNT INFORMATION FORM ============ -->
<?php $is_create = ($d['mode'] === 'create'); ?>
<form id="form" method="POST" action="index.php?page=user_account" class="user-account-form multi-form" autocomplete="off" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $is_create ? 'create' : 'update' ?>">

  <section class="form-section">
    <h2 class="form-page-title" style="text-align:left; border-bottom: none; padding-bottom: 0; margin-bottom: var(--sp-6);">
      <?= $is_create ? 'Create User Account' : 'User Account Information' ?>
    </h2>

    <?php if (!empty($errors['general'])): ?>
      <div class="auth-error" style="margin-bottom: var(--sp-5);"><?= e($errors['general']) ?></div>
    <?php endif; ?>

    <?php
      // Photo preview: when the draft is linked to an employee record, show that
      // employee's uploaded photo. Falls back to the admin's initials.
      $preview_photo = null;
      if (!empty($d['employee_no'])) {
        $ph = db()->prepare("SELECT photo_upload FROM employees WHERE employee_no = ? LIMIT 1");
        $ph->execute([$d['employee_no']]);
        $pp = $ph->fetchColumn();
        if ($pp && is_string($pp)) $preview_photo = $pp;
      }
    ?>
    <div class="user-account-row">
      <div class="user-account-photo<?= $preview_photo ? ' has-image' : '' ?>" aria-hidden="true">
        <?php if ($preview_photo): ?>
          <img src="<?= e($preview_photo) ?>" alt="">
        <?php else: ?>
          <span><?= e(strtoupper(substr($d['first_name'] ?: '?', 0, 1) . substr($d['last_name'] ?: '', 0, 1))) ?></span>
        <?php endif; ?>
      </div>

      <div class="user-account-fields">
        <div class="form-grid form-grid-4">
          <label class="field"><span class="field-label">First Name <span class="req">*</span></span>
            <input type="text" name="first_name" value="<?= e($d['first_name']) ?>" maxlength="80" required>
            <?php if (!empty($errors['first_name'])): ?><span class="field-err"><?= e($errors['first_name']) ?></span><?php endif; ?>
          </label>
          <label class="field"><span class="field-label">Middle Name</span>
            <input type="text" name="middle_name" value="<?= e($d['middle_name']) ?>" maxlength="80">
          </label>
          <label class="field"><span class="field-label">Last Name <span class="req">*</span></span>
            <input type="text" name="last_name" value="<?= e($d['last_name']) ?>" maxlength="80" required>
            <?php if (!empty($errors['last_name'])): ?><span class="field-err"><?= e($errors['last_name']) ?></span><?php endif; ?>
          </label>
          <label class="field field-narrow"><span class="field-label">Suffix</span>
            <input type="text" name="suffix" value="<?= e($d['suffix']) ?>" maxlength="10">
          </label>
        </div>

        <div class="form-grid form-grid-4">
          <label class="field"><span class="field-label">Department</span>
            <input type="text" name="department" value="<?= e($d['department']) ?>" maxlength="80">
          </label>
          <label class="field"><span class="field-label">Designation</span>
            <input type="text" name="designation" value="<?= e($d['designation']) ?>" maxlength="80">
          </label>
          <label class="field"><span class="field-label">Username <span class="req">*</span></span>
            <input type="text" name="username" value="<?= e($d['username']) ?>" maxlength="40" required>
            <?php if (!empty($errors['username'])): ?><span class="field-err"><?= e($errors['username']) ?></span><?php endif; ?>
          </label>
          <label class="field"><span class="field-label">Password <?php if ($is_create): ?><span class="req">*</span><?php endif; ?></span>
            <input type="password" name="password" value="" placeholder="••••••" autocomplete="new-password">
            <span class="field-hint"><?= $is_create ? 'Required. At least 6 characters.' : 'Leave blank to keep the current password.' ?></span>
            <?php if (!empty($errors['password'])): ?><span class="field-err"><?= e($errors['password']) ?></span><?php endif; ?>
          </label>
        </div>

        <div class="form-grid form-grid-4">
          <label class="field"><span class="field-label">Confirm Password</span>
            <input type="password" name="password_confirm" value="" placeholder="••••••" autocomplete="new-password">
            <?php if (!empty($errors['password_confirm'])): ?><span class="field-err"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
          </label>
          <label class="field"><span class="field-label">User Type <span class="req">*</span></span>
            <select name="user_type">
              <?php foreach ($USER_TYPES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $d['user_type'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['user_type'])): ?><span class="field-err"><?= e($errors['user_type']) ?></span><?php endif; ?>
          </label>
          <label class="field"><span class="field-label">User Status <span class="req">*</span></span>
            <select name="user_status">
              <?php foreach ($USER_STATUSES as $k => $lbl): ?>
                <option value="<?= e($k) ?>" <?= $d['user_status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['user_status'])): ?><span class="field-err"><?= e($errors['user_status']) ?></span><?php endif; ?>
          </label>
          <div class="field autosuggest">
            <span class="field-label">Employee Link</span>
            <div class="autosuggest-wrap">
              <input type="text" name="employee_no" id="emp-picker" value="<?= e($d['employee_no']) ?>"
                     placeholder="Type a name or employee no. — or leave blank"
                     autocomplete="off" maxlength="40"
                     data-autosuggest="employees"
                     data-fill-targets="first_name,middle_name,last_name,suffix,department,designation">
              <div class="autosuggest-menu" id="emp-picker-menu" hidden></div>
            </div>
            <span class="field-hint">Register the employee in HR first, then type their name here to link. Leave blank for a service / admin account.</span>
            <?php if (!empty($errors['employee_no'])): ?><span class="field-err"><?= e($errors['employee_no']) ?></span><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="form-actions">
    <?php if ($is_create): ?>
      <button type="submit" name="action" value="create" class="btn blue">Save New Account</button>
    <?php else: ?>
      <button type="submit" name="action" value="update" class="btn blue" <?= empty($d['editing_id']) ? 'disabled title="Load a user first, or press + New Account"' : '' ?>>Update</button>
    <?php endif; ?>
    <button type="button" class="btn amber"
            <?= ($is_create || empty($d['editing_id'])) ? 'disabled title="Load a user first"' : '' ?>
            data-confirm="Delete user '<?= e($d['username']) ?>'? This cannot be undone (unless they have saved transactions, in which case they will be marked Inactive)."
            data-confirm-form="#form-delete-user">Delete</button>
    <button type="submit" name="action" value="cancel" class="btn-outline" formnovalidate>Cancel</button>
    <?php if (get_setting('show_dummy_buttons', '1') === '1'): ?>
      <button type="submit" name="action" value="dummy" class="btn teal" formnovalidate title="Switches to Create mode and prefills random name + username + password">🎲 Fill with dummy data</button>
    <?php endif; ?>
  </div>

  <?php if ($d['editing_id']): ?>
    <p class="muted" style="margin-top: var(--sp-5);">
      Editing user #<?= (int)$d['editing_id'] ?>.
      <?php if ((int)$d['editing_id'] === $me_id): ?>
        <strong>You are editing your own account</strong> — delete, deactivate, and demote are disabled to keep you logged in.
      <?php endif; ?>
    </p>
  <?php elseif ($is_create): ?>
    <p class="muted" style="margin-top: var(--sp-5);">Creating a new account. All starred fields are required.</p>
  <?php else: ?>
    <p class="muted" style="margin-top: var(--sp-5);">No user loaded. Press <strong>Load</strong> next to a row above, or <strong>＋ New Account</strong> to create one.</p>
  <?php endif; ?>
</form>

<form id="form-delete-user" method="POST" action="index.php?page=user_account" style="display:none">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="id" value="<?= (int)($d['editing_id'] ?? 0) ?>">
</form>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
