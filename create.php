<?php
// users/create.php - Admin: Add New User (Faculty or Student)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_check.php';

if (session_status() === PHP_SESSION_NONE) session_start();
require_login();
require_role('admin');

$db = getDB();
$errors = [];
$success = '';

// Pre-select role from URL query param (?role=faculty or ?role=student)
$preselect_role = in_array($_GET['role'] ?? '', ['faculty', 'student']) ? $_GET['role'] : 'student';
$form_data = ['role' => $preselect_role];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Common Fields ---
    $name        = trim($_POST['name'] ?? '');
    $email       = trim($_POST['email'] ?? '');
    $phone       = trim($_POST['phone'] ?? '');
    $role        = trim($_POST['role'] ?? '');
    $dept_id     = intval($_POST['department_id'] ?? 0);
    $password    = trim($_POST['password'] ?? '');
    $conf_pass   = trim($_POST['confirm_password'] ?? '');
    $use_zprn_as_password = empty($password); // If no password set, ZPRN will be used

    $form_data = $_POST;

    // --- Validation ---
    if (empty($name))    $errors[] = "Full name is required.";
    if (empty($email))   $errors[] = "Email address is required.";
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format.";
    if (!in_array($role, ['faculty', 'student'])) $errors[] = "Invalid role selected.";
    if ($dept_id <= 0)   $errors[] = "Please select a department.";
    // Password is optional — if blank, ZPRN will be the default login password
    if (!empty($password) && strlen($password) < 6) $errors[] = "Custom password must be at least 6 characters.";
    if (!empty($password) && $password !== $conf_pass) $errors[] = "Passwords do not match."; 

    // Check email uniqueness
    if (empty($errors)) {
        $chk = $db->prepare("SELECT id FROM users WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetch()) {
            $errors[] = "Email address is already registered.";
        }
    }

    // --- Role-Specific Validation ---
    if ($role === 'faculty') {
        $zprn_f       = trim($_POST['faculty_zprn'] ?? '');
        $employee_id  = trim($_POST['employee_id'] ?? '');
        $designation  = trim($_POST['designation'] ?? 'Assistant Professor');
        $qualification= trim($_POST['qualification'] ?? '');
        $specialization=trim($_POST['specialization'] ?? '');

        if (empty($employee_id)) $errors[] = "Employee ID is required for faculty.";
        if (!empty($employee_id)) {
            $chk2 = $db->prepare("SELECT id FROM faculty_profiles WHERE employee_id = ?");
            $chk2->execute([$employee_id]);
            if ($chk2->fetch()) $errors[] = "Employee ID already exists.";
        }
    } else { // student
        $zprn_s      = trim($_POST['student_zprn'] ?? '');
        $roll_number = trim($_POST['roll_number'] ?? '');
        $batch_year  = trim($_POST['batch_year'] ?? '');
        $class_name  = trim($_POST['class_name'] ?? '');
        $division    = trim($_POST['division'] ?? '');
        $semester    = intval($_POST['semester'] ?? 1);
        $cgpa        = floatval($_POST['cgpa'] ?? 0.00);

        if (empty($roll_number)) $errors[] = "Roll number is required for students.";
        if (empty($batch_year))  $errors[] = "Batch year is required.";

        // Auto-generate ZPRN if left blank for student
        if (empty($zprn_s) && !empty($roll_number)) {
            $zprn_s = 'ZPRN-' . strtoupper($roll_number);
        }

        if (!empty($roll_number)) {
            $chk3 = $db->prepare("SELECT id FROM student_profiles WHERE roll_number = ?");
            $chk3->execute([$roll_number]);
            if ($chk3->fetch()) $errors[] = "Roll number already exists.";
        }
        if (!empty($zprn_s)) {
            $chk4 = $db->prepare("SELECT id FROM student_profiles WHERE zprn = ?");
            $chk4->execute([$zprn_s]);
            if ($chk4->fetch()) $errors[] = "ZPRN ({$zprn_s}) already exists in student records.";
        }
    }

    // --- Insert if No Errors ---
    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // Determine the ZPRN for this user (needed for default password)
            $the_zprn = ($role === 'faculty') ? ($zprn_f ?? '') : ($zprn_s ?? '');

            // If no custom password → use ZPRN as password (hashed)
            if ($use_zprn_as_password) {
                if (empty($the_zprn)) {
                    $errors[] = "Please set a password OR provide a ZPRN (which will be used as default password).";
                } else {
                    $hashed = password_hash($the_zprn, PASSWORD_BCRYPT);
                }
            } else {
                $hashed = password_hash($password, PASSWORD_BCRYPT);
            }

            if (!empty($errors)) {
                $db->rollBack();
                goto end_insert;
            }

            // Insert into users
            $ins = $db->prepare("INSERT INTO users (name, email, password, role, department_id, phone, status) VALUES (?,?,?,?,?,?,'active')");
            $ins->execute([$name, $email, $hashed, $role, $dept_id ?: null, $phone ?: null]);
            $new_user_id = $db->lastInsertId();

            // Insert role-specific profile
            if ($role === 'faculty') {
                $fp = $db->prepare("INSERT INTO faculty_profiles (user_id, zprn, employee_id, designation, qualification, specialization) VALUES (?,?,?,?,?,?)");
                $fp->execute([
                    $new_user_id,
                    $zprn_f ?: null,
                    $employee_id,
                    $designation,
                    $qualification ?: null,
                    $specialization ?: null
                ]);
            } else {
                $sp = $db->prepare("INSERT INTO student_profiles (user_id, zprn, roll_number, batch_year, class_name, division, semester, cgpa) VALUES (?,?,?,?,?,?,?,?)");
                $sp->execute([
                    $new_user_id,
                    $zprn_s ?: null,
                    $roll_number,
                    $batch_year,
                    $class_name ?: null,
                    $division ?: null,
                    $semester,
                    $cgpa
                ]);
            }

            // Build login instructions for notification
            $login_info = $use_zprn_as_password
                ? "Login: ZPRN = <strong>{$the_zprn}</strong> (use as both username &amp; password)"
                : "Login: Email = {$email} with your set password";

            notify_user(
                $new_user_id,
                'Welcome to AMS! Account Created',
                "Your " . ucfirst($role) . " account has been created by the Administrator. {$login_info}. You can now sign in at the Login page.",
                'dashboard.php'
            );
            log_activity($_SESSION['user_id'], 'CREATE_USER', "Admin created new {$role} account: {$email} (ID: {$new_user_id})");

            $db->commit();

            $pw_note = $use_zprn_as_password ? " Default password = ZPRN (<strong>{$the_zprn}</strong>)." : "";
            $_SESSION['flash_success'] = "User '<strong>{$name}</strong>' created as " . ucfirst($role) . ".{$pw_note} They can now log in!";
            header("Location: " . get_base_url() . "/users/index.php");
            exit();

        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
    end_insert:
}

$page_title = "Add New User";
require_once __DIR__ . '/../includes/header.php';

// Fetch all active departments
$departments = $db->query("SELECT id, dept_code, dept_name FROM departments WHERE status = 'active' ORDER BY dept_name ASC")->fetchAll();
?>

<style>
.add-user-container { max-width: 900px; margin: 0 auto; }

.role-selector { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.5rem; }
.role-card {
    border: 2px solid var(--border);
    border-radius: 12px;
    padding: 1.25rem;
    cursor: pointer;
    transition: all 0.2s ease;
    text-align: center;
    position: relative;
    background: var(--surface);
}
.role-card:hover { border-color: var(--primary); background: rgba(79,70,229,.06); }
.role-card.selected { border-color: var(--primary); background: rgba(79,70,229,.1); box-shadow: 0 0 0 3px rgba(79,70,229,.15); }
.role-card input[type="radio"] { position: absolute; opacity: 0; }
.role-card .role-icon { font-size: 2.2rem; margin-bottom: 0.5rem; }
.role-card .role-name { font-weight: 700; font-size: 1rem; color: var(--text-primary); }
.role-card .role-desc { font-size: 0.78rem; color: var(--text-muted); margin-top: 0.25rem; }
.role-card.faculty-card .role-icon { color: #10b981; }
.role-card.student-card .role-icon { color: #6366f1; }

.section-fields { display: none; }
.section-fields.visible { display: block; }

.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.form-grid .full-width { grid-column: 1 / -1; }

.field-group { margin-bottom: 1rem; }
.field-group label { display: block; font-size: 0.82rem; font-weight: 600; color: var(--text-secondary); margin-bottom: 0.35rem; }
.field-group label .required { color: #ef4444; margin-left: 2px; }

.section-title {
    display: flex; align-items: center; gap: 0.5rem;
    font-size: 0.88rem; font-weight: 700; color: var(--text-secondary);
    text-transform: uppercase; letter-spacing: 0.06em;
    border-bottom: 1px solid var(--border);
    padding-bottom: 0.5rem;
    margin: 1.5rem 0 1rem;
}

.pass-strength { height: 4px; border-radius: 4px; margin-top: 6px; transition: all .3s; }

.error-list { background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 1rem 1.25rem; margin-bottom: 1.25rem; }
.error-list ul { margin: 0.4rem 0 0; padding-left: 1.2rem; }
.error-list li { color: #b91c1c; font-size: 0.85rem; margin-bottom: 0.25rem; }
</style>

<div class="add-user-container">

    <!-- Page Header -->
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
        <div>
            <h1 style="font-size:1.6rem; font-weight:800; margin:0; background:linear-gradient(135deg,var(--primary),#818cf8); -webkit-background-clip:text; -webkit-text-fill-color:transparent;">
                <i class="fa-solid fa-user-plus me-2" style="-webkit-text-fill-color:var(--primary);"></i> Add New User
            </h1>
            <p style="color:var(--text-muted); margin:0.25rem 0 0; font-size:0.88rem;">Create a new faculty or student account that can login to the system</p>
        </div>
        <a href="<?= $base_url ?>/users/index.php" class="btn btn-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i> Back to Users
        </a>
    </div>

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
    <div class="error-list">
        <div style="display:flex; align-items:center; gap:0.5rem; font-weight:700; color:#b91c1c;">
            <i class="fa-solid fa-triangle-exclamation"></i> Please fix the following errors:
        </div>
        <ul>
            <?php foreach ($errors as $e): ?>
                <li><?= sanitize($e) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>

    <div class="card" style="padding:1.75rem;">
        <form method="POST" action="" id="addUserForm" autocomplete="off" novalidate>

            <!-- Step 1: Role Selection -->
            <div class="section-title">
                <i class="fa-solid fa-user-tag" style="color:var(--primary);"></i> Select User Role
            </div>

            <div class="role-selector">
                <label class="role-card faculty-card <?= (($form_data['role'] ?? '') === 'faculty') ? 'selected' : '' ?>" id="card-faculty">
                    <input type="radio" name="role" value="faculty" id="role-faculty" <?= (($form_data['role'] ?? '') === 'faculty') ? 'checked' : '' ?>>
                    <div class="role-icon"><i class="fa-solid fa-chalkboard-user"></i></div>
                    <div class="role-name">Faculty Member</div>
                    <div class="role-desc">Can verify student achievements & manage classes</div>
                </label>
                <label class="role-card student-card <?= (($form_data['role'] ?? 'student') === 'student') ? 'selected' : '' ?>" id="card-student">
                    <input type="radio" name="role" value="student" id="role-student" <?= (($form_data['role'] ?? 'student') === 'student') ? 'checked' : '' ?>>
                    <div class="role-icon"><i class="fa-solid fa-user-graduate"></i></div>
                    <div class="role-name">Student</div>
                    <div class="role-desc">Can submit achievements & track academic progress</div>
                </label>
            </div>

            <!-- Step 2: Common Basic Info -->
            <div class="section-title">
                <i class="fa-solid fa-address-card" style="color:var(--primary);"></i> Basic Information
            </div>
            <div class="form-grid">
                <div class="field-group full-width">
                    <label>Full Name <span class="required">*</span></label>
                    <input type="text" name="name" class="form-control" placeholder="e.g. Dr. Priya Sharma" value="<?= sanitize($form_data['name'] ?? '') ?>" required>
                </div>
                <div class="field-group">
                    <label>Email Address <span class="required">*</span></label>
                    <input type="email" name="email" class="form-control" placeholder="user@example.com" value="<?= sanitize($form_data['email'] ?? '') ?>" required>
                </div>
                <div class="field-group">
                    <label>Phone Number</label>
                    <input type="text" name="phone" class="form-control" placeholder="+91 9876543210" value="<?= sanitize($form_data['phone'] ?? '') ?>">
                </div>
                <div class="field-group full-width">
                    <label>Department <span class="required">*</span></label>
                    <select name="department_id" class="form-control" required>
                        <option value="">-- Select Department --</option>
                        <?php foreach ($departments as $d): ?>
                            <option value="<?= $d['id'] ?>" <?= (($form_data['department_id'] ?? '') == $d['id']) ? 'selected' : '' ?>>
                                <?= sanitize($d['dept_code']) ?> – <?= sanitize($d['dept_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Step 3: Faculty-Specific Fields -->
            <div class="section-fields <?= (($form_data['role'] ?? 'student') === 'faculty') ? 'visible' : '' ?>" id="faculty-fields">
                <div class="section-title">
                    <i class="fa-solid fa-id-badge" style="color:#10b981;"></i> Faculty Profile Details
                </div>
                <div class="form-grid">
                    <div class="field-group">
                        <label>ZPRN (Faculty ID)</label>
                        <input type="text" name="faculty_zprn" class="form-control" placeholder="e.g. ZPRN-F-201" value="<?= sanitize($form_data['faculty_zprn'] ?? '') ?>">
                    </div>
                    <div class="field-group">
                        <label>Employee ID <span class="required">*</span></label>
                        <input type="text" name="employee_id" class="form-control" placeholder="e.g. EMP-2025" value="<?= sanitize($form_data['employee_id'] ?? '') ?>">
                    </div>
                    <div class="field-group">
                        <label>Designation</label>
                        <select name="designation" class="form-control">
                            <?php
                            $designations = ['Assistant Professor','Associate Professor','Professor','Professor & HOD','Lecturer','Senior Lecturer','Dean','Director'];
                            $sel_des = $form_data['designation'] ?? 'Assistant Professor';
                            foreach ($designations as $des):
                            ?>
                            <option value="<?= $des ?>" <?= $sel_des === $des ? 'selected' : '' ?>><?= $des ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Qualification</label>
                        <input type="text" name="qualification" class="form-control" placeholder="e.g. Ph.D. in Computer Science" value="<?= sanitize($form_data['qualification'] ?? '') ?>">
                    </div>
                    <div class="field-group full-width">
                        <label>Specialization</label>
                        <input type="text" name="specialization" class="form-control" placeholder="e.g. Machine Learning & Data Science" value="<?= sanitize($form_data['specialization'] ?? '') ?>">
                    </div>
                </div>
            </div>

            <!-- Step 4: Student-Specific Fields -->
            <div class="section-fields <?= (($form_data['role'] ?? 'student') !== 'faculty') ? 'visible' : '' ?>" id="student-fields">
                <div class="section-title">
                    <i class="fa-solid fa-graduation-cap" style="color:#6366f1;"></i> Student Profile Details
                </div>
                <div class="form-grid">
                    <div class="field-group">
                        <label>ZPRN (Student ID)</label>
                        <input type="text" name="student_zprn" class="form-control" placeholder="e.g. ZPRN-S-301" value="<?= sanitize($form_data['student_zprn'] ?? '') ?>">
                        <small style="color:var(--text-muted); font-size:0.75rem;">Students can also login with ZPRN as username & password</small>
                    </div>
                    <div class="field-group">
                        <label>Roll Number <span class="required">*</span></label>
                        <input type="text" name="roll_number" class="form-control" placeholder="e.g. 2023CSE042" value="<?= sanitize($form_data['roll_number'] ?? '') ?>">
                    </div>
                    <div class="field-group">
                        <label>Batch Year <span class="required">*</span></label>
                        <input type="text" name="batch_year" class="form-control" placeholder="e.g. 2023-2027" value="<?= sanitize($form_data['batch_year'] ?? '') ?>">
                    </div>
                    <div class="field-group">
                        <label>Class</label>
                        <select name="class_name" class="form-control">
                            <option value="">-- Select Class --</option>
                            <?php
                            $classes = ['FE','SE','TE','BE','ME I','ME II'];
                            $sel_cls = $form_data['class_name'] ?? '';
                            foreach ($classes as $cls):
                            ?>
                            <option value="<?= $cls ?>" <?= $sel_cls === $cls ? 'selected' : '' ?>><?= $cls ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Division</label>
                        <select name="division" class="form-control">
                            <option value="">-- Select Division --</option>
                            <?php
                            $divs = ['A','B','C','D'];
                            $sel_div = $form_data['division'] ?? '';
                            foreach ($divs as $div):
                            ?>
                            <option value="<?= $div ?>" <?= $sel_div === $div ? 'selected' : '' ?>><?= $div ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>Current Semester</label>
                        <select name="semester" class="form-control">
                            <?php for ($s = 1; $s <= 8; $s++): ?>
                            <option value="<?= $s ?>" <?= (($form_data['semester'] ?? 1) == $s) ? 'selected' : '' ?>>Semester <?= $s ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="field-group">
                        <label>CGPA</label>
                        <input type="number" name="cgpa" class="form-control" placeholder="e.g. 8.75" step="0.01" min="0" max="10" value="<?= sanitize($form_data['cgpa'] ?? '0') ?>">
                    </div>
                </div>

            <!-- Step 5: Login Credentials -->
            <div class="section-title">
                <i class="fa-solid fa-lock" style="color:var(--primary);"></i> Login Credentials
            </div>

            <!-- ZPRN default password banner -->
            <div id="zprn-default-banner" style="background:linear-gradient(135deg,rgba(99,102,241,.08),rgba(16,185,129,.08)); border:1.5px dashed rgba(99,102,241,.4); border-radius:10px; padding:0.9rem 1.1rem; margin-bottom:1rem; display:flex; align-items:flex-start; gap:0.75rem;">
                <i class="fa-solid fa-key" style="color:#6366f1; font-size:1.2rem; margin-top:2px; flex-shrink:0;"></i>
                <div>
                    <div style="font-weight:700; font-size:0.85rem; color:var(--text-primary); margin-bottom:0.2rem;">
                        Default Login: ZPRN as Username &amp; Password
                    </div>
                    <div style="font-size:0.78rem; color:var(--text-muted); line-height:1.6;">
                        If you <strong>leave the password fields blank</strong>, the user's <strong>ZPRN</strong> will automatically be set as their login password.<br>
                        They simply enter their <strong>ZPRN</strong> as both username and password on the Login page.<br>
                        <span style="color:#059669; font-weight:600;">You must set a ZPRN above if leaving password blank.</span>
                    </div>
                </div>
            </div>

            <div class="form-grid">
                <div class="field-group">
                    <label>
                        Custom Password
                        <span style="font-size:0.72rem; color:#10b981; font-weight:500; margin-left:6px;">(optional — leave blank to use ZPRN)</span>
                    </label>
                    <div style="position:relative;">
                        <input type="password" name="password" id="passwordField" class="form-control"
                            placeholder="Leave blank → ZPRN will be password"
                            style="padding-right:40px;" oninput="checkStrength(this.value)">
                        <button type="button" onclick="togglePwd('passwordField', this)"
                            style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);">
                            <i class="fa-solid fa-eye" id="eye-passwordField"></i>
                        </button>
                    </div>
                    <div class="pass-strength" id="strengthBar" style="background:#e5e7eb;"></div>
                    <small id="strengthText" style="font-size:0.73rem; color:var(--text-muted);"></small>
                </div>
                <div class="field-group">
                    <label>
                        Confirm Password
                        <span style="font-size:0.72rem; color:#10b981; font-weight:500; margin-left:6px;">(only if setting custom)</span>
                    </label>
                    <div style="position:relative;">
                        <input type="password" name="confirm_password" id="confirmField" class="form-control"
                            placeholder="Repeat custom password"
                            style="padding-right:40px;">
                        <button type="button" onclick="togglePwd('confirmField', this)"
                            style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);">
                            <i class="fa-solid fa-eye" id="eye-confirmField"></i>
                        </button>
                    </div>
                    <small id="matchText" style="font-size:0.73rem;"></small>
                </div>

            </div>  </div>


            <!-- Submit -->
            <div style="display:flex; justify-content:flex-end; gap:0.75rem; margin-top:1.5rem; padding-top:1.25rem; border-top:1px solid var(--border);">
                <a href="<?= $base_url ?>/users/index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-xmark me-1"></i> Cancel
                </a>
                <button type="submit" class="btn btn-primary" id="submitBtn" style="min-width:180px;">
                    <i class="fa-solid fa-user-plus me-1"></i> Create User Account
                </button>
            </div>

        </form>
    </div>
</div>

<script>
// Role card toggling
const roleInputs = document.querySelectorAll('input[name="role"]');
const cardFaculty = document.getElementById('card-faculty');
const cardStudent  = document.getElementById('card-student');
const facultyFields = document.getElementById('faculty-fields');
const studentFields = document.getElementById('student-fields');

function updateRoleUI(val) {
    cardFaculty.classList.toggle('selected', val === 'faculty');
    cardStudent.classList.toggle('selected', val === 'student');
    facultyFields.classList.toggle('visible', val === 'faculty');
    studentFields.classList.toggle('visible', val !== 'faculty');
}

roleInputs.forEach(inp => {
    inp.addEventListener('change', () => updateRoleUI(inp.value));
});
// Init
const checkedRole = document.querySelector('input[name="role"]:checked');
if (checkedRole) updateRoleUI(checkedRole.value);

// Password strength
function checkStrength(val) {
    const bar = document.getElementById('strengthBar');
    const txt = document.getElementById('strengthText');
    if (!val) { bar.style.background='#e5e7eb'; bar.style.width='0%'; txt.textContent=''; return; }
    let score = 0;
    if (val.length >= 6)  score++;
    if (val.length >= 10) score++;
    if (/[A-Z]/.test(val)) score++;
    if (/[0-9]/.test(val)) score++;
    if (/[^a-zA-Z0-9]/.test(val)) score++;
    const colors = ['','#ef4444','#f97316','#eab308','#22c55e','#10b981'];
    const labels = ['','Weak','Fair','Good','Strong','Very Strong'];
    bar.style.background = colors[score] || '#e5e7eb';
    bar.style.width = (score * 20) + '%';
    txt.textContent = labels[score] || '';
    txt.style.color  = colors[score] || 'var(--text-muted)';
}

// Password match check
document.getElementById('confirmField').addEventListener('input', function() {
    const pw = document.getElementById('passwordField').value;
    const mt = document.getElementById('matchText');
    if (!this.value) { mt.textContent=''; return; }
    if (pw === this.value) {
        mt.textContent = '✓ Passwords match';
        mt.style.color = '#22c55e';
    } else {
        mt.textContent = '✗ Passwords do not match';
        mt.style.color = '#ef4444';
    }
});

// Show/hide password
function togglePwd(fieldId, btn) {
    const f = document.getElementById(fieldId);
    const icon = document.getElementById('eye-' + fieldId);
    if (f.type === 'password') {
        f.type = 'text';
        icon.className = 'fa-solid fa-eye-slash';
    } else {
        f.type = 'password';
        icon.className = 'fa-solid fa-eye';
    }
}

// Submit loading state
document.getElementById('addUserForm').addEventListener('submit', function() {
    const btn = document.getElementById('submitBtn');
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Creating...';
    btn.disabled = true;
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
