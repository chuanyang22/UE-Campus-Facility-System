<?php
/**
 * Reset Password Page (Opened from Email Link — Clean Branded Layout without Sidebar/Profile Controls)
 * AMCS2194 Mini Project — Module 1
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/i18n.php';
$currentLang = I18n::getLang();
I18n::startOutputTranslation();
AuthService::enforceCsrf('forgot_password.php');
require_once __DIR__ . '/../../services/UserService.php';

$userService = new UserService();
$token       = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenInfo   = $userService->verifyResetToken($token);
$errorMsg    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPass     = (string)($_POST['new_password'] ?? '');
    $confirmPass = (string)($_POST['confirm_password'] ?? '');

    $res = $userService->resetPasswordWithToken($token, $newPass, $confirmPass);
    if ($res['success']) {
        AuthService::setFlash('success', $res['message']);
        header('Location: login.php');
        exit;
    } else {
        $errorMsg = $res['message'];
    }
}

$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$baseUrl    = (strpos($scriptName, '/UE-Campus-Facility-System') !== false) ? '/UE-Campus-Facility-System/' : '/';
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($currentLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — UE Campus Facility Booking System</title>
    <link rel="stylesheet" href="<?= $baseUrl ?>assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/style.css') ?: time() ?>">
</head>
<body style="min-height: 100vh; display: flex; flex-direction: column; background: var(--body-bg);">

<!-- Clean Branded Top Bar (No User/Guest Profile Controls) -->
<header class="navbar-top">
    <div class="nav-container" style="max-width: 100%; padding: 0;">
        <div style="display: flex; align-items: center; gap: 0.75rem;">
            <div style="width: 32px; height: 32px; border-radius: 8px; background: linear-gradient(135deg, #2563eb, #1d4ed8); display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 21h18"></path>
                    <path d="M5 21V7l7-4 7 4v14"></path>
                    <path d="M9 21v-6h6v6"></path>
                </svg>
            </div>
            <span class="brand-title">UE Campus Facility Booking System</span>
        </div>
    </div>
</header>

<main class="main-wrapper" style="flex: 1; display: flex; flex-direction: column; justify-content: center; max-width: 520px; width: 100%; margin: 2rem auto;">
    <div class="page-header-row" style="margin-bottom: 1rem;">
        <div>
            <h1 class="page-title">Reset Password</h1>
            <p class="page-subtitle">Enter your new password below to regain access to your account.</p>
        </div>
    </div>

    <div class="ui-card" style="margin-bottom: 0;">
        <?php if (!$tokenInfo): ?>
            <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.9rem 1rem; border-radius: 8px;">
                This password reset link is invalid or has expired.
            </div>
            <a href="forgot_password.php" class="btn btn-primary-blue" style="width: 100%; text-align: center; display: block;">
                Request a New Reset Link
            </a>
        <?php else: ?>
            <?php if ($errorMsg !== ''): ?>
                <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
                    <?= htmlspecialchars($errorMsg) ?>
                </div>
            <?php endif; ?>

            <form method="POST" novalidate>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input type="password" id="new_password" name="new_password" class="form-control"
                               style="padding-right: 2.75rem; width: 100%;"
                               placeholder="At least 6 characters" required autofocus>
                        <button type="button" onclick="toggleResetEye('new_password', this)"
                                aria-label="Show or hide password"
                                style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <div style="position: relative; display: flex; align-items: center;">
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control"
                               style="padding-right: 2.75rem; width: 100%;"
                               placeholder="Repeat new password" required>
                        <button type="button" onclick="toggleResetEye('confirm_password', this)"
                                aria-label="Show or hide confirm password"
                                style="position: absolute; right: 0.65rem; background: none; border: none; cursor: pointer; color: var(--text-muted); padding: 0.25rem; display: flex; align-items: center;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary-blue" style="width: 100%; padding: 0.7rem; font-weight: 700;">
                    Update Password
                </button>
            </form>
        <?php endif; ?>
    </div>
</main>

<footer class="footer-master">
    <div class="footer-container">
        <div class="footer-info">
            <p><strong>AMCS2194 Mini Project — UE Campus Facility Booking System</strong></p>
            <p>Tunku Abdul Rahman University of Management and Technology (TAR UMT)</p>
            <p>&copy; <?= date('Y') ?> Assignment Team. All rights reserved.</p>
        </div>
    </div>
</footer>

<script>
(function () {
    var csrfToken = <?= json_encode(AuthService::getCsrfToken()) ?>;
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(function (f) {
            if ((f.getAttribute('method') || '').toLowerCase() !== 'post') return;
            if (f.querySelector('input[name="csrf_token"]')) return;
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = 'csrf_token'; i.value = csrfToken;
            f.appendChild(i);
        });
    });
})();
</script>
<script>
function toggleResetEye(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input) return;
    var isHidden = input.type === 'password';
    input.type = isHidden ? 'text' : 'password';
    btn.style.color = isHidden ? 'var(--primary-blue)' : 'var(--text-muted)';
}
</script>
</body>
</html>
