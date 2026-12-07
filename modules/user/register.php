<?php
/**
 * New User Account Registration Page
 * AMCS2194 Mini Project — Module 1 (FR-1.1 Create)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
AuthService::enforceCsrf('register.php');
require_once __DIR__ . '/../../services/UserService.php';

$pageTitle = 'Register Account — UE Campus Facility Booking System';
$activeNav = 'profile';

$userService = new UserService();
$errors = [];
$form = [
    'UserID'      => '',
    'FullName'    => '',
    'CampusEmail' => '',
    'PhoneNo'     => '',
    'UserRole'    => 'Student',
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['redirect'])) {
        $_SESSION['redirect_after_login'] = AuthService::sanitizeRedirectTarget((string)$_GET['redirect'], 'index.php');
    } elseif (empty($_GET['from_guard'])) {
        unset($_SESSION['redirect_after_login']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = [
        'UserID'          => trim((string)($_POST['UserID'] ?? '')),
        'FullName'        => trim((string)($_POST['FullName'] ?? '')),
        'CampusEmail'     => strtolower(trim((string)($_POST['CampusEmail'] ?? ''))),
        'PhoneNo'         => trim((string)($_POST['PhoneNo'] ?? '')),
        'UserRole'        => trim((string)($_POST['UserRole'] ?? 'Student')),
        'Password'        => (string)($_POST['Password'] ?? ''),
        'ConfirmPassword' => (string)($_POST['ConfirmPassword'] ?? ''),
    ];
    if ($form['CampusEmail'] === '' && $form['UserID'] !== '' && $form['FullName'] !== '') {
        $form['CampusEmail'] = UserService::generateExpectedCampusEmail($form['FullName'], $form['UserID'], $form['UserRole']);
    }

    $res = $userService->registerUser($form, false);
    if ($res['success']) {
        AuthService::setActiveUser($res['user_id']);
        AuthService::setFlash('success', $res['message']);

        $target = $_SESSION['redirect_after_login'] ?? '';
        unset($_SESSION['redirect_after_login']);

        if ($target !== '') {
            $safeTarget = AuthService::sanitizeRedirectTarget($target, 'index.php');
            $location = str_starts_with($safeTarget, '/')
                ? $safeTarget
                : '../../' . ltrim($safeTarget, '/');
            header('Location: ' . $location);
        } else {
            header('Location: ../../index.php');
        }
        exit;
    } else {
        $errors = $res['errors'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">Register</h1>
        <p class="page-subtitle">Create a Student or Staff account to book campus facilities.</p>
    </div>
    <div>
        <a href="../../index.php" class="btn btn-cancel">&larr; Back to Home</a>
    </div>
</div>

<div class="ui-card" style="max-width: 680px; margin: 0 auto;">
    <!-- Mode Switcher Tabs -->
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; margin-bottom: 1.5rem; background: var(--body-bg); padding: 0.35rem; border-radius: 10px; border: 1px solid var(--border-color);">
        <a href="login.php<?= !empty($_SESSION['redirect_after_login']) ? '?from_guard=1' : '' ?>" class="btn btn-cancel" style="text-align: center; font-weight: 600; background: transparent;">
            Sign In
        </a>
        <a href="register.php" class="btn btn-primary-blue" style="text-align: center; font-weight: 700;">
            Register
        </a>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
            <strong>Please check the highlighted fields:</strong>
            <ul style="margin: 0.4rem 0 0 1.2rem; font-size: 0.88rem;">
                <?php foreach ($errors as $err): ?>
                    <li><?= htmlspecialchars($err) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" novalidate>
        <div class="form-grid-2col">
            <div class="form-group">
                <label for="UserID">Student / Staff ID *</label>
                <input type="text" id="UserID" name="UserID"
                       class="form-control <?= isset($errors['UserID']) ? 'is-invalid' : '' ?>"
                       placeholder="e.g. S000001" maxlength="7"
                       oninput="syncRegFields()"
                       value="<?= htmlspecialchars($form['UserID']) ?>" required>
                <small id="regUserIdHint" style="color: <?= isset($errors['UserID']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.25rem; font-size: 0.82rem; display: block;">
                    <?= isset($errors['UserID']) ? htmlspecialchars($errors['UserID']) : 'Student: S + 6 digits (e.g. S000001).' ?>
                </small>
            </div>

            <div class="form-group">
                <label for="UserRole">Role *</label>
                <select id="UserRole" name="UserRole" class="form-select <?= isset($errors['UserRole']) ? 'is-invalid' : '' ?>" onchange="syncRegFields()">
                    <option value="Student" <?= $form['UserRole'] === 'Student' ? 'selected' : '' ?>>Student</option>
                    <option value="Staff" <?= $form['UserRole'] === 'Staff' ? 'selected' : '' ?>>Staff</option>
                </select>
                <?php if (isset($errors['UserRole'])): ?>
                    <small style="color: var(--danger-red); margin-top: 0.25rem; font-size: 0.82rem;"><?= htmlspecialchars($errors['UserRole']) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="FullName">Full Name *</label>
            <input type="text" id="FullName" name="FullName"
                   class="form-control <?= isset($errors['FullName']) ? 'is-invalid' : '' ?>"
                   placeholder="e.g. Tee Chuan Yang" maxlength="100"
                   oninput="syncRegFields()"
                   value="<?= htmlspecialchars($form['FullName']) ?>" required>
            <?php if (isset($errors['FullName'])): ?>
                <small style="color: var(--danger-red); margin-top: 0.25rem; font-size: 0.82rem;"><?= htmlspecialchars($errors['FullName']) ?></small>
            <?php endif; ?>
        </div>

        <div class="form-grid-2col">
            <div class="form-group">
                <label for="CampusEmail">Campus Email * <span class="field-code">(Auto-Generated)</span></label>
                <input type="email" id="CampusEmail" name="CampusEmail"
                       class="form-control <?= isset($errors['CampusEmail']) ? 'is-invalid' : '' ?>"
                       style="background-color: var(--body-bg); font-weight: 600;"
                       placeholder="initials-id@student.campus.edu" maxlength="100"
                       value="<?= htmlspecialchars($form['CampusEmail']) ?>" readonly required>
                <small id="campusEmailHint" style="color: <?= isset($errors['CampusEmail']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.25rem; font-size: 0.82rem; display: block;">
                    <?= isset($errors['CampusEmail']) ? htmlspecialchars($errors['CampusEmail']) : 'Auto-generated from Name initials + ID (e.g. tcy-a11111@student.campus.edu).' ?>
                </small>
            </div>

            <div class="form-group">
                <label for="PhoneNo">Phone Number *</label>
                <input type="text" id="PhoneNo" name="PhoneNo"
                       class="form-control <?= isset($errors['PhoneNo']) ? 'is-invalid' : '' ?>"
                       placeholder="e.g. 012-3456789" maxlength="15"
                       value="<?= htmlspecialchars($form['PhoneNo']) ?>" required>
                <?php if (isset($errors['PhoneNo'])): ?>
                    <small style="color: var(--danger-red); margin-top: 0.25rem; font-size: 0.82rem;"><?= htmlspecialchars($errors['PhoneNo']) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-grid-2col">
            <div class="form-group">
                <label for="Password">Password *</label>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="password" id="Password" name="Password"
                           class="form-control <?= isset($errors['Password']) ? 'is-invalid' : '' ?>"
                           style="padding-right: 2.75rem; width: 100%;"
                           placeholder="At least 6 characters" required>
                    <button type="button" onclick="toggleRegEye('Password', this)"
                            aria-label="Show or hide password"
                            style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                    </button>
                </div>
                <?php if (isset($errors['Password'])): ?>
                    <small style="color: var(--danger-red); margin-top: 0.25rem; font-size: 0.82rem;"><?= htmlspecialchars($errors['Password']) ?></small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="ConfirmPassword">Confirm Password *</label>
                <div style="position: relative; display: flex; align-items: center;">
                    <input type="password" id="ConfirmPassword" name="ConfirmPassword"
                           class="form-control <?= isset($errors['ConfirmPassword']) ? 'is-invalid' : '' ?>"
                           style="padding-right: 2.75rem; width: 100%;"
                           placeholder="Repeat password" required>
                    <button type="button" onclick="toggleRegEye('ConfirmPassword', this)"
                            aria-label="Show or hide confirm password"
                            style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                            <circle cx="12" cy="12" r="3"></circle>
                        </svg>
                    </button>
                </div>
                <?php if (isset($errors['ConfirmPassword'])): ?>
                    <small style="color: var(--danger-red); margin-top: 0.25rem; font-size: 0.82rem;"><?= htmlspecialchars($errors['ConfirmPassword']) ?></small>
                <?php endif; ?>
            </div>
        </div>

        <script>
        function toggleRegEye(inputId, btn) {
            var input = document.getElementById(inputId);
            if (!input) return;
            var isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            btn.style.color = isHidden ? 'var(--primary-blue)' : 'var(--text-muted)';
        }

        function updatePasswordStrength(val) {
            var wrap  = document.getElementById('pwStrengthWrap');
            var bar   = document.getElementById('pwStrengthBar');
            var label = document.getElementById('pwStrengthLabel');
            if (!wrap || !bar || !label) return;

            if (!val) {
                wrap.style.display = 'none';
                bar.style.width = '0%';
                label.textContent = '';
                return;
            }

            wrap.style.display = 'block';
            var hasUpper  = /[A-Z]/.test(val);
            var hasLower  = /[a-z]/.test(val);
            var hasDigit  = /[0-9]/.test(val);
            var hasSymbol = /[^A-Za-z0-9]/.test(val);
            var hasLen    = val.length >= 6;

            var score = (hasUpper ? 1 : 0) + (hasLower ? 1 : 0) + (hasDigit ? 1 : 0) + (hasSymbol ? 1 : 0);

            if (hasLen && score === 4) {
                bar.style.width = '100%';
                bar.style.backgroundColor = '#16a34a';
                label.style.color = '#16a34a';
                label.textContent = 'High Security';
            } else if (hasLen && score >= 2) {
                bar.style.width = '66%';
                bar.style.backgroundColor = '#f97316';
                label.style.color = '#ea580c';
                label.textContent = 'Medium Security';
            } else {
                bar.style.width = '33%';
                bar.style.backgroundColor = '#dc2626';
                label.style.color = '#dc2626';
                label.textContent = 'Low Security';
            }
        }

        function buildRegNameInitials(fullName) {
            var cleaned = (fullName || '').replace(/\([^)]*\)/g, ' ').trim();
            if (!cleaned) cleaned = (fullName || '').trim();
            var parts = cleaned.toLowerCase().split(/[\s,._\/-]+/);
            var initials = '';
            for (var i = 0; i < parts.length; i++) {
                var letters = parts[i].replace(/[^a-z]/g, '');
                if (letters.length > 0) initials += letters[0];
            }
            return initials || 'u';
        }

        function validateRegUserIdLive() {
            var idEl   = document.getElementById('UserID');
            var roleEl = document.getElementById('UserRole');
            var hint   = document.getElementById('regUserIdHint');
            if (!idEl || !hint) return;

            var role = roleEl ? roleEl.value : 'Student';
            var isStaff = (role === 'Staff');
            var regex   = isStaff ? /^U[0-9]{4}$/ : /^S[0-9]{6}$/;
            var example = isStaff ? 'U0001' : 'S000001';
            var desc    = isStaff
                ? "Must start with 'U' followed by 4 digits (e.g. U0001)."
                : "Must start with 'S' followed by 6 digits (e.g. S000001).";

            idEl.placeholder = 'e.g. ' + example;
            idEl.maxLength   = isStaff ? 5 : 7;

            var val = (idEl.value || '').trim();
            if (val === '') {
                idEl.classList.remove('is-invalid');
                hint.style.color = 'var(--text-muted)';
                hint.textContent = role + ': ' + desc;
                return;
            }
            if (regex.test(val)) {
                idEl.classList.remove('is-invalid');
                hint.style.color = '#16a34a';
                hint.textContent = '✓ Valid ' + role + ' ID format.';
            } else {
                idEl.classList.add('is-invalid');
                hint.style.color = 'var(--danger-red)';
                hint.textContent = 'Invalid ' + role + ' ID: ' + desc;
            }
        }

        function syncRegFields() {
            validateRegUserIdLive();
            syncRegCampusEmail();
        }

        function syncRegCampusEmail() {
            var idEl   = document.getElementById('UserID');
            var nameEl = document.getElementById('FullName');
            var roleEl = document.getElementById('UserRole');
            var emailEl = document.getElementById('CampusEmail');
            var hint   = document.getElementById('campusEmailHint');
            if (!emailEl || !hint) return;

            var role   = roleEl ? roleEl.value : 'Student';
            var suffix = (role === 'Staff') ? '@staff.campus.edu' : '@student.campus.edu';
            var idVal  = (idEl ? idEl.value : '').replace(/\s+/g, '').toLowerCase();
            var nameVal = (nameEl ? nameEl.value : '').trim();

            if (!idVal || !nameVal) {
                emailEl.value = '';
                emailEl.classList.remove('is-invalid');
                hint.style.color = 'var(--text-muted)';
                hint.textContent = 'Auto-generated from Name initials + ID (e.g. tcy-' + (role === 'Staff' ? 'u0001' : 's000001') + suffix + ').';
                return;
            }

            var generated = buildRegNameInitials(nameVal) + '-' + idVal + suffix;
            emailEl.value = generated;
            emailEl.classList.remove('is-invalid');
            hint.style.color = '#16a34a';
            hint.textContent = '✓ Auto-generated email: ' + generated;
        }
        document.addEventListener('DOMContentLoaded', syncRegFields);
        </script>

        <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; margin-top: 1.25rem; flex-wrap: wrap;">
            <span style="font-size: 0.86rem; color: var(--text-muted);">
                Already have an account? <a href="login.php<?= !empty($_SESSION['redirect_after_login']) ? '?from_guard=1' : '' ?>" style="color: var(--primary-blue); font-weight: 700;">Sign in &rarr;</a>
            </span>
            <button type="submit" class="btn btn-primary-blue" style="padding: 0.65rem 1.5rem; font-weight: 700;">
                Create Account
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
