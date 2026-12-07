<?php
/**
 * Business Services Tier: Complimentary Equipment Borrowing Management Service
 * AMCS2194 Mini Project — Module 4 (4.1 - 4.4)
 * Student 3: Shivendra
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

class EquipmentService {
    private PDO $db;

    /**
     * Standard complimentary equipment catalog definitions and initial stock
     */
    public const MASTER_CATALOG = [
        'Sports Gear' => [
            'Badminton Racket' => [
                'name'     => 'Badminton Racket',
                'category' => 'Sports Gear',
                'stock'    => 24,
                'unit'     => 'rackets',
                'suitable' => 'Sports',
                'desc'     => 'Tournament-grade graphite badminton racket with protective cover.',
            ],
            'Badminton Shuttlecock Tube (6 pcs)' => [
                'name'     => 'Badminton Shuttlecock Tube (6 pcs)',
                'category' => 'Sports Gear',
                'stock'    => 20,
                'unit'     => 'tubes',
                'suitable' => 'Sports',
                'desc'     => 'Nylon durable training shuttlecocks suitable for indoor sports halls.',
            ],
            'Futsal Training Ball (Size 4)' => [
                'name'     => 'Futsal Training Ball (Size 4)',
                'category' => 'Sports Gear',
                'stock'    => 8,
                'unit'     => 'balls',
                'suitable' => 'Sports',
                'desc'     => 'Low-bounce synthetic leather futsal ball for outdoor/indoor court games.',
            ],
            'Volleyball Official (Size 5)' => [
                'name'     => 'Volleyball Official (Size 5)',
                'category' => 'Sports Gear',
                'stock'    => 6,
                'unit'     => 'balls',
                'suitable' => 'Sports',
                'desc'     => 'Soft-touch cushioned volleyball suitable for multi-purpose hall play.',
            ],
        ],
        'AV Accessories' => [
            'Type-C to HDMI Converter' => [
                'name'     => 'Type-C to HDMI Converter',
                'category' => 'AV Accessories',
                'stock'    => 15,
                'unit'     => 'units',
                'suitable' => 'Academic',
                'desc'     => 'Plug-and-play USB-C to 4K HDMI adapter for Mac, Windows, and iPad presentation.',
            ],
            'Wireless Presentation Clicker' => [
                'name'     => 'Wireless Presentation Clicker',
                'category' => 'AV Accessories',
                'stock'    => 10,
                'unit'     => 'units',
                'suitable' => 'Academic',
                'desc'     => '2.4GHz wireless slide presenter with red laser pointer and USB receiver dongle.',
            ],
            'HDMI 2.0 Ultra-HD Cable (3m)' => [
                'name'     => 'HDMI 2.0 Ultra-HD Cable (3m)',
                'category' => 'AV Accessories',
                'stock'    => 14,
                'unit'     => 'cables',
                'suitable' => 'Academic',
                'desc'     => 'High-speed braided HDMI cable for connecting laptops to wall projector plates.',
            ],
            'Wireless Lapel Microphone Set' => [
                'name'     => 'Wireless Lapel Microphone Set',
                'category' => 'AV Accessories',
                'stock'    => 4,
                'unit'     => 'sets',
                'suitable' => 'Academic',
                'desc'     => 'Rechargeable wireless lavalier mic with receiver for lecture rooms and presentations.',
            ],
        ],
        'Stationery' => [
            'Whiteboard Marker Set (4 colors)' => [
                'name'     => 'Whiteboard Marker Set (4 colors)',
                'category' => 'Stationery',
                'stock'    => 25,
                'unit'     => 'sets',
                'suitable' => 'Academic',
                'desc'     => 'Low-odor dry erase markers in Black, Blue, Red and Green with bullet tips.',
            ],
            'Magnetic Whiteboard Duster' => [
                'name'     => 'Magnetic Whiteboard Duster',
                'category' => 'Stationery',
                'stock'    => 18,
                'unit'     => 'pieces',
                'suitable' => 'Academic',
                'desc'     => 'Ergonomic felt magnetic whiteboard eraser with marker holder slot.',
            ],
            'Flipchart Paper Pad & Stand' => [
                'name'     => 'Flipchart Paper Pad & Stand',
                'category' => 'Stationery',
                'stock'    => 6,
                'unit'     => 'sets',
                'suitable' => 'Academic',
                'desc'     => '50-sheet plain easel paper pad on portable tripod stand for group brainstorming.',
            ],
        ],
    ];

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
        $this->ensureCatalogTableReady();
    }

    private function ensureCatalogTableReady(): void {
        try {
            $this->db->exec("ALTER TABLE equipment MODIFY COLUMN ItemName VARCHAR(120) NOT NULL");
            $this->db->exec("ALTER TABLE equipment MODIFY COLUMN Category VARCHAR(60) NOT NULL");
            $this->db->exec(
                "CREATE TABLE IF NOT EXISTS equipment_catalog (
                    CatalogID INT AUTO_INCREMENT PRIMARY KEY,
                    ItemName VARCHAR(120) NOT NULL UNIQUE,
                    Category VARCHAR(60) NOT NULL,
                    TotalStock INT NOT NULL DEFAULT 10,
                    UnitLabel VARCHAR(30) NOT NULL DEFAULT 'units',
                    SuitableFor VARCHAR(30) NOT NULL DEFAULT 'All',
                    Description TEXT DEFAULT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $count = (int)$this->db->query("SELECT COUNT(*) FROM equipment_catalog")->fetchColumn();
            if ($count === 0) {
                $ins = $this->db->prepare(
                    "INSERT INTO equipment_catalog (ItemName, Category, TotalStock, UnitLabel, SuitableFor, Description)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                foreach (self::MASTER_CATALOG as $catGroup => $items) {
                    foreach ($items as $item) {
                        $ins->execute([
                            $item['name'],
                            $item['category'],
                            (int)$item['stock'],
                            $item['unit'],
                            $item['suitable'],
                            $item['desc'],
                        ]);
                    }
                }
            }
        } catch (Throwable $e) {}
    }

    /**
     * Generate the next sequential EquipmentID (e.g. EQ-4004)
     */
    public function generateNextEquipmentId(): string {
        $stmt = $this->db->query("SELECT EquipmentID FROM equipment WHERE EquipmentID REGEXP '^EQ-[0-9]+$' ORDER BY CAST(SUBSTRING(EquipmentID, 4) AS UNSIGNED) DESC LIMIT 1");
        $lastId = $stmt->fetchColumn();

        $nextNum = 4001;
        if ($lastId && preg_match('/^EQ-(\d+)$/', (string)$lastId, $m)) {
            $nextNum = (int)$m[1] + 1;
        }

        return 'EQ-' . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Retrieve available equipment catalog from DB, optionally filtered by venue suitability
     */
    public function getCatalog(?string $facilityCategory = null): array {
        $rows = $this->db->query(
            "SELECT CatalogID, ItemName, Category, TotalStock, UnitLabel, SuitableFor, Description
             FROM equipment_catalog
             ORDER BY Category ASC, ItemName ASC"
        )->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            if ($facilityCategory !== null && $facilityCategory !== '') {
                if ($facilityCategory === 'Sports' && $row['SuitableFor'] === 'Academic') {
                    continue;
                }
            }
            $name = $row['ItemName'];
            $catGroup = $row['Category'];
            $result[$catGroup][$name] = [
                'catalog_id'      => (int)$row['CatalogID'],
                'name'            => $name,
                'category'        => $catGroup,
                'stock'           => (int)$row['TotalStock'],
                'unit'            => $row['UnitLabel'],
                'suitable'        => $row['SuitableFor'],
                'desc'            => (string)($row['Description'] ?? ''),
                'available_stock' => $this->calculateAvailableStock($name, (int)$row['TotalStock']),
            ];
        }
        return $result;
    }

    /**
     * Get all distinct equipment categories for filter and catalog dropdowns
     */
    public function getCatalogCategories(): array {
        $rows = $this->db->query("SELECT DISTINCT Category FROM equipment_catalog ORDER BY Category ASC")->fetchAll(PDO::FETCH_COLUMN);
        $defaults = ['Sports Gear', 'AV Accessories', 'Stationery'];
        $merged = array_values(array_unique(array_merge($defaults, $rows ?: [])));
        sort($merged);
        return $merged;
    }

    /**
     * Calculate currently available (unloaned) stock for a specific item
     */
    public function calculateAvailableStock(string $itemName, ?int $knownStock = null): int {
        if ($knownStock !== null) {
            $baseStock = $knownStock;
        } else {
            $cStmt = $this->db->prepare("SELECT TotalStock FROM equipment_catalog WHERE ItemName = ? LIMIT 1");
            $cStmt->execute([$itemName]);
            $foundStock = $cStmt->fetchColumn();
            $baseStock = ($foundStock !== false) ? (int)$foundStock : 10;
        }

        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(BorrowedQty), 0) 
             FROM equipment 
             WHERE ItemName = ? AND BorrowStatus IN ('Borrowed', 'Damaged', 'Lost')"
        );
        $stmt->execute([$itemName]);
        $currentlyBorrowed = (int)$stmt->fetchColumn();

        return max(0, $baseStock - $currentlyBorrowed);
    }

    /**
     * Admin CRUD: Add a new item to the equipment catalog
     */
    public function addCatalogItem(array $data): array {
        $name     = trim((string)($data['ItemName'] ?? ''));
        $cat      = trim((string)($data['Category'] ?? ''));
        $stock    = (int)($data['TotalStock'] ?? 0);
        $unit     = trim((string)($data['UnitLabel'] ?? 'units'));
        $suitable = trim((string)($data['SuitableFor'] ?? 'All'));
        $desc     = trim((string)($data['Description'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            return ['success' => false, 'message' => 'Equipment name is required (max 120 chars).'];
        }
        if ($cat === '' || mb_strlen($cat) > 60) {
            return ['success' => false, 'message' => 'Category is required (max 60 chars).'];
        }
        if ($stock < 0 || $stock > 1000) {
            return ['success' => false, 'message' => 'Total stock must be between 0 and 1000.'];
        }
        if ($unit === '') {
            $unit = 'units';
        }
        if (!in_array($suitable, ['All', 'Sports', 'Academic'], true)) {
            $suitable = 'All';
        }

        if (mb_strlen($unit) > 30) {
            return ['success' => false, 'message' => 'Unit label cannot exceed 30 characters.'];
        }
        if (mb_strlen($desc) > 500) {
            return ['success' => false, 'message' => 'Description cannot exceed 500 characters.'];
        }

        $dup = $this->db->prepare("SELECT 1 FROM equipment_catalog WHERE LOWER(ItemName) = LOWER(?) LIMIT 1");
        $dup->execute([$name]);
        if ($dup->fetchColumn()) {
            return ['success' => false, 'message' => "Equipment '{$name}' already exists in the catalog."];
        }

        $stmt = $this->db->prepare(
            "INSERT INTO equipment_catalog (ItemName, Category, TotalStock, UnitLabel, SuitableFor, Description)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$name, $cat, $stock, $unit, $suitable, $desc !== '' ? $desc : null]);

        return ['success' => true, 'message' => "Added '{$name}' ({$stock} {$unit}) to '{$cat}'."];
    }

    /**
     * Admin CRUD: Update an existing catalog item (name, category, stock, unit, suitability, description)
     */
    public function updateCatalogItem(int $catalogId, array $data): array {
        $curStmt = $this->db->prepare("SELECT * FROM equipment_catalog WHERE CatalogID = ? LIMIT 1");
        $curStmt->execute([$catalogId]);
        $existing = $curStmt->fetch();
        if (!$existing) {
            return ['success' => false, 'message' => 'Catalog item not found.'];
        }

        $name     = trim((string)($data['ItemName'] ?? ''));
        $cat      = trim((string)($data['Category'] ?? ''));
        $stock    = (int)($data['TotalStock'] ?? 0);
        $unit     = trim((string)($data['UnitLabel'] ?? 'units'));
        $suitable = trim((string)($data['SuitableFor'] ?? 'All'));
        $desc     = trim((string)($data['Description'] ?? ''));

        if ($name === '' || mb_strlen($name) > 120) {
            return ['success' => false, 'message' => 'Equipment name is required (max 120 chars).'];
        }
        if ($cat === '' || mb_strlen($cat) > 60) {
            return ['success' => false, 'message' => 'Category is required (max 60 chars).'];
        }
        if ($stock < 0 || $stock > 1000) {
            return ['success' => false, 'message' => 'Total stock must be between 0 and 1000.'];
        }
        if ($unit === '') {
            $unit = 'units';
        }
        if (!in_array($suitable, ['All', 'Sports', 'Academic'], true)) {
            $suitable = 'All';
        }

        if (mb_strlen($unit) > 30) {
            return ['success' => false, 'message' => 'Unit label cannot exceed 30 characters.'];
        }
        if (mb_strlen($desc) > 500) {
            return ['success' => false, 'message' => 'Description cannot exceed 500 characters.'];
        }

        $dup = $this->db->prepare("SELECT 1 FROM equipment_catalog WHERE LOWER(ItemName) = LOWER(?) AND CatalogID != ? LIMIT 1");
        $dup->execute([$name, $catalogId]);
        if ($dup->fetchColumn()) {
            return ['success' => false, 'message' => "Another item named '{$name}' already exists."];
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                "UPDATE equipment_catalog
                 SET ItemName = ?, Category = ?, TotalStock = ?, UnitLabel = ?, SuitableFor = ?, Description = ?
                 WHERE CatalogID = ?"
            );
            $stmt->execute([$name, $cat, $stock, $unit, $suitable, $desc !== '' ? $desc : null, $catalogId]);

            // Keep equipment records aligned if renamed or recategorized
            if ($existing['ItemName'] !== $name || $existing['Category'] !== $cat) {
                $sync = $this->db->prepare("UPDATE equipment SET ItemName = ?, Category = ? WHERE ItemName = ?");
                $sync->execute([$name, $cat, $existing['ItemName']]);
            }
            $this->db->commit();
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Equipment catalog update error: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Could not update the catalog item. Please try again.'];
        }

        return ['success' => true, 'message' => "Updated '{$name}' ({$stock} {$unit}, {$cat})."];
    }

    /**
     * Admin CRUD: Delete a catalog item (blocked if currently borrowed)
     */
    public function deleteCatalogItem(int $catalogId): array {
        $curStmt = $this->db->prepare("SELECT ItemName FROM equipment_catalog WHERE CatalogID = ? LIMIT 1");
        $curStmt->execute([$catalogId]);
        $itemName = $curStmt->fetchColumn();
        if ($itemName === false) {
            return ['success' => false, 'message' => 'Catalog item not found.'];
        }

        $bStmt = $this->db->prepare("SELECT COUNT(*) FROM equipment WHERE ItemName = ? AND BorrowStatus = 'Borrowed'");
        $bStmt->execute([$itemName]);
        $activeBorrowed = (int)$bStmt->fetchColumn();
        if ($activeBorrowed > 0) {
            return ['success' => false, 'message' => "Cannot delete '{$itemName}': {$activeBorrowed} active borrow record(s) are still checked out."];
        }

        $del = $this->db->prepare("DELETE FROM equipment_catalog WHERE CatalogID = ?");
        $del->execute([$catalogId]);

        return ['success' => true, 'message' => "Removed '{$itemName}' from the equipment catalog."];
    }

    /**
     * Check whether an equipment item is suitable/allowed for a given venue.
     */
    public static function isItemAllowedForVenue(string $itemName, string $itemSuitable, string $facilityName, string $facilityCategory): bool {
        $fac  = strtolower($facilityName);
        $item = strtolower($itemName);

        if (str_contains($fac, 'badminton')) {
            return str_contains($item, 'badminton') || str_contains($item, 'shuttlecock');
        }
        if (str_contains($fac, 'futsal')) {
            return str_contains($item, 'futsal');
        }
        if (str_contains($fac, 'volleyball')) {
            return str_contains($item, 'volleyball');
        }
        if (str_contains($fac, 'tennis')) {
            return str_contains($item, 'tennis');
        }
        if (str_contains($fac, 'pickleball')) {
            return str_contains($item, 'pickleball');
        }
        if (str_contains($fac, 'basketball')) {
            return str_contains($item, 'basketball');
        }
        if (strcasecmp($facilityCategory, 'Academic') === 0) {
            return in_array($itemSuitable, ['Academic', 'All'], true);
        }
        if (strcasecmp($facilityCategory, 'Sports') === 0) {
            return in_array($itemSuitable, ['Sports', 'All'], true);
        }
        return true;
    }

    /**
     * Process 4.1: Request Complimentary Equipment Loan
     */
    public function requestEquipmentLoan(array $data, string $currentUserId, bool $isAdmin = false): array {
        $bookingId = trim((string)($data['BookingID'] ?? ''));
        $itemName  = trim((string)($data['ItemName'] ?? ''));
        $category  = trim((string)($data['Category'] ?? ''));
        $qty       = (int)($data['BorrowedQty'] ?? 1);

        $errors = [];

        if ($bookingId === '') {
            $errors['BookingID'] = 'Please select a confirmed facility booking.';
        }

        if ($itemName === '') {
            $errors['ItemName'] = 'Please select an equipment item.';
        } elseif (mb_strlen($itemName) > 120) {
            $errors['ItemName'] = 'Equipment item name cannot exceed 120 characters.';
        }

        if ($qty < 1 || $qty > 10) {
            $errors['BorrowedQty'] = 'Borrowed quantity must be between 1 and 10 units.';
        }

        // Validate booking eligibility
        $booking = null;
        if ($bookingId !== '') {
            $bStmt = $this->db->prepare(
                "SELECT b.*, f.FacilityName, f.Category AS FacilityCategory 
                 FROM booking b
                 JOIN facility f ON b.FacilityID = f.FacilityID
                 WHERE b.BookingID = ?"
            );
            $bStmt->execute([$bookingId]);
            $booking = $bStmt->fetch();

            if (!$booking) {
                $errors['BookingID'] = 'Selected booking was not found.';
            } else {
                if (!$isAdmin && $booking['UserID'] !== $currentUserId) {
                    $errors['BookingID'] = 'You can only request equipment for your own facility bookings.';
                }

                if (!in_array($booking['BookingStatus'], ['Confirmed', 'Checked-In'], true)) {
                    $errors['BookingID'] = "Cannot loan equipment: Booking status is '{$booking['BookingStatus']}'. Only Confirmed or Checked-In sessions are eligible.";
                }

                if ($booking['BookingDate'] < date('Y-m-d') || ($booking['BookingDate'] === date('Y-m-d') && $booking['EndTime'] <= date('H:i:s'))) {
                    $errors['BookingID'] = 'Cannot loan equipment for past or ended sessions.';
                }
            }
        }

        // Verify ItemName exists in equipment_catalog
        $catalogItem = null;
        if ($itemName !== '' && !isset($errors['ItemName'])) {
            $catLookup = $this->db->prepare(
                "SELECT CatalogID, ItemName, Category, TotalStock, SuitableFor
                 FROM equipment_catalog
                 WHERE ItemName = ?
                 LIMIT 1"
            );
            $catLookup->execute([$itemName]);
            $catalogItem = $catLookup->fetch() ?: null;
            if (!$catalogItem) {
                $errors['ItemName'] = 'Selected equipment item does not exist in the catalog.';
            }
        }

        // Validate Category against catalog categories
        $validCats = $this->getCatalogCategories();
        if (!in_array($category, $validCats, true)) {
            if ($catalogItem) {
                $category = (string)$catalogItem['Category'];
            } else {
                $errors['Category'] = 'Invalid equipment category.';
            }
        }

        // Validate venue suitability for selected item
        if ($booking && $catalogItem) {
            $suitable = (string)($catalogItem['SuitableFor'] ?? 'All');
            if (!self::isItemAllowedForVenue($itemName, $suitable, (string)$booking['FacilityName'], (string)$booking['FacilityCategory'])) {
                $errors['ItemName'] = "'{$itemName}' cannot be borrowed for {$booking['FacilityName']} bookings.";
            }
        }

        // Check stock availability
        if ($catalogItem) {
            $available = $this->calculateAvailableStock($itemName, (int)$catalogItem['TotalStock']);
            if ($qty > $available) {
                $errors['BorrowedQty'] = "Stock shortage: Only {$available} unit(s) of '{$itemName}' currently available.";
            }
        }

        if (!empty($errors)) {
            return [
                'success' => false,
                'message' => 'Please correct the validation errors below.',
                'errors'  => $errors,
                'id'      => null,
            ];
        }

        $equipmentId = $this->generateNextEquipmentId();

        try {
            $stmt = $this->db->prepare(
                "INSERT INTO equipment (EquipmentID, BookingID, ItemName, Category, BorrowedQty, BorrowStatus, ConditionOnReturn)
                 VALUES (?, ?, ?, ?, ?, 'Borrowed', 'Pending Return')"
            );
            $stmt->execute([
                $equipmentId,
                $bookingId,
                $itemName,
                $category,
                $qty,
            ]);

            return [
                'success' => true,
                'message' => "Complimentary loan approved! {$qty}x '{$itemName}' (Ref: {$equipmentId}) assigned to Booking {$bookingId}.",
                'errors'  => [],
                'id'      => $equipmentId,
            ];
        } catch (PDOException $e) {
            error_log('Equipment loan error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Could not record the equipment loan. Please try again.',
                'errors'  => ['general' => 'Could not record the equipment loan. Please try again.'],
                'id'      => null,
            ];
        }
    }

    /**
     * Process 4.2: Retrieve Equipment Loans with Multi-Criteria Filtering
     */
    public function getAllLoans(array $filters = [], ?string $userId = null): array {
        $sql = "SELECT eq.*, b.BookingDate, b.StartTime, b.EndTime, b.Purpose, b.BookingStatus,
                       f.FacilityID, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory,
                       u.UserID, u.FullName AS BorrowerName, u.CampusEmail, u.PhoneNo
                FROM equipment eq
                JOIN booking b ON eq.BookingID = b.BookingID
                JOIN facility f ON b.FacilityID = f.FacilityID
                JOIN user u ON b.UserID = u.UserID
                WHERE 1=1";
        $params = [];

        if (!empty($userId)) {
            $sql .= " AND u.UserID = ?";
            $params[] = $userId;
        }

        if (!empty($filters['status']) && $filters['status'] !== 'ALL') {
            $sql .= " AND eq.BorrowStatus = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['category']) && $filters['category'] !== 'ALL') {
            $sql .= " AND eq.Category = ?";
            $params[] = $filters['category'];
        }

        if (!empty($filters['booking_id'])) {
            $sql .= " AND eq.BookingID = ?";
            $params[] = $filters['booking_id'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (eq.EquipmentID LIKE ? OR eq.ItemName LIKE ? OR eq.BookingID LIKE ? OR u.FullName LIKE ? OR f.FacilityName LIKE ?)";
            $term = "%" . trim($filters['search']) . "%";
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
        }

        $sql .= " ORDER BY eq.EquipmentID DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Retrieve single loan record by EquipmentID
     */
    public function getLoanById(string $equipmentId): ?array {
        $stmt = $this->db->prepare(
            "SELECT eq.*, b.BookingDate, b.StartTime, b.EndTime, b.Purpose, b.BookingStatus,
                    f.FacilityID, f.FacilityName, f.LocationBlock, f.Category AS FacilityCategory,
                    u.UserID, u.FullName AS BorrowerName, u.CampusEmail, u.PhoneNo, u.UserRole
             FROM equipment eq
             JOIN booking b ON eq.BookingID = b.BookingID
             JOIN facility f ON b.FacilityID = f.FacilityID
             JOIN user u ON b.UserID = u.UserID
             WHERE eq.EquipmentID = ?"
        );
        $stmt->execute([$equipmentId]);
        $loan = $stmt->fetch();
        return $loan ?: null;
    }

    /**
     * Process 4.4: Cancel an active equipment borrow record and release stock (Process 4.0 DFD)
     */
    public function cancelEquipmentBorrow(string $equipmentId, string $userId, bool $isAdmin = false): array {
        $loan = $this->getLoanById($equipmentId);
        if (!$loan) {
            return ['success' => false, 'message' => "Equipment borrow record '{$equipmentId}' was not found."];
        }
        if (!$isAdmin && $loan['UserID'] !== $userId) {
            return ['success' => false, 'message' => 'Unauthorized: You can only cancel your own borrowed equipment.'];
        }
        if ($loan['BorrowStatus'] !== 'Borrowed') {
            return ['success' => false, 'message' => "Cannot cancel: Equipment status is already '{$loan['BorrowStatus']}'."];
        }
        if (in_array($loan['BookingStatus'], ['Checked-In', 'Completed'], true)) {
            return ['success' => false, 'message' => "Cannot cancel: Booking {$loan['BookingID']} is already '{$loan['BookingStatus']}'. Please return equipment at the counter for inspection."];
        }
        if (strtotime($loan['BookingDate'] . ' ' . $loan['EndTime']) <= time()) {
            return ['success' => false, 'message' => 'Cannot cancel equipment borrow after the booked session has ended.'];
        }

        $del = $this->db->prepare("DELETE FROM equipment WHERE EquipmentID = ?");
        $del->execute([$equipmentId]);

        return [
            'success' => true,
            'message' => "Equipment borrow {$equipmentId} ({$loan['ItemName']}) cancelled and stock released.",
        ];
    }

    /**
     * Process 4.3: Update Return & Condition Inspection
     */
    public function inspectAndReturnEquipment(
        string $equipmentId,
        string $status,
        string $conditionNotes,
        bool $isAdmin = false
    ): array {
        if (!$isAdmin && !AuthService::isAdmin()) {
            return ['success' => false, 'message' => 'Unauthorized: Only Facility Administrators can inspect equipment returns.'];
        }

        $loan = $this->getLoanById($equipmentId);
        if (!$loan) {
            return ['success' => false, 'message' => "Equipment record {$equipmentId} not found."];
        }

        $validStatuses = ['Borrowed', 'Returned', 'Damaged', 'Lost'];
        if (!in_array($status, $validStatuses, true)) {
            return ['success' => false, 'message' => 'Invalid return status specified.'];
        }

        $conditionNotes = trim($conditionNotes);
        if ($conditionNotes === '') {
            $conditionNotes = ($status === 'Returned') ? 'Good' : 'Needs attention';
        }
        if (mb_strlen($conditionNotes) > 100) {
            return ['success' => false, 'message' => 'Condition inspection notes cannot exceed 100 characters.'];
        }

        try {
            $stmt = $this->db->prepare(
                "UPDATE equipment 
                 SET BorrowStatus = ?, ConditionOnReturn = ? 
                 WHERE EquipmentID = ?"
            );
            $stmt->execute([$status, $conditionNotes, $equipmentId]);

            return [
                'success' => true,
                'message' => "Equipment {$equipmentId} ({$loan['ItemName']}) updated to status '{$status}'. Inspection condition recorded: '{$conditionNotes}'.",
            ];
        } catch (PDOException $e) {
            error_log('Equipment update error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not update the equipment record. Please try again.'];
        }
    }

    /**
     * Process 4.4: Remove / Retire Damaged or Obsolete Equipment
     */
    public function retireEquipment(string $equipmentId, bool $isAdmin = false): array {
        if (!$isAdmin && !AuthService::isAdmin()) {
            return ['success' => false, 'message' => 'Unauthorized: Only Facility Administrators can retire or delete equipment records.'];
        }

        $loan = $this->getLoanById($equipmentId);
        if (!$loan) {
            return ['success' => false, 'message' => "Equipment record {$equipmentId} not found."];
        }

        if ($loan['BorrowStatus'] === 'Borrowed') {
            return [
                'success' => false,
                'message' => "Cannot remove equipment {$equipmentId}: The item is currently actively borrowed by {$loan['BorrowerName']} for booking {$loan['BookingID']}. It must be returned first.",
            ];
        }

        try {
            if (in_array($loan['BorrowStatus'], ['Damaged', 'Lost'], true)) {
                // Permanently write off lost/damaged stock so available_stock stays accurate
                $adj = $this->db->prepare("UPDATE equipment_catalog SET TotalStock = GREATEST(0, TotalStock - ?) WHERE ItemName = ?");
                $adj->execute([(int)$loan['BorrowedQty'], $loan['ItemName']]);
            }
            $stmt = $this->db->prepare("DELETE FROM equipment WHERE EquipmentID = ?");
            $stmt->execute([$equipmentId]);

            return [
                'success' => true,
                'message' => "Equipment record {$equipmentId} ({$loan['ItemName']}) has been successfully retired from the database.",
            ];
        } catch (PDOException $e) {
            error_log('Equipment retire error: ' . $e->getMessage()); return ['success' => false, 'message' => 'Could not retire the equipment record. Please try again.'];
        }
    }

    /**
     * Retrieve statistics summary for dashboard KPIs
     */
    public function getStatistics(?string $userId = null): array {
        $sql = "SELECT 
                    COUNT(*) AS TotalLoans,
                    SUM(CASE WHEN BorrowStatus = 'Borrowed' THEN 1 ELSE 0 END) AS ActiveLoans,
                    SUM(CASE WHEN BorrowStatus = 'Returned' THEN 1 ELSE 0 END) AS ReturnedLoans,
                    SUM(CASE WHEN BorrowStatus IN ('Damaged', 'Lost') THEN 1 ELSE 0 END) AS DamagedOrLost
                FROM equipment eq
                JOIN booking b ON eq.BookingID = b.BookingID
                WHERE 1=1";
        $params = [];
        if (!empty($userId)) {
            $sql .= " AND b.UserID = ?";
            $params[] = $userId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return [
            'total'     => (int)($row['TotalLoans'] ?? 0),
            'active'    => (int)($row['ActiveLoans'] ?? 0),
            'returned'  => (int)($row['ReturnedLoans'] ?? 0),
            'damaged'   => (int)($row['DamagedOrLost'] ?? 0),
        ];
    }
}
