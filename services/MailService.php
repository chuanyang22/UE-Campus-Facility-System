<?php
/**
 * Gmail SMTP Mail Service (Pure PHP STARTTLS Socket)
 * AMCS2194 Mini Project — Password Reset & 2FA OTP Delivery
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/mail_config.php';

class MailService {
    public static function isConfigured(): bool {
        return trim(GMAIL_USER) !== '' && trim(GMAIL_APP_PASS) !== '';
    }

    /**
     * Remap decoy/campus test emails to a real inbox if configured in EMAIL_REMAP
     * or EMAIL_REMAP_CATCHALL (Hide My Email style).
     */
    public static function resolveRecipientEmail(string $toEmail): string {
        $normalized = strtolower(trim($toEmail));
        if (defined('EMAIL_REMAP') && is_array(EMAIL_REMAP)) {
            foreach (EMAIL_REMAP as $decoy => $real) {
                if (strtolower(trim((string)$decoy)) === $normalized && trim((string)$real) !== '') {
                    return trim((string)$real);
                }
            }
        }
        if (defined('EMAIL_REMAP_CATCHALL') && trim((string)EMAIL_REMAP_CATCHALL) !== '') {
            return trim((string)EMAIL_REMAP_CATCHALL);
        }
        return trim($toEmail);
    }

    public static function sendPasswordResetEmail(string $toEmail, string $toName, string $resetUrl): array {
        $subject = 'Reset Your Password — UE Campus Facility System';
        $html = "
            <div style='font-family: Segoe UI, Arial, sans-serif; max-width: 520px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px;'>
                <h2 style='color: #0f172a; margin-top: 0;'>Password Reset Request</h2>
                <p style='color: #334155;'>Hi " . htmlspecialchars($toName) . ",</p>
                <p style='color: #334155;'>We received a request to reset your password. Click the button below to choose a new password (valid for 15 minutes):</p>
                <p style='margin: 24px 0;'>
                    <a href='" . htmlspecialchars($resetUrl) . "' style='background: #2563eb; color: #ffffff; padding: 12px 22px; text-decoration: none; border-radius: 8px; font-weight: 700; display: inline-block;'>
                        Reset Password
                    </a>
                </p>
                <p style='color: #64748b; font-size: 13px;'>Or copy this link:<br>" . htmlspecialchars($resetUrl) . "</p>
                <p style='color: #64748b; font-size: 12px; margin-bottom: 0;'>If you did not request this, you can safely ignore this email.</p>
            </div>
        ";
        return self::sendGmailSmtp($toEmail, $toName, $subject, $html);
    }

    public static function send2faOtpEmail(string $toEmail, string $toName, string $otpCode): array {
        $subject = 'Your 2FA Login Verification Code — UE Campus Facility System';
        $html = "
            <div style='font-family: Segoe UI, Arial, sans-serif; max-width: 520px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px;'>
                <h2 style='color: #0f172a; margin-top: 0;'>2-Factor Login Verification</h2>
                <p style='color: #334155;'>Hi " . htmlspecialchars($toName) . ",</p>
                <p style='color: #334155;'>Use the 6-digit verification code below to complete your sign in (valid for 5 minutes):</p>
                <div style='background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 16px; text-align: center; margin: 20px 0;'>
                    <span style='font-size: 32px; font-weight: 800; letter-spacing: 6px; color: #1d4ed8;'>" . htmlspecialchars($otpCode) . "</span>
                </div>
                <p style='color: #64748b; font-size: 12px; margin-bottom: 0;'>Do not share this code with anyone.</p>
            </div>
        ";
        return self::sendGmailSmtp($toEmail, $toName, $subject, $html);
    }

    /**
     * Send email via smtp.gmail.com:587 (STARTTLS)
     */
    private static function sendGmailSmtp(string $toEmail, string $toName, string $subject, string $htmlBody): array {
        if (!self::isConfigured()) {
            return [
                'sent'       => false,
                'configured' => false,
                'error'      => 'Gmail SMTP is not configured yet in includes/mail_config.php.',
            ];
        }

        $user = str_replace(["\r", "\n"], '', trim(GMAIL_USER));
        $pass = str_replace(' ', '', trim(GMAIL_APP_PASS));
        $actualToEmail = str_replace(["\r", "\n"], '', self::resolveRecipientEmail($toEmail));
        $safeToName = str_replace(["\r", "\n", '<', '>'], '', trim($toName));
        $subject = str_replace(["\r", "\n"], '', $subject);
        if (strcasecmp($actualToEmail, trim($toEmail)) !== 0) {
            $subject .= ' [For: ' . str_replace(["\r", "\n"], '', $toEmail) . ']';
        }

        $socket = @stream_socket_client('tcp://smtp.gmail.com:587', $errno, $errstr, 12);
        if (!$socket) {
            return ['sent' => false, 'configured' => true, 'error' => "SMTP connect failed: {$errstr}"];
        }

        stream_set_timeout($socket, 12);
        $read = static function () use ($socket): string {
            $resp = '';
            while ($line = fgets($socket, 515)) {
                $resp .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $resp;
        };
        $cmd = static function (string $command) use ($socket, $read): string {
            fwrite($socket, $command . "\r\n");
            return $read();
        };

        $read(); // 220 banner
        $cmd('EHLO localhost');
        $tlsResp = $cmd('STARTTLS');
        if (!str_starts_with($tlsResp, '220')) {
            fclose($socket);
            return ['sent' => false, 'configured' => true, 'error' => 'STARTTLS failed: ' . trim($tlsResp)];
        }

        if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            return ['sent' => false, 'configured' => true, 'error' => 'TLS negotiation failed.'];
        }

        $cmd('EHLO localhost');
        $cmd('AUTH LOGIN');
        $cmd(base64_encode($user));
        $authResp = $cmd(base64_encode($pass));
        if (!str_starts_with($authResp, '235')) {
            fclose($socket);
            return ['sent' => false, 'configured' => true, 'error' => 'Gmail authentication failed. Check App Password.'];
        }

        $cmd("MAIL FROM:<{$user}>");
        $cmd("RCPT TO:<{$actualToEmail}>");
        $cmd('DATA');

        $headers = [
            'From: ' . str_replace(["\r", "\n"], '', GMAIL_FROM_NAME) . " <{$user}>",
            "To: {$safeToName} <{$actualToEmail}>",
            "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=",
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $htmlBody . "\r\n.";
        $dataResp = $cmd($message);
        $cmd('QUIT');
        fclose($socket);

        if (!str_starts_with($dataResp, '250')) {
            return ['sent' => false, 'configured' => true, 'error' => 'Send failed: ' . trim($dataResp)];
        }

        return ['sent' => true, 'configured' => true, 'error' => '', 'delivered_to' => $actualToEmail];
    }
}
