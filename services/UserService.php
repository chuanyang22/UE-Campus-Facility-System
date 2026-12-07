<?php
/**
 * Business Services Tier: User Account & Profile Management Service
 * AMCS2194 Mini Project — Module 1 (FR-1.1 to FR-1.4)
 * Student 1: Tee Chuan Yang
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

class UserService {
    private PDO $db;

    public function __construct() {
        $this->db = getDB();
        $this->ensureSchemaReady();
    }

    private function ensureSchemaReady(): void {
        try {
            $this->db->exec("ALTER TABLE user ADD COLUMN IF NOT EXISTS AvatarPath VARCHAR(255) DEFAULT NULL");
            $this->db->exec("ALTER TABLE user ADD COLUMN IF NOT EXISTS DateOfBirth DATE DEFAULT NULL");
            $this->db->exec("ALTER TABLE user ADD COLUMN IF NOT EXISTS Gender VARCHAR(20) DEFAULT NULL");
            $this->db->exec("CREATE TABLE IF NOT EXISTS password_resets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                UserID VARCHAR(10) NOT NULL,
                TokenHash VARCHAR(64) NOT NULL,
                ExpiresAt DATETIME NOT NULL,
                CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->exec("CREATE TABLE IF NOT EXISTS login_otps (
                id INT AUTO_INCREMENT PRIMARY KEY,
                UserID VARCHAR(10) NOT NULL,
                OtpHash VARCHAR(64) NOT NULL,
                ExpiresAt DATETIME NOT NULL,
                CreatedAt DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->exec("ALTER TABLE login_otps ADD COLUMN IF NOT EXISTS Attempts INT NOT NULL DEFAULT 0");
        } catch (Throwable $e) {}
        // Foreign keys (match campus_facility_db.sql); errors ignored if already present
        foreach ([
            'ALTER TABLE password_resets ADD CONSTRAINT fk_pw_reset_user FOREIGN KEY (UserID) REFERENCES user (UserID) ON DELETE CASCADE ON UPDATE CASCADE',
            'ALTER TABLE login_otps ADD CONSTRAINT fk_login_otp_user FOREIGN KEY (UserID) REFERENCES user (UserID) ON DELETE CASCADE ON UPDATE CASCADE',
        ] as $fkSql) {
            try {
                $this->db->exec($fkSql);
            } catch (Throwable $e) {}
        }
    }

    /**
     * 1.1 Register / Create New User Account (FR-1.1)
     */
    public function registerUser(array $data, bool $allowAdminRoles = false): array {
        $errors = $this->validateRegistrationInput($data, $allowAdminRoles);
        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please correct the validation errors in the registration form.',
                'errors'  => $errors,
                'user_id' => null,
            ];
        }

        $userId      = trim((string)$data['UserID']);
        $fullName    = trim((string)$data['FullName']);
        $campusEmail = strtolower(trim((string)$data['CampusEmail']));
        $phoneNo     = trim((string)$data['PhoneNo']);
        $userRole    = trim((string)($data['UserRole'] ?? 'Student'));
        $password    = (string)$data['Password'];
        $status      = $allowAdminRoles ? trim((string)($data['AccountStatus'] ?? 'Active')) : 'Active';

        $passwordHash = password_hash($password, PASSWORD_BCRYPT);

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO user (UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, PasswordHash)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $fullName,
                $campusEmail,
                $phoneNo,
                $userRole,
                $status,
                $passwordHash,
            ]);

            return [
                'success' => true,
                'message' => "Account {$userId} ({$fullName}) registered successfully.",
                'errors'  => [],
                'user_id' => $userId,
            ];
        } catch (PDOException $e) {
            error_log('UserService::registerUser error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Database error while creating user account.',
                'errors'  => ['general' => 'Could not create account. Please try again.'],
                'user_id' => null,
            ];
        }
    }

    /**
     * Required institutional email domain suffix for a given user role.
     */
    public static function getRequiredEmailDomainForRole(string $role): string {
        return match ($role) {
            'Admin'      => '@admin.campus.edu',
            'Technician' => '@tech.campus.edu',
            'Staff'      => '@staff.campus.edu',
            default      => '@student.campus.edu',
        };
    }

    /**
     * Extract lowercase initials from a user's full name (ignoring parenthesized notes).
     * Example: "Tee Chuan Yang" -> "tcy", "Encik Hafiz Rahman" -> "ehr"
     */
    public static function buildNameInitials(string $fullName): string {
        $cleaned = trim((string)preg_replace('/\([^)]*\)/', ' ', $fullName));
        if ($cleaned === '') {
            $cleaned = trim($fullName);
        }
        $parts = preg_split('/[\s,._\/-]+/', strtolower($cleaned)) ?: [];
        $initials = '';
        foreach ($parts as $part) {
            $letters = preg_replace('/[^a-z]/', '', $part);
            if ($letters !== '') {
                $initials .= $letters[0];
            }
        }
        return $initials !== '' ? $initials : 'u';
    }

    /**
     * Build the expected institutional campus email in {initials}-{id}{domain} format.
     */
    public static function generateExpectedCampusEmail(string $fullName, string $userId, string $role): string {
        $initials = self::buildNameInitials($fullName);
        $idLower  = strtolower(preg_replace('/\s+/', '', trim($userId)));
        $domain   = self::getRequiredEmailDomainForRole($role);
        return "{$initials}-{$idLower}{$domain}";
    }

    /**
     * Validate UserID format against the required prefix and digit count per role.
     * - Student: 'S' + 6 digits (e.g. S000001)
     * - Admin: 'A' + 4 digits (e.g. A0001)
     * - Technician: 'T' + 4 digits (e.g. T0001)
     * - Staff: 'U' + 4 digits (e.g. U0001)
     */
    public static function validateUserIdForRole(string $userId, string $role): ?string {
        return match ($role) {
            'Admin'      => preg_match('/^A[0-9]{4}$/', $userId)
                ? null
                : "Admin ID must start with 'A' followed by 4 digits (e.g. A0001).",
            'Technician' => preg_match('/^T[0-9]{4}$/', $userId)
                ? null
                : "Technician ID must start with 'T' followed by 4 digits (e.g. T0001).",
            'Staff'      => preg_match('/^U[0-9]{4}$/', $userId)
                ? null
                : "Staff ID must start with 'U' followed by 4 digits (e.g. U0001).",
            default      => preg_match('/^S[0-9]{6}$/', $userId)
                ? null
                : "Student ID must start with 'S' followed by 6 digits (e.g. S000001).",
        };
    }

    /**
     * Validate registration / creation fields
     */
    private function validateRegistrationInput(array $data, bool $allowAdminRoles): array {
        $errors = [];

        $allowedRoles = $allowAdminRoles
            ? ['Student', 'Staff', 'Technician', 'Admin']
            : ['Student', 'Staff'];
        $role = trim((string)($data['UserRole'] ?? ''));
        if (!in_array($role, $allowedRoles, true)) {
            $errors['UserRole'] = 'Please select a valid user role.';
        }

        $userId = trim((string)($data['UserID'] ?? ''));
        if ($userId === '') {
            $errors['UserID'] = 'User ID is required.';
        } elseif (($idErr = self::validateUserIdForRole($userId, $role !== '' ? $role : 'Student')) !== null) {
            $errors['UserID'] = $idErr;
        } elseif ($this->userIdExists($userId)) {
            $errors['UserID'] = "User ID '{$userId}' is already registered.";
        }

        $fullName = trim((string)($data['FullName'] ?? ''));
        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100 || !preg_match('/[A-Za-z]/', $fullName)) {
            $errors['FullName'] = 'Full name must be 2–100 characters and contain letters.';
        }

        $requiredDomain = self::getRequiredEmailDomainForRole($role !== '' ? $role : 'Student');
        $email = strtolower(trim((string)($data['CampusEmail'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['CampusEmail'] = "Please enter a valid institutional email ending with {$requiredDomain}.";
        } elseif (!str_ends_with($email, $requiredDomain)) {
            $errors['CampusEmail'] = "Email for {$role} accounts must end with {$requiredDomain}.";
        } elseif (!isset($errors['UserID']) && !isset($errors['FullName']) && !isset($errors['UserRole'])) {
            $expectedEmail = self::generateExpectedCampusEmail($fullName, $userId, $role);
            if ($email !== $expectedEmail) {
                $errors['CampusEmail'] = "Email must follow the initials-ID format: {$expectedEmail}.";
            }
        }
        if (!isset($errors['CampusEmail'])) {
            if (mb_strlen($email) > 100) {
                $errors['CampusEmail'] = 'Email must not exceed 100 characters.';
            } elseif ($this->emailExists($email)) {
                $errors['CampusEmail'] = 'This campus email is already registered.';
            }
        }

        $phone = trim((string)($data['PhoneNo'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phone);
        if ($phone === '' || !preg_match('/^[0-9+\-\s]{8,15}$/', $phone) || strlen($phoneDigits) < 8) {
            $errors['PhoneNo'] = 'Phone number must contain 8–15 digits (e.g., 012-3456789).';
        }

        $password = (string)($data['Password'] ?? '');
        $confirm  = (string)($data['ConfirmPassword'] ?? '');
        if (strlen($password) < 6) {
            $errors['Password'] = 'Password must be at least 6 characters long.';
        } elseif ($password !== $confirm) {
            $errors['ConfirmPassword'] = 'Password confirmation does not match.';
        }

        return $errors;
    }

    /**
     * 1.2 Authenticate User by UserID or CampusEmail (FR-1.2)
     */
    public function authenticate(string $identifier, string $password): array {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return [
                'success' => false,
                'message' => 'Please enter both your ID/Email and password.',
                'user'    => null,
            ];
        }

        $stmt = $this->db->prepare(
            'SELECT UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, BookingBanUntil, AvatarPath, PasswordHash
             FROM user
             WHERE UserID = ? OR LOWER(CampusEmail) = LOWER(?)
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['PasswordHash'])) {
            return [
                'success' => false,
                'message' => 'Invalid login credentials. Please check your ID/Email and password.',
                'user'    => null,
            ];
        }

        if ($user['AccountStatus'] !== 'Active') {
            return [
                'success' => false,
                'message' => "Your account is currently {$user['AccountStatus']}. Please contact a Facility Administrator.",
                'user'    => null,
            ];
        }

        unset($user['PasswordHash']);

        return [
            'success' => true,
            'message' => 'Login successful. Welcome back, ' . $user['FullName'] . '!',
            'user'    => $user,
        ];
    }

    /**
     * 1.2 Retrieve Single User Profile (FR-1.2)
     */
    public function getUserById(string $userId): ?array {
        $stmt = $this->db->prepare(
            'SELECT UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, BookingBanUntil, StrikeResetAt, AvatarPath, DateOfBirth, Gender
             FROM user
             WHERE UserID = ?
             LIMIT 1'
        );
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * 1.2 Retrieve Booking History Summary for Profile Page (FR-1.2)
     */
    public function getUserBookingSummary(string $userId): array {
        $stmt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_bookings,
                SUM(CASE WHEN BookingStatus IN ('Confirmed', 'Checked-In') THEN 1 ELSE 0 END) AS active_bookings,
                SUM(CASE WHEN BookingStatus = 'Completed' THEN 1 ELSE 0 END) AS completed_bookings,
                SUM(CASE WHEN BookingStatus = 'No-Show' THEN 1 ELSE 0 END) AS no_show_count,
                SUM(CASE WHEN BookingStatus = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_bookings
             FROM booking
             WHERE UserID = ?"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        $resetStmt = $this->db->prepare("SELECT StrikeResetAt FROM user WHERE UserID = ?");
        $resetStmt->execute([$userId]);
        $resetAt = $resetStmt->fetchColumn() ?: null;

        // Same 3-day independent strike expiry as BookingService::getUserPenaltyStatus()
        $nsSql = "SELECT COUNT(*) FROM booking
                  WHERE UserID = ? AND BookingStatus = 'No-Show'
                    AND DATE_ADD(CONCAT(BookingDate, ' ', StartTime), INTERVAL 15 MINUTE) > DATE_SUB(NOW(), INTERVAL 3 DAY)";
        $nsParams = [$userId];
        if ($resetAt) {
            $nsSql .= " AND CONCAT(BookingDate, ' ', StartTime) > ?";
            $nsParams[] = $resetAt;
        }
        $nsStmt = $this->db->prepare($nsSql);
        $nsStmt->execute($nsParams);
        $activeNoShows = (int)$nsStmt->fetchColumn();

        return [
            'total_bookings'     => (int)($row['total_bookings'] ?? 0),
            'active_bookings'    => (int)($row['active_bookings'] ?? 0),
            'completed_bookings' => (int)($row['completed_bookings'] ?? 0),
            'no_show_count'      => min(3, $activeNoShows),
            'cancelled_bookings' => (int)($row['cancelled_bookings'] ?? 0),
        ];
    }

    /**
     * 1.2 Admin Retrieve Filtered User List (FR-1.2)
     */
    public function getUsers(array $filters = []): array {
        $sql = 'SELECT UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, BookingBanUntil
                FROM user
                WHERE 1=1';
        $params = [];

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= ' AND (UserID LIKE ? OR FullName LIKE ? OR CampusEmail LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $role = trim((string)($filters['role'] ?? ''));
        if ($role !== '' && in_array($role, ['Student', 'Staff', 'Admin', 'Technician'], true)) {
            $sql .= ' AND UserRole = ?';
            $params[] = $role;
        }

        $status = trim((string)($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, ['Active', 'Suspended', 'Inactive'], true)) {
            $sql .= ' AND AccountStatus = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY FIELD(AccountStatus, "Active", "Suspended", "Inactive"), UserRole ASC, UserID ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Admin KPI Statistics
     */
    public function getStatistics(): array {
        $stmt = $this->db->query(
            "SELECT
                COUNT(*) AS total_users,
                SUM(CASE WHEN AccountStatus = 'Active' THEN 1 ELSE 0 END) AS active_users,
                SUM(CASE WHEN AccountStatus = 'Suspended' THEN 1 ELSE 0 END) AS suspended_users,
                SUM(CASE WHEN AccountStatus = 'Inactive' THEN 1 ELSE 0 END) AS inactive_users
             FROM user"
        );
        $row = $stmt->fetch();

        return [
            'total_users'     => (int)($row['total_users'] ?? 0),
            'active_users'    => (int)($row['active_users'] ?? 0),
            'suspended_users' => (int)($row['suspended_users'] ?? 0),
            'inactive_users'  => (int)($row['inactive_users'] ?? 0),
        ];
    }

    /**
     * 1.3 Update Personal Profile Details & Optional Password (FR-1.3)
     */
    public function updateProfile(string $userId, array $data): array {
        $errors = [];

        $fullName = trim((string)($data['FullName'] ?? ''));
        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100 || !preg_match('/[A-Za-z]/', $fullName)) {
            $errors['FullName'] = 'Full name must be 2–100 characters and contain letters.';
        }

        $phoneNo = trim((string)($data['PhoneNo'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phoneNo);
        if ($phoneNo === '' || !preg_match('/^[0-9+\-\s]{8,15}$/', $phoneNo) || strlen($phoneDigits) < 8) {
            $errors['PhoneNo'] = 'Phone number must contain 8–15 digits (e.g., 012-3456789).';
        }

        $dob = trim((string)($data['DateOfBirth'] ?? ''));
        if ($dob !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $dob);
            if (!$d || $d->format('Y-m-d') !== $dob) {
                $errors['DateOfBirth'] = 'Please enter a valid date of birth (YYYY-MM-DD).';
            } elseif ($dob < '1900-01-01' || $dob > date('Y-m-d')) {
                $errors['DateOfBirth'] = 'Date of birth must be between 1900-01-01 and today.';
            }
        } else {
            $dob = null;
        }

        $gender = trim((string)($data['Gender'] ?? ''));
        if ($gender !== '' && !in_array($gender, ['Male', 'Female', 'Other'], true)) {
            $errors['Gender'] = 'Please select a valid gender option.';
        } elseif ($gender === '') {
            $gender = null;
        }

        $currentPassword = (string)($data['CurrentPassword'] ?? '');
        $newPassword     = (string)($data['NewPassword'] ?? '');
        $confirmPassword = (string)($data['ConfirmPassword'] ?? '');
        $changePassword  = ($newPassword !== '' || $confirmPassword !== '' || $currentPassword !== '');

        $newHash = null;
        if ($changePassword) {
            $stmt = $this->db->prepare('SELECT PasswordHash FROM user WHERE UserID = ? LIMIT 1');
            $stmt->execute([$userId]);
            $existingHash = $stmt->fetchColumn();

            if (!$existingHash || !password_verify($currentPassword, (string)$existingHash)) {
                $errors['CurrentPassword'] = 'Current password is incorrect.';
            }
            if (strlen($newPassword) < 6) {
                $errors['NewPassword'] = 'New password must be at least 6 characters long.';
            } elseif ($existingHash && password_verify($newPassword, (string)$existingHash)) {
                $errors['NewPassword'] = 'New password cannot be the same as your current password.';
            } elseif ($newPassword !== $confirmPassword) {
                $errors['ConfirmPassword'] = 'New password confirmation does not match.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
            }
        }

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please fix the highlighted validation errors.',
                'errors'  => $errors,
                'user'    => null,
            ];
        }

        if ($newHash !== null) {
            $stmt = $this->db->prepare(
                'UPDATE user SET FullName = ?, PhoneNo = ?, DateOfBirth = ?, Gender = ?, PasswordHash = ? WHERE UserID = ?'
            );
            $stmt->execute([$fullName, $phoneNo, $dob, $gender, $newHash, $userId]);
        } else {
            $stmt = $this->db->prepare(
                'UPDATE user SET FullName = ?, PhoneNo = ?, DateOfBirth = ?, Gender = ? WHERE UserID = ?'
            );
            $stmt->execute([$fullName, $phoneNo, $dob, $gender, $userId]);
        }

        return [
            'success' => true,
            'message' => $newHash !== null
                ? 'Profile details and password updated successfully.'
                : 'Profile details updated successfully.',
            'errors'  => [],
            'user'    => $this->getUserById($userId),
        ];
    }

    /**
     * 1.3 Admin Update User Account Details, Role & Status (FR-1.3)
     */
    public function adminUpdateUser(string $userId, array $data, ?string $actingAdminId = null): array {
        $existing = $this->getUserById($userId);
        if (!$existing) {
            return [
                'success' => false,
                'message' => "User account '{$userId}' not found.",
                'errors'  => ['general' => 'User not found.'],
            ];
        }

        $errors = [];
        $fullName = trim((string)($data['FullName'] ?? ''));
        if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100 || !preg_match('/[A-Za-z]/', $fullName)) {
            $errors['FullName'] = 'Full name must be 2–100 characters and contain letters.';
        }

        $role = trim((string)($data['UserRole'] ?? ''));
        if (!in_array($role, ['Student', 'Staff', 'Admin', 'Technician'], true)) {
            $errors['UserRole'] = 'Invalid user role selected.';
        } elseif ($actingAdminId !== null && $userId === $actingAdminId && $role !== 'Admin') {
            $errors['UserRole'] = 'You cannot demote your own administrator role.';
        }

        $requiredDomain = self::getRequiredEmailDomainForRole($role !== '' ? $role : 'Student');
        $email = strtolower(trim((string)($data['CampusEmail'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['CampusEmail'] = "Please enter a valid institutional email ending with {$requiredDomain}.";
        } elseif (!str_ends_with($email, $requiredDomain)) {
            $errors['CampusEmail'] = "Email for {$role} accounts must end with {$requiredDomain}.";
        } elseif (!isset($errors['FullName']) && !isset($errors['UserRole'])) {
            $expectedEmail = self::generateExpectedCampusEmail($fullName, $userId, $role);
            if ($email !== $expectedEmail) {
                $errors['CampusEmail'] = "Email must follow the initials-ID format: {$expectedEmail}.";
            }
        }
        if (!isset($errors['CampusEmail'])) {
            if (mb_strlen($email) > 100) {
                $errors['CampusEmail'] = 'Email must not exceed 100 characters.';
            } elseif ($this->emailExists($email, $userId)) {
                $errors['CampusEmail'] = 'Another account is already using this campus email.';
            }
        }

        $phoneNo = trim((string)($data['PhoneNo'] ?? ''));
        $phoneDigits = preg_replace('/\D/', '', $phoneNo);
        if ($phoneNo === '' || !preg_match('/^[0-9+\-\s]{8,15}$/', $phoneNo) || strlen($phoneDigits) < 8) {
            $errors['PhoneNo'] = 'Phone number must contain 8–15 digits.';
        }

        $status = trim((string)($data['AccountStatus'] ?? ''));
        if (!in_array($status, ['Active', 'Suspended', 'Inactive'], true)) {
            $errors['AccountStatus'] = 'Invalid account status selected.';
        } elseif ($actingAdminId !== null && $userId === $actingAdminId && $status !== 'Active') {
            $errors['AccountStatus'] = 'You cannot suspend or deactivate your own administrator account.';
        }

        $newPassword = (string)($data['NewPassword'] ?? '');
        if ($newPassword !== '' && strlen($newPassword) < 6) {
            $errors['NewPassword'] = 'Reset password must be at least 6 characters long.';
        }

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please correct the validation errors.',
                'errors'  => $errors,
            ];
        }

        if ($newPassword !== '') {
            $hash = password_hash($newPassword, PASSWORD_BCRYPT);
            $stmt = $this->db->prepare(
                'UPDATE user SET FullName = ?, CampusEmail = ?, PhoneNo = ?, UserRole = ?, AccountStatus = ?, PasswordHash = ? WHERE UserID = ?'
            );
            $stmt->execute([$fullName, $email, $phoneNo, $role, $status, $hash, $userId]);
        } else {
            $stmt = $this->db->prepare(
                'UPDATE user SET FullName = ?, CampusEmail = ?, PhoneNo = ?, UserRole = ?, AccountStatus = ? WHERE UserID = ?'
            );
            $stmt->execute([$fullName, $email, $phoneNo, $role, $status, $userId]);
        }

        return [
            'success' => true,
            'message' => "User account {$userId} updated successfully.",
            'errors'  => [],
        ];
    }

    /**
     * 1.4 Deactivate / Soft-Delete User Account (FR-1.4)
     * Preserves historical booking/maintenance/feedback referential integrity.
     */
    public function deactivateUser(string $userId, string $actingAdminId): array {
        if ($userId === $actingAdminId) {
            return [
                'success' => false,
                'message' => 'You cannot deactivate your own currently active administrator account.',
            ];
        }

        $existing = $this->getUserById($userId);
        if (!$existing) {
            return [
                'success' => false,
                'message' => "User account '{$userId}' not found.",
            ];
        }

        if ($existing['AccountStatus'] === 'Inactive') {
            return [
                'success' => false,
                'message' => "User account {$userId} is already Inactive.",
            ];
        }

        $stmt = $this->db->prepare("UPDATE user SET AccountStatus = 'Inactive' WHERE UserID = ?");
        $stmt->execute([$userId]);

        return [
            'success' => true,
            'message' => "Account {$userId} ({$existing['FullName']}) has been deactivated. Historical booking records are preserved.",
        ];
    }

    /**
     * Reactivate an Inactive or Suspended Account
     */
    public function reactivateUser(string $userId): array {
        $existing = $this->getUserById($userId);
        if (!$existing) {
            return [
                'success' => false,
                'message' => "User account '{$userId}' not found.",
            ];
        }

        $stmt = $this->db->prepare("UPDATE user SET AccountStatus = 'Active', BookingBanUntil = NULL WHERE UserID = ?");
        $stmt->execute([$userId]);

        return [
            'success' => true,
            'message' => "Account {$userId} ({$existing['FullName']}) has been reactivated.",
        ];
    }

    /**
     * Save Cropped Profile Avatar Image (base64 PNG/JPEG/WebP from Canvas Cropper)
     */
    public function saveCroppedAvatar(string $userId, string $dataUrl): array {
        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/', $dataUrl, $matches)) {
            return [
                'success' => false,
                'message' => 'Invalid image format. Please upload a PNG, JPG, or WebP image.',
                'path'    => null,
            ];
        }

        $ext = $matches[1] === 'jpeg' ? 'jpg' : $matches[1];
        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) > 2 * 1024 * 1024) {
            return [
                'success' => false,
                'message' => 'Image could not be decoded or exceeds 2MB size limit.',
                'path'    => null,
            ];
        }

        $imgInfo = @getimagesizefromstring($binary);
        $mimeToExt = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        if ($imgInfo === false || !isset($mimeToExt[$imgInfo['mime'] ?? ''])) {
            return [
                'success' => false,
                'message' => 'Uploaded file is not a valid PNG, JPG, or WebP image.',
                'path'    => null,
            ];
        }
        $ext = $mimeToExt[$imgInfo['mime']];

        $uploadDir = __DIR__ . '/../assets/uploads/avatars';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }

        // Remove previous avatar if exists
        $existing = $this->getUserById($userId);
        if (!empty($existing['AvatarPath'])) {
            $oldFull = __DIR__ . '/../' . ltrim($existing['AvatarPath'], '/');
            if (is_file($oldFull)) {
                @unlink($oldFull);
            }
        }

        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '', $userId);
        $fileName = $safeId . '_' . time() . '.' . $ext;
        $relPath  = 'assets/uploads/avatars/' . $fileName;
        $fullPath = $uploadDir . '/' . $fileName;

        if (file_put_contents($fullPath, $binary) === false) {
            return [
                'success' => false,
                'message' => 'Failed to save cropped profile picture on server.',
                'path'    => null,
            ];
        }

        $stmt = $this->db->prepare('UPDATE user SET AvatarPath = ? WHERE UserID = ?');
        $stmt->execute([$relPath, $userId]);

        return [
            'success' => true,
            'message' => 'Profile picture updated successfully!',
            'path'    => $relPath,
        ];
    }

    private function userIdExists(string $userId): bool {
        $stmt = $this->db->prepare('SELECT 1 FROM user WHERE UserID = ? LIMIT 1');
        $stmt->execute([$userId]);
        return (bool)$stmt->fetchColumn();
    }

    private function emailExists(string $email, ?string $excludeUserId = null): bool {
        if ($excludeUserId !== null) {
            $stmt = $this->db->prepare('SELECT 1 FROM user WHERE LOWER(CampusEmail) = LOWER(?) AND UserID != ? LIMIT 1');
            $stmt->execute([$email, $excludeUserId]);
        } else {
            $stmt = $this->db->prepare('SELECT 1 FROM user WHERE LOWER(CampusEmail) = LOWER(?) LIMIT 1');
            $stmt->execute([$email]);
        }
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Create a 15-minute Password Reset Token for Forgot Password flow
     */
    public function createPasswordResetToken(string $email): array {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Please enter a valid email address.', 'user' => null, 'token' => null];
        }

        $stmt = $this->db->prepare('SELECT UserID, FullName, CampusEmail, AccountStatus FROM user WHERE LOWER(CampusEmail) = LOWER(?) LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            return ['success' => false, 'message' => 'No account found with that email address.', 'user' => null, 'token' => null];
        }
        if ($user['AccountStatus'] !== 'Active') {
            return ['success' => false, 'message' => "Account is {$user['AccountStatus']}. Contact an administrator.", 'user' => null, 'token' => null];
        }

        $rawToken  = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = date('Y-m-d H:i:s', time() + 900); // 15 minutes

        $this->db->prepare('DELETE FROM password_resets WHERE UserID = ?')->execute([$user['UserID']]);
        $this->db->prepare('INSERT INTO password_resets (UserID, TokenHash, ExpiresAt) VALUES (?, ?, ?)')
                 ->execute([$user['UserID'], $tokenHash, $expiresAt]);

        return [
            'success' => true,
            'message' => 'Reset link generated.',
            'user'    => $user,
            'token'   => $rawToken,
        ];
    }

    /**
     * Verify if a Password Reset Token is valid and not expired
     */
    public function verifyResetToken(string $rawToken): ?array {
        if ($rawToken === '') {
            return null;
        }
        $tokenHash = hash('sha256', $rawToken);
        $stmt = $this->db->prepare(
            'SELECT pr.UserID, pr.ExpiresAt, u.FullName, u.CampusEmail, u.PasswordHash
             FROM password_resets pr
             JOIN user u ON pr.UserID = u.UserID
             WHERE pr.TokenHash = ? AND pr.ExpiresAt >= NOW()
             LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Reset user password using valid token
     */
    public function resetPasswordWithToken(string $rawToken, string $newPassword, string $confirmPassword): array {
        $record = $this->verifyResetToken($rawToken);
        if (!$record) {
            return ['success' => false, 'message' => 'This password reset link is invalid or has expired.'];
        }
        if (strlen($newPassword) < 6) {
            return ['success' => false, 'message' => 'New password must be at least 6 characters long.'];
        }
        if (!empty($record['PasswordHash']) && password_verify($newPassword, (string)$record['PasswordHash'])) {
            return ['success' => false, 'message' => 'New password cannot be the same as your old password. Please choose a different password.'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['success' => false, 'message' => 'Password confirmation does not match.'];
        }

        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $this->db->prepare('UPDATE user SET PasswordHash = ? WHERE UserID = ?')
                 ->execute([$hash, $record['UserID']]);
        $this->db->prepare('DELETE FROM password_resets WHERE UserID = ?')
                 ->execute([$record['UserID']]);

        return ['success' => true, 'message' => 'Your password has been reset successfully. You can now sign in.'];
    }

    /**
     * Generate a 6-digit 2FA OTP code (valid for 5 minutes)
     */
    public function createLoginOtp(string $userId): array {
        $otpCode   = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otpHash   = hash('sha256', $otpCode);
        $expiresAt = date('Y-m-d H:i:s', time() + 300); // 5 minutes

        $this->db->prepare('DELETE FROM login_otps WHERE UserID = ?')->execute([$userId]);
        $this->db->prepare('INSERT INTO login_otps (UserID, OtpHash, ExpiresAt) VALUES (?, ?, ?)')
                 ->execute([$userId, $otpHash, $expiresAt]);

        return [
            'otp_code'   => $otpCode,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verify 6-digit 2FA OTP code
     */
    public function verifyLoginOtp(string $userId, string $code): array {
        $code = preg_replace('/\s+/', '', trim($code));
        if (!preg_match('/^\d{6}$/', $code)) {
            return ['success' => false, 'message' => 'Please enter the 6-digit verification code.'];
        }

        $otpHash = hash('sha256', $code);
        $stmt = $this->db->prepare(
            'SELECT id, OtpHash, Attempts FROM login_otps WHERE UserID = ? AND ExpiresAt >= NOW() ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        if (!$row) {
            return ['success' => false, 'message' => 'Invalid or expired verification code. Please try again or resend a new code.'];
        }
        if ((int)$row['Attempts'] >= 5) {
            $this->db->prepare('DELETE FROM login_otps WHERE UserID = ?')->execute([$userId]);
            return ['success' => false, 'message' => 'Too many incorrect attempts. Please sign in again to receive a new code.'];
        }
        if (!hash_equals((string)$row['OtpHash'], $otpHash)) {
            $this->db->prepare('UPDATE login_otps SET Attempts = Attempts + 1 WHERE id = ?')->execute([(int)$row['id']]);
            return ['success' => false, 'message' => 'Invalid or expired verification code. Please try again or resend a new code.'];
        }

        $this->db->prepare('DELETE FROM login_otps WHERE UserID = ?')->execute([$userId]);
        return ['success' => true, 'message' => '2FA verification successful.'];
    }
}
