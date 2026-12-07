<?php
/**
 * Automated Verification & Test Suite
 * AMCS2194 Mini Project — Validates all 9 functions & boundary cases
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../services/MaintenanceService.php';
require_once __DIR__ . '/../services/FeedbackService.php';
require_once __DIR__ . '/../services/BookingService.php';
require_once __DIR__ . '/../services/EquipmentService.php';
require_once __DIR__ . '/../services/UserService.php';

echo "========================================================\n";
echo "AMCS2194 MINI PROJECT: FULL INTEGRATED TEST SUITE\n";
echo "Modules 3 & 4 (Shivendra) + Modules 5 & 6 (Tie Sing Wee)\n";
echo "========================================================\n\n";

$db = getDB();
$maintService = new MaintenanceService();
$fbService = new FeedbackService();
$bookingService = new BookingService();

$passed = 0;
$failed = 0;

function assertTest(string $testName, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$testName}\n";
    } else {
        $failed++;
        echo "[FAIL] {$testName} - Details: {$details}\n";
    }
}

// -----------------------------------------------------------------
// 1. MODULE 5: 5.1 Validation Check (Invalid, Boundary, Blank)
// -----------------------------------------------------------------
echo "\n--- Testing 5.1 Validation Rules ---\n";

$invalidData = [
    'FacilityID'       => '', // Blank
    'ReportedByUserID' => 'U9999', // Non-existent user
    'IssueTitle'       => 'No', // Too short (< 5 chars)
    'IssueDescription' => 'Short', // Too short (< 10 chars)
    'UrgencyLevel'     => 'Extreme', // Invalid whitelist
    'ScheduledDate'    => 'invalid-date', // Bad format
];

$res = $maintService->reportDefect($invalidData);
assertTest('5.1 Validation Rejection for invalid inputs', $res['success'] === false);
assertTest('5.1 FacilityID Null Check caught', isset($res['errors']['FacilityID']));
assertTest('5.1 UserID Existence Check caught', isset($res['errors']['ReportedByUserID']));
assertTest('5.1 IssueTitle Limit Check caught', isset($res['errors']['IssueTitle']));
assertTest('5.1 IssueDescription Boundary Check caught', isset($res['errors']['IssueDescription']));
assertTest('5.1 UrgencyLevel Whitelist Check caught', isset($res['errors']['UrgencyLevel']));
assertTest('5.1 ScheduledDate Format Check caught', isset($res['errors']['ScheduledDate']));

// -----------------------------------------------------------------
// 2. MODULE 5: 5.1 & 5.5 Create Defect + Automated Venue Locking
// -----------------------------------------------------------------
echo "\n--- Testing 5.1 Create & 5.5 Automated Venue Locking ---\n";

// Ensure FAC-02 is Available initially
$db->query("UPDATE facility SET AvailabilityStatus = 'Available' WHERE FacilityID = 'FAC-02'");

$criticalDefect = [
    'FacilityID'       => 'FAC-02',
    'ReportedByUserID' => 'S240112',
    'IssueTitle'       => 'Ceiling Water Leakage Hazard',
    'DefectCategory'   => 'Electrical & Power Supply',
    'IssueDescription' => 'Severe ceiling water leak above electrical socket board near window.',
    'UrgencyLevel'     => 'Critical',
    'ScheduledDate'    => date('Y-m-d'),
];

$resCritical = $maintService->reportDefect($criticalDefect);
assertTest('5.1 Normal Create Defect Success', $resCritical['success'] === true);
$createdTicketId = $resCritical['id'];

// Check that Critical defect is initially pending admin approval (preventing accidental student lockdown)
assertTest('5.5 Critical Ticket flagged for Admin Review', $resCritical['lockdown_status'] === 'Pending_Review');

// Admin approves lockdown
$approveRes = $maintService->approveVenueLockdown($createdTicketId);
assertTest('5.5 Admin Lockdown Approval Execution', $approveRes['success'] === true);

// Check if FAC-02 is now locked to 'Under Maintenance' following admin approval
$venueStatus = $db->query("SELECT AvailabilityStatus FROM facility WHERE FacilityID = 'FAC-02'")->fetchColumn();
assertTest('5.5 Facility Locked to Under Maintenance upon Admin Approval', $venueStatus === 'Under Maintenance');

// -----------------------------------------------------------------
// 3. MODULE 5: 5.2 Retrieve Ticket Log & Filters
// -----------------------------------------------------------------
echo "\n--- Testing 5.2 Retrieve Ticket Log & Filters ---\n";

$allTickets = $maintService->getTickets();
assertTest('5.2 Retrieve All Tickets', count($allTickets) >= 3);

$filteredCritical = $maintService->getTickets(['urgency' => 'Critical']);
assertTest('5.2 Filter by Critical Urgency', count($filteredCritical) >= 1);

$searchTickets = $maintService->getTickets(['search' => 'Ceiling Water']);
assertTest('5.2 Keyword Search filter', count($searchTickets) >= 1 && $searchTickets[0]['MaintenanceID'] === $createdTicketId);

// -----------------------------------------------------------------
// 4. MODULE 5: 5.3 Update Status & 5.5 Auto-Unlock
// -----------------------------------------------------------------
echo "\n--- Testing 5.3 Update Status & 5.5 Auto-Unlock ---\n";

$updateRes = $maintService->updateTicketStatus($createdTicketId, 'Completed', date('Y-m-d'));
assertTest('5.3 Update Status to Completed', $updateRes['success'] === true);

// Verify venue FAC-02 auto-unlocked back to Available
$restoredStatus = $db->query("SELECT AvailabilityStatus FROM facility WHERE FacilityID = 'FAC-02'")->fetchColumn();
assertTest('5.5 Automated Venue Unlock to Available on Completion', $restoredStatus === 'Available');

// -----------------------------------------------------------------
// 5. MODULE 5: 5.4 Delete / Close Ticket
// -----------------------------------------------------------------
echo "\n--- Testing 5.4 Delete Ticket ---\n";

$delRes = $maintService->deleteTicket($createdTicketId);
assertTest('5.4 Delete Ticket Success', $delRes['success'] === true);
$checkDeleted = $maintService->getTicketById($createdTicketId);
assertTest('5.4 Ticket Verified Deleted from DB', $checkDeleted === null);

// -----------------------------------------------------------------
// 6. MODULE 6: 6.1 Submit Feedback & Validations
// -----------------------------------------------------------------
echo "\n--- Testing 6.1 Feedback Input Validation & Submission ---\n";

// Test Range checks on ratings
$invalidFb = [
    'BookingID'         => 'BK-3001', // Already has feedback FB-6001
    'CleanlinessRating' => '7', // Out of bounds (> 5)
    'ConditionRating'   => '0', // Out of bounds (< 1)
    'UserComments'      => 'Test comment',
];
$fbFail = $fbService->submitFeedback($invalidFb);
assertTest('6.1 Validation Rejection for invalid range/duplicate', $fbFail['success'] === false);

// Create a completed booking without feedback for testing 6.1
$testBookingId = 'BK-TEST99';
$db->exec("DELETE FROM feedback WHERE BookingID = '{$testBookingId}'");
$db->exec("DELETE FROM equipment WHERE BookingID = '{$testBookingId}'");
$db->exec("DELETE FROM booking WHERE BookingID = '{$testBookingId}'");

$db->prepare("INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus) VALUES (?, 'S001002', 'FAC-03', CURDATE(), '10:00:00', '12:00:00', 'Tournament Test Match', 'Completed')")
   ->execute([$testBookingId]);

$validFb = [
    'BookingID'         => $testBookingId,
    'CleanlinessRating' => '5',
    'ConditionRating'   => '4',
    'UserComments'      => 'Excellent court condition, clean floor and pristine nets.',
];
$fbSubmitRes = $fbService->submitFeedback($validFb);
assertTest('6.1 Submit Valid Feedback', $fbSubmitRes['success'] === true);
$createdFbId = $fbSubmitRes['id'];

// Check score calculation (5 + 4) / 2 = 4.5
$savedFb = $fbService->getReviewById($createdFbId);
assertTest('6.1 Computed Overall Score Calculation ((5+4)/2 = 4.5)', (float)$savedFb['OverallScore'] === 4.5);

// -----------------------------------------------------------------
// 7. MODULE 6: 6.2 Retrieve Reviews & Facility Aggregates
// -----------------------------------------------------------------
echo "\n--- Testing 6.2 Retrieve Reviews & Facility Ratings ---\n";

$reviews = $fbService->getReviews(['facility_id' => 'FAC-03']);
assertTest('6.2 Retrieve Reviews filtered by Facility FAC-03', count($reviews) >= 1);

$summaries = $fbService->getFacilityRatingsSummary();
assertTest('6.2 Facility Star Ratings Summary calculation', count($summaries) >= 3);

// -----------------------------------------------------------------
// 8. MODULE 6: 6.3 Update Review / Admin Reply
// -----------------------------------------------------------------
echo "\n--- Testing 6.3 Edit Review & Post Admin Reply ---\n";

// Student update
$studentUpdate = $fbService->updateReview($createdFbId, [
    'CleanlinessRating' => 5,
    'ConditionRating'   => 5,
    'UserComments'      => 'Updated: Court floor was spotless and lighting was bright.',
], false);
assertTest('6.3 Student Edit Review', $studentUpdate['success'] === true);

// Admin response
$adminUpdate = $fbService->updateReview($createdFbId, [
    'AdminRemarks' => 'Thank you for your review! We will keep maintaining Hall 1.',
], true);
assertTest('6.3 Admin Post Official Remarks', $adminUpdate['success'] === true);

$verifiedFb = $fbService->getReviewById($createdFbId);
assertTest('6.3 Admin Remarks saved in DB', strpos($verifiedFb['AdminRemarks'], 'Thank you') !== false);
assertTest('6.3 Updated Overall Score ((5+5)/2 = 5.0)', (float)$verifiedFb['OverallScore'] === 5.0);

// -----------------------------------------------------------------
// 9. MODULE 6: 6.4 Delete Invalid Review
// -----------------------------------------------------------------
echo "\n--- Testing 6.4 Delete Review ---\n";

$delFbRes = $fbService->deleteReview($createdFbId);
assertTest('6.4 Admin Delete Review Success', $delFbRes['success'] === true);
assertTest('6.4 Review Verified Deleted', $fbService->getReviewById($createdFbId) === null);

// Cleanup test booking
$db->exec("DELETE FROM booking WHERE BookingID = '{$testBookingId}'");

// -----------------------------------------------------------------
// 10. UNIQUE FEATURE: Dynamic QR Check-In & 15-Min Auto-Release
// -----------------------------------------------------------------
echo "\n--- Testing Unique Feature: Dynamic QR Check-In & Auto-Release ---\n";

// Seed temporary test booking for QR check-in
$qrTestId = 'BK-QRTEST1';
$db->exec("DELETE FROM booking WHERE BookingID = '{$qrTestId}'");
$db->prepare("INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime) VALUES (?, 'S240112', 'FAC-03', CURDATE(), '16:00:00', '18:00:00', 'QR Test', 'Confirmed', NULL)")
   ->execute([$qrTestId]);

// 1. Process QR Check-in
$qrRes = $bookingService->processQrCheckIn($qrTestId);
assertTest('UF Dynamic QR Check-in Execution', $qrRes['success'] === true);

$checkedInRow = $bookingService->getBookingById($qrTestId);
assertTest('UF Booking Status updated to Checked-In', $checkedInRow['BookingStatus'] === 'Checked-In');
assertTest('UF CheckInTime audit timestamp logged', !empty($checkedInRow['CheckInTime']));

// 2. Prevent duplicate check-in
$dupQr = $bookingService->processQrCheckIn($qrTestId);
assertTest('UF Duplicate QR Check-in caught idempotently', $dupQr['already'] === true);

// 3. Test 15-Minute No-Show Auto-Release Engine & 3-Strike 3-Day Penalty
$prevUserState = $db->query("SELECT BookingBanUntil, StrikeResetAt FROM user WHERE UserID = 'S240112'")->fetch();
$db->exec("UPDATE user SET BookingBanUntil = NULL, StrikeResetAt = NULL WHERE UserID = 'S240112'");
$overdueIds = ['BK-OVD9', 'BK-OVD9B', 'BK-OVD9C'];
$db->exec("DELETE FROM booking WHERE BookingID IN ('BK-OVD9', 'BK-OVD9B', 'BK-OVD9C')");
$insOvd = $db->prepare("INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime) VALUES (?, 'S240112', 'FAC-05', CURDATE(), SUBTIME(CURTIME(), '00:25:00'), ADDTIME(CURTIME(), '01:00:00'), 'Overdue Test', 'Confirmed', NULL)");
foreach ($overdueIds as $oid) {
    $insOvd->execute([$oid]);
}

$autoReleaseRes = $bookingService->runNoShowAutoRelease();
assertTest('UF 15-Min Auto-Release Engine execution', $autoReleaseRes['success'] === true);
assertTest('UF Overdue booking auto-released as No-Show', in_array('BK-OVD9', $autoReleaseRes['released_ids'], true));

$overdueRow = $bookingService->getBookingById('BK-OVD9');
assertTest('UF DB verification: Status is No-Show', $overdueRow['BookingStatus'] === 'No-Show');

$penaltyStatus = $bookingService->getUserPenaltyStatus('S240112');
assertTest('UF 3-Strike No-Show triggers 3-day BookingBanUntil', $penaltyStatus['no_show_count'] >= 3 && $penaltyStatus['is_banned'] === true);
$db->exec("DELETE FROM booking WHERE BookingID IN ('BK-OVD9', 'BK-OVD9B', 'BK-OVD9C')");

// 4. Test Independent 3-Day Strike Expiration (isolated test user)
$db->exec("DELETE FROM booking WHERE BookingID IN ('BK-EXP4D', 'BK-ACT2D', 'BK-ACT1D')");
$db->exec("DELETE FROM user WHERE UserID = 'S999999'");
$db->exec("INSERT INTO user (UserID, FullName, CampusEmail, PhoneNo, UserRole, AccountStatus, PasswordHash) VALUES ('S999999', 'Strike Expiry Tester', 'set-s999999@student.campus.edu', '012-0000000', 'Student', 'Active', 'hash')");
$db->exec("INSERT INTO booking (BookingID, UserID, FacilityID, BookingDate, StartTime, EndTime, Purpose, BookingStatus, CheckInTime) VALUES
    ('BK-EXP4D', 'S999999', 'FAC-05', DATE_SUB(CURDATE(), INTERVAL 4 DAY), '10:00:00', '11:00:00', 'Expired 4d Strike', 'No-Show', NULL),
    ('BK-ACT2D', 'S999999', 'FAC-05', DATE_SUB(CURDATE(), INTERVAL 2 DAY), '10:00:00', '11:00:00', 'Active 2d Strike', 'No-Show', NULL),
    ('BK-ACT1D', 'S999999', 'FAC-05', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '14:00:00', '15:00:00', 'Active 1d Strike', 'No-Show', NULL)");
$indStatus = $bookingService->getUserPenaltyStatus('S999999');
$activeIds = array_column($indStatus['active_strikes'] ?? [], 'BookingID');
$distinctExpiries = count(array_unique(array_column($indStatus['active_strikes'] ?? [], 'expires_at'))) === 2;
assertTest('UF Strikes expire independently after 3 days (4-day-old No-Show ignored, 2 recent active)', $indStatus['no_show_count'] === 2 && !in_array('BK-EXP4D', $activeIds, true) && $distinctExpiries && $indStatus['is_banned'] === false);

// Cleanup (restore original user ban/strike state & remove test bookings/user)
$db->exec("DELETE FROM booking WHERE BookingID IN ('{$qrTestId}', 'BK-EXP4D', 'BK-ACT2D', 'BK-ACT1D')");
$db->exec("DELETE FROM user WHERE UserID = 'S999999'");
$db->prepare("UPDATE user SET BookingBanUntil = ?, StrikeResetAt = ? WHERE UserID = 'S240112'")
   ->execute([$prevUserState['BookingBanUntil'] ?? null, $prevUserState['StrikeResetAt'] ?? null]);

// -----------------------------------------------------------------
// 11. SHIVENDRA - MODULE 3: Booking Validation & Creation (3.1)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 3 Booking Creation & Validation (3.1) ---\n";

// Ensure clean state for Module 3 tests
$db->exec("DELETE FROM equipment WHERE BookingID IN (SELECT BookingID FROM booking WHERE Purpose LIKE 'AMCS2194 Test%' OR Purpose LIKE 'Conflicting match%')");
$db->exec("DELETE FROM booking WHERE Purpose LIKE 'AMCS2194 Test%' OR Purpose LIKE 'Conflicting match%'");

// Test capacity rejection
$overCapBooking = [
    'FacilityID'  => 'FAC-03', // Badminton Court 1, Capacity 4
    'UserID'      => 'S240112',
    'BookingDate' => date('Y-m-d', strtotime('+1 day')),
    'StartTime'   => '14:00',
    'EndTime'     => '16:00',
    'PartySize'   => 12, // Exceeds 4
    'Purpose'     => 'Study session',
];
$capRes = $bookingService->createBookingWithValidation($overCapBooking);
assertTest('3.1 Party Size Exceeding Capacity Rejected', $capRes['success'] === false && isset($capRes['errors']['PartySize']));

// Test past date rejection
$pastBooking = [
    'FacilityID'  => 'FAC-03',
    'UserID'      => 'S240112',
    'BookingDate' => '2020-01-01',
    'StartTime'   => '10:00',
    'EndTime'     => '12:00',
    'PartySize'   => 4,
    'Purpose'     => 'Past session',
];
$pastRes = $bookingService->createBookingWithValidation($pastBooking);
assertTest('3.1 Past Date Booking Rejected', $pastRes['success'] === false && isset($pastRes['errors']['BookingDate']));

// Test valid booking creation
$validBooking = [
    'FacilityID'  => 'FAC-03', // Badminton Court 1
    'UserID'      => 'S240112',
    'BookingDate' => date('Y-m-d', strtotime('+3 days')),
    'StartTime'   => '10:00',
    'EndTime'     => '12:00',
    'PartySize'   => 4,
    'Purpose'     => 'AMCS2194 Test Badminton Session',
];
$createRes = $bookingService->createBookingWithValidation($validBooking);
assertTest('3.1 Valid Booking Created Successfully', $createRes['success'] === true && !empty($createRes['booking_id']));
$testShivBookingId = $createRes['booking_id'];

// -----------------------------------------------------------------
// 12. SHIVENDRA - UNIQUE FEATURE: Conflict Detection & Intelligent Slot Suggestion
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Unique Feature Conflict Detection & Intelligent Suggestions ---\n";

// Attempt to book the EXACT conflicting slot
$conflictAttempt = [
    'FacilityID'  => 'FAC-03',
    'UserID'      => 'S001002',
    'BookingDate' => date('Y-m-d', strtotime('+3 days')),
    'StartTime'   => '10:30',
    'EndTime'     => '11:30',
    'PartySize'   => 2,
    'Purpose'     => 'Conflicting match',
];
$conflictRes = $bookingService->createBookingWithValidation($conflictAttempt);
assertTest('UF Overlapping Time Slot Detected', $conflictRes['conflict'] === true);
assertTest('UF Nearest Free Slots Suggested for Venue', !empty($conflictRes['suggestions']['nearest_slots']));
assertTest('UF Alternative Similar Venues Recommended', isset($conflictRes['suggestions']['alternative_venues']));

// -----------------------------------------------------------------
// 13. SHIVENDRA - MODULE 3: Booking Retrieval & Filters (3.2)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 3 Retrieval & Filters (3.2) ---\n";

$shivBookings = $bookingService->getFilteredBookings(['status' => 'Confirmed'], 'S240112');
assertTest('3.2 Filter Bookings by Status and User', count($shivBookings) >= 1);

$receiptDetails = $bookingService->getBookingDetails($testShivBookingId);
assertTest('3.2 Retrieve Booking Receipt Details', $receiptDetails !== null && $receiptDetails['BookingID'] === $testShivBookingId);

// -----------------------------------------------------------------
// 14. SHIVENDRA - MODULE 4: Equipment Borrowing & Catalog (4.1 & 4.2)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 4 Equipment Loans & Catalog (4.1 & 4.2) ---\n";

$eqService = new EquipmentService();
$catalog = $eqService->getCatalog('Sports');
assertTest('4.2 Sports Equipment Catalog Retrieved', !empty($catalog['Sports Gear']));

// Loan complimentary equipment for our created booking
$loanData = [
    'BookingID'   => $testShivBookingId,
    'ItemName'    => 'Badminton Racket',
    'Category'    => 'Sports Gear',
    'BorrowedQty' => 2,
];
$loanRes = $eqService->requestEquipmentLoan($loanData, 'S240112');
assertTest('4.1 Request Complimentary Equipment Loan Success', $loanRes['success'] === true && !empty($loanRes['id']));
$testLoanId = $loanRes['id'];

// Retrieve loan records
$retrievedLoan = $eqService->getLoanById($testLoanId);
assertTest('4.2 Verify Loan Status is Borrowed', $retrievedLoan !== null && $retrievedLoan['BorrowStatus'] === 'Borrowed');

// -----------------------------------------------------------------
// 15. SHIVENDRA - MODULE 4: Equipment Return & Inspection (4.3)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 4 Return Inspection (4.3) ---\n";

$inspectRes = $eqService->inspectAndReturnEquipment($testLoanId, 'Returned', 'Good - verified string tension', true);
assertTest('4.3 Equipment Return Inspection Success', $inspectRes['success'] === true);

$updatedLoan = $eqService->getLoanById($testLoanId);
assertTest('4.3 Loan Status Updated to Returned in DB', $updatedLoan['BorrowStatus'] === 'Returned');

// -----------------------------------------------------------------
// 16. SHIVENDRA - MODULE 4: Retire / Remove Equipment (4.4)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 4 Retire Equipment (4.4) ---\n";

$retireRes = $eqService->retireEquipment($testLoanId, true);
assertTest('4.4 Retire / Remove Equipment from DB Success', $retireRes['success'] === true);
assertTest('4.4 Verified Equipment Removed from DB', $eqService->getLoanById($testLoanId) === null);

// -----------------------------------------------------------------
// 17. SHIVENDRA - MODULE 3: Booking Cancellation & Slot Release (3.4)
// -----------------------------------------------------------------
echo "\n--- Testing Shivendra: Module 3 Cancellation & Slot Release (3.4) ---\n";

$cancelRes = $bookingService->cancelBooking($testShivBookingId, 'S240112');
assertTest('3.4 Cancel Facility Booking Success', $cancelRes['success'] === true);

$cancelledRow = $bookingService->getBookingById($testShivBookingId);
assertTest('3.4 Booking Status Updated to Cancelled in DB', $cancelledRow['BookingStatus'] === 'Cancelled');

// Cleanup
$db->exec("DELETE FROM equipment WHERE BookingID IN (SELECT BookingID FROM booking WHERE Purpose LIKE 'AMCS2194 Test%' OR Purpose LIKE 'Conflicting match%')");
$db->exec("DELETE FROM booking WHERE BookingID = '{$testShivBookingId}' OR Purpose LIKE 'AMCS2194 Test%' OR Purpose LIKE 'Conflicting match%'");

// -----------------------------------------------------------------
// 18. ROLE-BASED USER ID & CAMPUS EMAIL VALIDATION (Module 1)
// -----------------------------------------------------------------
echo "\n--- Testing Role-Based User ID & Campus Email Validation ---\n";
$userService = new UserService();
$db->exec("DELETE FROM user WHERE UserID IN ('T9901', 'A9901', 'S990001')");

$badStudentId = $userService->registerUser([
    'UserID' => 'A000001', 'FullName' => 'Tee Chuan Yang', 'CampusEmail' => 'tcy-a000001@student.campus.edu',
    'PhoneNo' => '012-1111113', 'UserRole' => 'Student', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
$badAdminDigits = $userService->registerUser([
    'UserID' => 'A000001', 'FullName' => 'Test Admin', 'CampusEmail' => 'ta-a000001@admin.campus.edu',
    'PhoneNo' => '012-1111111', 'UserRole' => 'Admin', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
$badTechPrefix = $userService->registerUser([
    'UserID' => 'S9901', 'FullName' => 'Encik Tech', 'CampusEmail' => 'et-s9901@tech.campus.edu',
    'PhoneNo' => '012-1111112', 'UserRole' => 'Technician', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
assertTest('1.1 Role-specific User ID patterns enforced (Student S+6d, Admin A+4d, Tech T+4d)', !$badStudentId['success'] && isset($badStudentId['errors']['UserID']) && !$badAdminDigits['success'] && isset($badAdminDigits['errors']['UserID']) && !$badTechPrefix['success'] && isset($badTechPrefix['errors']['UserID']));

$badAdmin = $userService->registerUser([
    'UserID' => 'A9901', 'FullName' => 'Test Admin', 'CampusEmail' => 'ta-a9901@student.campus.edu',
    'PhoneNo' => '012-1111111', 'UserRole' => 'Admin', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
assertTest('1.1 Admin rejects non-@admin.campus.edu email', !$badAdmin['success'] && isset($badAdmin['errors']['CampusEmail']));

$badTech = $userService->registerUser([
    'UserID' => 'T9901', 'FullName' => 'Test Tech', 'CampusEmail' => 'tt-t9901@admin.campus.edu',
    'PhoneNo' => '012-1111112', 'UserRole' => 'Technician', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
assertTest('1.1 Technician rejects non-@tech.campus.edu email', !$badTech['success'] && isset($badTech['errors']['CampusEmail']));

$badFormat = $userService->registerUser([
    'UserID' => 'S990001', 'FullName' => 'Tee Chuan Yang', 'CampusEmail' => 'custom@student.campus.edu',
    'PhoneNo' => '012-1111113', 'UserRole' => 'Student', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
assertTest('1.1 Custom email not matching {initials}-{id} rejected', !$badFormat['success'] && isset($badFormat['errors']['CampusEmail']));

$okAdmin = $userService->registerUser([
    'UserID' => 'A9901', 'FullName' => 'Test Admin', 'CampusEmail' => 'ta-a9901@admin.campus.edu',
    'PhoneNo' => '012-1111111', 'UserRole' => 'Admin', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
$okTech = $userService->registerUser([
    'UserID' => 'T9901', 'FullName' => 'Encik Tech', 'CampusEmail' => 'et-t9901@tech.campus.edu',
    'PhoneNo' => '012-1111112', 'UserRole' => 'Technician', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
$okStudent = $userService->registerUser([
    'UserID' => 'S990001', 'FullName' => 'Tee Chuan Yang', 'CampusEmail' => 'tcy-s990001@student.campus.edu',
    'PhoneNo' => '012-1111113', 'UserRole' => 'Student', 'Password' => 'Pass@123', 'ConfirmPassword' => 'Pass@123',
], true);
assertTest('1.1 Auto-formatted Admin, Technician, Student IDs and emails accepted', $okAdmin['success'] && $okTech['success'] && $okStudent['success']);

$db->exec("DELETE FROM user WHERE UserID IN ('T9901', 'A9901', 'S990001')");

echo "\n========================================================\n";
echo "TEST RESULTS: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================\n";
