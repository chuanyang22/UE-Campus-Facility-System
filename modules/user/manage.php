<?php
/**
 * Admin Create, Update Role/Status & Deactivate User Account
 * AMCS2194 Mini Project — Module 1 (FR-1.1, FR-1.3, FR-1.4)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/UserService.php';

if (!AuthService::isAdmin()) {
    AuthService::setFlash('danger', 'Administrator access is required.');
    header('Location: profile.php');
    exit;
}

$userService = new UserService();
$currentUser = AuthService::getCurrentUser();

$mode   = ($_GET['mode'] ?? '') === 'create' ? 'create' : 'edit';
$userId = trim((string)($_GET['id'] ?? ''));

$user = null;
if ($mode === 'edit') {
    $user = $userService->getUserById($userId);
    if (!$user) {
        AuthService::setFlash('danger', 'Selected user account was not found.');
        header('Location: index.php');
        exit;
    }
}

$pageTitle = $mode === 'create'
    ? 'Add New User Account — UE Campus Facility Booking System'
    : "Manage User {$user['UserID']} — UE Campus Facility Booking System";
$activeNav = 'users';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';

    if ($mode === 'create') {
        $res = $userService->registerUser($_POST, true);
        if ($res['success']) {
            AuthService::setFlash('success', $res['message']);
            header('Location: index.php');
            exit;
        }
        $errors = $res['errors'];
    } elseif ($action === 'deactivate') {
        $res = $userService->deactivateUser($userId, $currentUser['UserID']);
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: ' . ($res['success'] ? 'index.php' : 'manage.php?id=' . urlencode($userId)));
        exit;
    } elseif ($action === 'reactivate') {
        $res = $userService->reactivateUser($userId);
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: manage.php?id=' . urlencode($userId));
        exit;
    } else {
        $res = $userService->adminUpdateUser($userId, $_POST);
        if ($res['success']) {
            if ($userId === $currentUser['UserID']) {
                AuthService::setActiveUser($userId);
            }
            AuthService::setFlash('success', $res['message']);
            header('Location: index.php');
            exit;
        }
        $errors = $res['errors'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">
            <?= $mode === 'create' ? 'Create New User Account' : 'Manage User Account: ' . htmlspecialchars($user['UserID']) ?>
        </h1>
        <p class="page-subtitle">
            <?= $mode === 'create'
                ? 'Provision a new Student, Staff, Technician, or Administrator account.'
                : 'Update account details, assign access roles, or deactivate the account (soft-delete).' ?>
        </p>
    </div>
    <div>
        <a href="index.php" class="btn btn-cancel">&larr; Back to User Directory</a>
    </div>
</div>

<?php if ($mode === 'create'): ?>
    <div class="ui-card" style="max-width: 780px;">
        <?php if (!empty($errors)): ?>
            <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
                <strong>Please fix the following errors:</strong>
                <ul style="margin: 0.35rem 0 0 1.2rem; font-size: 0.86rem;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="form-grid-2col">
                <div class="form-group">
                    <label for="UserID">1. Student or Staff ID *</label>
                    <input type="text" id="UserID" name="UserID"
                           class="form-control <?= isset($errors['UserID']) ? 'is-invalid' : '' ?>"
                           placeholder="e.g. A240200 or S0105" maxlength="10"
                           value="<?= htmlspecialchars($_POST['UserID'] ?? '') ?>" required>
                    <small style="color: <?= isset($errors['UserID']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        <?= isset($errors['UserID']) ? htmlspecialchars($errors['UserID']) : '3–10 letters/numbers with no spaces (e.g. A240200).' ?>
                    </small>
                </div>

                <div class="form-group">
                    <label for="UserRole">2. User Role *</label>
                    <select id="UserRole" name="UserRole" class="form-select" onchange="validateAdminEmailLive(document.getElementById('CampusEmail'))">
                        <?php foreach (['Student', 'Staff', 'Technician', 'Admin'] as $r): ?>
                            <option value="<?= $r ?>" <?= ($_POST['UserRole'] ?? 'Student') === $r ? 'selected' : '' ?>><?= $r ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small style="color: var(--text-muted); margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        Select the campus role for this account.
                    </small>
                </div>
            </div>

            <div class="form-group">
                <label for="FullName">3. Full Name *</label>
                <input type="text" id="FullName" name="FullName"
                       class="form-control <?= isset($errors['FullName']) ? 'is-invalid' : '' ?>"
                       placeholder="e.g. Tee Chuan Yang" maxlength="100"
                       value="<?= htmlspecialchars($_POST['FullName'] ?? '') ?>" required>
                <small style="color: <?= isset($errors['FullName']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                    <?= isset($errors['FullName']) ? htmlspecialchars($errors['FullName']) : 'Enter full name as printed on the student or staff ID card.' ?>
                </small>
            </div>

            <div class="form-grid-2col">
                <div class="form-group">
                    <label for="CampusEmail">4. Campus Email Address *</label>
                    <input type="email" id="CampusEmail" name="CampusEmail"
                           class="form-control <?= isset($errors['CampusEmail']) ? 'is-invalid' : '' ?>"
                           placeholder="e.g. name@student.campus.edu" maxlength="100"
                           oninput="validateAdminEmailLive(this)"
                           value="<?= htmlspecialchars($_POST['CampusEmail'] ?? '') ?>" required>
                    <small id="adminEmailHint" style="color: <?= isset($errors['CampusEmail']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        <?= isset($errors['CampusEmail']) ? htmlspecialchars($errors['CampusEmail']) : 'Must end with @student.campus.edu (e.g. name@student.campus.edu).' ?>
                    </small>
                </div>

                <div class="form-group">
                    <label for="PhoneNo">5. Mobile Phone Number *</label>
                    <input type="text" id="PhoneNo" name="PhoneNo"
                           class="form-control <?= isset($errors['PhoneNo']) ? 'is-invalid' : '' ?>"
                           placeholder="e.g. 012-3456789" maxlength="15"
                           value="<?= htmlspecialchars($_POST['PhoneNo'] ?? '') ?>" required>
                    <small style="color: <?= isset($errors['PhoneNo']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        <?= isset($errors['PhoneNo']) ? htmlspecialchars($errors['PhoneNo']) : '8–15 digits (e.g. 012-3456789) for booking & maintenance alerts.' ?>
                    </small>
                </div>
            </div>

            <div class="form-grid-2col">
                <div class="form-group">
                    <label for="Password">6. Create a Password *</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input type="password" id="Password" name="Password"
                               class="form-control <?= isset($errors['Password']) ? 'is-invalid' : '' ?>"
                               style="padding-right: 2.75rem; width: 100%;"
                               oninput="updateAdminPwStrength(this.value)"
                               placeholder="At least 6 characters" required>
                        <button type="button" onclick="toggleAdminEye('Password', this)"
                                aria-label="Show or hide password"
                                style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                    <div id="adminPwStrengthWrap" style="margin-top: 0.45rem; display: none;">
                        <div style="height: 6px; width: 100%; background: var(--border-color); border-radius: 999px; overflow: hidden;">
                            <div id="adminPwStrengthBar" style="height: 100%; width: 0%; border-radius: 999px; transition: width 0.25s ease, background-color 0.25s ease;"></div>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 0.25rem; font-size: 0.78rem;">
                            <span id="adminPwStrengthLabel" style="font-weight: 700;"></span>
                            <span style="color: var(--text-muted);">Use A-Z, a-z, 0-9 &amp; symbols</span>
                        </div>
                    </div>
                    <small style="color: <?= isset($errors['Password']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        <?= isset($errors['Password']) ? htmlspecialchars($errors['Password']) : 'Must be at least 6 characters long.' ?>
                    </small>
                </div>

                <div class="form-group">
                    <label for="ConfirmPassword">7. Re-type Password to Confirm *</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input type="password" id="ConfirmPassword" name="ConfirmPassword"
                               class="form-control <?= isset($errors['ConfirmPassword']) ? 'is-invalid' : '' ?>"
                               style="padding-right: 2.75rem; width: 100%;"
                               placeholder="Type the same password again" required>
                        <button type="button" onclick="toggleAdminEye('ConfirmPassword', this)"
                                aria-label="Show or hide confirm password"
                                style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                        </button>
                    </div>
                    <small style="color: <?= isset($errors['ConfirmPassword']) ? 'var(--danger-red)' : 'var(--text-muted)' ?>; margin-top: 0.3rem; font-size: 0.82rem; display: block;">
                        <?= isset($errors['ConfirmPassword']) ? htmlspecialchars($errors['ConfirmPassword']) : 'Must match the password you entered on the left.' ?>
                    </small>
                </div>
            </div>

            <script>
            function toggleAdminEye(inputId, btn) {
                var input = document.getElementById(inputId);
                if (!input) return;
                var isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                btn.style.color = isHidden ? 'var(--primary-blue)' : 'var(--text-muted)';
            }

            function updateAdminPwStrength(val) {
                var wrap  = document.getElementById('adminPwStrengthWrap');
                var bar   = document.getElementById('adminPwStrengthBar');
                var label = document.getElementById('adminPwStrengthLabel');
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

            function validateAdminEmailLive(inp) {
                var hint = document.getElementById('adminEmailHint');
                var roleEl = document.getElementById('UserRole');
                if (!hint || !inp) return;
                var val = (inp.value || '').trim();
                var role = roleEl ? roleEl.value : 'Student';
                var requiredSuffix = (role === 'Student') ? '@student.campus.edu' : '@campus.edu';

                if (val === '') {
                    inp.classList.remove('is-invalid');
                    hint.style.color = 'var(--text-muted)';
                    hint.textContent = 'Must end with ' + requiredSuffix + ' (e.g. name' + requiredSuffix + ').';
                    return;
                }
                var ok = (role === 'Student')
                    ? /^[^\s@]+@student\.campus\.edu$/i.test(val)
                    : /^[^\s@]+@(student\.campus\.edu|staff\.campus\.edu|campus\.edu)$/i.test(val);
                if (!ok) {
                    inp.classList.add('is-invalid');
                    hint.style.color = 'var(--danger-red)';
                    hint.textContent = (role === 'Student')
                        ? 'Invalid email: must end with @student.campus.edu.'
                        : 'Invalid email: must be a @campus.edu address.';
                } else {
                    inp.classList.remove('is-invalid');
                    hint.style.color = '#16a34a';
                    hint.textContent = '✓ Valid campus email.';
                }
            }
            </script>

            <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem;">
                <a href="index.php" class="btn btn-cancel">Cancel</a>
                <button type="submit" class="btn btn-primary-blue">Create User Account</button>
            </div>
        </form>
    </div>
<?php else: ?>
    <?php $summary = $userService->getUserBookingSummary($user['UserID']); ?>
    <div class="form-grid-2col" style="align-items: start;">
        <!-- Left Column: Edit User Form -->
        <div class="ui-card" style="margin-bottom: 0;">
            <?php if (!empty($errors)): ?>
                <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
                    <strong>Validation Error:</strong>
                    <ul style="margin: 0.35rem 0 0 1.2rem; font-size: 0.86rem;">
                        <?php foreach ($errors as $err): ?>
                            <li><?= htmlspecialchars($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="action" value="save">

                <div class="form-group">
                    <label for="FullName">Full Name * <span class="field-code">(FullName)</span></label>
                    <input type="text" id="FullName" name="FullName"
                           class="form-control <?= isset($errors['FullName']) ? 'is-invalid' : '' ?>"
                           value="<?= htmlspecialchars($_POST['FullName'] ?? $user['FullName']) ?>" required>
                </div>

                <div class="form-grid-2col">
                    <div class="form-group">
                        <label for="CampusEmail">Campus Email * <span class="field-code">(CampusEmail)</span></label>
                        <input type="email" id="CampusEmail" name="CampusEmail"
                               class="form-control <?= isset($errors['CampusEmail']) ? 'is-invalid' : '' ?>"
                               value="<?= htmlspecialchars($_POST['CampusEmail'] ?? $user['CampusEmail']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="PhoneNo">Phone Number * <span class="field-code">(PhoneNo)</span></label>
                        <input type="text" id="PhoneNo" name="PhoneNo"
                               class="form-control <?= isset($errors['PhoneNo']) ? 'is-invalid' : '' ?>"
                               value="<?= htmlspecialchars($_POST['PhoneNo'] ?? $user['PhoneNo']) ?>" required>
                    </div>
                </div>

                <div class="form-grid-2col">
                    <div class="form-group">
                        <label for="UserRole">Access Role * <span class="field-code">(UserRole)</span></label>
                        <select id="UserRole" name="UserRole" class="form-select">
                            <?php foreach (['Student', 'Staff', 'Technician', 'Admin'] as $r): ?>
                                <option value="<?= $r ?>" <?= ($_POST['UserRole'] ?? $user['UserRole']) === $r ? 'selected' : '' ?>><?= $r ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="AccountStatus">Account Status * <span class="field-code">(AccountStatus)</span></label>
                        <select id="AccountStatus" name="AccountStatus" class="form-select">
                            <?php foreach (['Active', 'Suspended', 'Inactive'] as $s): ?>
                                <option value="<?= $s ?>" <?= ($_POST['AccountStatus'] ?? $user['AccountStatus']) === $s ? 'selected' : '' ?>><?= $s ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="NewPassword">Reset Password <span class="field-code">(Optional — leave blank to keep current)</span></label>
                    <input type="password" id="NewPassword" name="NewPassword"
                           class="form-control <?= isset($errors['NewPassword']) ? 'is-invalid' : '' ?>"
                           placeholder="Enter new password (min 6 chars)">
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem;">
                    <a href="index.php" class="btn btn-cancel">Cancel</a>
                    <button type="submit" class="btn btn-primary-blue">Save User Changes</button>
                </div>
            </form>
        </div>

        <!-- Right Column: Metadata & Danger Zone (FR-1.4 Deactivate) -->
        <div style="display: flex; flex-direction: column; gap: 1.25rem;">
            <div class="ui-card" style="margin-bottom: 0;">
                <h2 style="font-size: 1.05rem; font-weight: 700; color: var(--text-heading); margin-bottom: 0.85rem;">
                    Account Metadata Summary
                </h2>
                <div style="display: flex; flex-direction: column; gap: 0.55rem; font-size: 0.9rem;">
                    <div><span style="color: var(--text-muted);">User ID:</span> <strong><?= htmlspecialchars($user['UserID']) ?></strong></div>
                    <div><span style="color: var(--text-muted);">Total Bookings:</span> <strong><?= $summary['total_bookings'] ?></strong></div>
                    <div><span style="color: var(--text-muted);">Completed Sessions:</span> <strong><?= $summary['completed_bookings'] ?></strong></div>
                    <div><span style="color: var(--text-muted);">No-Show Strikes:</span> <strong><?= $summary['no_show_count'] ?> / 3</strong></div>
                </div>
                <?php if ($user['UserRole'] !== 'Admin'): ?>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-top: 1rem; padding-top: 0.9rem; border-top: 1px solid var(--border-color);">
                        <a href="../booking/index.php?user_id=<?= urlencode($user['UserID']) ?>" class="btn btn-outline-blue" style="flex: 1; font-size: 0.84rem; padding: 0.45rem 0.75rem; text-align: center;">
                            View Bookings
                        </a>
                        <a href="../facility/index.php?for_user_id=<?= urlencode($user['UserID']) ?>" class="btn btn-primary-blue" style="flex: 1; font-size: 0.84rem; padding: 0.45rem 0.75rem; text-align: center;">
                            + Book for User
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="ui-card" style="margin-bottom: 0; border-color: #fecaca; background-color: #fef2f2;">
                <h3 style="font-size: 1rem; font-weight: 700; color: #991b1b; margin-bottom: 0.4rem;">
                    Account Lifecycle Control (FR-1.4)
                </h3>
                <p style="font-size: 0.86rem; color: #7f1d1d; margin-bottom: 1rem;">
                    Deactivating an account sets <code>AccountStatus = 'Inactive'</code> while preserving historical booking and maintenance records.
                </p>

                <?php if ($user['AccountStatus'] !== 'Inactive'): ?>
                    <form method="POST" onsubmit="return confirm('Are you sure you want to deactivate account <?= htmlspecialchars($user['UserID']) ?>? Historical bookings will be preserved.');">
                        <input type="hidden" name="action" value="deactivate">
                        <button type="submit" class="btn btn-danger-red">
                            Deactivate Account <?= htmlspecialchars($user['UserID']) ?>
                        </button>
                    </form>
                <?php else: ?>
                    <form method="POST">
                        <input type="hidden" name="action" value="reactivate">
                        <button type="submit" class="btn btn-primary-blue">
                            Reactivate Account <?= htmlspecialchars($user['UserID']) ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
