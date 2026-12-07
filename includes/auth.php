<?php
/**
 * Auth & Session Management Helper
 * AMCS2194 Mini Project — Supports S240112 (Student), T0001 (Technician) & A0012 (Admin)
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

/**
 * Safely encode a value as a JS string literal (safe inside <script> and HTML attributes).
 */
function js_str($value): string {
    $json = json_encode((string)$value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    return $json === false ? '""' : $json;
}

/**
 * Safely encode a value as a JS string literal inside a double-quoted HTML attribute (e.g. onclick="...").
 */
function js_attr($value): string {
    return htmlspecialchars(js_str($value), ENT_QUOTES, 'UTF-8');
}

class AuthService {
    private const REMEMBER_COOKIE = 'ue_remember_token';
    private const REMEMBER_ID_COOKIE = 'ue_remember_id';

    public static function ensureDemoUsers(): void {
        try {
            $db = getDB();
            $db->exec("ALTER TABLE user ADD COLUMN IF NOT EXISTS AvatarPath VARCHAR(255) DEFAULT NULL");
            $db->exec("INSERT IGNORE INTO user (UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, PasswordHash) VALUES
                ('S240112', 'Shivendra (Student)', 's-s240112@student.campus.edu', '012-3456789', 'Student', 'Active', '\$2y\$10\$e8wFwO4q49tX6iV0v3cQyeC.kR11GfZo23YhZz6Lqm8.W4E2Z9jKm'),
                ('A0012', 'Facility Administrator', 'fa-a0012@admin.campus.edu', '019-9988770', 'Admin', 'Active', '\$2y\$10\$e8wFwO4q49tX6iV0v3cQyeC.kR11GfZo23YhZz6Lqm8.W4E2Z9jKm')");
        } catch (Throwable $e) {}
    }

    public static function getDemoUsers(): array {
        self::ensureDemoUsers();
        $db = getDB();
        $stmt = $db->query('SELECT UserID, FullName, CampusEmail, UserRole, AccountStatus FROM user WHERE UserID IN ("S240112", "T0001", "A0012", "S001001", "A1004") ORDER BY UserRole DESC, UserID ASC');
        return $stmt->fetchAll();
    }

    public static function setActiveUser(string $userId): bool {
        self::ensureDemoUsers();
        $db = getDB();
        $stmt = $db->prepare('SELECT UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, AvatarPath FROM user WHERE UserID = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if ($user && ($user['AccountStatus'] ?? '') === 'Active') {
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
            $_SESSION['user'] = $user;
            return true;
        }
        return false;
    }

    private static function isHttps(): bool {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    private static function rememberSecret(): string {
        static $secret = null;
        if ($secret !== null) {
            return $secret;
        }
        $file = __DIR__ . '/remember_secret.key';
        $secret = is_file($file) ? trim((string)file_get_contents($file)) : '';
        if ($secret === '') {
            $secret = bin2hex(random_bytes(32));
            @file_put_contents($file, $secret, LOCK_EX);
        }
        return $secret;
    }

    private static function rememberSignature(string $uid, int $exp, string $pwHash): string {
        return hash_hmac('sha256', $uid . '|' . $exp . '|' . hash('sha256', $pwHash), self::rememberSecret());
    }

    public static function setRememberCookie(string $userId, string $identifier = ''): void {
        $stmt = getDB()->prepare('SELECT PasswordHash FROM user WHERE UserID = ?');
        $stmt->execute([$userId]);
        $pwHash = (string)$stmt->fetchColumn();
        if ($pwHash === '') {
            return;
        }
        $exp = time() + (30 * 24 * 60 * 60); // 30 days
        $val = base64_encode($userId . '|' . $exp . '|' . self::rememberSignature($userId, $exp, $pwHash));
        setcookie(self::REMEMBER_COOKIE, $val, [
            'expires'  => $exp,
            'path'     => '/',
            'secure'   => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        if ($identifier !== '') {
            setcookie(self::REMEMBER_ID_COOKIE, $identifier, [
                'expires'  => $exp,
                'path'     => '/',
                'secure'   => self::isHttps(),
                'samesite' => 'Lax',
            ]);
        }
    }

    public static function getRememberedIdentifier(): string {
        return trim((string)($_COOKIE[self::REMEMBER_ID_COOKIE] ?? ''));
    }

    public static function clearRememberCookie(): void {
        setcookie(self::REMEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
    }

    private static function tryAutoLoginFromCookie(): void {
        if (isset($_SESSION['user']) || empty($_COOKIE[self::REMEMBER_COOKIE])) {
            return;
        }
        $decoded = base64_decode((string)$_COOKIE[self::REMEMBER_COOKIE], true);
        if (!$decoded || substr_count($decoded, '|') < 2) {
            return;
        }
        [$uid, $expRaw, $sig] = explode('|', $decoded, 3);
        $exp = (int)$expRaw;
        if ($uid === '' || $exp <= time()) {
            return;
        }
        try {
            $stmt = getDB()->prepare('SELECT PasswordHash FROM user WHERE UserID = ?');
            $stmt->execute([$uid]);
            $pwHash = (string)$stmt->fetchColumn();
        } catch (Throwable $e) {
            return;
        }
        if ($pwHash === '') {
            return;
        }
        if (hash_equals(self::rememberSignature($uid, $exp, $pwHash), $sig)) {
            self::setActiveUser($uid);
        }
    }

    public static function isLoggedIn(): bool {
        self::tryAutoLoginFromCookie();
        if (empty($_SESSION['user']['UserID'])) {
            return false;
        }

        // Re-verify account status & role from the database (once per request per user)
        static $verified = [];
        $uid = (string)$_SESSION['user']['UserID'];
        if (!array_key_exists($uid, $verified)) {
            $verified[$uid] = false;
            try {
                $stmt = getDB()->prepare('SELECT UserRole, AccountStatus FROM user WHERE UserID = ?');
                $stmt->execute([$uid]);
                $row = $stmt->fetch();
                if ($row && $row['AccountStatus'] === 'Active') {
                    $_SESSION['user']['UserRole']      = $row['UserRole'];
                    $_SESSION['user']['AccountStatus'] = $row['AccountStatus'];
                    $verified[$uid] = true;
                }
            } catch (Throwable $e) {
                error_log('Session verification failed: ' . $e->getMessage());
            }
        }
        if (!$verified[$uid]) {
            unset($_SESSION['user']);
            return false;
        }
        return true;
    }

    public static function getCurrentUser(): array {
        if (!self::isLoggedIn()) {
            return [
                'UserID'        => '',
                'FullName'      => 'Guest',
                'CampusEmail'   => '',
                'PhoneNo'       => '',
                'UserRole'      => 'Guest',
                'AccountStatus' => 'Guest',
            ];
        }
        return $_SESSION['user'];
    }

    public static function logout(): void {
        unset($_SESSION['user']);
        self::clearRememberCookie();
    }

    public static function requireLogin(string $redirectAfter = ''): void {
        if (self::isLoggedIn()) {
            return;
        }
        if ($redirectAfter !== '') {
            $_SESSION['redirect_after_login'] = $redirectAfter;
        }
        self::setFlash('info', 'Please sign in or register an account to continue with your booking.');
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $baseUrl = (strpos($scriptName, '/UE-Campus-Facility-System') !== false)
            ? '/UE-Campus-Facility-System/'
            : '/';
        header('Location: ' . $baseUrl . 'modules/user/login.php?from_guard=1');
        exit;
    }

    public static function isAdmin(): bool {
        $user = self::getCurrentUser();
        return ($user['UserRole'] ?? '') === 'Admin';
    }

    public static function isTechnician(): bool {
        $user = self::getCurrentUser();
        return ($user['UserRole'] ?? '') === 'Technician';
    }

    public static function isMaintenanceStaff(): bool {
        $user = self::getCurrentUser();
        return in_array($user['UserRole'] ?? '', ['Admin', 'Technician'], true);
    }

    public static function isStudent(): bool {
        $user = self::getCurrentUser();
        return ($user['UserRole'] ?? '') === 'Student';
    }

    public static function setFlash(string $type, string $message): void {
        $_SESSION['flash'] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    public static function getFlash(): ?array {
        if (isset($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }
        return null;
    }

    public static function getCsrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string)$_SESSION['csrf_token'];
    }

    public static function sanitizeRedirectTarget(string $target, string $fallback = 'index.php'): string {
        $target = trim($target);
        if ($target === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $target) || str_contains($target, '\\') || str_contains($target, "\r") || str_contains($target, "\n")) {
            return $fallback;
        }
        return $target;
    }

    public static function verifyCsrfToken(?string $token): bool {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (!is_string($token) || $token === '' || $sessionToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $token);
    }

    /**
     * Reject any POST request that lacks a valid CSRF token (redirects to $redirect).
     */
    public static function enforceCsrf(string $redirect = 'index.php'): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return;
        }
        if (!self::verifyCsrfToken(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : null)) {
            self::setFlash('danger', 'Invalid or expired security token. Please try again.');
            header('Location: ' . $redirect);
            exit;
        }
    }
}

// Handle logout GET request
if (isset($_GET['logout'])) {
    AuthService::logout();
    AuthService::setFlash('info', 'You have signed out.');
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
    if (!preg_match('#^/[A-Za-z0-9_\-./]*$#', $path)) {
        $path = '/';
    }
    header('Location: ' . $path);
    exit;
}
