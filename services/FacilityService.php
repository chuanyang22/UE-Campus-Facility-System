<?php
/**
 * Business Services Tier: Facility Catalog & Interactive Floor Plan Service
 * AMCS2194 Mini Project — Module 2 (FR-2.1 to FR-2.4 + Interactive SVG Floor Plan)
 * Student 1: Tee Chuan Yang
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

class FacilityService {
    private PDO $db;

    public function __construct() {
        $this->db = getDB();
        $this->ensureSchemaReady();
    }

    public static function formatOperatingHours(string $hours): string {
        if (preg_match('/(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})/', trim($hours), $m)) {
            $s = date('g:i A', strtotime('1970-01-01 ' . $m[1]));
            $e = date('g:i A', strtotime('1970-01-01 ' . $m[2]));
            return "{$s} – {$e}";
        }
        return $hours;
    }

    private function ensureSchemaReady(): void {
        try {
            $this->db->exec("ALTER TABLE facility ADD COLUMN IF NOT EXISTS HasAircond TINYINT(1) NOT NULL DEFAULT 1");
            $this->db->exec("ALTER TABLE facility ADD COLUMN IF NOT EXISTS OperatingHours VARCHAR(50) NOT NULL DEFAULT '08:00 - 21:00'");
            $this->db->exec("ALTER TABLE facility ADD COLUMN IF NOT EXISTS FloorZone VARCHAR(100) DEFAULT NULL");
            $this->db->exec("ALTER TABLE facility ADD COLUMN IF NOT EXISTS Description TEXT DEFAULT NULL");
            $this->db->exec("ALTER TABLE facility ADD COLUMN IF NOT EXISTS RulesGuidelines TEXT DEFAULT NULL");
        } catch (Throwable $e) {}
    }

    /**
     * Default newline-separated Facility Rules & Guidelines for a category.
     */
    public static function getDefaultRulesText(string $category): string {
        $lines = [
            'Operating Hours: Daily from 8:00 AM to 9:00 PM (30-minute intervals).',
            'Advance Window: Bookings are open for today and up to 2 days in advance.',
            '15-Minute QR Check-In: You must scan your dynamic QR pass within 15 minutes of your start time, or the slot will be auto-released as No-Show.',
            '3-Strike Policy: Missing 3 bookings without checking in results in a 3-day booking suspension.',
        ];
        if (strcasecmp(trim($category), 'Sports') === 0) {
            $lines[] = 'Sports Attire: Non-marking sports shoes and proper athletic attire are mandatory on all courts.';
            $lines[] = 'Equipment: Report any damaged nets, posts, or flooring immediately via Report Defect.';
        } else {
            $lines[] = 'Academic Etiquette: Keep noise levels low and leave tables/whiteboards clean after your session.';
            $lines[] = 'No Food or Drinks: Only plain water in spill-proof bottles is permitted inside academic rooms.';
        }
        return implode("\n", $lines);
    }

    /**
     * Generate next sequential Facility ID (e.g., FAC-06)
     */
    public function generateNextFacilityId(): string {
        $stmt = $this->db->query("SELECT FacilityID FROM facility WHERE FacilityID REGEXP '^FAC-[0-9]+$' ORDER BY CAST(SUBSTRING(FacilityID, 5) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $stmt->fetchColumn();

        $nextNum = 1;
        if ($lastId && preg_match('/^FAC-(\d+)$/', (string)$lastId, $matches)) {
            $nextNum = (int)$matches[1] + 1;
        }
        return sprintf('FAC-%02d', $nextNum);
    }

    /**
     * 2.2 Search & Filter Facility Catalog (FR-2.2)
     */
    public function getFacilities(array $filters = []): array {
        $sql = 'SELECT FacilityID, FacilityName, Category, LocationBlock, Capacity, AvailabilityStatus, HasAircond, OperatingHours, FloorZone, Description, RulesGuidelines
                FROM facility
                WHERE 1=1';
        $params = [];

        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $sql .= ' AND (FacilityID LIKE ? OR FacilityName LIKE ? OR LocationBlock LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $category = trim((string)($filters['category'] ?? ''));
        if ($category !== '' && in_array($category, ['Sports', 'Academic'], true)) {
            $sql .= ' AND Category = ?';
            $params[] = $category;
        }

        $minCap = (int)($filters['min_capacity'] ?? 0);
        if ($minCap > 0) {
            $sql .= ' AND Capacity >= ?';
            $params[] = $minCap;
        }

        $aircond = trim((string)($filters['aircond'] ?? ''));
        if ($aircond === '1' || $aircond === '0') {
            $sql .= ' AND HasAircond = ?';
            $params[] = (int)$aircond;
        }

        $status = trim((string)($filters['status'] ?? ''));
        if ($status !== '' && in_array($status, ['Available', 'Under Maintenance', 'Closed'], true)) {
            $sql .= ' AND AvailabilityStatus = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY FIELD(AvailabilityStatus, "Available", "Under Maintenance", "Closed"), FacilityID ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getFacilityById(string $facilityId): ?array {
        $stmt = $this->db->prepare(
            'SELECT FacilityID, FacilityName, Category, LocationBlock, Capacity, AvailabilityStatus, HasAircond, OperatingHours, FloorZone, Description, RulesGuidelines
             FROM facility
             WHERE FacilityID = ?
             LIMIT 1'
        );
        $stmt->execute([$facilityId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getStatistics(): array {
        $stmt = $this->db->query(
            "SELECT
                COUNT(*) AS total_facilities,
                SUM(CASE WHEN AvailabilityStatus = 'Available' THEN 1 ELSE 0 END) AS available_count,
                SUM(CASE WHEN AvailabilityStatus = 'Under Maintenance' THEN 1 ELSE 0 END) AS maintenance_count,
                SUM(CASE WHEN AvailabilityStatus = 'Closed' THEN 1 ELSE 0 END) AS closed_count
             FROM facility"
        );
        $row = $stmt->fetch();

        return [
            'total_facilities'  => (int)($row['total_facilities'] ?? 0),
            'available_count'   => (int)($row['available_count'] ?? 0),
            'maintenance_count' => (int)($row['maintenance_count'] ?? 0),
            'closed_count'      => (int)($row['closed_count'] ?? 0),
        ];
    }

    /**
     * 2.1 Add New Facility (FR-2.1)
     */
    public function addFacility(array $data): array {
        $errors = $this->validateFacilityInput($data, null);
        if (!empty($errors)) {
            return [
                'success'     => false,
                'message'     => 'Please correct the validation errors.',
                'errors'      => $errors,
                'facility_id' => null,
            ];
        }

        $facilityId     = $this->generateNextFacilityId();
        $name           = trim((string)$data['FacilityName']);
        $category       = trim((string)$data['Category']);
        $locationBlock  = trim((string)$data['LocationBlock']);
        $capacity       = (int)$data['Capacity'];
        $hasAircond     = isset($data['HasAircond']) && (string)$data['HasAircond'] === '1' ? 1 : 0;
        $operatingHours = trim((string)($data['OperatingHours'] ?? '08:00 - 21:00'));
        $status         = trim((string)($data['AvailabilityStatus'] ?? 'Available'));
        $description    = trim((string)($data['Description'] ?? ''));
        $rules          = trim((string)($data['RulesGuidelines'] ?? ''));

        $stmt = $this->db->prepare(
            'INSERT INTO facility (FacilityID, FacilityName, Category, LocationBlock, Capacity, AvailabilityStatus, HasAircond, OperatingHours, Description, RulesGuidelines)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $facilityId,
            $name,
            $category,
            $locationBlock,
            $capacity,
            $status,
            $hasAircond,
            $operatingHours,
            $description !== '' ? $description : null,
            $rules !== '' ? $rules : null,
        ]);

        return [
            'success'     => true,
            'message'     => "Facility {$facilityId} ({$name}) added to the catalog.",
            'errors'      => [],
            'facility_id' => $facilityId,
        ];
    }

    /**
     * 2.3 Update Facility Specs (FR-2.3)
     */
    public function updateFacility(string $facilityId, array $data): array {
        $existing = $this->getFacilityById($facilityId);
        if (!$existing) {
            return [
                'success' => false,
                'message' => "Facility '{$facilityId}' not found.",
                'errors'  => ['general' => 'Facility not found.'],
            ];
        }

        $errors = $this->validateFacilityInput($data, $facilityId);
        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please correct the validation errors.',
                'errors'  => $errors,
            ];
        }

        $name           = trim((string)$data['FacilityName']);
        $category       = trim((string)$data['Category']);
        $locationBlock  = trim((string)$data['LocationBlock']);
        $capacity       = (int)$data['Capacity'];
        $hasAircond     = isset($data['HasAircond']) && (string)$data['HasAircond'] === '1' ? 1 : 0;
        $operatingHours = trim((string)($data['OperatingHours'] ?? '08:00 - 21:00'));
        $status         = trim((string)($data['AvailabilityStatus'] ?? 'Available'));
        $description    = trim((string)($data['Description'] ?? ''));
        $rules          = trim((string)($data['RulesGuidelines'] ?? ''));

        $stmt = $this->db->prepare(
            'UPDATE facility
             SET FacilityName = ?, Category = ?, LocationBlock = ?, Capacity = ?, AvailabilityStatus = ?, HasAircond = ?, OperatingHours = ?, Description = ?, RulesGuidelines = ?
             WHERE FacilityID = ?'
        );
        $stmt->execute([
            $name,
            $category,
            $locationBlock,
            $capacity,
            $status,
            $hasAircond,
            $operatingHours,
            $description !== '' ? $description : null,
            $rules !== '' ? $rules : null,
            $facilityId,
        ]);

        return [
            'success' => true,
            'message' => "Facility {$facilityId} ({$name}) updated successfully.",
            'errors'  => [],
        ];
    }

    /**
     * 2.4 Delete Facility
     * Blocks deletion if future active bookings or linked history exist.
     */
    public function deleteFacility(string $facilityId): array {
        $existing = $this->getFacilityById($facilityId);
        if (!$existing) {
            return [
                'success' => false,
                'message' => "Facility '{$facilityId}' not found.",
            ];
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM booking
             WHERE FacilityID = ?
               AND BookingDate >= CURDATE()
               AND BookingStatus IN ('Confirmed', 'Checked-In')"
        );
        $stmt->execute([$facilityId]);
        $activeCount = (int)$stmt->fetchColumn();

        if ($activeCount > 0) {
            return [
                'success' => false,
                'message' => "Cannot delete: {$existing['FacilityName']} has {$activeCount} active upcoming booking(s).",
            ];
        }

        try {
            $del = $this->db->prepare('DELETE FROM facility WHERE FacilityID = ?');
            $del->execute([$facilityId]);
            return [
                'success' => true,
                'message' => "Facility {$facilityId} ({$existing['FacilityName']}) deleted permanently.",
            ];
        } catch (PDOException $e) {
            return [
                'success' => false,
                'message' => "Cannot delete {$existing['FacilityName']} ({$facilityId}) because it has existing booking or maintenance records.",
            ];
        }
    }

    public function getActiveBookingCount(string $facilityId): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM booking
             WHERE FacilityID = ?
               AND BookingDate >= CURDATE()
               AND BookingStatus IN ('Confirmed', 'Checked-In')"
        );
        $stmt->execute([$facilityId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Unique Feature: Live Floor Plan Occupancy Data (Activity Diagram 2.1)
     */
    public function getFloorPlanData(string $date, string $startTime, string $endTime): array {
        $facilities = $this->getFacilities([]);
        $sTime = strlen($startTime) === 5 ? $startTime . ':00' : $startTime;
        $eTime = strlen($endTime) === 5 ? $endTime . ':00' : $endTime;

        $stmt = $this->db->prepare(
            "SELECT FacilityID, BookingID, StartTime, EndTime
             FROM booking
             WHERE BookingDate = ?
               AND BookingStatus IN ('Confirmed', 'Checked-In')
               AND StartTime < ?
               AND EndTime > ?"
        );
        $stmt->execute([$date, $eTime, $sTime]);
        $conflicts = [];
        foreach ($stmt->fetchAll() as $row) {
            $conflicts[$row['FacilityID']] = $row;
        }

        $result = [];
        $sHm = substr($sTime, 0, 5);
        $eHm = substr($eTime, 0, 5);
        $eHmCheck = ($eHm === '00:00') ? '24:00' : $eHm;

        foreach ($facilities as $f) {
            $fid = $f['FacilityID'];

            // Parse facility operating hours (default campus hours 08:00 - 21:00)
            $openHm  = '08:00';
            $closeHm = '21:00';
            if (preg_match('/(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/', (string)($f['OperatingHours'] ?? ''), $m)) {
                $openHm  = $m[1];
                $closeHm = ($m[2] === '22:00') ? '21:00' : $m[2];
            }

            $outsideHours = ($sHm < $openHm || $eHmCheck > $closeHm || $eHmCheck <= $sHm);

            if ($f['AvailabilityStatus'] !== 'Available') {
                $liveState = 'maintenance';
                $liveLabel = $f['AvailabilityStatus'];
            } elseif ($outsideHours) {
                $liveState = 'maintenance';
                $liveLabel = "Closed (Open {$openHm}–{$closeHm})";
            } elseif (isset($conflicts[$fid])) {
                $liveState = 'occupied';
                $liveLabel = 'Occupied (' . substr($conflicts[$fid]['StartTime'], 0, 5) . ' - ' . substr($conflicts[$fid]['EndTime'], 0, 5) . ')';
            } else {
                $liveState = 'available';
                $liveLabel = 'Available';
            }
            $f['live_state'] = $liveState;
            $f['live_label'] = $liveLabel;
            $result[$fid] = $f;
        }

        return $result;
    }

    private function validateFacilityInput(array $data, ?string $excludeFacilityId): array {
        $errors = [];

        $name = trim((string)($data['FacilityName'] ?? ''));
        if ($name === '' || mb_strlen($name) < 3 || mb_strlen($name) > 100) {
            $errors['FacilityName'] = 'Facility name must be between 3 and 100 characters.';
        } elseif ($this->facilityNameExists($name, $excludeFacilityId)) {
            $errors['FacilityName'] = "A facility named '{$name}' already exists.";
        }

        $category = trim((string)($data['Category'] ?? ''));
        if (!in_array($category, ['Sports', 'Academic'], true)) {
            $errors['Category'] = 'Please select either Sports or Academic.';
        }

        $location = trim((string)($data['LocationBlock'] ?? ''));
        if ($location === '' || mb_strlen($location) < 2 || mb_strlen($location) > 50) {
            $errors['LocationBlock'] = 'Location block must be between 2 and 50 characters.';
        }

        $capacity = (int)($data['Capacity'] ?? 0);
        if ($capacity < 1 || $capacity > 500) {
            $errors['Capacity'] = 'Capacity must be between 1 and 500.';
        }

        $hours = trim((string)($data['OperatingHours'] ?? ''));
        if ($hours === '' || mb_strlen($hours) > 50 || !preg_match('/^(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})$/', $hours, $hm)) {
            $errors['OperatingHours'] = 'Operating hours must follow HH:MM - HH:MM format (e.g., 08:00 - 21:00).';
        } else {
            $openTs  = strtotime('1970-01-01 ' . $hm[1] . ':00 UTC');
            $closeTs = strtotime('1970-01-01 ' . $hm[2] . ':00 UTC');
            if ($openTs === false || $closeTs === false || $closeTs <= $openTs) {
                $errors['OperatingHours'] = 'Operating hours closing time must be after opening time.';
            }
        }

        $status = trim((string)($data['AvailabilityStatus'] ?? 'Available'));
        if (!in_array($status, ['Available', 'Under Maintenance', 'Closed'], true)) {
            $errors['AvailabilityStatus'] = 'Invalid availability status.';
        }

        $description = trim((string)($data['Description'] ?? ''));
        if (mb_strlen($description) > 1000) {
            $errors['Description'] = 'Facility description cannot exceed 1000 characters.';
        }

        $rules = trim((string)($data['RulesGuidelines'] ?? ''));
        if (mb_strlen($rules) > 3000) {
            $errors['RulesGuidelines'] = 'Facility rules & guidelines cannot exceed 3000 characters.';
        }

        return $errors;
    }

    public static function resolveBuildingZoneName(array $fac): string {
        $customZone = trim((string)($fac['FloorZone'] ?? ''));
        if ($customZone !== '') {
            return $customZone;
        }
        $block = trim((string)($fac['LocationBlock'] ?? ''));
        $lower = strtolower($block);
        if (str_contains($lower, 'library block a')) {
            return 'Library Block A (Academic Rooms)';
        }
        if ($lower === 'sports complex hall 1' || $lower === 'outdoor sports zone') {
            return 'Sports Complex & Outdoor Zone';
        }
        return $block !== '' ? $block : 'Other Campus Facilities';
    }

    public function moveFacilityToZone(string $facilityId, string $zoneName): array {
        $existing = $this->getFacilityById($facilityId);
        if (!$existing) {
            return ['success' => false, 'message' => "Facility '{$facilityId}' not found."];
        }
        $zoneName = trim($zoneName);
        if ($zoneName === '' || mb_strlen($zoneName) > 100) {
            return ['success' => false, 'message' => 'Building zone name must be between 1 and 100 characters.'];
        }

        $currentZone = self::resolveBuildingZoneName($existing);
        if ($zoneName === $currentZone) {
            return ['success' => false, 'message' => "{$existing['FacilityName']} is already in '{$zoneName}'."];
        }

        // Prevent leaving the source venue/zone empty (must keep at least 1 facility)
        $allFacs = $this->getFacilities();
        $sourceCount = 0;
        foreach ($allFacs as $f) {
            if (self::resolveBuildingZoneName($f) === $currentZone) {
                $sourceCount++;
            }
        }
        if ($sourceCount <= 1) {
            return [
                'success' => false,
                'message' => "Cannot move {$existing['FacilityName']}: '{$currentZone}' must keep at least 1 facility.",
            ];
        }

        $stmt = $this->db->prepare('UPDATE facility SET FloorZone = ? WHERE FacilityID = ?');
        $stmt->execute([$zoneName, $facilityId]);

        return [
            'success' => true,
            'message' => "Moved {$existing['FacilityName']} ({$facilityId}) to '{$zoneName}'.",
        ];
    }

    /**
     * 2.2 Usage Report for Facility Admin (Process 2.0 DFD)
     */
    public function getUsageReport(): array {
        $sql = "SELECT
                    f.FacilityID,
                    f.FacilityName,
                    f.Category,
                    f.LocationBlock,
                    f.AvailabilityStatus,
                    COUNT(b.BookingID) AS total_bookings,
                    SUM(CASE WHEN b.BookingStatus = 'Completed' THEN 1 ELSE 0 END) AS completed_bookings,
                    SUM(CASE WHEN b.BookingStatus IN ('Confirmed', 'Checked-In') THEN 1 ELSE 0 END) AS active_bookings,
                    SUM(CASE WHEN b.BookingStatus = 'No-Show' THEN 1 ELSE 0 END) AS no_show_count,
                    SUM(CASE WHEN b.BookingStatus = 'Cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
                    COALESCE(ROUND(SUM(
                        CASE
                            WHEN b.BookingStatus IN ('Confirmed', 'Checked-In', 'Completed')
                            THEN TIME_TO_SEC(TIMEDIFF(b.EndTime, b.StartTime)) / 3600
                            ELSE 0
                        END
                    ), 1), 0) AS total_hours
                FROM facility f
                LEFT JOIN booking b ON f.FacilityID = b.FacilityID
                GROUP BY f.FacilityID, f.FacilityName, f.Category, f.LocationBlock, f.AvailabilityStatus
                ORDER BY total_bookings DESC, total_hours DESC, f.FacilityID ASC";
        return $this->db->query($sql)->fetchAll();
    }

    private function facilityNameExists(string $name, ?string $excludeId): bool {
        if ($excludeId !== null) {
            $stmt = $this->db->prepare('SELECT 1 FROM facility WHERE LOWER(FacilityName) = LOWER(?) AND FacilityID != ? LIMIT 1');
            $stmt->execute([$name, $excludeId]);
        } else {
            $stmt = $this->db->prepare('SELECT 1 FROM facility WHERE LOWER(FacilityName) = LOWER(?) LIMIT 1');
            $stmt->execute([$name]);
        }
        return (bool)$stmt->fetchColumn();
    }
}
