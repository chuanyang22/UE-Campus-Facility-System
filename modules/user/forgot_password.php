<?php
/**
 * Forgot Password Page (Request Reset Link via Gmail/Email)
 * AMCS2194 Mini Project — Module 1
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/UserService.php';
require_once __DIR__ . '/../../services/MailService.php';

$pageTitle = 'Forgot Password — UE Campus Facility Booking System';
$activeNav = 'profile';

$userService = new UserService();
$errorMsg    = '';
$successMsg  = '';
$demoLink    = '';
$email       = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $res   = $userService->createPasswordResetToken($email);

    if ($res['success']) {
        $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $dir      = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $resetUrl = "{$scheme}://{$host}{$dir}/reset_password.php?token=" . urlencode($res['token']);

        $mailRes = MailService::sendPasswordResetEmail($res['user']['CampusEmail'], $res['user']['FullName'], $resetUrl);
        if ($mailRes['sent']) {
            $successMsg = 'A password reset link has been sent to ' . htmlspecialchars($res['user']['CampusEmail']) . '. Please check your inbox (and spam folder).';
        } else {
            $errorMsg = 'Email could not be sent: ' . $mailRes['error'] . ' Please configure GMAIL_USER and GMAIL_APP_PASS in includes/mail_config.php.';
        }
    } else {
        $errorMsg = $res['message'];
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">Forgot Password</h1>
        <p class="page-subtitle">Enter your registered Gmail or campus email to receive a password reset link.</p>
    </div>
    <div>
        <a href="login.php" class="btn btn-cancel">&larr; Back to Sign In</a>
    </div>
</div>

<div style="max-width: 480px; margin: 0 auto;">
    <div class="ui-card">
        <?php if ($errorMsg !== ''): ?>
            <div class="alert-banner-red" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
                <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <?php if ($successMsg !== ''): ?>
            <div class="alert-banner-green" style="margin-bottom: 1.25rem; padding: 0.85rem 1rem; border-radius: 8px;">
                <?= $successMsg ?>
            </div>
        <?php endif; ?>

        <?php if ($demoLink !== ''): ?>
            <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 0.85rem 1rem; margin-bottom: 1.25rem; font-size: 0.86rem; word-break: break-all;">
                <strong>Reset Link:</strong><br>
                <a href="<?= htmlspecialchars($demoLink) ?>" style="color: #1d4ed8; font-weight: 700;">Click here to reset your password &rarr;</a>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="form-group">
                <label for="email">Registered Email Address</label>
                <input type="email" id="email" name="email" class="form-control"
                       placeholder="e.g. yourname@gmail.com"
                       value="<?= htmlspecialchars($email) ?>" required autofocus>
            </div>

            <button type="submit" class="btn btn-primary-blue" style="width: 100%; padding: 0.7rem; font-weight: 700;">
                Send Password Reset Link
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
