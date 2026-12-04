<?php
/**
 * TEMPLATE for local mail credentials.
 *
 * Setup:
 *   1. Copy this file to includes/mail_config.local.php
 *   2. Enable 2-Step Verification on the sender Google account.
 *   3. Create an App Password at https://myaccount.google.com/apppasswords
 *   4. Fill in the values below.
 *
 * mail_config.local.php is git-ignored, so your password never gets committed.
 */

declare(strict_types=1);

define('GMAIL_USER', 'your.sender@gmail.com');
define('GMAIL_APP_PASS', 'abcd efgh ijkl mnop');
define('GMAIL_FROM_NAME', 'UE Campus Facility System');

/**
 * Decoy-to-Real Email Remapping (Hide My Email style, for testing).
 * Emails addressed to the decoy (left) are delivered to the real inbox (right).
 */
define('EMAIL_REMAP', [
    // 'a240112@student.campus.edu' => 'your.real.email@gmail.com',
]);

/**
 * Optional catch-all: redirect every unmapped email here ('' = disabled).
 */
define('EMAIL_REMAP_CATCHALL', '');
