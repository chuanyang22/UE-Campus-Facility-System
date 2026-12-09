<?php
/**
 * Module 3: Central Facility Booking Management Dashboard (Retrieve)
 * AMCS2194 Mini Project — Process 3.2
 * Student 3: Shivendra
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/BookingService.php';

$pageTitle = 'Central Facility Booking Management';
$activeNav = 'bookings';

AuthService::requireLogin('modules/booking/index.php');

$bookingService = new BookingService();
$currentUser    = AuthService::getCurrentUser();
$isAdmin        = AuthService::isAdmin();
$isTech         = AuthService::isTechnician();

// Technicians redirect to maintenance
if ($isTech) {
    header('Location: ../maintenance/index.php');
    exit;
}

// Prepare filters
$filters = [
    'search'   => trim((string)($_GET['search'] ?? '')),
    'status'   => trim((string)($_GET['status'] ?? 'ALL')),
    'date'     => trim((string)($_GET['date'] ?? '')),
    'category' => trim((string)($_GET['category'] ?? 'ALL')),
];

// Admins manage all bookings (or inspect a specific user via ?user_id=...); Users see their own
$managedUser = null;
$requestedUserId = trim((string)($_GET['user_id'] ?? ''));
if ($isAdmin && $requestedUserId !== '') {
    $uStmt = getDB()->prepare('SELECT UserID, FullName FROM user WHERE UserID = ? LIMIT 1');
    $uStmt->execute([$requestedUserId]);
    $managedUser = $uStmt->fetch() ?: null;
}

if ($managedUser) {
    $targetUserId = $managedUser['UserID'];
} elseif ($isAdmin) {
    $targetUserId = null;
} else {
    $targetUserId = $currentUser['UserID'];
}

$bookings     = $bookingService->getFilteredBookings($filters, $targetUserId);
$penaltyInfo  = $bookingService->getUserPenaltyStatus($targetUserId ?? $currentUser['UserID']);

// Calculate summary stats
$todayDate     = date('Y-m-d');
$totalCount    = count($bookings);
$upcomingCount = 0;
$todayCount    = 0;
$pastCount     = 0;

$groupedUpcoming = [];
$groupedToday    = [];
$groupedPast     = [];

foreach ($bookings as $b) {
    $bDate = $b['BookingDate'];
    $bEnd  = $b['EndTime'];
    $isPastOrEnded = ($bDate < $todayDate) || ($bDate === $todayDate && $bEnd <= date('H:i:s'));

    if ($bDate === $todayDate && in_array($b['BookingStatus'], ['Confirmed', 'Checked-In'], true) && !$isPastOrEnded) {
        $todayCount++;
        $groupedToday[] = $b;
    } elseif ($bDate > $todayDate && in_array($b['BookingStatus'], ['Confirmed'], true)) {
        $upcomingCount++;
        $groupedUpcoming[] = $b;
    } else {
        $pastCount++;
        $groupedPast[] = $b;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<!-- Header with Action Buttons -->
<div class="page-header-row">
    <div>
        <?php if ($managedUser): ?>
            <h1 class="page-title">Bookings &mdash; <?= htmlspecialchars($managedUser['FullName']) ?> (<?= htmlspecialchars($managedUser['UserID']) ?>)</h1>
        <?php elseif ($isAdmin): ?>
            <h1 class="page-title">Manage Campus Bookings</h1>
            <p class="page-subtitle">Oversee active, upcoming, and historical facility reservations across campus.</p>
        <?php else: ?>
            <h1 class="page-title"><?= htmlspecialchars(t('nav_my_bookings')) ?></h1>
        <?php endif; ?>
    </div>
    <div style="display: flex; gap: 0.65rem; align-items: center; flex-wrap: wrap;">
        <?php if ($penaltyInfo['is_banned'] && !$isAdmin): ?>
            <span class="badge badge-high" style="padding: 0.55rem 0.9rem;">
                ⚠️ Booking Suspended (3-Day Penalty)
            </span>
        <?php elseif (!$isAdmin || $managedUser): ?>
            <a href="../facility/index.php<?= $managedUser ? '?for_user_id=' . urlencode($managedUser['UserID']) : '' ?>" class="btn btn-primary-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
                <?= $managedUser ? '+ Book for ' . htmlspecialchars($managedUser['UserID']) : '+ Book Facility' ?>
            </a>
        <?php endif; ?>
        <a href="../equipment/index.php" class="btn btn-outline-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; gap: 0.4rem; box-sizing: border-box;">
            📦 Equipment
        </a>
        <?php if ($managedUser): ?>
            <a href="../user/index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
                ← User Accounts
            </a>
        <?php else: ?>
            <a href="../../index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
                ← Home
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 3-Day Penalty Alert / Active Independent Strikes -->
<?php if ($penaltyInfo['is_banned']): ?>
    <div style="background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 1.1rem 1.35rem; margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <strong style="color: #991b1b; font-size: 1rem;">🚨 Booking Suspension Active (3-Day Penalty):</strong>
            <p style="color: #7f1d1d; margin: 0.25rem 0 0 0; font-size: 0.9rem;">
                You have accumulated <?= (int)$penaltyInfo['no_show_count'] ?> active unexcused no-show strikes. New bookings are suspended until 
                <strong><?= htmlspecialchars(date('d M Y, H:i', strtotime((string)$penaltyInfo['ban_until']))) ?></strong>.
            </p>
            <?php if (!empty($penaltyInfo['active_strikes'])): ?>
                <div style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-top: 0.5rem;">
                    <?php foreach ($penaltyInfo['active_strikes'] as $idx => $st): ?>
                        <span style="font-size: 0.78rem; padding: 0.2rem 0.55rem; border-radius: 999px; background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5;">
                            Strike #<?= $idx + 1 ?> (<?= htmlspecialchars($st['BookingID']) ?>): expires <?= htmlspecialchars(date('d M, H:i', strtotime((string)$st['expires_at']))) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <form method="POST" action="../../index.php" style="margin: 0;<?= $isAdmin ? '' : ' display: none;' ?>">
            <input type="hidden" name="user_id" value="<?= htmlspecialchars((string)($targetUserId ?? $currentUser['UserID'])) ?>">
            <input type="hidden" name="action" value="clear_penalty">
            <button type="submit" class="btn btn-outline-blue" style="padding: 0.4rem 0.8rem; font-size: 0.82rem; background: #fff;">
                Reset Penalty (Demo)
            </button>
        </form>
    </div>
<?php elseif (!empty($penaltyInfo['active_strikes'])): ?>
    <div style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 0.95rem 1.25rem; margin-bottom: 1.5rem;">
        <strong style="color: #92400e; font-size: 0.95rem;">&#9888; Active No-Show Strikes (<?= (int)$penaltyInfo['no_show_count'] ?> / 3):</strong>
        <span style="color: #78350f; font-size: 0.85rem; margin-left: 0.35rem;">
            Each strike is tracked independently and expires automatically after 3 days.
        </span>
        <div style="display: flex; flex-wrap: wrap; gap: 0.45rem; margin-top: 0.5rem;">
            <?php foreach ($penaltyInfo['active_strikes'] as $idx => $st): ?>
                <span style="font-size: 0.78rem; padding: 0.2rem 0.55rem; border-radius: 999px; background: #fef3c7; color: #92400e; border: 1px solid #fcd34d;">
                    Strike #<?= $idx + 1 ?> (<?= htmlspecialchars($st['BookingID']) ?> &middot; <?= htmlspecialchars($st['FacilityName'] ?? $st['FacilityID']) ?>): expires <?= htmlspecialchars(date('d M Y, H:i', strtotime((string)$st['expires_at']))) ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Filters Bar (Dynamic Live Filtering) -->
<div class="ui-card" style="padding: 1rem 1.25rem; margin-bottom: 1.5rem;">
    <form method="GET" action="index.php" onsubmit="return false;" style="display: flex; flex-wrap: wrap; gap: 0.85rem; align-items: flex-end;">
        <?php if ($isAdmin && isset($_GET['view_all'])): ?>
            <input type="hidden" name="view_all" value="1">
        <?php endif; ?>

        <div class="filter-group" style="flex: 1.8; min-width: 200px;">
            <label class="form-label" for="filterSearch">Search Keywords</label>
            <input type="text" id="filterSearch" name="search" class="form-control" 
                   style="height: 42px; box-sizing: border-box;"
                   placeholder="Search booking ID, venue name, purpose..." 
                   oninput="applyBookingFilters()"
                   value="<?= htmlspecialchars($filters['search']) ?>">
        </div>

        <div class="filter-group" style="flex: 1; min-width: 140px;">
            <label class="form-label" for="filterStatus">Booking Status</label>
            <select id="filterStatus" name="status" class="form-select" style="height: 42px; box-sizing: border-box;" onchange="applyBookingFilters()">
                <option value="ALL" <?= $filters['status'] === 'ALL' ? 'selected' : '' ?>>All Statuses</option>
                <option value="Confirmed" <?= $filters['status'] === 'Confirmed' ? 'selected' : '' ?>>Confirmed</option>
                <option value="Checked-In" <?= $filters['status'] === 'Checked-In' ? 'selected' : '' ?>>Checked-In</option>
                <option value="Completed" <?= $filters['status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                <option value="Cancelled" <?= $filters['status'] === 'Cancelled' ? 'selected' : '' ?>>Cancelled</option>
                <option value="No-Show" <?= $filters['status'] === 'No-Show' ? 'selected' : '' ?>>No-Show</option>
            </select>
        </div>

        <div class="filter-group" style="flex: 1; min-width: 140px;">
            <label class="form-label" for="filterCategory">Category</label>
            <select id="filterCategory" name="category" class="form-select" style="height: 42px; box-sizing: border-box;" onchange="applyBookingFilters()">
                <option value="ALL" <?= $filters['category'] === 'ALL' ? 'selected' : '' ?>>All Categories</option>
                <option value="Sports" <?= $filters['category'] === 'Sports' ? 'selected' : '' ?>>Sports Facilities</option>
                <option value="Academic" <?= $filters['category'] === 'Academic' ? 'selected' : '' ?>>Academic Facilities</option>
            </select>
        </div>

        <div class="filter-group" style="flex: 1; min-width: 145px;">
            <label class="form-label" for="filterDate">Filter Date</label>
            <input type="date" id="filterDate" name="date" class="form-control" 
                   style="height: 42px; box-sizing: border-box;"
                   onchange="applyBookingFilters()"
                   value="<?= htmlspecialchars($filters['date']) ?>">
        </div>

        <div style="display: flex; align-items: flex-end;">
            <button type="button" onclick="resetBookingFilters()" class="btn btn-cancel" style="height: 42px; padding: 0 1.15rem; box-sizing: border-box;">Reset</button>
        </div>
    </form>
</div>

<!-- SECTION 1: TODAY'S ACTIVE SESSIONS (Priority) -->
<div class="booking-section" data-section="today">
    <div class="section-title-wrap" style="margin-bottom: 0.85rem;">
        <h2 style="font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text-color);">
            Today's Sessions (<span class="section-count"><?= count($groupedToday) ?></span>)
        </h2>
    </div>

    <?php if (empty($groupedToday)): ?>
        <div class="ui-card" style="padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No bookings scheduled for today.
        </div>
    <?php else: ?>
        <div class="booking-date-group" style="margin-bottom: 2.25rem;">
            <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 0.85rem;">
                <span style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); white-space: nowrap;">
                    &#128197; <?= htmlspecialchars(date('D, d M Y')) ?>
                </span>
                <div style="flex: 1; height: 1px; background-color: var(--border-color);"></div>
            </div>
            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <?php foreach ($groupedToday as $b): ?>
                    <?php renderBookingCard($b, $isAdmin, $currentUser); ?>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="ui-card section-empty-filtered" style="display: none; padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No matching bookings for today.
        </div>
    <?php endif; ?>
</div>

<!-- SECTION 2: UPCOMING RESERVATIONS (Grouped by Date) -->
<div class="booking-section" data-section="upcoming">
    <div class="section-title-wrap" style="margin-bottom: 0.85rem;">
        <h2 style="font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text-color);">
            Upcoming Reservations (<span class="section-count"><?= count($groupedUpcoming) ?></span>)
        </h2>
    </div>

    <?php if (empty($groupedUpcoming)): ?>
        <div class="ui-card" style="padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No upcoming reservations found.
        </div>
    <?php else: ?>
        <?php
            $upcomingByDate = [];
            foreach ($groupedUpcoming as $ub) {
                $upcomingByDate[$ub['BookingDate']][] = $ub;
            }
        ?>
        <?php foreach ($upcomingByDate as $dateKey => $dateGroup): ?>
            <div class="booking-date-group" style="margin-bottom: 1.75rem;">
                <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 0.85rem;">
                    <span style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); white-space: nowrap;">
                        &#128197; <?= htmlspecialchars(date('D, d M Y', strtotime((string)$dateKey))) ?>
                    </span>
                    <div style="flex: 1; height: 1px; background-color: var(--border-color);"></div>
                </div>
                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    <?php foreach ($dateGroup as $b): ?>
                        <?php renderBookingCard($b, $isAdmin, $currentUser); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="ui-card section-empty-filtered" style="display: none; padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No matching upcoming reservations.
        </div>
    <?php endif; ?>
</div>

<!-- SECTION 3: PAST & COMPLETED RESERVATIONS (Grouped by Date) -->
<div class="booking-section" data-section="past">
    <div class="section-title-wrap" style="margin-bottom: 0.85rem;">
        <h2 style="font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text-color);">
            Past &amp; Completed Sessions (<span class="section-count"><?= count($groupedPast) ?></span>)
        </h2>
    </div>

    <?php if (empty($groupedPast)): ?>
        <div class="ui-card" style="padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No past reservation history.
        </div>
    <?php else: ?>
        <?php
            $pastByDate = [];
            foreach ($groupedPast as $pb) {
                $pastByDate[$pb['BookingDate']][] = $pb;
            }
        ?>
        <?php foreach ($pastByDate as $dateKey => $dateGroup): ?>
            <div class="booking-date-group" style="margin-bottom: 1.75rem;">
                <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 0.85rem;">
                    <span style="font-size: 0.88rem; font-weight: 700; color: var(--text-heading); white-space: nowrap;">
                        &#128197; <?= htmlspecialchars(date('D, d M Y', strtotime((string)$dateKey))) ?>
                    </span>
                    <div style="flex: 1; height: 1px; background-color: var(--border-color);"></div>
                </div>
                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    <?php foreach ($dateGroup as $b): ?>
                        <?php renderBookingCard($b, $isAdmin, $currentUser); ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <div class="ui-card section-empty-filtered" style="display: none; padding: 1.5rem; text-align: center; color: var(--text-muted); margin-bottom: 2rem;">
            No matching past reservations.
        </div>
    <?php endif; ?>
</div>

<?php
/**
 * Helper function to render a single booking card
 */
function renderBookingCard(array $b, bool $isAdmin, array $currentUser): void {
    $status = $b['BookingStatus'];
    $badgeClass = 'badge-confirmed';
    if ($status === 'Checked-In') $badgeClass = 'badge-completed';
    elseif ($status === 'Completed') $badgeClass = 'badge-archived';
    elseif ($status === 'Cancelled') $badgeClass = 'badge-high';
    elseif ($status === 'No-Show')   $badgeClass = 'badge-critical';

    $isSports = ($b['FacilityCategory'] ?? '') === 'Sports';
    $catBadgeStyle = $isSports ? 'background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0;' : 'background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe;';
    $canCancel = in_array($status, ['Confirmed'], true) && ($b['BookingDate'] >= date('Y-m-d')) && (strtotime($b['BookingDate'] . ' ' . $b['StartTime']) + 900 >= time());
    $eqCount = (int)($b['EquipmentCount'] ?? 0);
    $searchBlob = strtolower(trim(($b['BookingID'] ?? '') . ' ' . ($b['FacilityName'] ?? '') . ' ' . ($b['LocationBlock'] ?? '') . ' ' . ($b['Purpose'] ?? '')));
    ?>
    <div class="ui-card booking-card-item"
         data-search="<?= htmlspecialchars($searchBlob) ?>"
         data-status="<?= htmlspecialchars($status) ?>"
         data-category="<?= htmlspecialchars($b['FacilityCategory'] ?? '') ?>"
         data-date="<?= htmlspecialchars($b['BookingDate']) ?>"
         style="border-left: 5px solid <?= $status === 'Confirmed' ? '#2563eb' : ($status === 'Checked-In' ? '#16a34a' : ($status === 'Cancelled' ? '#dc2626' : '#94a3b8')) ?>;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap;">
            <div>
                <div style="display: flex; align-items: center; gap: 0.65rem; margin-bottom: 0.4rem; flex-wrap: wrap;">
                    <span style="font-weight: 700; color: #2563eb; font-size: 1.05rem;">
                        <?= htmlspecialchars($b['BookingID']) ?>
                    </span>
                    <span style="padding: 2px 8px; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; <?= $catBadgeStyle ?>">
                        <?= htmlspecialchars($b['FacilityCategory']) ?>
                    </span>
                    <span class="badge <?= $badgeClass ?>">
                        <?= htmlspecialchars($status) ?>
                    </span>
                    <?php $bkFacStatus = (string)($b['AvailabilityStatus'] ?? 'Available'); ?>
                    <?php if (in_array($status, ['Confirmed', 'Checked-In'], true) && $bkFacStatus !== 'Available'): ?>
                        <span class="badge badge-high" style="background: #fef2f2; color: #991b1b; border: 1px solid #fecdd3;">
                            &#128274; <?= htmlspecialchars($bkFacStatus) ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($isAdmin): ?>
                        <span style="font-size: 0.8rem; color: var(--text-muted); background: #f1f5f9; padding: 2px 6px; border-radius: 4px;">
                            User: <?= htmlspecialchars($b['UserName'] ?? $b['UserID']) ?>
                        </span>
                    <?php endif; ?>
                </div>
                <h3 style="margin: 0 0 0.4rem 0; font-size: 1.15rem; font-weight: 700; color: var(--text-color);">
                    <?= htmlspecialchars($b['FacilityName']) ?>
                </h3>
                <div style="display: flex; gap: 1.25rem; font-size: 0.88rem; color: var(--text-muted); flex-wrap: wrap; margin-bottom: 0.6rem;">
                    <div>📍 <?= htmlspecialchars($b['LocationBlock']) ?></div>
                    <div>🗓️ <?= htmlspecialchars(date('D, d M Y', strtotime($b['BookingDate']))) ?></div>
                    <div>⏰ <?= htmlspecialchars(substr($b['StartTime'], 0, 5) . ' – ' . substr($b['EndTime'], 0, 5)) ?></div>
                    <div>👥 <?= (int)($b['PartySize'] ?? 1) ?> pax (Max <?= (int)$b['Capacity'] ?>)</div>
                </div>
                <div style="font-size: 0.9rem; color: var(--text-color); margin-bottom: 0.5rem;">
                    <strong>Purpose:</strong> <?= htmlspecialchars($b['Purpose']) ?>
                </div>

                <?php if ($status === 'Confirmed' && $bkFacStatus !== 'Available'): ?>
                    <div style="background: #fef2f2; border: 1px solid #fecdd3; color: #991b1b; padding: 0.45rem 0.75rem; border-radius: 6px; font-size: 0.83rem; margin-bottom: 0.5rem;">
                        <strong>&#128274; Venue Locked (<?= htmlspecialchars($bkFacStatus) ?>):</strong> QR Check-In is currently blocked until maintenance is resolved.
                    </div>
                <?php endif; ?>

                <!-- Equipment Badge -->
                <?php if ($eqCount > 0): ?>
                    <div style="display: inline-flex; align-items: center; gap: 0.4rem; background: #faf5ff; border: 1px solid #e9d5ff; color: #6b21a8; padding: 3px 10px; border-radius: 6px; font-size: 0.82rem; font-weight: 600;">
                        📦 <?= $eqCount ?> complimentary item(s) reserved
                    </div>
                <?php endif; ?>
            </div>

            <!-- Actions (2-column grid) -->
            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.5rem; align-items: stretch;">
                <a href="receipt.php?id=<?= urlencode($b['BookingID']) ?>" class="btn btn-outline-blue" style="font-size: 0.85rem; padding: 0.45rem 0.9rem; width: 100%; box-sizing: border-box; justify-content: center;">
                    View Pass / Receipt
                </a>
                
                <?php if (!$isAdmin && in_array($status, ['Confirmed', 'Checked-In'], true)): ?>
                    <a href="../equipment/borrow.php?booking_id=<?= urlencode($b['BookingID']) ?>" class="btn btn-outline-blue" style="font-size: 0.85rem; padding: 0.45rem 0.9rem; background: #faf5ff; color: #6b21a8; border-color: #d8b4fe; width: 100%; box-sizing: border-box; justify-content: center;">
                        + Equipment
                    </a>
                <?php endif; ?>

                <?php if ($status === 'Completed' && !$isAdmin): ?>
                    <?php if (!empty($b['FeedbackID'])): ?>
                        <a href="../feedback/edit.php?id=<?= urlencode($b['FeedbackID']) ?>" class="btn btn-outline-blue" style="font-size: 0.85rem; padding: 0.45rem 0.9rem; width: 100%; box-sizing: border-box; justify-content: center;">
                            &#9998; Edit Review
                        </a>
                    <?php else: ?>
                        <a href="../feedback/submit.php?booking_id=<?= urlencode($b['BookingID']) ?>" class="btn btn-primary-blue" style="font-size: 0.85rem; padding: 0.45rem 0.9rem; width: 100%; box-sizing: border-box; justify-content: center;">
                            ★ Rate Session
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($canCancel): ?>
                    <a href="reschedule.php?id=<?= urlencode($b['BookingID']) ?>" class="btn btn-outline-blue" style="font-size: 0.85rem; padding: 0.45rem 0.85rem; width: 100%; box-sizing: border-box; justify-content: center;">
                        Reschedule
                    </a>
                    <form method="POST" action="cancel.php" style="margin: 0;" onsubmit="return confirm('Are you sure you want to cancel booking <?= htmlspecialchars($b['BookingID'], ENT_QUOTES) ?>? This will release your time slot and all equipment holds.');">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($b['BookingID']) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(AuthService::getCsrfToken()) ?>">
                        <button type="submit" class="btn btn-danger-red" style="font-size: 0.85rem; padding: 0.45rem 0.85rem; width: 100%; box-sizing: border-box; justify-content: center;">
                            Cancel
                        </button>
                    </form>
                <?php endif; ?>

                <?php
                    $isCompletedWithin7Days = ($status === 'Completed') && ((time() - strtotime($b['BookingDate'] . ' ' . $b['EndTime'])) <= 7 * 86400);
                    $canReportDefect = in_array($status, ['Confirmed', 'Checked-In'], true) || $isCompletedWithin7Days;
                ?>
                <?php if ($canReportDefect): ?>
                    <a href="../maintenance/report.php?facility_id=<?= urlencode($b['FacilityID']) ?>" class="btn btn-cancel" style="font-size: 0.85rem; padding: 0.45rem 0.85rem; width: 100%; box-sizing: border-box; justify-content: center;">
                        &#128295; <?= htmlspecialchars(t('btn_report_short')) ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}
?>
<script>
function applyBookingFilters() {
    const keyword  = (document.getElementById('filterSearch')?.value || '').trim().toLowerCase();
    const status   = document.getElementById('filterStatus')?.value || 'ALL';
    const category = document.getElementById('filterCategory')?.value || 'ALL';
    const dateVal  = document.getElementById('filterDate')?.value || '';

    document.querySelectorAll('.booking-section').forEach(function(section) {
        let sectionVisible = 0;

        section.querySelectorAll('.booking-date-group').forEach(function(group) {
            let groupVisible = 0;
            group.querySelectorAll('.booking-card-item').forEach(function(card) {
                const matchSearch   = !keyword || (card.getAttribute('data-search') || '').includes(keyword) || (card.textContent || '').toLowerCase().includes(keyword);
                const matchStatus   = (status === 'ALL') || (card.getAttribute('data-status') === status);
                const matchCategory = (category === 'ALL') || (card.getAttribute('data-category') === category);
                const matchDate     = !dateVal || (card.getAttribute('data-date') === dateVal);

                const show = matchSearch && matchStatus && matchCategory && matchDate;
                card.style.display = show ? '' : 'none';
                if (show) groupVisible++;
            });

            group.style.display = groupVisible > 0 ? '' : 'none';
            sectionVisible += groupVisible;
        });

        const countEl = section.querySelector('.section-count');
        if (countEl) countEl.textContent = sectionVisible;

        const emptyEl = section.querySelector('.section-empty-filtered');
        if (emptyEl) emptyEl.style.display = sectionVisible === 0 ? '' : 'none';
    });
}

function resetBookingFilters() {
    const s = document.getElementById('filterSearch');
    const st = document.getElementById('filterStatus');
    const c = document.getElementById('filterCategory');
    const d = document.getElementById('filterDate');
    if (s) s.value = '';
    if (st) { st.value = 'ALL'; st.dispatchEvent(new Event('change')); }
    if (c) { c.value = 'ALL'; c.dispatchEvent(new Event('change')); }
    if (d) { d.value = ''; d.dispatchEvent(new Event('change')); }
    applyBookingFilters();
}
</script>
<?php
require_once __DIR__ . '/../../includes/footer.php';
