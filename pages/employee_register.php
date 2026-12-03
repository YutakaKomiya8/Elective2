<?php
// Phase 4 — Employee Registration (PDF page 4)
// Strict admin requirement: Save → DB + popbox "Employee saved successfully";
// Cancel → clear in-form state → empty form (no flash).

$PAGE_TITLE = 'Employee Registration';
$PAGE_KEY   = 'employee_register';

// --------------------------------------------------------------------------
// Selection lookups (used both on render + validation)
// --------------------------------------------------------------------------
$GENDERS          = ['Male', 'Female', 'Other'];
$NATIONALITIES    = ['Filipino', 'American', 'Chinese', 'Japanese', 'Korean', 'Indian', 'Other'];
$CIVIL_STATUSES   = ['Single', 'Married', 'Widowed', 'Separated'];
$QUALIFIED_DEPS   = ['S or ME1', 'S2 or ME2', 'S3 or ME3', 'ME4'];
$EMP_STATUSES     = ['Permanent', 'Contractual', 'Part Time', 'Resident', 'Probationary'];
$SOCIAL_MEDIA     = ['Facebook', 'Instagram', 'X', 'LinkedIn', 'TikTok', 'None'];
$COUNTRIES        = ['Philippines', 'United States', 'Japan', 'China', 'South Korea', 'Singapore', 'Other'];

$BLANK = [
  'employee_no' => '', 'first_name' => '', 'middle_name' => '', 'last_name' => '', 'suffix' => '',
  'date_of_birth' => '', 'gender' => '', 'nationality' => 'Filipino', 'civil_status' => '',
  'department' => '', 'designation' => '', 'qualified_dep_status' => '', 'employee_status' => '', 'paydate' => '',
  'contact_no' => '', 'email' => '', 'social_media' => '', 'social_media_id' => '',
  'address_line_1' => '', 'address_line_2' => '', 'city_municipality' => '', 'state_province' => '',
  'country' => 'Philippines', 'zip_code' => '', 'picture_path' => '',
];

$errors = [];
$form   = null;
$editingId = null;

// --------------------------------------------------------------------------
// Edit mode: ?edit=<id> loads the employee into the form
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['edit'])) {
  $editingId = (int)$_GET['edit'];
  $st = db()->prepare("SELECT * FROM employees WHERE id = ?");
  $st->execute([$editingId]);
  $row = $st->fetch();
  if (!$row) { flash('err', 'Employee not found.'); redirect('index.php?page=employee_report'); }
  $form = $BLANK;
  foreach ($BLANK as $k => $_) {
    $form[$k] = (string)($row[$k] ?? $BLANK[$k]);
  }
  $_SESSION['employee_editing_id'] = $editingId;
} elseif ($_SERVER['REQUEST_METHOD'] === 'GET') {
  // Any non-edit GET clears the edit state and primes the paydate default for new records.
  unset($_SESSION['employee_editing_id']);
  if ($form === null) {
    $form = $BLANK;
    $pd_pref = (string)get_setting('paydate_default', 'blank');
    if ($pd_pref === 'today')        $form['paydate'] = date('Y-m-d');
    elseif ($pd_pref === 'next_15')  $form['paydate'] = date('Y-m-15', strtotime((int)date('d') >= 15 ? 'first day of next month' : 'now'));
    elseif ($pd_pref === 'next_eom') $form['paydate'] = date('Y-m-t');
  }
}
$editingId = $editingId ?? ($_SESSION['employee_editing_id'] ?? null);

// --------------------------------------------------------------------------
// POST
// --------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  csrf_check();
  $action = (string)($_POST['action'] ?? '');

  // Cancel: clear in-form state. If we were editing, bounce back to the list; otherwise reset to blank form.
  if ($action === 'cancel') {
    $wasEditing = !empty($_SESSION['employee_editing_id']);
    unset($_SESSION['employee_editing_id']);
    redirect($wasEditing ? 'index.php?page=employee_report' : 'index.php?page=employee_register');
  }

  // Dummy fill — generate realistic random data and return the form prefilled
  if ($action === 'dummy') {
    $fn = dummy_pick(dummy_first_names());
    $mn = dummy_pick(dummy_last_names());
    $ln = dummy_pick(dummy_last_names());
    $form = $BLANK;
    $form['first_name']       = $fn;
    $form['middle_name']      = $mn;
    $form['last_name']        = $ln;
    $form['date_of_birth']    = date('Y-m-d', strtotime("-" . random_int(22, 55) . " years"));
    $form['gender']           = dummy_pick(['Male','Female']);
    $form['nationality']      = 'Filipino';
    $form['civil_status']     = dummy_pick(['Single','Married','Widowed','Separated']);
    $form['department']       = dummy_pick(dummy_departments());
    $form['designation']      = dummy_pick(dummy_designations());
    $form['qualified_dep_status'] = dummy_pick(['S or ME1','S2 or ME2','S3 or ME3','ME4']);
    $form['employee_status']  = dummy_pick(['Permanent','Contractual','Part Time','Resident']);
    $form['paydate']          = date('Y-m-d');
    $form['employee_no']      = dummy_unique_employee_no();
    $form['contact_no']       = dummy_phone();
    $form['email']            = strtolower(substr($fn, 0, 1) . $ln) . '@seri.ph';
    $form['social_media']     = dummy_pick(['Facebook','Instagram','LinkedIn','None']);
    $form['social_media_id']  = strtolower("$fn.$ln");
    $form['address_line_1']   = dummy_street();
    $form['city_municipality']= dummy_pick(dummy_cavite_cities());
    $form['state_province']   = 'Cavite';
    $form['country']          = 'Philippines';
    $form['zip_code']         = dummy_zip();
    // Re-render the form with the generated values (no DB write yet)
    flash('ok', 'Filled with dummy data — press Save to persist.');
    // fall through to render
  }

  if ($action === 'save') {
    $form = [];
    foreach ($BLANK as $k => $def) {
      $form[$k] = is_string($_POST[$k] ?? null) ? trim((string)$_POST[$k]) : $def;
    }

    // Validate
    if ($form['first_name']  === '') $errors['first_name']  = 'First name is required.';
    if ($form['last_name']   === '') $errors['last_name']   = 'Last name is required.';
    if ($form['employee_no'] === '') {
      $errors['employee_no'] = 'Employee number is required.';
    } elseif (!preg_match('/^[A-Za-z0-9]{1,20}$/', $form['employee_no'])) {
      $errors['employee_no'] = 'Employee number: letters and numbers only, max 20.';
    }
    if ($form['date_of_birth'] !== '') {
      $dob = DateTime::createFromFormat('Y-m-d', $form['date_of_birth']);
      if (!$dob)                                          $errors['date_of_birth'] = 'Invalid date.';
      elseif ($dob > new DateTime('tomorrow'))            $errors['date_of_birth'] = 'Date cannot be in the future.';
    }
    if ($form['paydate'] !== '') {
      $pd = DateTime::createFromFormat('Y-m-d', $form['paydate']);
      if (!$pd) $errors['paydate'] = 'Invalid paydate.';
    }
    if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
      $errors['email'] = 'Invalid email address.';
    }
    if ($form['gender']       !== '' && !in_array($form['gender'],       $GENDERS,        true)) $errors['gender']       = 'Pick a gender.';
    if ($form['nationality']  !== '' && !in_array($form['nationality'],  $NATIONALITIES,  true)) $errors['nationality']  = 'Pick a nationality.';
    if ($form['civil_status'] !== '' && !in_array($form['civil_status'], $CIVIL_STATUSES, true)) $errors['civil_status'] = 'Pick a civil status.';
    if ($form['qualified_dep_status'] !== '' && !in_array($form['qualified_dep_status'], $QUALIFIED_DEPS, true)) $errors['qualified_dep_status'] = 'Pick a status.';
    if ($form['social_media'] !== '' && !in_array($form['social_media'], $SOCIAL_MEDIA,   true)) $errors['social_media'] = 'Pick one.';
    if ($form['country']      !== '' && !in_array($form['country'],      $COUNTRIES,      true)) $errors['country']      = 'Pick a country.';

    // Photo upload (optional)
    $photoPath = null;
    if (!empty($_FILES['photo']['tmp_name']) && (int)$_FILES['photo']['error'] === UPLOAD_ERR_OK) {
      $mime = @mime_content_type($_FILES['photo']['tmp_name']) ?: '';
      $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
      if (!isset($allowed[$mime]))                      $errors['photo'] = 'Photo must be JPG, PNG, WEBP, or GIF.';
      elseif ((int)$_FILES['photo']['size'] > 5*1024*1024) $errors['photo'] = 'Photo must be under 5 MB.';
      else {
        $dir = __DIR__ . '/../uploads/employees';
        if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
          $errors['photo'] = 'Could not create upload directory.';
        } else {
          $safe = preg_replace('/[^A-Za-z0-9]/', '_', $form['employee_no'] ?: 'emp');
          $fname = $safe . '_' . time() . '.' . $allowed[$mime];
          $dest  = $dir . '/' . $fname;
          if (!@move_uploaded_file($_FILES['photo']['tmp_name'], $dest)) {
            $errors['photo'] = 'Failed to save uploaded photo.';
          } else {
            $photoPath = 'uploads/employees/' . $fname;
          }
        }
      }
    } elseif (!empty($_FILES['photo']['error']) && (int)$_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
      $errors['photo'] = 'Upload failed (error code ' . (int)$_FILES['photo']['error'] . ').';
    }

    if (!$errors) {
      try {
        $cols = [
          'employee_no','first_name','middle_name','last_name','suffix',
          'date_of_birth','gender','nationality','civil_status',
          'department','designation','qualified_dep_status','employee_status','paydate',
          'contact_no','email','social_media','social_media_id',
          'address_line_1','address_line_2','city_municipality','state_province','country','zip_code',
          'picture_path','photo_upload',
        ];

        $editing = (int)($_SESSION['employee_editing_id'] ?? 0);
        $vals = [];
        foreach ($cols as $c) {
          if ($c === 'photo_upload') { $vals[] = $photoPath; continue; }
          $v = $form[$c] ?? null;
          $vals[] = ($v === '' ? null : $v);
        }

        if ($editing > 0) {
          // UPDATE existing employee. If no new photo was uploaded, don't overwrite with NULL.
          if ($photoPath === null) {
            array_pop($vals);  // remove the trailing photo_upload=null
            array_pop($cols);
          }
          $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
          $vals[] = $editing;
          db()->prepare("UPDATE employees SET $set, updated_at = NOW() WHERE id = ?")->execute($vals);
          audit('UPDATE', 'employees', $form['employee_no'], "Updated employee {$form['first_name']} {$form['last_name']} ({$form['employee_no']})");
          unset($_SESSION['employee_editing_id']);
          popbox('Employee updated successfully');
          redirect('index.php?page=employee_report');
        } else {
          $placeholders = implode(',', array_fill(0, count($cols), '?'));
          $sql = "INSERT INTO employees (" . implode(',', $cols) . ") VALUES ($placeholders)";
          db()->prepare($sql)->execute($vals);
          audit('INSERT', 'employees', $form['employee_no'], "Registered employee {$form['first_name']} {$form['last_name']} ({$form['employee_no']})");
          popbox('Employee saved successfully');
          redirect('index.php?page=employee_register');
        }
      } catch (PDOException $e) {
        if ((int)$e->getCode() === 23505) {
          $errors['employee_no'] = "Employee number '{$form['employee_no']}' already exists.";
        } else {
          flash('err', 'Save failed: ' . $e->getMessage());
        }
      }
    }
  }
}

if ($form === null) $form = $BLANK;

// Tiny helper to render a <select> with all options
$opt = function (string $name, array $options, string $current, bool $withBlank = true) {
  $h = '';
  if ($withBlank) {
    $sel = $current === '' ? ' selected' : '';
    $h .= "<option value=\"\"$sel>-- select one --</option>";
  }
  foreach ($options as $v) {
    $sel = $current === $v ? ' selected' : '';
    $h .= '<option value="' . e($v) . "\"$sel>" . e($v) . '</option>';
  }
  return $h;
};

ob_start(); ?>

<?php $is_editing = !empty($_SESSION['employee_editing_id']); ?>
<div class="page-head">
  <p class="eyebrow-brand">Human Resources</p>
  <h1 class="page-h1"><?= $is_editing ? 'Edit Employee' : 'Employee Registration' ?></h1>
  <p class="page-sub">
    <?= $is_editing
        ? 'Change any fields, then press Update to persist. Cancel returns you to the employee list without saving.'
        : 'Register a new employee. Save writes the record and confirms with a popbox; Cancel discards without touching the database.' ?>
  </p>
</div>

<form method="POST" action="index.php?page=employee_register" enctype="multipart/form-data" class="employee-form" novalidate>
  <?= csrf_field() ?>

  <h2 class="form-page-title"><?= $is_editing ? 'EDIT EMPLOYEE INFORMATION' : "SE-RI'S EMPLOYEE PERSONAL INFORMATION" ?></h2>

  <!-- Identity + Photo -->
  <section class="form-section">
    <div class="photo-row">
      <div class="photo-upload">
        <?php $existingPhoto = $is_editing && !empty($form['photo_upload']) ? $form['photo_upload'] : null; ?>
        <div class="photo-preview<?= $existingPhoto ? ' has-image' : '' ?>" id="photoPreview" aria-hidden="true">
          <?php if ($existingPhoto): ?>
            <img src="<?= e($existingPhoto) ?>" alt="Employee photo">
          <?php else: ?>
            <span class="photo-placeholder">No photo selected</span>
          <?php endif; ?>
        </div>
        <label class="photo-choose">
          <input type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif" id="photoInput">
          <span id="photoChooseLabel">Choose Photo</span>
        </label>
        <button type="button" id="photoClear" class="btn-link" hidden>Remove photo</button>
        <?php if (!empty($errors['photo'])): ?><span class="field-err"><?= e($errors['photo']) ?></span><?php endif; ?>
      </div>

      <div class="form-grid form-grid-4">
        <label class="field"><span class="field-label">First Name <span class="req">*</span></span>
          <input type="text" name="first_name" value="<?= e($form['first_name']) ?>" maxlength="80" required>
          <?php if (!empty($errors['first_name'])): ?><span class="field-err"><?= e($errors['first_name']) ?></span><?php endif; ?>
        </label>
        <label class="field"><span class="field-label">Middle Name</span>
          <input type="text" name="middle_name" value="<?= e($form['middle_name']) ?>" maxlength="80">
        </label>
        <label class="field"><span class="field-label">Last Name <span class="req">*</span></span>
          <input type="text" name="last_name" value="<?= e($form['last_name']) ?>" maxlength="80" required>
          <?php if (!empty($errors['last_name'])): ?><span class="field-err"><?= e($errors['last_name']) ?></span><?php endif; ?>
        </label>
        <label class="field field-narrow"><span class="field-label">Suffix</span>
          <input type="text" name="suffix" value="<?= e($form['suffix']) ?>" maxlength="10" placeholder="Jr., III, …">
        </label>

        <label class="field"><span class="field-label">Date of Birth</span>
          <input type="date" name="date_of_birth" value="<?= e($form['date_of_birth']) ?>">
          <?php if (!empty($errors['date_of_birth'])): ?><span class="field-err"><?= e($errors['date_of_birth']) ?></span><?php endif; ?>
        </label>
        <label class="field"><span class="field-label">Gender</span>
          <select name="gender"><?= $opt('gender', $GENDERS, $form['gender']) ?></select>
          <?php if (!empty($errors['gender'])): ?><span class="field-err"><?= e($errors['gender']) ?></span><?php endif; ?>
        </label>
        <label class="field"><span class="field-label">Nationality</span>
          <select name="nationality"><?= $opt('nationality', $NATIONALITIES, $form['nationality'], false) ?></select>
          <?php if (!empty($errors['nationality'])): ?><span class="field-err"><?= e($errors['nationality']) ?></span><?php endif; ?>
        </label>
        <label class="field"><span class="field-label">Civil Status</span>
          <select name="civil_status"><?= $opt('civil_status', $CIVIL_STATUSES, $form['civil_status']) ?></select>
          <?php if (!empty($errors['civil_status'])): ?><span class="field-err"><?= e($errors['civil_status']) ?></span><?php endif; ?>
        </label>
      </div>
    </div>
  </section>

  <!-- Job Info -->
  <section class="form-section">
    <div class="form-grid form-grid-4">
      <label class="field"><span class="field-label">Department</span>
        <input type="text" name="department" value="<?= e($form['department']) ?>" maxlength="80" placeholder="e.g. Computer Engineering">
      </label>
      <label class="field"><span class="field-label">Designation</span>
        <input type="text" name="designation" value="<?= e($form['designation']) ?>" maxlength="80" placeholder="e.g. Chairperson">
      </label>
      <label class="field"><span class="field-label">Qualified Dep. Status</span>
        <select name="qualified_dep_status"><?= $opt('qualified_dep_status', $QUALIFIED_DEPS, $form['qualified_dep_status']) ?></select>
        <?php if (!empty($errors['qualified_dep_status'])): ?><span class="field-err"><?= e($errors['qualified_dep_status']) ?></span><?php endif; ?>
      </label>
      <label class="field"><span class="field-label">Employee Status</span>
        <input type="text" name="employee_status" value="<?= e($form['employee_status']) ?>" maxlength="40" list="emp-statuses" placeholder="Permanent / Contractual / …">
        <datalist id="emp-statuses"><?php foreach ($EMP_STATUSES as $s) echo '<option value="'.e($s).'">'; ?></datalist>
      </label>

      <label class="field"><span class="field-label">Paydate</span>
        <input type="date" name="paydate" value="<?= e($form['paydate']) ?>">
        <?php if (!empty($errors['paydate'])): ?><span class="field-err"><?= e($errors['paydate']) ?></span><?php endif; ?>
      </label>
      <label class="field"><span class="field-label">Employee Number <span class="req">*</span></span>
        <input type="text" name="employee_no" value="<?= e($form['employee_no']) ?>" maxlength="20" placeholder="e.g. 10001000" required>
        <?php if (!empty($errors['employee_no'])): ?><span class="field-err"><?= e($errors['employee_no']) ?></span><?php endif; ?>
      </label>
    </div>
  </section>

  <!-- Contact Info -->
  <section class="form-section">
    <h3 class="form-section-title">Contact Info</h3>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">Contact No.</span>
        <input type="tel" name="contact_no" value="<?= e($form['contact_no']) ?>" maxlength="30" placeholder="+63 9XX XXX XXXX">
      </label>
      <label class="field"><span class="field-label">Email</span>
        <input type="email" name="email" value="<?= e($form['email']) ?>" maxlength="120" placeholder="name@example.com">
        <?php if (!empty($errors['email'])): ?><span class="field-err"><?= e($errors['email']) ?></span><?php endif; ?>
      </label>
      <label class="field"><span class="field-label">Other (Social Media)</span>
        <select name="social_media"><?= $opt('social_media', $SOCIAL_MEDIA, $form['social_media']) ?></select>
        <?php if (!empty($errors['social_media'])): ?><span class="field-err"><?= e($errors['social_media']) ?></span><?php endif; ?>
      </label>
      <label class="field"><span class="field-label">Social Media Account ID / No.</span>
        <input type="text" name="social_media_id" value="<?= e($form['social_media_id']) ?>" maxlength="80">
      </label>
    </div>
  </section>

  <!-- Address -->
  <section class="form-section">
    <h3 class="form-section-title">Address</h3>
    <div class="form-grid form-grid-1">
      <label class="field field-wide"><span class="field-label">Address Line 1</span>
        <input type="text" name="address_line_1" value="<?= e($form['address_line_1']) ?>" maxlength="160">
      </label>
      <label class="field field-wide"><span class="field-label">Address Line 2</span>
        <input type="text" name="address_line_2" value="<?= e($form['address_line_2']) ?>" maxlength="160">
      </label>
    </div>
    <div class="form-grid form-grid-2">
      <label class="field"><span class="field-label">City / Municipality</span>
        <input type="text" name="city_municipality" value="<?= e($form['city_municipality']) ?>" maxlength="80">
      </label>
      <label class="field"><span class="field-label">State / Province</span>
        <input type="text" name="state_province" value="<?= e($form['state_province']) ?>" maxlength="80">
      </label>
      <label class="field"><span class="field-label">Country</span>
        <select name="country"><?= $opt('country', $COUNTRIES, $form['country'], false) ?></select>
        <?php if (!empty($errors['country'])): ?><span class="field-err"><?= e($errors['country']) ?></span><?php endif; ?>
      </label>
      <label class="field"><span class="field-label">Zip Code</span>
        <input type="text" name="zip_code" value="<?= e($form['zip_code']) ?>" maxlength="20">
      </label>
    </div>
    <div class="form-grid form-grid-1">
      <label class="field field-wide"><span class="field-label">Picture Path</span>
        <input type="text" name="picture_path" value="<?= e($form['picture_path']) ?>" placeholder="Optional URL or filesystem path">
      </label>
    </div>
  </section>

  <div class="form-actions">
    <button type="submit" name="action" value="save"   class="btn blue"><?= $is_editing ? 'Update' : 'Save' ?></button>
    <button type="submit" name="action" value="cancel" class="btn-outline" formnovalidate>Cancel</button>
    <?php if ($is_editing): ?>
      <a class="btn-outline" href="index.php?page=employee_report">← Back to list</a>
    <?php endif; ?>
    <?php if (get_setting('show_dummy_buttons', '1') === '1' && !$is_editing): ?>
      <button type="submit" name="action" value="dummy" class="btn teal" formnovalidate>🎲 Fill with dummy data</button>
    <?php endif; ?>
  </div>
</form>

<script>
// Load the chosen image into the preview box and swap "Choose Photo" → "Change Photo".
(function(){
  var inp     = document.getElementById('photoInput');
  var preview = document.getElementById('photoPreview');
  var label   = document.getElementById('photoChooseLabel');
  var clear   = document.getElementById('photoClear');
  if (!inp || !preview || !label) return;

  function setPlaceholder(){
    preview.classList.remove('has-image');
    preview.innerHTML = '<span class="photo-placeholder">No photo selected</span>';
    label.textContent = 'Choose Photo';
    if (clear) clear.hidden = true;
  }
  function setImage(src){
    preview.classList.add('has-image');
    preview.innerHTML = '<img src="' + src + '" alt="Employee photo">';
    label.textContent = 'Change Photo';
    if (clear) clear.hidden = false;
  }

  inp.addEventListener('change', function(){
    var f = inp.files && inp.files[0];
    if (!f) { setPlaceholder(); return; }
    var reader = new FileReader();
    reader.onload = function(ev){ setImage(ev.target.result); };
    reader.readAsDataURL(f);
  });

  if (clear) clear.addEventListener('click', function(){
    inp.value = '';
    setPlaceholder();
  });
})();
</script>

<?php $CONTENT = ob_get_clean();
require __DIR__ . '/../layout.php';
