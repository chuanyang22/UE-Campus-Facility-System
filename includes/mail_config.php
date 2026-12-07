<?php
/**
 * Gmail SMTP Configuration Loader
 *
 * Real credentials live in includes/mail_config.local.php, which is git-ignored.
 * To set up email on your machine:
 *   copy includes/mail_config.local.example.php -> includes/mail_config.local.php
 *   and fill in your Gmail address + App Password.
 *
 * If the local file is missing, email sending is simply disabled
 * (MailService reports "Gmail SMTP is not configured").
 */

declare(strict_types=1);

$localMailConfig = __DIR__ . '/mail_config.local.php';
if (is_file($localMailConfig)) {
    require_once $localMailConfig;
}
unset($localMailConfig);

defined('GMAIL_USER')           || define('GMAIL_USER', '');
defined('GMAIL_APP_PASS')       || define('GMAIL_APP_PASS', '');
defined('GMAIL_FROM_NAME')      || define('GMAIL_FROM_NAME', 'UE Campus Facility System');
defined('EMAIL_REMAP')          || define('EMAIL_REMAP', []);
defined('EMAIL_REMAP_CATCHALL') || define('EMAIL_REMAP_CATCHALL', '');
// Trusted public base URL used in password-reset links (override in mail_config.local.php for production)
defined('APP_BASE_URL')         || define('APP_BASE_URL', 'http://localhost/UE-Campus-Facility-System');
