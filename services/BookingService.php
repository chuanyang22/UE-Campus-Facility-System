<?php
/**
 * Booking Service & Unique Feature Engine
 * AMCS2194 Mini Project — Dynamic QR Code Check-in & 15-Minute No-Show Auto-Release Engine
 * Student 2: Tie Sing Wee (Module 5 + Module 6 + Unique Feature)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

class BookingService {
    private PDO $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
        $this->ensureSchemaReady();
    }

    /**
     * Ensure database schema includes optional audit and party size columns
     */
    private function ensureSchemaReady(): void {
        try {
            $this->db->exec("ALTER TABLE booking ADD COLUMN IF NOT EXISTS CheckInTime datetime DEFAULT NULL");
            $this->db->exec("ALTER TABLE booking ADD COLUMN IF NOT EXISTS CheckOutTime datetime DEFAULT NULL");
            $this->db->exec("ALTER TABLE booking ADD COLUMN IF NOT EXISTS PartySize int(11) DEFAULT 1");
        } catch (Throwable $e) {
            // Ignore if restricted or already exists
        }
    }

    /**
     * Transition 'Checked-In' bookings whose BookingDate + EndTime has passed to 'Completed'.
     */
    public function syncCompletedBookings(): int {
        static $synced = false;
        if ($synced) {
            return 0;
        }
        $synced = true;

        try {
            $stmt = $this->db->prepare(
                "UPDATE booking
                 SET BookingStatus = 'Completed',
                     CheckOutTime = COALESCE(CheckOutTime, CONCAT(BookingDate, ' ', EndTime))
                 WHERE BookingStatus = 'Checked-In'
                   AND CONCAT(BookingDate, ' ', EndTime) <= NOW()"
            );
            $stmt->execute();
            $completedCount = $stmt->rowCount();

            // Cancel past Confirmed bookings on locked (Under Maintenance / Closed) venues without No-Show penalty
            $cancelLocked = $this->db->prepare(
                "UPDATE booking b
                 JOIN facility f ON b.FacilityID = f.FacilityID
                 SET b.BookingStatus = 'Cancelled'
                 WHERE b.BookingStatus = 'Confirmed'
                   AND f.AvailabilityStatus != 'Available'
                   AND CONCAT(b.BookingDate, ' ', b.EndTime) <= NOW()"
            );
            $cancelLocked->execute();

            // Automatically mark unclaimed Available bookings >15 mins past StartTime as No-Show
            $this->runNoShowAutoRelease();

            return $completedCount;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Retrieve active & upcoming bookings for a user (or all bookings if $activeOnly = false)
     */
    public function getUserBookings(string $userId, bool $activeOnly = true): array {
        $this->syncCompletedBookings();
        $sql = "SELECT b.*, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory, f.Capacity, f.AvailabilityStatus
                FROM booking b
                JOIN facility f ON b.FacilityID = f.FacilityID
                WHERE b.UserID = ?";

        if ($activeOnly) {
            $sql .= " AND b.BookingStatus IN ('Confirmed', 'Checked-In')
                      AND CONCAT(b.BookingDate, ' ', b.EndTime) > NOW()
                      ORDER BY b.BookingDate ASC, b.StartTime ASC";
        } else {
            $sql .= " ORDER BY b.BookingDate DESC, b.StartTime DESC";
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Retrieve all campus facilities with review count and average rating
     */
    public function getAllFacilitiesWithStats(string $categoryFilter = '', string $search = ''): array {
        $sql = "SELECT f.*, 
                       COUNT(fb.FeedbackID) AS ReviewCount,
                       ROUND(AVG(fb.OverallScore), 2) AS AvgScore
                FROM facility f
                LEFT JOIN booking b ON f.FacilityID = b.FacilityID
                LEFT JOIN feedback fb ON b.BookingID = fb.BookingID
                WHERE 1=1";
        $params = [];

        if (!empty($categoryFilter) && $categoryFilter !== 'ALL') {
            if ($categoryFilter === 'Sports') {
                $sql .= " AND (f.Category = 'Sports' OR f.FacilityName LIKE '%Badminton%' OR f.FacilityName LIKE '%Futsal%')";
            } elseif ($categoryFilter === 'Academic') {
                $sql .= " AND (f.Category = 'Academic' OR f.FacilityName LIKE '%Discussion%' OR f.FacilityName LIKE '%Lab%' OR f.FacilityName LIKE '%Lecture%')";
            }
        }

        if (!empty($search)) {
            $sql .= " AND (f.FacilityName LIKE ? OR f.FacilityID LIKE ? OR f.LocationBlock LIKE ?)";
            $term = "%{$search}%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " GROUP BY f.FacilityID ORDER BY f.FacilityID ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Retrieve single booking
     */
    public function getBookingById(string $bookingId): ?array {
        $stmt = $this->db->prepare(
            "SELECT b.*, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory, f.AvailabilityStatus AS FacilityStatus, u.FullName AS UserName, u.CampusEmail
             FROM booking b
             JOIN facility f ON b.FacilityID = f.FacilityID
             JOIN user u ON b.UserID = u.UserID
             WHERE b.BookingID = ?"
        );
        $stmt->execute([$bookingId]);
        $res = $stmt->fetch();
        return $res ?: null;
    }

    /**
     * Unique Feature: Dynamic QR Code Check-in Verification
     * Verifies arrival, updates BookingStatus to 'Checked-In' and logs CheckInTime
     */
    public function processQrCheckIn(string $bookingId, ?string $actingUserId = null, bool $isAdmin = false): array {
        $this->syncCompletedBookings();
        $booking = $this->getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'message' => "Booking {$bookingId} not found."];
        }

        if ($actingUserId !== null && !$isAdmin && $booking['UserID'] !== $actingUserId) {
            return ['success' => false, 'message' => 'Unauthorized: You can only check in to your own bookings.'];
        }

        if ($booking['BookingStatus'] === 'Checked-In') {
            return [
                'success' => true,
                'already' => true,
                'message' => "Session {$bookingId} is already checked in at " . date('H:i', strtotime($booking['CheckInTime'])),
                'checkInTime' => $booking['CheckInTime'],
            ];
        }

        if ($booking['BookingStatus'] === 'Cancelled') {
            return ['success' => false, 'message' => "Cannot check in: Booking {$bookingId} was cancelled."];
        }

        if ($booking['BookingStatus'] === 'No-Show') {
            return ['success' => false, 'message' => "Cannot check in: Booking {$bookingId} was marked as No-Show due to 15-minute expiration."];
        }

        if ($booking['BookingStatus'] === 'Completed') {
            return ['success' => false, 'message' => "Session {$bookingId} has already ended and is marked Completed."];
        }

        if (($booking['FacilityStatus'] ?? 'Available') !== 'Available') {
            return ['success' => false, 'message' => "Cannot check in: {$booking['FacilityName']} is currently {$booking['FacilityStatus']}."];
        }

        $nowTs   = time();
        $startTs = strtotime($booking['BookingDate'] . ' ' . $booking['StartTime']);
        $endTs   = strtotime($booking['BookingDate'] . ' ' . $booking['EndTime']);
        $today   = date('Y-m-d');

        if ($booking['BookingDate'] !== $today) {
            return [
                'success' => false,
                'message' => 'QR Check-in is only available on the scheduled booking date (' . date('d M Y', strtotime($booking['BookingDate'])) . ').',
            ];
        }

        if ($startTs !== false && $nowTs < ($startTs - 900)) {
            return [
                'success' => false,
                'message' => 'Check-in is not open yet. You can check in starting 15 minutes before ' . date('g:i A', $startTs) . '.',
            ];
        }

        if ($startTs !== false && $nowTs > ($startTs + 900)) {
            return [
                'success' => false,
                'message' => 'Check-in window expired (more than 15 minutes past ' . date('g:i A', $startTs) . ').',
            ];
        }

        if ($endTs !== false && $nowTs > $endTs) {
            return [
                'success' => false,
                'message' => 'Cannot check in: This booking session has already ended.',
            ];
        }

        $now = date('Y-m-d H:i:s');
        try {
            $stmt = $this->db->prepare(
                "UPDATE booking 
                 SET BookingStatus = 'Checked-In', CheckInTime = ? 
                 WHERE BookingID = ?"
            );
            $stmt->execute([$now, $bookingId]);

            return [
                'success' => true,
                'already' => false,
                'message' => "QR Check-in successful for {$booking['FacilityName']}! Status updated to Checked-In.",
                'checkInTime' => $now,
                'bookingId' => $bookingId,
            ];
        } catch (PDOException $e) {
            error_log('Check-in error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not complete check-in. Please try again.'];
        }
    }

    /**
     * Unique Feature: 15-Minute No-Show Auto-Release Engine
     * Automatically scans for Confirmed bookings that remained unclaimed 15 minutes past StartTime
     * and auto-releases them to 'No-Show', freeing the venue for other students.
     */
    public function runNoShowAutoRelease(): array {
        // Look for unclaimed bookings whose start time was at least 15 minutes ago
        $stmt = $this->db->query(
            "SELECT b.BookingID, b.FacilityID, b.UserID, b.BookingDate, b.StartTime, f.FacilityName
             FROM booking b
             JOIN facility f ON b.FacilityID = f.FacilityID
             WHERE b.BookingStatus = 'Confirmed'
               AND b.CheckInTime IS NULL
               AND f.AvailabilityStatus = 'Available'
               AND (CONCAT(b.BookingDate, ' ', b.StartTime) <= DATE_SUB(NOW(), INTERVAL 15 MINUTE))"
        );
        $expiredBookings = $stmt->fetchAll();

        $releasedCount = 0;
        $releasedIds = [];
        $affectedUsers = [];
        $penalizedUsers = [];

        if (!empty($expiredBookings)) {
            $updateStmt = $this->db->prepare(
                "UPDATE booking 
                 SET BookingStatus = 'No-Show' 
                 WHERE BookingID = ?"
            );

            foreach ($expiredBookings as $exp) {
                $updateStmt->execute([$exp['BookingID']]);
                // Release any equipment holds tied to the expired booking
                $this->db->prepare("UPDATE equipment SET BorrowStatus = 'Returned', ConditionOnReturn = 'Auto-Released (No-Show)' WHERE BookingID = ? AND BorrowStatus = 'Borrowed'")
                         ->execute([$exp['BookingID']]);
                $releasedCount++;
                $releasedIds[] = $exp['BookingID'];
                $affectedUsers[$exp['UserID']] = true;
            }

            foreach (array_keys($affectedUsers) as $uid) {
                $pen = $this->evaluateNoShowPenalty((string)$uid);
                if ($pen['penalized']) {
                    $penalizedUsers[] = $uid;
                }
            }
        }

        $msg = $releasedCount > 0
            ? "Auto-Release Engine executed: {$releasedCount} unclaimed booking(s) expired past the 15-minute grace period and marked as 'No-Show'."
            : "Auto-Release Engine executed: No unclaimed bookings exceed the 15-minute grace period.";

        if (!empty($penalizedUsers)) {
            $msg .= ' 3-day booking penalty applied to: ' . implode(', ', $penalizedUsers) . ' (3+ missed check-ins).';
        }

        return [
            'success' => true,
            'released_count' => $releasedCount,
            'released_ids' => $releasedIds,
            'penalized_users' => $penalizedUsers,
            'timestamp' => date('Y-m-d H:i:s'),
            'message' => $msg,
        ];
    }

    /**
     * Evaluate if a user has reached 3+ active (unexpired) No-Show strikes within 3 days
     * (and since last reset) and apply a 3-day booking ban.
     */
    public function evaluateNoShowPenalty(string $userId): array {
        $userStmt = $this->db->prepare("SELECT BookingBanUntil, StrikeResetAt FROM user WHERE UserID = ?");
        $userStmt->execute([$userId]);
        $userRow = $userStmt->fetch();
        $banUntil = $userRow['BookingBanUntil'] ?? null;
        $resetAt  = $userRow['StrikeResetAt'] ?? null;

        $activeStrikes = $this->getActiveNoShowStrikes($userId, $resetAt);
        $noShowCount   = count($activeStrikes);
        $isCurrentlyBanned = $banUntil && strtotime((string)$banUntil) > time();

        if ($noShowCount >= 3 && !$isCurrentlyBanned) {
            $newBanUntil = date('Y-m-d H:i:s', strtotime('+3 days'));
            $upd = $this->db->prepare("UPDATE user SET BookingBanUntil = ? WHERE UserID = ?");
            $upd->execute([$newBanUntil, $userId]);
            return [
                'penalized'      => true,
                'no_show_count'  => $noShowCount,
                'ban_until'      => $newBanUntil,
                'active_strikes' => $activeStrikes,
            ];
        }

        return [
            'penalized'      => false,
            'no_show_count'  => $noShowCount,
            'ban_until'      => $isCurrentlyBanned ? (string)$banUntil : null,
            'active_strikes' => $activeStrikes,
        ];
    }

    /**
     * Get current active No-Show strike count (each strike expires independently after 3 days)
     * and 3-day booking ban status for a user.
     */
    public function getUserPenaltyStatus(string $userId): array {
        $userStmt = $this->db->prepare("SELECT BookingBanUntil, StrikeResetAt FROM user WHERE UserID = ?");
        $userStmt->execute([$userId]);
        $userRow = $userStmt->fetch();
        $banUntil = $userRow['BookingBanUntil'] ?? null;
        $resetAt  = $userRow['StrikeResetAt'] ?? null;

        $activeStrikes = $this->getActiveNoShowStrikes($userId, $resetAt);
        $noShowCount   = count($activeStrikes);
        $isBanned = $banUntil && strtotime((string)$banUntil) > time();

        return [
            'no_show_count'  => min(3, $noShowCount),
            'is_banned'      => (bool)$isBanned,
            'ban_until'      => $isBanned ? (string)$banUntil : null,
            'active_strikes' => $activeStrikes,
        ];
    }

    /**
     * Retrieve active No-Show strikes where each strike independently expires 3 days
     * after the booking's 15-minute no-show threshold (and occurs after StrikeResetAt if set).
     */
    private function getActiveNoShowStrikes(string $userId, ?string $resetAt): array {
        $sql = "SELECT b.BookingID,
                       b.FacilityID,
                       f.FacilityName,
                       DATE_ADD(CONCAT(b.BookingDate, ' ', b.StartTime), INTERVAL 15 MINUTE) AS strike_at,
                       DATE_ADD(DATE_ADD(CONCAT(b.BookingDate, ' ', b.StartTime), INTERVAL 15 MINUTE), INTERVAL 3 DAY) AS expires_at
                FROM booking b
                LEFT JOIN facility f ON b.FacilityID = f.FacilityID
                WHERE b.UserID = ?
                  AND b.BookingStatus = 'No-Show'
                  AND DATE_ADD(CONCAT(b.BookingDate, ' ', b.StartTime), INTERVAL 15 MINUTE) > DATE_SUB(NOW(), INTERVAL 3 DAY)";
        $params = [$userId];
        if ($resetAt) {
            $sql .= " AND CONCAT(b.BookingDate, ' ', b.StartTime) > ?";
            $params[] = $resetAt;
        }
        $sql .= " ORDER BY strike_at ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Clear a user's active booking penalty and reset strike counter to 0 (for Admin/Demo reset).
     */
    public function clearUserPenalty(string $userId): bool {
        $stmt = $this->db->prepare("UPDATE user SET BookingBanUntil = NULL, StrikeResetAt = NOW() WHERE UserID = ?");
        return $stmt->execute([$userId]);
    }

    /**
     * Helper for Demonstration: seed 1..3 overdue bookings so evaluators can test 15-min auto-release & 3-strike penalty
     */
    public function seedOverdueDemoBookings(int $count = 1, string $userId = 'S240112'): array {
        $count = max(1, min(3, $count));
        $facRows = $this->db->query("SELECT FacilityID FROM facility ORDER BY FacilityID ASC LIMIT 5")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($facRows)) {
            return [];
        }
        $facilities = $facRows;
        $startEpoch = strtotime('-25 minutes');
        $endEpoch   = strtotime('+95 minutes');
        $bookingDate = date('Y-m-d', $startEpoch);
        $startTime   = date('H:i:s', $startEpoch);
        $endTime     = (date('Y-m-d', $endEpoch) === $bookingDate) ? date('H:i:s', $endEpoch) : '23:59:59';
        $createdIds  = [];

        try {
            $delStmt = $this->db->prepare("DELETE FROM booking WHERE BookingID = ?");
            $stmt = $this->db->prepare(
                "INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime, CheckOutTime)
                 VALUES (?, ?, ?, ?, ?, ?, 'Evaluator Demo: Unclaimed Booking', 'Confirmed', NULL, NULL)"
            );

            for ($i = 1; $i <= $count; $i++) {
                $demoId = 'BK-D' . strtoupper(substr(hash('sha256', $userId), 0, 5)) . $i;
                $facId  = $facilities[($i - 1) % count($facilities)];
                $delStmt->execute([$demoId]);
                $stmt->execute([$demoId, $userId, $facId, $bookingDate, $startTime, $endTime]);
                $createdIds[] = $demoId;
            }

            // Ensure any recent StrikeResetAt doesn't mask newly seeded -25 min demo slots
            $resetStmt = $this->db->prepare("UPDATE user SET StrikeResetAt = DATE_SUB(NOW(), INTERVAL 30 MINUTE) WHERE UserID = ? AND StrikeResetAt > DATE_SUB(NOW(), INTERVAL 30 MINUTE)");
            $resetStmt->execute([$userId]);
        } catch (PDOException $e) {
            error_log('Seed overdue demo error: ' . $e->getMessage());
            return [];
        }

        return $createdIds;
    }

    /**
     * Helper for Demonstration: seed an overdue booking so evaluators can test the 15-min engine live
     */
    public function seedOverdueDemoBooking(string $userId = 'S240112'): string {
        return $this->seedOverdueDemoBookings(1, $userId)[0];
    }

    private function getFacilityOperatingBounds(array $facility): array {
        $openHm  = '08:00';
        $closeHm = '21:00';
        $hours   = (string)($facility['OperatingHours'] ?? '');
        if (preg_match('/(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/', $hours, $m)) {
            $openHm  = $m[1];
            $closeHm = $m[2];
        }
        $minTs = strtotime("1970-01-01 {$openHm}:00 UTC");
        $maxTs = strtotime("1970-01-01 {$closeHm}:00 UTC");
        if ($minTs === false || $maxTs === false || $maxTs <= $minTs) {
            $openHm  = '08:00';
            $closeHm = '21:00';
            $minTs   = strtotime('1970-01-01 08:00:00 UTC');
            $maxTs   = strtotime('1970-01-01 21:00:00 UTC');
        }
        return [
            'minTs'      => $minTs,
            'maxTs'      => $maxTs,
            'openLabel'  => date('g:i A', $minTs),
            'closeLabel' => date('g:i A', $maxTs),
        ];
    }

    /**
     * Create a Confirmed booking (also enforces 3-day No-Show penalty and facility availability)
     */
    public function createQuickBooking(
        string $userId,
        string $facilityId,
        string $bookingDate,
        string $startTime,
        string $endTime,
        string $purpose,
        int $partySize = 1
    ): array {
        $penalty = $this->getUserPenaltyStatus($userId);
        if ($penalty['is_banned']) {
            return [
                'success' => false,
                'message' => 'Booking blocked: You are under a 3-day No-Show suspension until ' . date('d M Y, H:i', strtotime((string)$penalty['ban_until'])) . '.',
            ];
        }

        $facStmt = $this->db->prepare("SELECT * FROM facility WHERE FacilityID = ?");
        $facStmt->execute([$facilityId]);
        $facility = $facStmt->fetch();
        if (!$facility) {
            return ['success' => false, 'message' => 'Selected facility not found.'];
        }
        if ($facility['AvailabilityStatus'] !== 'Available') {
            return ['success' => false, 'message' => 'Facility is currently unavailable (' . $facility['AvailabilityStatus'] . ').'];
        }

        $purpose = trim($purpose) !== '' ? trim($purpose) : 'Campus Facility Session';
        if (mb_strlen($purpose) < 5 || mb_strlen($purpose) > 200) {
            return ['success' => false, 'message' => 'Booking purpose must be between 5 and 200 characters.'];
        }
        if ($partySize < 1 || $partySize > (int)$facility['Capacity']) {
            return ['success' => false, 'message' => "Party size must be between 1 and {$facility['Capacity']} pax for {$facility['FacilityName']}."];
        }

        // Validate booking date is today or up to 2 days in advance
        $todayDate = date('Y-m-d');
        $maxDate   = date('Y-m-d', strtotime('+2 days'));
        if ($bookingDate < $todayDate || $bookingDate > $maxDate) {
            return ['success' => false, 'message' => 'Bookings can only be made for today or up to 2 days in advance.'];
        }

        // Validate 30-minute interval slots within facility operating hours
        $bounds  = $this->getFacilityOperatingBounds($facility);
        $startTs = strtotime("1970-01-01 {$startTime} UTC");
        $endTs   = strtotime("1970-01-01 {$endTime} UTC");

        if ($startTs === false || $endTs === false || $startTs < $bounds['minTs'] || $endTs > $bounds['maxTs'] || $endTs <= $startTs) {
            return ['success' => false, 'message' => "Booking time must be between {$bounds['openLabel']} and {$bounds['closeLabel']}, with end time after start time."];
        }
        if (($startTs % 1800) !== 0 || ($endTs % 1800) !== 0) {
            return ['success' => false, 'message' => 'Booking slots must be in 30-minute intervals (e.g., 08:00, 08:30).'];
        }
        if (($endTs - $startTs) > 10800) {
            return ['success' => false, 'message' => 'Maximum booking duration is 3 hours per session.'];
        }
        if (strtotime("{$bookingDate} {$startTime}") < time()) {
            return ['success' => false, 'message' => 'Cannot book a time slot in the past. Please choose a future time slot.'];
        }

        // Prevent double-booking overlapping Confirmed or Checked-In slots on this venue
        $overlapStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM booking
             WHERE FacilityID = ? AND BookingDate = ?
               AND BookingStatus IN ('Confirmed', 'Checked-In')
               AND StartTime < ? AND EndTime > ?"
        );
        $overlapStmt->execute([$facilityId, $bookingDate, $endTime, $startTime]);
        if ((int)$overlapStmt->fetchColumn() > 0) {
            return ['success' => false, 'message' => 'Selected time slot overlaps with an existing reservation. Please choose another slot or court.'];
        }

        // Prevent same user from booking more than 1 venue at the same time
        $userOverlapStmt = $this->db->prepare(
            "SELECT f.FacilityName, b.StartTime, b.EndTime
             FROM booking b
             JOIN facility f ON b.FacilityID = f.FacilityID
             WHERE b.UserID = ? AND b.BookingDate = ?
               AND b.BookingStatus IN ('Confirmed', 'Checked-In')
               AND b.StartTime < ? AND b.EndTime > ?
             LIMIT 1"
        );
        $userOverlapStmt->execute([$userId, $bookingDate, $endTime, $startTime]);
        $userConflict = $userOverlapStmt->fetch();
        if ($userConflict) {
            $cStart = date('g:i A', strtotime("1970-01-01 {$userConflict['StartTime']}"));
            $cEnd   = date('g:i A', strtotime("1970-01-01 {$userConflict['EndTime']}"));
            return [
                'success' => false,
                'message' => "Booking conflict: You already reserved {$userConflict['FacilityName']} ({$cStart} – {$cEnd}). You cannot book two venues at the same time.",
            ];
        }

        // Generate next BK-XXXX (max 10 chars)
        $idStmt = $this->db->query("SELECT BookingID FROM booking WHERE BookingID REGEXP '^BK-[0-9]+$' ORDER BY CAST(SUBSTRING(BookingID, 4) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $idStmt->fetchColumn();
        $nextNum = 3001;
        if ($lastId && preg_match('/^BK-(\d+)$/', (string)$lastId, $m)) {
            $nextNum = (int)$m[1] + 1;
        }
        $bookingId = 'BK-' . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);

        try {
            $ins = $this->db->prepare(
                "INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime, PartySize)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Confirmed', NULL, ?)"
            );
            $ins->execute([$bookingId, $userId, $facilityId, $bookingDate, $startTime, $endTime, $purpose, $partySize]);

            return [
                'success'    => true,
                'booking_id' => $bookingId,
                'message'    => "Booking confirmed for {$facility['FacilityName']}! You can now test QR Check-In below.",
            ];
        } catch (PDOException $e) {
            error_log('Create booking error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not create the booking. Please try again.'];
        }
    }

    /**
     * Admin: Toggle a facility's availability between 'Available' and 'Under Maintenance'
     */
    public function toggleFacilityAvailability(string $facilityId): array {
        $stmt = $this->db->prepare("SELECT FacilityName, AvailabilityStatus FROM facility WHERE FacilityID = ?");
        $stmt->execute([$facilityId]);
        $fac = $stmt->fetch();
        if (!$fac) {
            return ['success' => false, 'message' => 'Facility not found.'];
        }

        $newStatus = ($fac['AvailabilityStatus'] === 'Available') ? 'Under Maintenance' : 'Available';
        $upd = $this->db->prepare("UPDATE facility SET AvailabilityStatus = ? WHERE FacilityID = ?");
        $upd->execute([$newStatus, $facilityId]);

        return [
            'success' => true,
            'message' => "{$fac['FacilityName']} status updated to '{$newStatus}'.",
        ];
    }

    /**
     * Module 3 / UF: Check if a requested facility time slot conflicts with an existing active booking
     */
    public function detectTimeConflict(
        string $facilityId,
        string $bookingDate,
        string $startTime,
        string $endTime,
        ?string $excludeBookingId = null
    ): ?array {
        if (strlen($startTime) === 5) $startTime .= ':00';
        if (strlen($endTime) === 5) $endTime .= ':00';

        $sql = "SELECT b.BookingID, b.FacilityID, b.BookingDate, b.StartTime, b.EndTime, b.Purpose, b.BookingStatus,
                       f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory, u.FullName AS UserName
                FROM booking b
                JOIN facility f ON b.FacilityID = f.FacilityID
                JOIN user u ON b.UserID = u.UserID
                WHERE b.FacilityID = ?
                  AND b.BookingDate = ?
                  AND b.BookingStatus IN ('Confirmed', 'Checked-In')
                  AND (b.StartTime < ? AND b.EndTime > ?)";
        
        $params = [$facilityId, $bookingDate, $endTime, $startTime];
        if (!empty($excludeBookingId)) {
            $sql .= " AND b.BookingID != ?";
            $params[] = $excludeBookingId;
        }
        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $conflict = $stmt->fetch();
        return $conflict ?: null;
    }

    /**
     * Unique Feature: Automated Conflict Detection & Intelligent Time-Slot Suggestion
     * When a slot is unavailable, finds:
     * 1. Nearest free slots at the same venue on the same date (e.g. ±1h, ±2h).
     * 2. Alternative similar venues in the same category that fit party size and are not under maintenance.
     */
    public function suggestAlternativeSlotsAndVenues(
        string $facilityId,
        string $bookingDate,
        string $startTime,
        string $endTime,
        int $partySize = 1
    ): array {
        if (strlen($startTime) === 5) $startTime .= ':00';
        if (strlen($endTime) === 5) $endTime .= ':00';

        $reqStartSec = strtotime("{$bookingDate} {$startTime}");
        $reqEndSec   = strtotime("{$bookingDate} {$endTime}");
        $durationMin = max(30, (int)round(($reqEndSec - $reqStartSec) / 60));

        // Get target venue info
        $vStmt = $this->db->prepare("SELECT * FROM facility WHERE FacilityID = ?");
        $vStmt->execute([$facilityId]);
        $targetVenue = $vStmt->fetch();
        if (!$targetVenue) {
            return ['target_venue' => null, 'nearest_slots' => [], 'alternative_venues' => []];
        }

        // 1. Find nearest free slots at the SAME venue (30-min intervals, 08:00 - 21:00)
        $nearestSlots = [];
        $bounds = $this->getFacilityOperatingBounds($targetVenue);

        for ($m = 8 * 60; $m <= 20 * 60 + 30; $m += 30) {
            $cStart    = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $cStartSec = strtotime("{$bookingDate} {$cStart}:00");
            $cEndSec   = $cStartSec + ($durationMin * 60);
            $cEnd      = date('H:i:s', $cEndSec);
            $cStartStr = "{$cStart}:00";

            // Skip identical requested time
            if ($cStartStr === $startTime && $cEnd === $endTime) {
                continue;
            }

            // Respect facility operating hours (default 08:00 - 21:00)
            $cStartUtc = strtotime("1970-01-01 {$cStartStr} UTC");
            $cEndUtc   = $cStartUtc + ($durationMin * 60);
            if ($cStartUtc < $bounds['minTs'] || $cEndUtc > $bounds['maxTs']) {
                continue;
            }

            // Do not suggest past times if booking is for today
            if ($bookingDate === date('Y-m-d') && $cStartSec <= time()) {
                continue;
            }

            $conf = $this->detectTimeConflict($facilityId, $bookingDate, $cStartStr, $cEnd);
            if (!$conf) {
                $timeDiffMin = abs((int)round(($cStartSec - $reqStartSec) / 60));
                $nearestSlots[] = [
                    'FacilityID'   => $facilityId,
                    'FacilityName' => $targetVenue['FacilityName'],
                    'BookingDate'  => $bookingDate,
                    'StartTime'    => substr($cStartStr, 0, 5),
                    'EndTime'      => substr($cEnd, 0, 5),
                    'TimeDiffMin'  => $timeDiffMin,
                    'Label'        => substr($cStartStr, 0, 5) . ' – ' . substr($cEnd, 0, 5) . ' (' . ($cStartSec > $reqStartSec ? '+' : '') . round(($cStartSec - $reqStartSec)/3600, 1) . ' hrs)',
                ];
            }
        }

        // Sort nearest slots by minimum time difference
        usort($nearestSlots, fn($a, $b) => $a['TimeDiffMin'] <=> $b['TimeDiffMin']);
        $nearestSlots = array_slice($nearestSlots, 0, 3);

        // 2. Find alternative venues of the same category
        $altVenues = [];
        $altStmt = $this->db->prepare(
            "SELECT * FROM facility 
             WHERE FacilityID != ? 
               AND Category = ? 
               AND AvailabilityStatus = 'Available' 
               AND Capacity >= ? 
             ORDER BY Capacity ASC, FacilityName ASC"
        );
        $altStmt->execute([$facilityId, $targetVenue['Category'], $partySize]);
        $candidates = $altStmt->fetchAll();

        foreach ($candidates as $cand) {
            $candConflict = $this->detectTimeConflict($cand['FacilityID'], $bookingDate, $startTime, $endTime);
            if (!$candConflict) {
                $altVenues[] = [
                    'FacilityID'    => $cand['FacilityID'],
                    'FacilityName'  => $cand['FacilityName'],
                    'LocationBlock' => $cand['LocationBlock'],
                    'Category'      => $cand['Category'],
                    'Capacity'      => (int)$cand['Capacity'],
                    'BookingDate'   => $bookingDate,
                    'StartTime'     => substr($startTime, 0, 5),
                    'EndTime'       => substr($endTime, 0, 5),
                    'Reason'        => "Same {$cand['Category']} category, fits {$partySize} pax, available at your exact requested time (" . substr($startTime, 0, 5) . "–" . substr($endTime, 0, 5) . ")",
                ];
            }
        }
        $altVenues = array_slice($altVenues, 0, 3);

        return [
            'target_venue'       => $targetVenue,
            'nearest_slots'      => $nearestSlots,
            'alternative_venues' => $altVenues,
        ];
    }

    /**
     * Get booked time ranges for a specific facility and date (for slot availability grid)
     */
    public function getBookedSlotsForFacilityDate(string $facilityId, string $date): array {
        $stmt = $this->db->prepare(
            "SELECT StartTime, EndTime, BookingStatus
             FROM booking
             WHERE FacilityID = ? AND BookingDate = ?
               AND BookingStatus IN ('Confirmed', 'Checked-In')
             ORDER BY StartTime ASC"
        );
        $stmt->execute([$facilityId, $date]);
        return $stmt->fetchAll();
    }

    /**
     * Get all active booked time ranges for a user on a given date (across all venues)
     */
    public function getUserBookedSlotsForDate(string $userId, string $date): array {
        $stmt = $this->db->prepare(
            "SELECT b.StartTime, b.EndTime, f.FacilityName
             FROM booking b
             JOIN facility f ON b.FacilityID = f.FacilityID
             WHERE b.UserID = ? AND b.BookingDate = ?
               AND b.BookingStatus IN ('Confirmed', 'Checked-In')
             ORDER BY b.StartTime ASC"
        );
        $stmt->execute([$userId, $date]);
        return $stmt->fetchAll();
    }

    /**
     * Admin: Add a new campus facility
     */
    public function createFacility(string $facilityName, string $category, string $locationBlock, int $capacity): array {
        $facilityName  = trim($facilityName);
        $locationBlock = trim($locationBlock);

        if ($facilityName === '' || mb_strlen($facilityName) > 100) {
            return ['success' => false, 'message' => 'Facility name is required (max 100 characters).'];
        }
        if (!in_array($category, ['Sports', 'Academic'], true)) {
            return ['success' => false, 'message' => 'Category must be Sports or Academic.'];
        }
        if ($locationBlock === '' || mb_strlen($locationBlock) > 50) {
            return ['success' => false, 'message' => 'Location block is required (max 50 characters).'];
        }
        if ($capacity < 1 || $capacity > 500) {
            return ['success' => false, 'message' => 'Capacity must be between 1 and 500.'];
        }

        $idStmt = $this->db->query("SELECT FacilityID FROM facility WHERE FacilityID REGEXP '^FAC-[0-9]+$' ORDER BY CAST(SUBSTRING(FacilityID, 5) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $idStmt->fetchColumn();
        $nextNum = 1;
        if ($lastId && preg_match('/^FAC-(\d+)$/', (string)$lastId, $m)) {
            $nextNum = (int)$m[1] + 1;
        }
        $facilityId = 'FAC-' . str_pad((string)$nextNum, 2, '0', STR_PAD_LEFT);

        try {
            $ins = $this->db->prepare(
                "INSERT INTO facility (FacilityID, FacilityName, Category, LocationBlock, Capacity, AvailabilityStatus)
                 VALUES (?, ?, ?, ?, ?, 'Available')"
            );
            $ins->execute([$facilityId, $facilityName, $category, $locationBlock, $capacity]);

            return [
                'success'     => true,
                'facility_id' => $facilityId,
                'message'     => "New facility '{$facilityName}' ({$facilityId}) added successfully!",
            ];
        } catch (PDOException $e) {
            error_log('Add facility error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not add the facility. Please try again.'];
        }
    }

    /**
     * Process 3.1: Create Facility Booking with Full Form Validation
     */
    public function createBookingWithValidation(array $data): array {
        $errors = [];

        $facilityId  = trim((string)($data['FacilityID'] ?? ''));
        $userId      = trim((string)($data['UserID'] ?? ''));
        $bookingDate = trim((string)($data['BookingDate'] ?? ''));
        $startTime   = trim((string)($data['StartTime'] ?? ''));
        $endTime     = trim((string)($data['EndTime'] ?? ''));
        $purpose     = trim((string)($data['Purpose'] ?? ''));
        $partySize   = (int)($data['PartySize'] ?? 1);

        if ($facilityId === '') {
            $errors['FacilityID'] = 'Please select a campus facility.';
        }
        if ($userId === '') {
            $errors['UserID'] = 'User session is required.';
        }
        if ($bookingDate === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            $errors['BookingDate'] = 'A valid booking date (YYYY-MM-DD) is required.';
        } elseif ($bookingDate < date('Y-m-d')) {
            $errors['BookingDate'] = 'Booking date cannot be in the past.';
        }

        if ($startTime === '') {
            $errors['StartTime'] = 'Start time is required.';
        }
        if ($endTime === '') {
            $errors['EndTime'] = 'End time is required.';
        }
        if ($startTime !== '' && $endTime !== '') {
            if (strlen($startTime) === 5) $startTime .= ':00';
            if (strlen($endTime) === 5) $endTime .= ':00';

            if ($startTime >= $endTime) {
                $errors['EndTime'] = 'End time must be after start time.';
            }

            // Check if booking is today and start time has passed
            if ($bookingDate === date('Y-m-d')) {
                $startSec = strtotime("{$bookingDate} {$startTime}");
                if ($startSec <= time()) {
                    $errors['StartTime'] = 'Start time must be in the future.';
                }
            }
        }

        if ($partySize < 1) {
            $errors['PartySize'] = 'Party size must be at least 1 person.';
        }

        if ($purpose === '') {
            $errors['Purpose'] = 'Please describe the booking purpose (e.g. Study Group, Badminton Match).';
        } elseif (mb_strlen($purpose) < 5 || mb_strlen($purpose) > 200) {
            $errors['Purpose'] = 'Purpose description must be between 5 and 200 characters.';
        }

        // Check user penalty status (Tie Sing Wee's 3-strike rule integration)
        if ($userId !== '') {
            $penalty = $this->getUserPenaltyStatus($userId);
            if ($penalty['is_banned']) {
                $errors['general'] = 'Your facility booking privileges are suspended until ' . date('d M Y, H:i', strtotime((string)$penalty['ban_until'])) . ' due to 3 or more unexcused no-show strikes.';
            }
        }

        // Check facility capacity and maintenance status
        $facility = null;
        if ($facilityId !== '') {
            $facStmt = $this->db->prepare("SELECT * FROM facility WHERE FacilityID = ?");
            $facStmt->execute([$facilityId]);
            $facility = $facStmt->fetch();
            if (!$facility) {
                $errors['FacilityID'] = 'Specified facility does not exist.';
            } else {
                if ($facility['AvailabilityStatus'] === 'Under Maintenance') {
                    $errors['FacilityID'] = "{$facility['FacilityName']} is currently locked under maintenance and unavailable for booking.";
                } elseif ($facility['AvailabilityStatus'] === 'Closed') {
                    $errors['FacilityID'] = "{$facility['FacilityName']} is currently closed.";
                }

                if ($partySize > (int)$facility['Capacity']) {
                    $errors['PartySize'] = "Party size ({$partySize} pax) exceeds the maximum capacity of {$facility['FacilityName']} ({$facility['Capacity']} pax).";
                }
            }
        }

        if (!empty($errors)) {
            return [
                'success'     => false,
                'conflict'    => false,
                'errors'      => $errors,
                'message'     => 'Please correct the highlighted form errors.',
                'suggestions' => null,
            ];
        }

        // Aligned with createQuickBooking() rules
        $extra = [];
        if ($bookingDate > date('Y-m-d', strtotime('+2 days'))) {
            $extra['BookingDate'] = 'Bookings can only be made for today or up to 2 days in advance.';
        }
        $bounds = $this->getFacilityOperatingBounds($facility);
        $sTs = strtotime("1970-01-01 {$startTime} UTC");
        $eTs = strtotime("1970-01-01 {$endTime} UTC");
        if ($sTs === false || $eTs === false || $sTs < $bounds['minTs'] || $eTs > $bounds['maxTs'] || $eTs <= $sTs) {
            $extra['StartTime'] = "Booking time must be between {$bounds['openLabel']} and {$bounds['closeLabel']}, with end time after start time.";
        } elseif (($sTs % 1800) !== 0 || ($eTs % 1800) !== 0) {
            $extra['StartTime'] = 'Booking slots must be in 30-minute intervals (e.g., 08:00, 08:30).';
        } elseif (($eTs - $sTs) > 10800) {
            $extra['EndTime'] = 'Maximum booking duration is 3 hours per session.';
        }
        if (empty($extra)) {
            $uc = $this->db->prepare(
                "SELECT f.FacilityName, b.StartTime, b.EndTime FROM booking b
                 JOIN facility f ON b.FacilityID = f.FacilityID
                 WHERE b.UserID = ? AND b.BookingDate = ? AND b.BookingStatus IN ('Confirmed', 'Checked-In')
                   AND b.StartTime < ? AND b.EndTime > ? LIMIT 1"
            );
            $uc->execute([$userId, $bookingDate, $endTime, $startTime]);
            if ($userClash = $uc->fetch()) {
                $extra['conflict'] = "Booking conflict: You already reserved {$userClash['FacilityName']} (" . substr($userClash['StartTime'], 0, 5) . ' - ' . substr($userClash['EndTime'], 0, 5) . '). You cannot book two venues at the same time.';
            }
        }
        if (!empty($extra)) {
            return [
                'success'     => false,
                'conflict'    => false,
                'errors'      => $extra,
                'message'     => 'Please correct the highlighted form errors.',
                'suggestions' => null,
            ];
        }

        // Time slot conflict check
        $conflict = $this->detectTimeConflict($facilityId, $bookingDate, $startTime, $endTime);
        if ($conflict) {
            $suggestions = $this->suggestAlternativeSlotsAndVenues($facilityId, $bookingDate, $startTime, $endTime, $partySize);
            return [
                'success'     => false,
                'conflict'    => true,
                'errors'      => [
                    'conflict' => "Time Conflict: {$facility['FacilityName']} is already booked from " . substr($conflict['StartTime'], 0, 5) . " to " . substr($conflict['EndTime'], 0, 5) . " by another user."
                ],
                'message'     => "Selected time slot is unavailable. Please review the alternative recommendations below.",
                'conflict_with' => $conflict,
                'suggestions' => $suggestions,
            ];
        }

        // Generate next Booking ID (BK-XXXX)
        $idStmt = $this->db->query("SELECT BookingID FROM booking WHERE BookingID REGEXP '^BK-[0-9]+$' ORDER BY CAST(SUBSTRING(BookingID, 4) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $idStmt->fetchColumn();
        $nextNum = 3001;
        if ($lastId && preg_match('/^BK-(\d+)$/', (string)$lastId, $m)) {
            $nextNum = (int)$m[1] + 1;
        }
        $bookingId = 'BK-' . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime, PartySize)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Confirmed', NULL, ?)"
            );
            $stmt->execute([
                $bookingId,
                $userId,
                $facilityId,
                $bookingDate,
                $startTime,
                $endTime,
                $purpose,
                $partySize,
            ]);

            return [
                'success'    => true,
                'conflict'   => false,
                'booking_id' => $bookingId,
                'message'    => "Facility reservation {$bookingId} confirmed successfully for {$facility['FacilityName']}!",
                'errors'     => [],
            ];
        } catch (PDOException $e) {
            // Fallback if PartySize column is not present
            try {
                $stmt = $this->db->prepare(
                    "INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'Confirmed', NULL)"
                );
                $stmt->execute([
                    $bookingId,
                    $userId,
                    $facilityId,
                    $bookingDate,
                    $startTime,
                    $endTime,
                    $purpose,
                ]);
                return [
                    'success'    => true,
                    'conflict'   => false,
                    'booking_id' => $bookingId,
                    'message'    => "Facility reservation {$bookingId} confirmed successfully for {$facility['FacilityName']}!",
                    'errors'     => [],
                ];
            } catch (PDOException $e2) {
                error_log('Create booking fallback error: ' . $e2->getMessage());
                return [
                    'success'  => false,
                    'conflict' => false,
                    'errors'   => ['general' => 'Could not create the booking. Please try again.'],
                    'message'  => 'Could not create the booking. Please try again.',
                ];
            }
        }
    }

    /**
     * Admin: Delete an existing campus facility
     */
    public function deleteFacility(string $facilityId): array {
        $stmt = $this->db->prepare("SELECT FacilityName FROM facility WHERE FacilityID = ?");
        $stmt->execute([$facilityId]);
        $name = $stmt->fetchColumn();
        if ($name === false) {
            return ['success' => false, 'message' => 'Facility not found.'];
        }

        try {
            $del = $this->db->prepare("DELETE FROM facility WHERE FacilityID = ?");
            $del->execute([$facilityId]);
            return ['success' => true, 'message' => "Facility '{$name}' ({$facilityId}) deleted successfully."];
        } catch (PDOException $e) {
            return ['success' => false, 'message' => "Cannot delete '{$name}' ({$facilityId}) because it has existing booking or maintenance records."];
        }
    }

    /**
     * Process 3.4: Cancel Facility Booking & Release Equipment Holds
     */
    public function cancelBooking(string $bookingId, string $userId, bool $isAdmin = false): array {
        $booking = $this->getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'message' => "Booking {$bookingId} not found."];
        }

        if (!$isAdmin && $booking['UserID'] !== $userId) {
            return ['success' => false, 'message' => "Unauthorized: You can only cancel your own bookings."];
        }

        if ($booking['BookingStatus'] === 'Cancelled') {
            return ['success' => false, 'message' => "Booking {$bookingId} is already cancelled."];
        }

        if ($booking['BookingStatus'] === 'Completed') {
            return ['success' => false, 'message' => "Cannot cancel a booking that has already completed."];
        }

        if ($booking['BookingStatus'] === 'Checked-In') {
            return ['success' => false, 'message' => "Cannot cancel: Attendance has already been verified via QR check-in."];
        }

        if ($booking['BookingStatus'] === 'No-Show') {
            return ['success' => false, 'message' => "Cannot cancel an expired no-show reservation."];
        }

        if (!$isAdmin && strtotime($booking['BookingDate'] . ' ' . $booking['StartTime']) + 900 < time()) {
            return ['success' => false, 'message' => 'Cannot cancel: the 15-minute check-in grace window for this booking has already expired.'];
        }

        try {
            $this->db->beginTransaction();

            // 1. Mark booking as Cancelled
            $stmt = $this->db->prepare("UPDATE booking SET BookingStatus = 'Cancelled' WHERE BookingID = ?");
            $stmt->execute([$bookingId]);

            // 2. Release any borrowed equipment associated with this booking
            $eqStmt = $this->db->prepare("UPDATE equipment SET BorrowStatus = 'Returned', ConditionOnReturn = 'Cancelled Hold Released' WHERE BookingID = ? AND BorrowStatus = 'Borrowed'");
            $eqStmt->execute([$bookingId]);

            $this->db->commit();

            return [
                'success' => true,
                'message' => "Booking {$bookingId} for {$booking['FacilityName']} has been cancelled. The venue and any equipment holds have been released.",
            ];
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Cancel booking error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not cancel the booking. Please try again.'];
        }
    }

    /**
     * Process 3.3: Reschedule an existing Confirmed booking (Process 3.0 DFD)
     */
    public function rescheduleBooking(
        string $bookingId,
        string $userId,
        string $newDate,
        string $newStartTime,
        string $newEndTime,
        bool $isAdmin = false
    ): array {
        $booking = $this->getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'message' => "Booking '{$bookingId}' was not found."];
        }
        if (!$isAdmin && $booking['UserID'] !== $userId) {
            return ['success' => false, 'message' => 'Unauthorized: You can only reschedule your own bookings.'];
        }
        if ($booking['BookingStatus'] !== 'Confirmed') {
            return ['success' => false, 'message' => "Cannot reschedule: Only Confirmed bookings can be rescheduled (current status: '{$booking['BookingStatus']}')."];
        }
        if (!$isAdmin && strtotime($booking['BookingDate'] . ' ' . $booking['StartTime']) + 900 < time()) {
            return ['success' => false, 'message' => 'Cannot reschedule: the 15-minute check-in grace window for this booking has already expired.'];
        }

        $penalty = $this->getUserPenaltyStatus($booking['UserID']);
        if ($penalty['is_banned']) {
            return ['success' => false, 'message' => 'Reschedule blocked: Account is under a 3-day No-Show booking suspension until ' . date('d M Y, H:i', strtotime((string)$penalty['ban_until'])) . '.'];
        }

        $facStmt = $this->db->prepare("SELECT * FROM facility WHERE FacilityID = ?");
        $facStmt->execute([$booking['FacilityID']]);
        $facility = $facStmt->fetch();
        if (!$facility || $facility['AvailabilityStatus'] !== 'Available') {
            return ['success' => false, 'message' => 'Cannot reschedule: Facility is currently unavailable (' . ($facility['AvailabilityStatus'] ?? 'Unknown') . ').'];
        }

        $today = date('Y-m-d');
        $maxDate = date('Y-m-d', strtotime('+2 days'));
        $newDate = trim($newDate);
        $dt = DateTime::createFromFormat('!Y-m-d', $newDate);
        if (!$dt || $dt->format('Y-m-d') !== $newDate) {
            return ['success' => false, 'message' => 'Invalid booking date format. Please use YYYY-MM-DD.'];
        }
        if ($newDate < $today || $newDate > $maxDate) {
            return ['success' => false, 'message' => 'Rescheduled date must be between today and 2 days in advance.'];
        }

        if (strlen($newStartTime) === 5) $newStartTime .= ':00';
        if (strlen($newEndTime) === 5) $newEndTime .= ':00';

        $bounds = $this->getFacilityOperatingBounds($facility);
        $sTs = strtotime("1970-01-01 {$newStartTime} UTC");
        $eTs = strtotime("1970-01-01 {$newEndTime} UTC");

        if ($sTs === false || $eTs === false || $sTs < $bounds['minTs'] || $eTs > $bounds['maxTs'] || $eTs <= $sTs) {
            return ['success' => false, 'message' => "Time range must be between {$bounds['openLabel']} and {$bounds['closeLabel']}."];
        }
        if (($sTs % 1800) !== 0 || ($eTs % 1800) !== 0) {
            return ['success' => false, 'message' => 'Booking slots must be in 30-minute intervals.'];
        }
        $durationMins = ($eTs - $sTs) / 60;
        if ($durationMins < 30 || $durationMins > 180) {
            return ['success' => false, 'message' => 'Booking duration must be between 30 minutes and 3 hours.'];
        }
        if ($newDate === $today && strtotime("{$newDate} {$newStartTime}") < time()) {
            return ['success' => false, 'message' => 'Cannot reschedule to a time that has already passed today.'];
        }

        // Check venue conflict excluding this booking
        $vStmt = $this->db->prepare(
            "SELECT BookingID, StartTime, EndTime FROM booking
             WHERE FacilityID = ? AND BookingDate = ?
               AND BookingStatus IN ('Confirmed', 'Checked-In')
               AND BookingID != ?
               AND StartTime < ? AND EndTime > ?
             LIMIT 1"
        );
        $vStmt->execute([$booking['FacilityID'], $newDate, $bookingId, $newEndTime, $newStartTime]);
        if ($vConflict = $vStmt->fetch()) {
            return [
                'success'     => false,
                'conflict'    => true,
                'suggestions' => $this->suggestAlternativeSlotsAndVenues($booking['FacilityID'], $newDate, $newStartTime, $newEndTime, (int)($booking['PartySize'] ?? 1)),
                'message'     => 'Time conflict on this venue (' . substr($vConflict['StartTime'], 0, 5) . ' - ' . substr($vConflict['EndTime'], 0, 5) . '). Please select another slot.',
            ];
        }

        // Check user double-booking conflict excluding this booking
        $uStmt = $this->db->prepare(
            "SELECT f.FacilityName, b.StartTime, b.EndTime
             FROM booking b
             JOIN facility f ON b.FacilityID = f.FacilityID
             WHERE b.UserID = ? AND b.BookingDate = ?
               AND b.BookingStatus IN ('Confirmed', 'Checked-In')
               AND b.BookingID != ?
               AND b.StartTime < ? AND b.EndTime > ?
             LIMIT 1"
        );
        $uStmt->execute([$booking['UserID'], $newDate, $bookingId, $newEndTime, $newStartTime]);
        if ($uConflict = $uStmt->fetch()) {
            return [
                'success' => false,
                'message' => "User already booked {$uConflict['FacilityName']} during that time (" . substr($uConflict['StartTime'], 0, 5) . ' - ' . substr($uConflict['EndTime'], 0, 5) . ').',
            ];
        }

        try {
            $upd = $this->db->prepare("UPDATE booking SET BookingDate = ?, StartTime = ?, EndTime = ? WHERE BookingID = ?");
            $upd->execute([$newDate, $newStartTime, $newEndTime, $bookingId]);
        } catch (PDOException $e) {
            error_log('Reschedule booking error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Could not reschedule the booking. Please try again.'];
        }

        return [
            'success' => true,
            'message' => "Booking {$bookingId} rescheduled to " . date('d M Y', strtotime($newDate)) . ' (' . date('g:i A', $sTs) . ' – ' . date('g:i A', $eTs) . ').',
        ];
    }

    /**
     * Process 3.2: Retrieve bookings with rich filters (search, status, date, role)
     */
    public function getFilteredBookings(array $filters = [], ?string $userId = null): array {
        $this->syncCompletedBookings();
        $sql = "SELECT b.*, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory, f.Capacity, f.AvailabilityStatus,
                       u.FullName AS UserName, u.CampusEmail, u.UserRole,
                       (SELECT COUNT(*) FROM equipment eq WHERE eq.BookingID = b.BookingID) AS EquipmentCount,
                       (SELECT fb.FeedbackID FROM feedback fb WHERE fb.BookingID = b.BookingID LIMIT 1) AS FeedbackID
                FROM booking b
                JOIN facility f ON b.FacilityID = f.FacilityID
                JOIN user u ON b.UserID = u.UserID
                WHERE 1=1";
        $params = [];

        if (!empty($userId)) {
            $sql .= " AND b.UserID = ?";
            $params[] = $userId;
        }

        if (!empty($filters['status']) && $filters['status'] !== 'ALL') {
            $sql .= " AND b.BookingStatus = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['date'])) {
            $sql .= " AND b.BookingDate = ?";
            $params[] = $filters['date'];
        }

        if (!empty($filters['category']) && $filters['category'] !== 'ALL') {
            $sql .= " AND f.Category = ?";
            $params[] = $filters['category'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (b.BookingID LIKE ? OR f.FacilityName LIKE ? OR b.Purpose LIKE ? OR u.FullName LIKE ?)";
            $term = "%" . trim($filters['search']) . "%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY b.BookingDate DESC, b.StartTime DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Process 3.2: Comprehensive booking details joined with equipment and user info
     */
    public function getBookingDetails(string $bookingId): ?array {
        $booking = $this->getBookingById($bookingId);
        if (!$booking) return null;

        $eqStmt = $this->db->prepare("SELECT * FROM equipment WHERE BookingID = ? ORDER BY EquipmentID ASC");
        $eqStmt->execute([$bookingId]);
        $booking['EquipmentList'] = $eqStmt->fetchAll();

        return $booking;
    }

    /**
     * Generate inline SVG QR Code placeholder representation
     */
    public static function generateSvgQrCode(string $data, int $size = 180): string {
        // High quality vector SVG QR code visual with 3 finder patterns and dynamic data matrix
        $hash = md5($data);
        $gridSize = 25;
        $cellSize = $size / $gridSize;

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 ' . $size . ' ' . $size . '">';
        $svg .= '<rect width="100%" height="100%" fill="#ffffff" rx="8"/>';

        // Helper to draw QR finder corners
        $drawFinder = function($startX, $startY) use (&$svg, $cellSize) {
            $x = $startX * $cellSize;
            $y = $startY * $cellSize;
            $w = 7 * $cellSize;
            $innerW = 3 * $cellSize;
            $innerOffset = 2 * $cellSize;

            $svg .= '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $w . '" fill="#0f172a" rx="4"/>';
            $svg .= '<rect x="' . ($x + $cellSize) . '" y="' . ($y + $cellSize) . '" width="' . (5 * $cellSize) . '" height="' . (5 * $cellSize) . '" fill="#ffffff" rx="2"/>';
            $svg .= '<rect x="' . ($x + $innerOffset) . '" y="' . ($y + $innerOffset) . '" width="' . $innerW . '" height="' . $innerW . '" fill="#0f172a" rx="2"/>';
        };

        $drawFinder(1, 1);
        $drawFinder(17, 1);
        $drawFinder(1, 17);

        // Generate deterministic matrix dots based on data hash
        for ($row = 0; $row < $gridSize; $row++) {
            for ($col = 0; $col < $gridSize; $col++) {
                // Skip finder patterns
                if (($row < 9 && $col < 9) || ($row < 9 && $col >= 16) || ($row >= 16 && $col < 9)) {
                    continue;
                }
                $bitIndex = ($row * $gridSize + $col) % 32;
                $char = $hash[$bitIndex];
                if (hexdec($char) % 2 === 0) {
                    $x = $col * $cellSize;
                    $y = $row * $cellSize;
                    $svg .= '<rect x="' . ($x + 0.5) . '" y="' . ($y + 0.5) . '" width="' . ($cellSize - 1) . '" height="' . ($cellSize - 1) . '" fill="#1e293b" rx="1"/>';
                }
            }
        }

        // Center branding emblem
        $emblemSize = 6 * $cellSize;
        $emblemOffset = ($size - $emblemSize) / 2;
        $svg .= '<rect x="' . $emblemOffset . '" y="' . $emblemOffset . '" width="' . $emblemSize . '" height="' . $emblemSize . '" fill="#ffffff" stroke="#2563eb" stroke-width="2" rx="4"/>';
        $svg .= '<text x="' . ($size / 2) . '" y="' . ($size / 2 + 4) . '" fill="#2563eb" font-family="system-ui, sans-serif" font-size="10" font-weight="800" text-anchor="middle">UE</text>';

        $svg .= '</svg>';
        return $svg;
    }
}
