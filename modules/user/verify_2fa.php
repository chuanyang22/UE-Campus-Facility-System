<?php
/**
 * 2-Factor Authentication (2FA) OTP Verification Page
 * AMCS2194 Mini Project — Module 1
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
AuthService::enforceCsrf('verify_2fa.php');
require_once __DIR__ . '/../../services/UserService.php';
require_once __DIR__ . '/../../services/MailService.php';

$pageTitle = '2FA Verification — UE Campus Facility Booking System';
$activeNav = 'profile';

$pending = $_SESSION['pending_2fa'] ?? null;
if (!$pending || empty($pending['user']['UserID'])) {
    header('Location: login.php');
    exit;
}

$userService = new UserService();
$user        = $pending['user'];
$errorMsg    = '';
$infoMsg     = !empty($pending['mail_sent']) ? ($pending['delivery_note'] ?? '') : '';
if (empty($pending['mail_sent']) && !empty($pending['delivery_note'])) {
    $errorMsg = $pending['delivery_note'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'verify';

    if ($action === 'resend') {
        $otpData = $userService->createLoginOtp($user['UserID']);
        $mailRes = MailService::send2faOtpEmail($user['CampusEmail'], $user['FullName'], $otpData['otp_code']);

        if ($mailRes['sent']) {
            $infoMsg  = 'A new 6-digit verification code has been sent to ' . $user['CampusEmail'] . '. Please check your inbox.';
            $errorMsg = '';
        } else {
            $infoMsg  = '';
            $errorMsg = 'Email could not be sent: ' . $mailRes['error'] . ' Please configure GMAIL_USER and GMAIL_APP_PASS in includes/mail_config.php.';
        }
        $_SESSION['pending_2fa']['delivery_note'] = $mailRes['sent'] ? $infoMsg : $errorMsg;
        $_SESSION['pending_2fa']['mail_sent']     = $mailRes['sent'];
    } else {
        $code = (string)($_POST['otp_code'] ?? '');
        $res  = $userService->verifyLoginOtp($user['UserID'], $code);

        if ($res['success']) {
            if (!headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = $user;
            if (!empty($pending['remember_me'])) {
                AuthService::setRememberCookie($user['UserID'], (string)($pending['identifier'] ?? ''));
                AuthService::setTrusted2faCookie($user['UserID']);
            } else {
                AuthService::clearRememberCookie();
                AuthService::clearTrusted2faCookie();
            }
            unset($_SESSION['pending_2fa']);

            AuthService::setFlash('success', 'Welcome back, ' . $user['FullName'] . '!');
            $target = $_SESSION['redirect_after_login'] ?? '';
            unset($_SESSION['redirect_after_login']);

            if ($user['UserRole'] === 'Technician') {
                header('Location: ../maintenance/index.php');
            } elseif ($target !== '') {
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
            $errorMsg = $res['message'];
        }
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">2-Factor Verification</h1>
        <p class="page-subtitle">Enter the 6-digit security code sent to your email to finish signing in.</p>
    </div>
    <div>
        <a href="login.php" class="btn btn-cancel">&larr; Back to Sign In</a>
    </div>
</div>

<div style="max-width: 460px; margin: 0 auto;">
    <div class="ui-card">
        <div style="font-size: 0.9rem; color: var(--text-body); margin-bottom: 1.15rem;">
            Signing in as <strong><?= htmlspecialchars($user['FullName']) ?></strong> (<?= htmlspecialchars($user['UserRole']) ?>).
        </div>

        <?php if ($infoMsg !== ''): ?>
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 8px; padding: 0.85rem 1rem; margin-bottom: 1.15rem; font-size: 0.88rem;">
                <?= htmlspecialchars($infoMsg) ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg !== ''): ?>
            <div class="alert-banner-red" style="margin-bottom: 1.15rem; padding: 0.85rem 1rem; border-radius: 8px;">
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <input type="hidden" name="action" value="verify">
            <div class="form-group">
                <label for="otp_code">6-Digit Verification Code</label>
                <input type="text" id="otp_code" name="otp_code" class="form-control"
                       maxlength="6" inputmode="numeric" pattern="\d{6}"
                       placeholder="e.g. 123456"
                       style="font-size: 1.35rem; font-weight: 700; letter-spacing: 6px; text-align: center;"
                       required autofocus>
            </div>

            <button type="submit" class="btn btn-primary-blue" style="width: 100%; padding: 0.7rem; font-weight: 700; margin-bottom: 0.75rem;">
                Verify &amp; Sign In
            </button>
        </form>

        <form method="POST" style="text-align: center; margin: 0;">
            <input type="hidden" name="action" value="resend">
            <button type="submit" style="background: none; border: none; color: var(--primary-blue); font-size: 0.88rem; font-weight: 600; cursor: pointer; text-decoration: underline;">
                Didn't receive the code? Resend 6-digit code
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
