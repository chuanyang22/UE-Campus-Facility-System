<?php
/**
 * Gmail SMTP Configuration
 * To send real emails via Gmail:
 * 1. Enable 2-Step Verification on your Google Account.
 * 2. Create an App Password at https://myaccount.google.com/apppasswords
 * 3. Fill in GMAIL_USER and GMAIL_APP_PASS below.
 */

declare(strict_types=1);

define('GMAIL_USER', 'teechuanyang0322@gmail.com');        // e.g. 'youraccount@gmail.com'
define('GMAIL_APP_PASS', 'cgcc vxjw npzi fdab');    // e.g. 'abcd efgh ijkl mnop' (16-char App Password)
define('GMAIL_FROM_NAME', 'UE Campus Facility System');

/**
 * Decoy-to-Real Email Remapping (Hide My Email style for testing)
 * Map any campus/decoy email address to a real inbox so password resets
 * and 2FA codes deliver to your real email without creating new accounts.
 * Example:
 *   'a240112@campus.edu.my' => 'your.real.email@gmail.com',
 */
define('EMAIL_REMAP', [
    'a240112@campus.edu.my' => 'teechuanyang0322@gmail.com',
]);

/**
 * Optional Catch-All Redirect for testing (leave '' to disable).
 * If set to a real email address, any email not listed in EMAIL_REMAP
 * will also be redirected here instead of the decoy address.
 */
define('EMAIL_REMAP_CATCHALL', '');
