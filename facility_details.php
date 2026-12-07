<?php
/**
 * Facility Details, Rules, Court Selection & Real-Time Slot Booking
 * AMCS2194 Mini Project — UE Campus Facility Booking System
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/services/BookingService.php';
require_once __DIR__ . '/services/FacilityService.php';

AuthService::requireLogin('facility_details.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
AuthService::enforceCsrf('facility_details.php');
$bookingService = new BookingService();
$currentUser    = AuthService::getCurrentUser();
$isAdmin        = AuthService::isAdmin();

if (AuthService::isTechnician()) {
    header('Location: modules/maintenance/index.php');
    exit;
}

// Allow Admins to book on behalf of a selected user (?for_user_id=...)
$forUser = null;
$requestedForUserId = trim((string)($_REQUEST['for_user_id'] ?? ''));
if ($isAdmin && $requestedForUserId !== '') {
    $uStmt = getDB()->prepare("SELECT UserID, FullName FROM user WHERE UserID = ? AND AccountStatus = 'Active' AND UserRole IN ('Student', 'Staff') LIMIT 1");
    $uStmt->execute([$requestedForUserId]);
    $forUser = $uStmt->fetch() ?: null;
}
$forUserQuery  = $forUser ? '&for_user_id=' . urlencode($forUser['UserID']) : '';
$bookingUserId = $forUser ? $forUser['UserID'] : $currentUser['UserID'];

// Handle booking submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quick_book') {
    if ($isAdmin && !$forUser) {
        $msg = $requestedForUserId !== ''
            ? 'Selected user is not eligible for assisted booking (must be an Active Student or Staff account).'
            : 'Administrators manage facilities and do not make bookings.';
        AuthService::setFlash('danger', $msg);
        header('Location: index.php#facility-directory');
        exit;
    }

    $facId     = trim((string)($_POST['facility_id'] ?? ''));
    $bDate     = trim((string)($_POST['booking_date'] ?? date('Y-m-d')));
    $sTime     = trim((string)($_POST['start_time'] ?? '08:00')) . ':00';
    $eTime     = trim((string)($_POST['end_time'] ?? '09:00')) . ':00';
    $purpose   = trim((string)($_POST['purpose'] ?? 'Campus Facility Session'));
    $partySize = (int)($_POST['party_size'] ?? 1);

    $res = $bookingService->createQuickBooking($bookingUserId, $facId, $bDate, $sTime, $eTime, $purpose, $partySize);
    AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);

    if ($res['success']) {
        if ($forUser) {
            header('Location: modules/booking/index.php?user_id=' . urlencode($forUser['UserID']));
        } else {
            header('Location: modules/booking/index.php');
        }
        exit;
    }

    $redirectGroup = trim((string)($_POST['group_name'] ?? ''));
    header('Location: facility_details.php?group=' . urlencode($redirectGroup) . '&facility_id=' . urlencode($facId) . '&date=' . urlencode($bDate) . $forUserQuery);
    exit;
}

$allFacilities = $bookingService->getAllFacilitiesWithStats('ALL', '');
$groupParam    = trim((string)($_GET['group'] ?? ''));
$idParam       = trim((string)($_GET['facility_id'] ?? ''));

// Helper: base group name (e.g., "Badminton Court 1" -> "Badminton Court")
$getBaseName = function (string $name) use ($allFacilities): string {
    $stripped = trim((string)preg_replace('/\s+\d+$/', '', $name));
    if ($stripped === $name) {
        return $name;
    }
    $matches = 0;
    foreach ($allFacilities as $fac) {
        $facStripped = trim((string)preg_replace('/\s+\d+$/', '', $fac['FacilityName']));
        if (strcasecmp($facStripped, $stripped) === 0) {
            $matches++;
        }
    }
    return $matches > 1 ? $stripped : $name;
};

// Resolve matching units in the requested group or single facility
$groupUnits = [];
if ($groupParam !== '') {
    foreach ($allFacilities as $fac) {
        if (strcasecmp($getBaseName($fac['FacilityName']), $groupParam) === 0 || strcasecmp($fac['FacilityName'], $groupParam) === 0) {
            $groupUnits[] = $fac;
        }
    }
} elseif ($idParam !== '') {
    foreach ($allFacilities as $fac) {
        if ($fac['FacilityID'] === $idParam) {
            $targetBase = $getBaseName($fac['FacilityName']);
            foreach ($allFacilities as $f2) {
                if (strcasecmp($getBaseName($f2['FacilityName']), $targetBase) === 0) {
                    $groupUnits[] = $f2;
                }
            }
            break;
        }
    }
}

if (empty($groupUnits)) {
    AuthService::setFlash('danger', 'Facility not found.');
    header('Location: index.php');
    exit;
}

// Sort units by name (Court 1, Court 2...)
usort($groupUnits, fn($a, $b) => strcmp($a['FacilityName'], $b['FacilityName']));

$groupTitle = $getBaseName($groupUnits[0]['FacilityName']);
$selectedFacility = null;
foreach ($groupUnits as $u) {
    if ($u['FacilityID'] === $idParam) {
        $selectedFacility = $u;
        break;
    }
}
if (!$selectedFacility) {
    // Prefer first Available unit
    foreach ($groupUnits as $u) {
        if ($u['AvailabilityStatus'] === 'Available') {
            $selectedFacility = $u;
            break;
        }
    }
    if (!$selectedFacility) {
        $selectedFacility = $groupUnits[0];
    }
}

// Validate selected date (Today to +2 days)
$todayDate    = date('Y-m-d');
$maxDate      = date('Y-m-d', strtotime('+2 days'));
$selectedDate = trim((string)($_GET['date'] ?? $todayDate));
if ($selectedDate < $todayDate || $selectedDate > $maxDate) {
    $selectedDate = $todayDate;
}

$bookedSlots     = $bookingService->getBookedSlotsForFacilityDate($selectedFacility['FacilityID'], $selectedDate);
$userBookedSlots = ($isAdmin && !$forUser) ? [] : $bookingService->getUserBookedSlotsForDate($bookingUserId, $selectedDate);
$penaltyStatus   = $bookingService->getUserPenaltyStatus($bookingUserId);

// Aggregate reviews across all units in this group
$totalReviews = 0;
$weightedSum  = 0.0;
foreach ($groupUnits as $u) {
    $cnt = (int)$u['ReviewCount'];
    if ($cnt > 0 && $u['AvgScore'] !== null) {
        $totalReviews += $cnt;
        $weightedSum  += ((float)$u['AvgScore']) * $cnt;
    }
}
$groupAvgScore = $totalReviews > 0 ? rtrim(rtrim(number_format($weightedSum / $totalReviews, 2, '.', ''), '0'), '.') : 'New';

$pageTitle = $groupTitle . ' — Details & Booking';
$activeNav = 'facilities';
require_once __DIR__ . '/includes/header.php';

$isSelectedAvailable = ($selectedFacility['AvailabilityStatus'] === 'Available');
$isSports = ($selectedFacility['Category'] === 'Sports');

// Dynamic operating hours for the selected facility (defaults to 08:00 - 21:00)
$openMins  = 8 * 60;
$closeMins = 21 * 60;
if (preg_match('/(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})/', (string)($selectedFacility['OperatingHours'] ?? ''), $opm)) {
    $oM = (int)$opm[1] * 60 + (int)$opm[2];
    $cM = (int)$opm[3] * 60 + (int)$opm[4];
    if ($cM > $oM) {
        $openMins  = $oM;
        $closeMins = $cM;
    }
}
$openStr  = sprintf('%02d:%02d:00', intdiv($openMins, 60), $openMins % 60);
$closeStr = sprintf('%02d:%02d:00', intdiv($closeMins, 60), $closeMins % 60);
?>

<!-- Header -->
<div class="page-header-row">
    <div>
        <h1 class="page-title"><?= htmlspecialchars($groupTitle) ?></h1>
        <p class="page-subtitle">
            <?= htmlspecialchars($selectedFacility['Category']) ?> &bull; <?= htmlspecialchars($selectedFacility['LocationBlock']) ?>
            &bull; <?= htmlspecialchars(t('lbl_capacity')) ?> <?= htmlspecialchars((string)$selectedFacility['Capacity']) ?> <?= htmlspecialchars(t('lbl_pax')) ?>
        </p>
    </div>
    <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
        <a href="modules/feedback/index.php?facility_id=<?= urlencode($selectedFacility['FacilityID']) ?>" class="btn btn-outline-blue" style="padding: 0.5rem 0.95rem; font-size: 0.85rem;">
            ★ <?= htmlspecialchars((string)$groupAvgScore) ?> (<?= $totalReviews ?> <?= htmlspecialchars(t('lbl_reviews_count')) ?>)
        </a>
        <a href="modules/maintenance/report.php?facility_id=<?= urlencode($selectedFacility['FacilityID']) ?>" class="btn btn-cancel" style="padding: 0.5rem 0.95rem; font-size: 0.85rem;">
            <?= htmlspecialchars(t('btn_report_short')) ?>
        </a>
        <a href="index.php#facility-directory" class="btn btn-cancel" style="padding: 0.5rem 0.95rem; font-size: 0.85rem;">
            <?= htmlspecialchars(t('btn_back')) ?>
        </a>
    </div>
</div>

<!-- Penalty Banner if Banned -->
<?php if ($penaltyStatus['is_banned'] && !$isAdmin): ?>
    <div style="background-color: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 16px; padding: 1rem 1.25rem; margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="color: #991b1b; font-weight: 800; font-size: 0.96rem; margin-bottom: 0.2rem;">
                &#9940; <?= htmlspecialchars(t('ban_title')) ?>
            </div>
            <div style="color: #7f1d1d; font-size: 0.88rem;">
                <?= htmlspecialchars(t('ban_desc')) ?>
                <strong><?= htmlspecialchars(date('d M Y, H:i', strtotime($penaltyStatus['ban_until']))) ?></strong>
            </div>
        </div>
        <a href="index.php#facility-directory" class="btn btn-cancel" style="font-size: 0.82rem; padding: 0.45rem 0.85rem;">
            Back to Directory
        </a>
    </div>
<?php endif; ?>

<div style="display: grid; grid-template-columns: 1.35fr 1fr; gap: 1.5rem; align-items: flex-start;">

    <!-- Left Column: Booking Section + Suggested Free Slots Below -->
    <div style="display: flex; flex-direction: column; gap: 1.5rem; min-width: 0;">
        <div class="ui-card" style="margin-bottom: 0;">

        <?php if (count($groupUnits) > 1): ?>
            <!-- Court / Unit Selector -->
            <div style="margin-bottom: 1.5rem;">
                <label style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); display: block; margin-bottom: 0.6rem;">
                    1. Select Court / Room *
                </label>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.75rem;">
                    <?php foreach ($groupUnits as $u):
                        $isCurrent = ($u['FacilityID'] === $selectedFacility['FacilityID']);
                        $uAvail = ($u['AvailabilityStatus'] === 'Available');
                    ?>
                        <a href="facility_details.php?group=<?= urlencode($groupTitle) ?>&amp;facility_id=<?= urlencode($u['FacilityID']) ?>&amp;date=<?= urlencode($selectedDate) ?><?= htmlspecialchars($forUserQuery) ?>"
                           class="btn <?= $isCurrent ? 'btn-primary-blue' : 'btn-cancel' ?>"
                           style="padding: 0.75rem 0.9rem; display: flex; flex-direction: column; align-items: flex-start; text-align: left; gap: 0.2rem; border: 1.5px solid <?= $isCurrent ? 'var(--primary-blue)' : (!$uAvail ? '#fca5a5' : 'var(--border-color)') ?>; <?= !$uAvail && !$isCurrent ? 'opacity: 0.8;' : '' ?>">
                            <span style="font-weight: 700; font-size: 0.92rem;"><?= htmlspecialchars($u['FacilityName']) ?></span>
                            <span style="font-size: 0.76rem; <?= !$uAvail && !$isCurrent ? 'color: #dc2626; font-weight: 600;' : 'opacity: 0.88;' ?>">
                                <?= $uAvail ? '✓ ' . htmlspecialchars(t('status_available')) : '⚠ ' . htmlspecialchars(t('status_maintenance')) . ' (Locked)' ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Date Selector (Today, Tomorrow, +2 Days) -->
        <div style="margin-bottom: 1.5rem;">
            <label style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); display: block; margin-bottom: 0.6rem;">
                <?= count($groupUnits) > 1 ? '2.' : '1.' ?> Select Date (Today – 2 Days Ahead) *
            </label>
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.6rem;">
                <?php
                    $dateChoices = [
                        ['offset' => 0, 'tag' => 'Today'],
                        ['offset' => 1, 'tag' => 'Tomorrow'],
                        ['offset' => 2, 'tag' => date('D', strtotime('+2 days'))],
                    ];
                    foreach ($dateChoices as $dc):
                        $dVal = date('Y-m-d', strtotime("+{$dc['offset']} days"));
                        $dDisp = date('d M', strtotime("+{$dc['offset']} days"));
                        $isDateSelected = ($selectedDate === $dVal);
                ?>
                    <a href="facility_details.php?group=<?= urlencode($groupTitle) ?>&amp;facility_id=<?= urlencode($selectedFacility['FacilityID']) ?>&amp;date=<?= urlencode($dVal) ?><?= htmlspecialchars($forUserQuery) ?>"
                       class="btn <?= $isDateSelected ? 'btn-primary-blue' : 'btn-cancel' ?>"
                       style="padding: 0.6rem 0.5rem; display: flex; flex-direction: column; align-items: center; line-height: 1.25;">
                        <span style="font-weight: 700; font-size: 0.88rem;"><?= htmlspecialchars($dc['tag']) ?></span>
                        <span style="font-size: 0.76rem; opacity: 0.88;"><?= htmlspecialchars($dDisp) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Available 30-Minute Slots Grid -->
        <div style="margin-bottom: 1.5rem;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.45rem; flex-wrap: wrap; gap: 0.5rem;">
                <label style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); margin: 0;">
                    <?= count($groupUnits) > 1 ? '3.' : '2.' ?> Select Time Range (<?= htmlspecialchars(FacilityService::formatOperatingHours((string)($selectedFacility['OperatingHours'] ?? '08:00 - 21:00'))) ?>) *
                </label>
            </div>
            <div style="font-size: 0.82rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                &#8505; Click two time buttons to set your <strong>Start</strong> and <strong>End</strong> time (earliest = start, latest = end). You can only book up to <strong>3 hours</strong> per session.
            </div>

            <?php if (!$isSelectedAvailable): ?>
                <div class="alert-banner-red" style="margin: 0;">
                    <strong>&#9888; <?= htmlspecialchars($selectedFacility['FacilityName']) ?> is currently Under Maintenance.</strong> Please select another court or check back later.
                </div>
            <?php else: ?>
                <div id="slotRangeError" style="display: none; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 10px; padding: 0.55rem 0.85rem; font-size: 0.82rem; font-weight: 600; margin-bottom: 0.75rem;"></div>

                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(98px, 1fr)); gap: 0.45rem;">
                    <?php
                        $nowTs = time();
                        $visibleSlotCount = 0;
                        for ($m = $openMins; $m <= $closeMins; $m += 30):
                            $slotTimeStr = sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
                            $slotNextStr = sprintf('%02d:%02d:00', intdiv($m + 30, 60), ($m + 30) % 60);
                            $slotVal     = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                            $slotLbl     = date('g:i A', strtotime("1970-01-01 {$slotTimeStr}"));

                            // Hide slots that have already passed today
                            if ($selectedDate === $todayDate && strtotime("{$selectedDate} {$slotTimeStr}") < $nowTs) {
                                continue;
                            }
                            $visibleSlotCount++;

                            // Grey out only if booked on this venue OR booked by this user at another venue
                            $isBooked = false;
                            $bookedTitle = 'Already booked for this time';

                            $allConflicts = array_merge($bookedSlots, $userBookedSlots);
                            if (!$isBooked) {
                                if ($m < $closeMins) {
                                    foreach ($allConflicts as $bs) {
                                        if ($bs['StartTime'] < $slotNextStr && $bs['EndTime'] > $slotTimeStr) {
                                            $isBooked = true;
                                            if (!empty($bs['FacilityName'])) {
                                                $bookedTitle = "You already booked {$bs['FacilityName']} during this time";
                                            }
                                            break;
                                        }
                                    }
                                } else {
                                    foreach ($allConflicts as $bs) {
                                        if ($bs['StartTime'] < $slotTimeStr && $bs['EndTime'] > sprintf('%02d:%02d:00', intdiv($m - 30, 60), ($m - 30) % 60)) {
                                            $isBooked = true;
                                            if (!empty($bs['FacilityName'])) {
                                                $bookedTitle = "You already booked {$bs['FacilityName']} during this time";
                                            }
                                            break;
                                        }
                                    }
                                }
                            }
                    ?>
                        <?php if ($isBooked): ?>
                            <button type="button" disabled class="btn slot-pill-btn slot-booked" data-mins="<?= $m ?>" data-booked="1" style="padding: 0.48rem 0.35rem; font-size: 0.78rem;" title="<?= htmlspecialchars($bookedTitle) ?>">
                                <?= $slotLbl ?>
                            </button>
                        <?php else: ?>
                            <button type="button" onclick="handleSlotClick(<?= $m ?>)" class="btn btn-outline-blue slot-pill-btn" data-slot="<?= $slotVal ?>" data-mins="<?= $m ?>" data-label="<?= $slotLbl ?>" data-booked="0" style="padding: 0.48rem 0.35rem; font-size: 0.78rem;">
                                <?= $slotLbl ?>
                            </button>
                        <?php endif; ?>
                    <?php endfor; ?>
                </div>
                <?php if ($visibleSlotCount === 0): ?>
                    <div style="background: var(--bg-soft); border: 1px solid var(--border-color); border-radius: 10px; padding: 0.8rem 1rem; font-size: 0.85rem; color: var(--text-muted); margin-top: 0.25rem;">
                        No remaining time slots are available for today. Please select <strong>Tomorrow</strong> or a later date.
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- Confirm Booking Form (Users, or Admin Assisting a User) -->
        <?php if ((!$isAdmin || $forUser) && $isSelectedAvailable): ?>
            <?php if ($forUser): ?>
                <div style="background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 10px; padding: 0.75rem 1rem; margin-bottom: 1rem; font-size: 0.88rem;">
                    <strong>Admin Assisted Booking:</strong> Booking on behalf of
                    <strong><?= htmlspecialchars($forUser['FullName']) ?> (<?= htmlspecialchars($forUser['UserID']) ?>)</strong>.
                </div>
            <?php endif; ?>
            <form method="POST" action="facility_details.php" style="border-top: 1px solid var(--border-color); padding-top: 1.15rem;">
                <input type="hidden" name="action" value="quick_book">
                <input type="hidden" name="facility_id" value="<?= htmlspecialchars($selectedFacility['FacilityID']) ?>">
                <input type="hidden" name="booking_date" value="<?= htmlspecialchars($selectedDate) ?>">
                <input type="hidden" name="group_name" value="<?= htmlspecialchars($groupTitle) ?>">
                <?php if ($forUser): ?>
                    <input type="hidden" name="for_user_id" value="<?= htmlspecialchars($forUser['UserID']) ?>">
                <?php endif; ?>
                <input type="hidden" name="start_time" id="fdStartHidden" value="">
                <input type="hidden" name="end_time" id="fdEndHidden" value="">

                <div id="selectedRangeSummary" style="background: var(--body-bg); border: 1px solid var(--border-color); border-radius: 12px; padding: 0.75rem 1rem; margin-bottom: 1rem; font-size: 0.88rem; color: var(--text-body);">
                    <strong>Selected Time:</strong> <span id="selectedRangeText" style="color: var(--text-muted);">Click a start time and end time above</span>
                </div>

                <div class="form-grid-2col" style="margin-bottom: 1rem;">
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="fdPurpose">Purpose (5–200 chars) *</label>
                        <input type="text" id="fdPurpose" name="purpose" class="form-control" minlength="5" maxlength="200" value="Campus Facility Session" placeholder="e.g. Group Study / Badminton Practice" required>
                    </div>
                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="fdPartySize">Party Size (1–<?= (int)$selectedFacility['Capacity'] ?> pax) *</label>
                        <input type="number" id="fdPartySize" name="party_size" class="form-control" min="1" max="<?= (int)$selectedFacility['Capacity'] ?>" value="1" required>
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                    <a href="index.php#facility-directory" class="btn btn-cancel"><?= htmlspecialchars(t('btn_cancel')) ?></a>
                    <?php if ($penaltyStatus['is_banned']): ?>
                        <button type="button" disabled class="btn btn-cancel" style="opacity: 0.7; cursor: not-allowed; color: #dc2626;">
                            &#9940; <?= htmlspecialchars(t('ban_btn_disabled')) ?>
                        </button>
                    <?php else: ?>
                        <button type="submit" id="confirmBookingBtn" disabled class="btn btn-primary-blue" style="font-weight: 700; opacity: 0.55; cursor: not-allowed;">
                            Confirm Booking (<?= htmlspecialchars($selectedFacility['FacilityName']) ?>)
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
        </div>

        <?php if (!empty($bookedSlots) || !$isSelectedAvailable):
            $refStart = !empty($bookedSlots) ? $bookedSlots[0]['StartTime'] : '14:00:00';
            $refEnd   = !empty($bookedSlots) ? $bookedSlots[0]['EndTime']   : '16:00:00';
            $slotSuggestions = $bookingService->suggestAlternativeSlotsAndVenues($selectedFacility['FacilityID'], $selectedDate, $refStart, $refEnd);

            $nearestSlots = [];
            if ($isSelectedAvailable) {
                foreach (($slotSuggestions['nearest_slots'] ?? []) as $ns) {
                    $nsStart = (string)($ns['StartTime'] ?? '');
                    $nsEnd   = (string)($ns['EndTime'] ?? '');
                    if ($nsStart === '' || $nsEnd === '') continue;
                    $nsStartFull = strlen($nsStart) === 5 ? $nsStart . ':00' : $nsStart;
                    $nsEndFull   = strlen($nsEnd) === 5 ? $nsEnd . ':00' : $nsEnd;
                    if ($nsStartFull < $openStr || $nsEndFull > $closeStr) continue;

                    // Skip if overlaps with any of this user's existing bookings
                    $userConflict = false;
                    foreach ($userBookedSlots as $ub) {
                        if ($ub['StartTime'] < $nsEndFull && $ub['EndTime'] > $nsStartFull) {
                            $userConflict = true;
                            break;
                        }
                    }
                    if (!$userConflict) {
                        $nearestSlots[] = $ns;
                        if (count($nearestSlots) >= 3) break;
                    }
                }
            }
            $altVenues = array_slice($slotSuggestions['alternative_venues'] ?? [], 0, 2);
            if (!empty($nearestSlots) || !empty($altVenues)):
        ?>
            <div class="ui-card" style="margin-bottom: 0; border-color: #fde68a;">
                <h4 style="margin-bottom: 0.65rem;">&#128161; Suggested Free Slots &amp; Alternatives</h4>
                <?php if (!empty($nearestSlots)): ?>
                    <div style="font-size: 0.84rem; color: var(--text-muted); margin-bottom: 0.55rem; font-weight: 700;">
                        Nearest Free Slots (<?= htmlspecialchars($selectedFacility['FacilityName']) ?>) — click to select:
                    </div>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: <?= !empty($altVenues) ? '1rem' : '0' ?>;">
                        <?php foreach ($nearestSlots as $ns):
                            [$sh, $sm] = array_map('intval', explode(':', substr((string)$ns['StartTime'], 0, 5)));
                            [$eh, $em] = array_map('intval', explode(':', substr((string)$ns['EndTime'], 0, 5)));
                            $sMins = $sh * 60 + $sm;
                            $eMins = $eh * 60 + $em;
                            $slotText = date('g:i A', strtotime('1970-01-01 ' . $ns['StartTime'])) . ' – ' . date('g:i A', strtotime('1970-01-01 ' . $ns['EndTime']));
                        ?>
                            <button type="button"
                                    class="btn btn-outline-blue suggested-slot-btn"
                                    data-start-mins="<?= $sMins ?>"
                                    data-end-mins="<?= $eMins ?>"
                                    onclick="selectSuggestedSlot(<?= $sMins ?>, <?= $eMins ?>, this)"
                                    style="padding: 0.45rem 0.9rem; font-size: 0.82rem; border-radius: 999px; font-weight: 700;">
                                <?= htmlspecialchars($slotText) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($altVenues)): ?>
                    <div style="font-size: 0.84rem; color: var(--text-muted); margin-bottom: 0.5rem; font-weight: 700;">
                        Alternative Available Venues:
                    </div>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.55rem;">
                        <?php foreach ($altVenues as $av): ?>
                            <a href="facility_details.php?facility_id=<?= urlencode($av['FacilityID']) ?>&amp;date=<?= urlencode($selectedDate) ?><?= htmlspecialchars($forUserQuery) ?>"
                               class="btn btn-outline-blue"
                               style="font-size: 0.82rem; padding: 0.48rem 0.85rem; justify-content: space-between;">
                                <span><?= htmlspecialchars($av['FacilityName']) ?></span>
                                <span>Book &rarr;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; endif; ?>
    </div>

    <!-- Right Column: Facility Rules & Venue Info -->
    <div style="display: flex; flex-direction: column; gap: 1.25rem; min-width: 0;">
        <div class="metadata-panel">
            <h4 style="margin-bottom: 0.75rem;">&#128220; Facility Rules &amp; Guidelines</h4>
            <?php
                $rawRules = trim((string)($selectedFacility['RulesGuidelines'] ?? ''));
                if ($rawRules === '') {
                    $rawRules = FacilityService::getDefaultRulesText((string)($selectedFacility['Category'] ?? ($isSports ? 'Sports' : 'Academic')));
                }
                $ruleLines = preg_split('/\r\n|\r|\n/', $rawRules) ?: [];
            ?>
            <ul style="margin: 0; padding-left: 1.15rem; color: var(--text-body); font-size: 0.88rem; line-height: 1.75;">
                <?php foreach ($ruleLines as $line):
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $colonPos = strpos($line, ':');
                ?>
                    <?php if ($colonPos !== false && $colonPos > 0 && $colonPos < 60): ?>
                        <li><strong><?= htmlspecialchars(substr($line, 0, $colonPos + 1)) ?></strong><?= htmlspecialchars(substr($line, $colonPos + 1)) ?></li>
                    <?php else: ?>
                        <li><?= htmlspecialchars($line) ?></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        </div>

        <div class="metadata-panel">
            <h4 style="margin-bottom: 0.5rem;">&#128205; Selected Venue Details</h4>
            <div class="metadata-item"><strong>Venue:</strong> <?= htmlspecialchars($selectedFacility['FacilityName']) ?></div>
            <div class="metadata-item"><strong>Location:</strong> <?= htmlspecialchars($selectedFacility['LocationBlock']) ?></div>
            <div class="metadata-item"><strong>Capacity:</strong> <?= htmlspecialchars((string)$selectedFacility['Capacity']) ?> pax</div>
            <div class="metadata-item">
                <strong>Status:</strong>
                <span class="pill-badge <?= $isSelectedAvailable ? 'pill-low' : 'pill-critical' ?>" style="margin-left: 0.25rem;">
                    <?= $isSelectedAvailable ? htmlspecialchars(t('status_available')) : htmlspecialchars(t('status_maintenance')) ?>
                </span>
            </div>
            <?php $facDesc = trim((string)($selectedFacility['Description'] ?? '')); ?>
            <?php if ($facDesc !== ''): ?>
                <div class="metadata-item" style="margin-top: 0.55rem; padding-top: 0.55rem; border-top: 1px solid var(--border-color); line-height: 1.5;">
                    <strong>Description:</strong><br>
                    <span><?= nl2br(htmlspecialchars($facDesc)) ?></span>
                </div>
            <?php endif; ?>
        </div>

    </div>

</div>

<script>
let firstClickMins = null;
let secondClickMins = null;

function minsToHHMM(m) {
    return String(Math.floor(m / 60)).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');
}

function minsToLabel(m) {
    const h24 = Math.floor(m / 60);
    const min = m % 60;
    const ampm = h24 >= 12 ? 'PM' : 'AM';
    const h12 = (h24 % 12) === 0 ? 12 : (h24 % 12);
    return h12 + ':' + String(min).padStart(2, '0') + ' ' + ampm;
}

function showRangeError(msg) {
    const errEl = document.getElementById('slotRangeError');
    if (!errEl) return;
    if (msg) {
        errEl.textContent = msg;
        errEl.style.display = 'block';
    } else {
        errEl.style.display = 'none';
    }
}

function handleSlotClick(mins) {
    showRangeError('');

    if (firstClickMins === null || secondClickMins !== null) {
        // Start a fresh selection (cannot start at 9:00 PM)
        if (mins >= <?= (int)$closeMins ?>) {
            showRangeError('The closing time can only be selected as an End Time.');
            return;
        }
        firstClickMins = mins;
        secondClickMins = null;
        renderSlotSelection();
        return;
    }

    if (mins === firstClickMins) {
        // Clicking the same button again resets
        firstClickMins = null;
        secondClickMins = null;
        renderSlotSelection();
        return;
    }

    const startMins = Math.min(firstClickMins, mins);
    const endMins   = Math.max(firstClickMins, mins);

    if ((endMins - startMins) > 180) {
        showRangeError('You can only book up to 3 hours per session. Please pick a shorter range.');
        return;
    }

    // Check if any booked slot falls inside [startMins, endMins)
    const buttons = document.querySelectorAll('.slot-pill-btn');
    let hasBookedInBetween = false;
    buttons.forEach(function(b) {
        const bMins = parseInt(b.getAttribute('data-mins'), 10);
        const isBooked = b.getAttribute('data-booked') === '1';
        if (isBooked && bMins >= startMins && bMins < endMins) {
            hasBookedInBetween = true;
        }
    });

    if (hasBookedInBetween) {
        showRangeError('Selected range overlaps with an already-booked slot. Please choose available slots.');
        return;
    }

    firstClickMins  = startMins;
    secondClickMins = endMins;
    renderSlotSelection();
}

function selectSuggestedSlot(startMins, endMins, clickedBtn) {
    showRangeError('');
    if ((endMins - startMins) > 180) {
        showRangeError('Suggested slot exceeds the 3-hour maximum booking limit.');
        return;
    }

    const buttons = document.querySelectorAll('.slot-pill-btn');
    let hasBookedInBetween = false;
    buttons.forEach(function(b) {
        const bMins = parseInt(b.getAttribute('data-mins'), 10);
        const isBooked = b.getAttribute('data-booked') === '1';
        if (isBooked && bMins >= startMins && bMins < endMins) {
            hasBookedInBetween = true;
        }
    });

    if (hasBookedInBetween) {
        showRangeError('Suggested time range conflicts with a booked slot.');
        return;
    }

    firstClickMins  = startMins;
    secondClickMins = endMins;
    renderSlotSelection();

    const summaryCard = document.getElementById('selectedRangeSummary');
    if (summaryCard) {
        summaryCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

function renderSlotSelection() {
    const startInput = document.getElementById('fdStartHidden');
    const endInput   = document.getElementById('fdEndHidden');
    const summaryEl  = document.getElementById('selectedRangeText');
    const confirmBtn = document.getElementById('confirmBookingBtn');

    document.querySelectorAll('.suggested-slot-btn').forEach(function(sBtn) {
        const sStart = parseInt(sBtn.getAttribute('data-start-mins'), 10);
        const sEnd   = parseInt(sBtn.getAttribute('data-end-mins'), 10);
        if (firstClickMins === sStart && secondClickMins === sEnd) {
            sBtn.classList.remove('btn-outline-blue');
            sBtn.classList.add('btn-primary-blue');
        } else {
            sBtn.classList.remove('btn-primary-blue');
            sBtn.classList.add('btn-outline-blue');
        }
    });

    document.querySelectorAll('.slot-pill-btn[data-booked="0"]').forEach(function(btn) {
        const m = parseInt(btn.getAttribute('data-mins'), 10);
        let inRange = false;
        if (firstClickMins !== null && secondClickMins === null) {
            inRange = (m === firstClickMins);
        } else if (firstClickMins !== null && secondClickMins !== null) {
            inRange = (m >= firstClickMins && m <= secondClickMins);
        }

        if (inRange) {
            btn.classList.remove('btn-outline-blue');
            btn.classList.add('btn-primary-blue');
        } else {
            btn.classList.remove('btn-primary-blue');
            btn.classList.add('btn-outline-blue');
        }
    });

    if (firstClickMins !== null && secondClickMins !== null) {
        const durMins = secondClickMins - firstClickMins;
        const hrs = durMins / 60;
        const durLabel = hrs === 1 ? '1 hour' : hrs + ' hours';
        if (startInput) startInput.value = minsToHHMM(firstClickMins);
        if (endInput)   endInput.value   = minsToHHMM(secondClickMins);
        if (summaryEl) {
            summaryEl.innerHTML = '<strong style="color: var(--primary-blue);">' + minsToLabel(firstClickMins) + ' &ndash; ' + minsToLabel(secondClickMins) + '</strong> (' + durLabel + ')';
        }
        if (confirmBtn) {
            confirmBtn.disabled = false;
            confirmBtn.style.opacity = '1';
            confirmBtn.style.cursor = 'pointer';
        }
    } else if (firstClickMins !== null) {
        if (startInput) startInput.value = '';
        if (endInput)   endInput.value   = '';
        if (summaryEl) {
            summaryEl.innerHTML = 'Start: <strong>' + minsToLabel(firstClickMins) + '</strong> &mdash; now click a second time button for End Time (max 3 hours)';
        }
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.style.opacity = '0.55';
            confirmBtn.style.cursor = 'not-allowed';
        }
    } else {
        if (startInput) startInput.value = '';
        if (endInput)   endInput.value   = '';
        if (summaryEl) {
            summaryEl.textContent = 'Click a start time and end time above';
        }
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.style.opacity = '0.55';
            confirmBtn.style.cursor = 'not-allowed';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const params = new URLSearchParams(window.location.search);
    const qsStart = params.get('start_time') || '';
    const qsEnd   = params.get('end_time') || '';
    const hhmmRe  = /^\d{2}:\d{2}$/;
    if (hhmmRe.test(qsStart) && hhmmRe.test(qsEnd)) {
        const [sh, sm] = qsStart.split(':').map(Number);
        const [eh, em] = qsEnd.split(':').map(Number);
        const sMins = sh * 60 + sm;
        const eMins = eh * 60 + em;
        if (eMins > sMins && (eMins - sMins) <= 180) {
            const buttons = document.querySelectorAll('.slot-pill-btn');
            let conflict = false;
            buttons.forEach(function(b) {
                const bMins = parseInt(b.getAttribute('data-mins'), 10);
                if (b.getAttribute('data-booked') === '1' && bMins >= sMins && bMins < eMins) {
                    conflict = true;
                }
            });
            if (!conflict) {
                firstClickMins = sMins;
                secondClickMins = eMins;
                renderSlotSelection();
            }
        }
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
