<?php
/**
 * Student / User Facility Booking Home Page
 * AMCS2194 Mini Project — UE Campus Facility Booking System
 * Student 2: Tie Sing Wee (Module 5 + Module 6 + Unique Feature: QR Check-In & Auto-Release)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
AuthService::enforceCsrf('index.php');
require_once __DIR__ . '/services/BookingService.php';
require_once __DIR__ . '/services/MaintenanceService.php';
require_once __DIR__ . '/services/FeedbackService.php';
require_once __DIR__ . '/services/FacilityService.php';

$pageTitle = 'Home — UE Campus Facility Booking System';
$activeNav = 'facilities';

$bookingService  = new BookingService();
$maintService    = new MaintenanceService();
$feedbackService = new FeedbackService();

$isLoggedIn  = AuthService::isLoggedIn();
$currentUser = AuthService::getCurrentUser();
$isAdmin     = AuthService::isAdmin();

// Technicians only view Maintenance
if (AuthService::isTechnician()) {
    header('Location: modules/maintenance/index.php');
    exit;
}

// Handle QR Check-in or Auto-Release actions
$checkInResult = null;
$autoReleaseResult = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'qr_check_in') {
        AuthService::requireLogin('index.php#my-reservations');
        $bId = trim((string)($_POST['booking_id'] ?? ''));
        $checkInResult = $bookingService->processQrCheckIn($bId, $currentUser['UserID'], $isAdmin);
        if ($checkInResult['success']) {
            AuthService::setFlash('success', $checkInResult['message']);
        } else {
            AuthService::setFlash('danger', $checkInResult['message']);
        }
        header('Location: index.php#my-reservations');
        exit;
    }

    if ($action === 'run_auto_release') {
        AuthService::requireLogin('index.php#no-show-engine');
        $autoReleaseResult = $bookingService->runNoShowAutoRelease();
        AuthService::setFlash('info', $autoReleaseResult['message']);
        header('Location: index.php#no-show-engine');
        exit;
    }

    if ($action === 'seed_overdue_demo' || $action === 'seed_2_overdue' || $action === 'seed_3_overdue') {
        AuthService::requireLogin('index.php#no-show-engine');
        $count = $action === 'seed_3_overdue' ? 3 : ($action === 'seed_2_overdue' ? 2 : 1);
        if ($isAdmin) {
            AuthService::setFlash('danger', 'Administrators do not have personal demo bookings.');
            header('Location: index.php#no-show-engine');
            exit;
        }
        $bookingService->seedOverdueDemoBookings($count, $currentUser['UserID']);
        AuthService::setFlash('info', "Seeded {$count} unclaimed overdue booking(s) (scheduled 25 mins ago). Click 'Run Auto-Release Engine Now' to test no-show cancellation.");
        header('Location: index.php#no-show-engine');
        exit;
    }

    if ($action === 'clear_penalty') {
        AuthService::requireLogin('index.php');
        if (!$isAdmin) {
            AuthService::setFlash('danger', 'Only administrators can reset booking penalties.');
            header('Location: index.php');
            exit;
        }
        $penaltyTarget = trim((string)($_POST['user_id'] ?? ''));
        if ($penaltyTarget === '') {
            $penaltyTarget = $currentUser['UserID'];
        }
        $bookingService->clearUserPenalty($penaltyTarget);
        AuthService::setFlash('info', 'Booking penalty cleared for ' . $penaltyTarget . '.');
        header('Location: modules/booking/index.php?user_id=' . urlencode($penaltyTarget));
        exit;
        AuthService::setFlash('info', 'Booking penalty cleared for testing.');
        header('Location: index.php');
        exit;
    }

    if ($action === 'quick_book') {
        AuthService::requireLogin('index.php#facility-directory');
        if ($isAdmin) {
            AuthService::setFlash('danger', 'Administrators manage facilities and do not make bookings.');
            header('Location: index.php#facility-directory');
            exit;
        }
        $facId = trim((string)($_POST['facility_id'] ?? ''));
        $bDate = trim((string)($_POST['booking_date'] ?? date('Y-m-d')));
        $sTime = trim((string)($_POST['start_time'] ?? date('H:i'))) . ':00';
        $eTime = trim((string)($_POST['end_time'] ?? date('H:i', strtotime('+2 hours')))) . ':00';
        $purp  = trim((string)($_POST['purpose'] ?? 'Campus Facility Session'));

        $res = $bookingService->createQuickBooking($currentUser['UserID'], $facId, $bDate, $sTime, $eTime, $purp);
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: index.php#my-reservations');
        exit;
    }

    if ($action === 'toggle_facility_status' && $isAdmin) {
        $facId = trim((string)($_POST['facility_id'] ?? ''));
        $res = $bookingService->toggleFacilityAvailability($facId);
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: index.php#facility-directory');
        exit;
    }

    if ($action === 'create_facility' && $isAdmin) {
        $facName  = (string)($_POST['facility_name'] ?? '');
        $facCat   = (string)($_POST['category'] ?? 'Academic');
        $facBlock = (string)($_POST['location_block'] ?? '');
        $facCap   = (int)($_POST['capacity'] ?? 1);
        $res = (new FacilityService())->addFacility([
            'FacilityName'       => trim($facName),
            'Category'           => $facCat,
            'LocationBlock'      => trim($facBlock),
            'Capacity'           => $facCap,
            'HasAircond'         => '1',
            'OperatingHours'     => '08:00 - 21:00',
            'AvailabilityStatus' => 'Available',
        ]);
        if (!$res['success'] && !empty($res['errors'])) {
            $res['message'] = implode(' ', $res['errors']);
        }
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: index.php#facility-directory');
        exit;
    }

    if ($action === 'delete_facility' && $isAdmin) {
        $facId = trim((string)($_POST['facility_id'] ?? ''));
        $res = (new FacilityService())->deleteFacility($facId);
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: index.php#facility-directory');
        exit;
    }
}

// Load all facilities for instant client-side filtering & live search
$userBookings  = $isLoggedIn ? $bookingService->getUserBookings($currentUser['UserID']) : [];
$facilities    = $bookingService->getAllFacilitiesWithStats('ALL', '');
$penaltyStatus = $isLoggedIn ? $bookingService->getUserPenaltyStatus($currentUser['UserID']) : ['is_banned' => false, 'no_show_count' => 0, 'ban_until' => null];

require_once __DIR__ . '/includes/header.php';
?>

<!-- Hero Section: Campus Facility Booking Portal -->
<div class="ui-card hero-banner-card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1.5rem;">
        <div style="max-width: 720px;">
            <div style="display: inline-block; background: #ffffff; color: #2563eb; border: 1px solid #bfdbfe; font-weight: 700; font-size: 0.8rem; padding: 0.25rem 0.75rem; border-radius: 9999px; margin-bottom: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px;">
                <?= htmlspecialchars(t('hero_badge')) ?>
            </div>
            <h1 style="font-size: 2.2rem; font-weight: 800; color: #0f172a; letter-spacing: -0.5px; margin-bottom: 0.6rem;">
                <?= htmlspecialchars(t('hero_title')) ?>
            </h1>
            <p style="color: #334155; font-size: 1rem; line-height: 1.6; margin: 0 0 1.25rem 0;">
                <?= htmlspecialchars(t('hero_subtitle')) ?>
            </p>
            <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                <a href="#facility-directory" class="btn btn-primary-blue" style="font-weight: 700; padding: 0.7rem 1.4rem;">
                    <?= htmlspecialchars(t('btn_browse_facilities')) ?>
                </a>
                <a href="#my-reservations" class="btn btn-outline-blue" style="font-weight: 600; padding: 0.7rem 1.2rem; font-size: 0.9rem;">
                    <?= htmlspecialchars(t('btn_my_reservations')) ?>
                </a>
            </div>
        </div>

        <!-- Quick Portal Navigation Tile -->
        <div class="hero-quick-actions">
            <div style="font-size: 0.8rem; color: #64748b; text-transform: uppercase; font-weight: 700; margin-bottom: 0.6rem;"><?= htmlspecialchars(t('quick_actions')) ?></div>
            <div style="display: flex; flex-direction: column; gap: 0.55rem;">
                <?php if ($isAdmin): ?>
                    <a href="modules/maintenance/index.php" class="btn btn-primary-blue" style="font-size: 0.88rem; text-align: left; padding: 0.55rem 0.9rem;">
                        <?= htmlspecialchars(t('srv_ticket_log')) ?> &rarr;
                    </a>
                    <a href="modules/feedback/edit.php" class="btn btn-outline-blue" style="font-size: 0.88rem; text-align: left; padding: 0.55rem 0.9rem;">
                        <?= htmlspecialchars(t('btn_admin_mod')) ?>
                    </a>
                    <a href="modules/maintenance/report.php" class="btn btn-cancel" style="font-size: 0.85rem; text-align: left; padding: 0.5rem 0.9rem;">
                        <?= htmlspecialchars(t('btn_report_defect')) ?>
                    </a>
                <?php elseif ($isLoggedIn): ?>
                    <a href="modules/maintenance/report.php" class="btn btn-primary-blue" style="font-size: 0.88rem; text-align: left; padding: 0.55rem 0.9rem;">
                        <?= htmlspecialchars(t('btn_report_defect')) ?>
                    </a>
                    <a href="modules/feedback/completed.php" class="btn btn-outline-blue" style="font-size: 0.88rem; text-align: left; padding: 0.55rem 0.9rem;">
                        <?= htmlspecialchars(t('btn_rate_completed')) ?>
                    </a>
                <?php else: ?>
                    <a href="modules/user/login.php" class="btn btn-primary-blue" style="font-size: 0.88rem; text-align: left; padding: 0.55rem 0.9rem;">
                        Sign In / Register to Book &rarr;
                    </a>
                <?php endif; ?>
                <a href="modules/feedback/index.php" class="btn btn-cancel" style="font-size: 0.85rem; text-align: left; padding: 0.5rem 0.9rem;">
                    <?= htmlspecialchars(t('btn_view_reviews')) ?>
                </a>
            </div>
        </div>
    </div>
</div>

<?php if (!$isAdmin): ?>
<!-- ======================================================== -->
<!-- SECTION 1: MY ACTIVE RESERVATIONS & DYNAMIC QR CHECK-IN  -->
<!-- ======================================================== -->
<div id="my-reservations" style="margin-bottom: 2.5rem;">
    <div class="page-header-row" style="margin-bottom: 1rem;">
        <div>
            <h2 style="font-size: 1.4rem; font-weight: 800; color: var(--text-heading); margin-bottom: 0.2rem;">
                <?= htmlspecialchars(t('sec_reservations')) ?>
            </h2>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0;">
                <?= htmlspecialchars(t('sec_reservations_sub')) ?>
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
            <?php
                $strikes = (int)$penaltyStatus['no_show_count'];
                $strikeClass = $strikes >= 3 ? 'strike-red' : ($strikes === 2 ? 'strike-amber' : ($strikes === 1 ? 'strike-yellow' : ''));
                $strikeTooltip = 'Each no-show strike is independent and expires 3 days after occurrence.';
                if (!empty($penaltyStatus['active_strikes'])) {
                    $expiryNotes = array_map(
                        static fn(array $s): string => ($s['BookingID'] ?? '') . ' expires ' . date('d M, H:i', strtotime((string)$s['expires_at'])),
                        $penaltyStatus['active_strikes']
                    );
                    $strikeTooltip .= ' Active: ' . implode(' | ', $expiryNotes);
                }
            ?>
            <span class="user-pill-chip <?= $strikeClass ?>" title="<?= htmlspecialchars($strikeTooltip) ?>">
                <?= htmlspecialchars(t('strikes_label')) ?> <?= $strikes ?> / 3
            </span>
            <span class="user-pill-chip">
                <?= htmlspecialchars($currentUser['FullName'] ?? 'Student') ?> (<?= htmlspecialchars($currentUser['UserID']) ?>)
            </span>
        </div>
    </div>

    <?php if (!$isLoggedIn): ?>
        <div class="ui-card" style="text-align: center; padding: 2.25rem;">
            <p style="color: var(--text-body); font-size: 0.98rem; margin-bottom: 1rem;">
                Sign in or create a campus account to view your reservations, check in with QR codes, or book a facility.
            </p>
            <div style="display: flex; justify-content: center; gap: 0.75rem; flex-wrap: wrap;">
                <a href="modules/user/login.php" class="btn btn-outline-blue">Sign In to Existing Account</a>
                <a href="modules/user/register.php" class="btn btn-primary-blue">Register New Account</a>
            </div>
        </div>
    <?php elseif (empty($userBookings)): ?>
        <div class="ui-card" style="text-align: center; padding: 2.5rem;">
            <p style="color: var(--text-muted); font-size: 0.95rem; margin-bottom: 1rem;"><?= htmlspecialchars(t('no_bookings_msg')) ?></p>
            <a href="#facility-directory" class="btn btn-primary-blue"><?= htmlspecialchars(t('btn_book_now')) ?></a>
        </div>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 1.25rem;">
            <?php foreach ($userBookings as $b): 
                $status = $b['BookingStatus'];
                $statusBadgeClass = match($status) {
                    'Confirmed'   => 'pill-high',
                    'Checked-In'  => 'pill-low',
                    'Completed'   => 'pill-completed',
                    'No-Show'     => 'pill-critical',
                    default       => 'pill-medium'
                };
                $statusLabel = match($status) {
                    'Confirmed'   => t('status_confirmed'),
                    'Checked-In'  => t('status_checked_in'),
                    'Completed'   => t('status_completed'),
                    'No-Show'     => t('status_no_show'),
                    default       => $status
                };
                $isToday = ($b['BookingDate'] === date('Y-m-d'));
            ?>
                <div class="ui-card" style="margin: 0; padding: 1.35rem; display: flex; flex-direction: column; justify-content: space-between; border-left: 4px solid <?= $status === 'Checked-In' ? '#10b981' : ($status === 'Confirmed' ? '#2563eb' : '#94a3b8') ?>;">
                    <div>
                        <!-- Header with Status -->
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.6rem;">
                            <div>
                                <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--text-heading); margin: 0;">
                                    <?= htmlspecialchars($b['FacilityName']) ?>
                                </h3>
                            </div>
                            <span class="pill-badge <?= $statusBadgeClass ?>" style="font-size: 0.8rem; padding: 0.25rem 0.65rem;">
                                <?= htmlspecialchars($statusLabel) ?>
                            </span>
                        </div>

                        <!-- Venue Details -->
                        <div style="font-size: 0.88rem; color: var(--text-body); margin-bottom: 0.85rem; line-height: 1.5;">
                            <div>&#128205; <strong><?= htmlspecialchars(t('lbl_location')) ?></strong> <?= htmlspecialchars($b['LocationBlock']) ?></div>
                            <div>&#128197; <strong><?= htmlspecialchars(t('lbl_date')) ?></strong> <?= htmlspecialchars(date('D, d M Y', strtotime($b['BookingDate']))) ?> <?= $isToday ? '<strong style="color: #3b82f6;">' . htmlspecialchars(t('lbl_today')) . '</strong>' : '' ?></div>
                            <div>&#128337; <strong><?= htmlspecialchars(t('lbl_time')) ?></strong> <?= htmlspecialchars(substr($b['StartTime'], 0, 5)) ?> &ndash; <?= htmlspecialchars(substr($b['EndTime'], 0, 5)) ?></div>
                        </div>

                        <!-- Check-In Status Information -->
                        <?php if ($status === 'Checked-In' && !empty($b['CheckInTime'])): ?>
                            <div style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 6px; padding: 0.5rem 0.75rem; margin-bottom: 0.85rem; font-size: 0.82rem; color: #065f46;">
                                <strong>&#10003; <?= htmlspecialchars(t('msg_checked_in_at')) ?></strong> <?= htmlspecialchars(date('d M Y, H:i', strtotime($b['CheckInTime']))) ?>
                            </div>
                        <?php elseif ($status === 'No-Show'): ?>
                            <div style="background-color: #fef2f2; border: 1px solid #fecdd3; border-radius: 6px; padding: 0.5rem 0.75rem; margin-bottom: 0.85rem; font-size: 0.82rem; color: #991b1b;">
                                <strong>&#9888;</strong> <?= htmlspecialchars(t('msg_expired_noshow')) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Action Bar -->
                    <div style="display: flex; gap: 0.5rem; align-items: center; border-top: 1px solid var(--border-color); padding-top: 0.85rem; margin-top: 0.5rem;">
                        <?php if ($status === 'Confirmed'): ?>
                            <button type="button" 
                                    class="btn btn-primary-blue" 
                                    onclick="openQrModal(<?= js_attr($b['BookingID']) ?>, <?= js_attr($b['FacilityName']) ?>, <?= js_attr($b['BookingDate']) ?>, <?= js_attr(substr($b['StartTime'], 0, 5) . ' - ' . substr($b['EndTime'], 0, 5)) ?>)" 
                                    style="flex: 1; padding: 0.55rem; font-size: 0.85rem; font-weight: 700; display: inline-flex; justify-content: center; align-items: center; gap: 0.4rem;">
                                &#128241; <?= htmlspecialchars(t('btn_qr_checkin')) ?>
                            </button>
                        <?php elseif ($status === 'Checked-In'): ?>
                            <button type="button" 
                                    class="btn btn-cancel" 
                                    onclick="openQrModal(<?= js_attr($b['BookingID']) ?>, <?= js_attr($b['FacilityName']) ?>, <?= js_attr($b['BookingDate']) ?>, <?= js_attr(substr($b['StartTime'], 0, 5) . ' - ' . substr($b['EndTime'], 0, 5)) ?>, true)" 
                                    style="flex: 1; padding: 0.55rem; font-size: 0.85rem;">
                                <?= htmlspecialchars(t('btn_view_qr')) ?>
                            </button>
                        <?php elseif ($status === 'Completed'): ?>
                            <a href="modules/feedback/submit.php?booking_id=<?= urlencode($b['BookingID']) ?>" class="btn btn-outline-blue" style="flex: 1; padding: 0.55rem; font-size: 0.85rem; text-align: center;">
                                &#9997; <?= htmlspecialchars(t('btn_rate_review')) ?>
                            </a>
                        <?php endif; ?>

                        <a href="modules/maintenance/report.php?facility_id=<?= urlencode($b['FacilityID']) ?>" class="btn btn-cancel" style="padding: 0.55rem 0.75rem; font-size: 0.82rem;">
                            <?= htmlspecialchars(t('btn_report_short')) ?>
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- ======================================================== -->
<!-- UNIQUE FEATURE: 15-MINUTE NO-SHOW AUTO-RELEASE DEMO      -->
<!-- ======================================================== -->
<div id="no-show-engine" class="ui-card auto-release-card">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem;">
        <div style="max-width: 750px;">
            <div class="auto-release-badge">
                <?= htmlspecialchars(t('uf_badge')) ?>
            </div>
            <h3 class="auto-release-title">
                <?= htmlspecialchars(t('uf_title')) ?>
            </h3>
            <p class="auto-release-desc">
                <?= htmlspecialchars(t('uf_desc')) ?>
            </p>
        </div>

        <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
            <form method="POST" action="index.php" style="margin: 0;">
                <input type="hidden" name="action" value="seed_overdue_demo">
                <button type="submit" class="btn btn-cancel" style="font-size: 0.82rem; padding: 0.55rem 0.9rem;">
                    <?= htmlspecialchars(t('btn_seed_overdue')) ?>
                </button>
            </form>

            <form method="POST" action="index.php" style="margin: 0;">
                <input type="hidden" name="action" value="seed_2_overdue">
                <button type="submit" class="btn btn-cancel" style="font-size: 0.82rem; padding: 0.55rem 0.9rem;">
                    <?= htmlspecialchars(t('btn_seed_2_overdue')) ?>
                </button>
            </form>

            <form method="POST" action="index.php" style="margin: 0;">
                <input type="hidden" name="action" value="seed_3_overdue">
                <button type="submit" class="btn btn-cancel" style="font-size: 0.82rem; padding: 0.55rem 0.9rem;">
                    <?= htmlspecialchars(t('btn_seed_3_overdue')) ?>
                </button>
            </form>

            <form method="POST" action="index.php" style="margin: 0;">
                <input type="hidden" name="action" value="run_auto_release">
                <button type="submit" class="btn btn-primary-blue" style="background-color: #7e22ce; border-color: #6b21a8; font-size: 0.82rem; padding: 0.55rem 1.1rem; font-weight: 700;">
                    <?= htmlspecialchars(t('btn_run_autorelease')) ?>
                </button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ======================================================== -->
<!-- SECTION 2: ADMIN SHORTCUTS OR CAMPUS FACILITY DIRECTORY  -->
<!-- ======================================================== -->
<?php if ($isAdmin): ?>
<div id="facility-directory" style="margin-bottom: 2.5rem;">
    <div class="page-header-row" style="margin-bottom: 1.25rem;">
        <div>
            <h2 style="font-size: 1.4rem; font-weight: 800; color: var(--text-heading); margin-bottom: 0.2rem;">
                Admin Management Shortcuts
            </h2>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0;">
                Jump directly to any campus administration module.
            </p>
        </div>
        <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
            <a href="modules/facility/manage.php?mode=create" class="btn btn-primary-blue" style="padding: 0.45rem 0.95rem; font-size: 0.85rem; font-weight: 600;">
                + Add Facility
            </a>
        </div>
    </div>

    <?php
        $adminShortcuts = [
            [
                'icon'  => '&#127970;',
                'title' => 'Facilities',
                'desc'  => 'Add, edit, or delete campus venues, operating hours, descriptions, and rules.',
                'href'  => 'modules/facility/index.php',
                'cta'   => 'Manage Facilities',
            ],
            [
                'icon'  => '&#128506;',
                'title' => 'Campus Floor Plan',
                'desc'  => 'Inspect live room availability and organize facilities across building zones.',
                'href'  => 'modules/facility/floor_plan.php',
                'cta'   => 'Open Floor Plan',
            ],
            [
                'icon'  => '&#128101;',
                'title' => 'User Accounts',
                'desc'  => 'Manage campus users, inspect their bookings, and create assisted reservations.',
                'href'  => 'modules/user/index.php',
                'cta'   => 'Manage Users',
            ],
            [
                'icon'  => '&#128295;',
                'title' => 'Maintenance & Defects',
                'desc'  => 'Review reported defects, approve emergency venue lockdowns, and track repairs.',
                'href'  => 'modules/maintenance/index.php',
                'cta'   => 'Open Maintenance',
            ],
            [
                'icon'  => '&#127890;',
                'title' => 'Equipment Inventory',
                'desc'  => 'Monitor borrowed sports gear and AV equipment, stock levels, and returns.',
                'href'  => 'modules/equipment/index.php',
                'cta'   => 'View Equipment',
            ],
            [
                'icon'  => '&#11088;',
                'title' => 'Feedback & Reviews',
                'desc'  => 'View verified facility ratings and post official administrator responses.',
                'href'  => 'modules/feedback/index.php',
                'cta'   => 'View Feedback',
            ],
        ];
    ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 1.25rem;">
        <?php foreach ($adminShortcuts as $sc): ?>
            <div class="ui-card" style="margin: 0; padding: 1.45rem; display: flex; flex-direction: column; justify-content: space-between; border-radius: 12px;">
                <div>
                    <div style="font-size: 1.7rem; margin-bottom: 0.55rem;"><?= $sc['icon'] ?></div>
                    <h3 style="font-size: 1.12rem; font-weight: 800; color: var(--text-heading); margin: 0 0 0.35rem 0;">
                        <?= htmlspecialchars($sc['title']) ?>
                    </h3>
                    <p style="font-size: 0.86rem; color: var(--text-muted); margin: 0 0 1.2rem 0; line-height: 1.55;">
                        <?= htmlspecialchars($sc['desc']) ?>
                    </p>
                </div>
                <div>
                    <a href="<?= htmlspecialchars($sc['href']) ?>" class="btn btn-primary-blue" style="width: 100%; padding: 0.55rem 0.9rem; font-size: 0.86rem; font-weight: 600; box-sizing: border-box;">
                        <?= htmlspecialchars($sc['cta']) ?> &rarr;
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php else: ?>
<div id="facility-directory" style="margin-bottom: 2.5rem;">
    <div class="page-header-row" style="margin-bottom: 1.25rem;">
        <div>
            <h2 style="font-size: 1.4rem; font-weight: 800; color: var(--text-heading); margin-bottom: 0.2rem;">
                <?= htmlspecialchars(t('sec_facilities')) ?>
            </h2>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0;">
                <?= htmlspecialchars(t('sec_facilities_sub')) ?>
            </p>
        </div>

        <!-- Single Category Toggle & Real-Time Search Controls -->
        <div style="display: flex; gap: 0.6rem; align-items: center; flex-wrap: wrap;">
            <input type="text"
                   id="facilitySearchInput"
                   class="form-control"
                   placeholder="<?= htmlspecialchars(t('search_facility_ph')) ?>"
                   style="width: 240px; padding: 0.45rem 0.85rem; font-size: 0.85rem;"
                   autocomplete="off">

            <button type="button"
                    id="categoryToggleBtn"
                    onclick="cycleFacilityCategory()"
                    class="btn btn-outline-blue"
                    style="font-size: 0.84rem; padding: 0.48rem 1rem; white-space: nowrap; min-width: 155px;">
                &#127970; <?= htmlspecialchars(t('filter_all')) ?>
            </button>

            <?php if ($isAdmin): ?>
                <button type="button"
                        onclick="openAddFacilityModal()"
                        class="btn btn-primary-blue"
                        style="font-size: 0.84rem; padding: 0.48rem 1rem; white-space: nowrap;">
                    + Add Facility
                </button>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($penaltyStatus['is_banned']): ?>
        <div style="background-color: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 10px; padding: 1rem 1.25rem; margin-bottom: 1.25rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <div style="color: #991b1b; font-weight: 800; font-size: 0.96rem; margin-bottom: 0.2rem;">
                    &#9940; <?= htmlspecialchars(t('ban_title')) ?>
                </div>
                <div style="color: #7f1d1d; font-size: 0.88rem;">
                    <?= htmlspecialchars(t('ban_desc')) ?>
                    <strong><?= htmlspecialchars(date('d M Y, H:i', strtotime($penaltyStatus['ban_until']))) ?></strong>
                    &bull; <span class="penalty-countdown" data-ban-until="<?= htmlspecialchars(date('c', strtotime($penaltyStatus['ban_until']))) ?>" style="font-weight: 800; color: #b91c1c;"></span>
                </div>
            </div>
            <form method="POST" action="index.php#facility-directory" style="margin: 0;<?= $isAdmin ? '' : ' display: none;' ?>">
                <input type="hidden" name="action" value="clear_penalty">
                <button type="submit" class="btn btn-cancel" style="font-size: 0.8rem; padding: 0.45rem 0.85rem;">
                    <?= htmlspecialchars(t('btn_clear_penalty')) ?>
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- Facility Cards Grid -->
    <div id="facilityCardsGrid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 1.5rem;">
        <?php
        $cardsToRender = [];
        if ($isAdmin) {
            foreach ($facilities as $f) {
                $cardsToRender[] = [
                    'is_group'      => false,
                    'display_name'  => $f['FacilityName'],
                    'group_param'   => $f['FacilityName'],
                    'facility_id'   => $f['FacilityID'],
                    'category'      => $f['Category'],
                    'location'      => $f['LocationBlock'],
                    'capacity'      => (int)$f['Capacity'],
                    'avail_count'   => $f['AvailabilityStatus'] === 'Available' ? 1 : 0,
                    'total_count'   => 1,
                    'maint_names'   => $f['AvailabilityStatus'] !== 'Available' ? [$f['FacilityName']] : [],
                    'avg_score'     => $f['AvgScore'] ? rtrim(rtrim(number_format((float)$f['AvgScore'], 2, '.', ''), '0'), '.') : 'New',
                    'reviews_count' => (int)$f['ReviewCount'],
                ];
            }
        } else {
            // Group facilities with matching base name (e.g., Badminton Court 1 & 2 -> Badminton Court)
            $grouped = [];
            foreach ($facilities as $f) {
                $stripped = trim((string)preg_replace('/\s+\d+$/', '', $f['FacilityName']));
                $key = strtolower($stripped) . '|' . strtolower($f['Category']);
                $grouped[$key][] = $f;
            }
            foreach ($grouped as $items) {
                $first = $items[0];
                $count = count($items);
                $baseName = $count > 1 ? trim((string)preg_replace('/\s+\d+$/', '', $first['FacilityName'])) : $first['FacilityName'];
                $availCount = 0;
                $maintNames = [];
                $revTotal = 0;
                $weightedSum = 0.0;
                foreach ($items as $it) {
                    if ($it['AvailabilityStatus'] === 'Available') {
                        $availCount++;
                    } else {
                        $maintNames[] = $it['FacilityName'];
                    }
                    $rc = (int)$it['ReviewCount'];
                    if ($rc > 0 && $it['AvgScore'] !== null) {
                        $revTotal += $rc;
                        $weightedSum += ((float)$it['AvgScore']) * $rc;
                    }
                }
                $cardsToRender[] = [
                    'is_group'      => $count > 1,
                    'display_name'  => $baseName,
                    'group_param'   => $baseName,
                    'facility_id'   => $first['FacilityID'],
                    'category'      => $first['Category'],
                    'location'      => $first['LocationBlock'],
                    'capacity'      => (int)$first['Capacity'],
                    'avail_count'   => $availCount,
                    'total_count'   => $count,
                    'maint_names'   => $maintNames,
                    'avg_score'     => $revTotal > 0 ? rtrim(rtrim(number_format($weightedSum / $revTotal, 2, '.', ''), '0'), '.') : 'New',
                    'reviews_count' => $revTotal,
                ];
            }
        }

        foreach ($cardsToRender as $card):
            $isAvailable = $card['avail_count'] > 0;
        ?>
            <div class="ui-card facility-card"
                 data-category="<?= htmlspecialchars($card['category']) ?>"
                 data-name="<?= htmlspecialchars(strtolower($card['display_name'])) ?>"
                 data-block="<?= htmlspecialchars(strtolower($card['location'])) ?>"
                 style="margin: 0; padding: 1.5rem; display: flex; flex-direction: column; justify-content: space-between; border-radius: 10px;">
                <div>
                    <!-- Top Category & Status Badge -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                        <span style="font-size: 0.78rem; font-weight: 700; color: #2563eb; background: #eff6ff; padding: 0.2rem 0.6rem; border-radius: 4px;">
                            <?= htmlspecialchars($card['category']) ?>
                        </span>

                        <?php if ($isAvailable): ?>
                            <span class="pill-badge pill-low" style="font-size: 0.78rem;">
                                &#10003; <?= $card['total_count'] > 1 ? "{$card['avail_count']} / {$card['total_count']} " . htmlspecialchars(t('status_available')) : htmlspecialchars(t('status_available')) ?>
                            </span>
                        <?php else: ?>
                            <span class="pill-badge pill-critical" style="font-size: 0.78rem;">
                                &#9888; <?= htmlspecialchars(t('status_maintenance')) ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Facility Name & Location -->
                    <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--text-heading); margin: 0 0 0.35rem 0;">
                        <?= htmlspecialchars($card['display_name']) ?>
                    </h3>
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                        <?php if ($card['is_group']): ?>
                            <?= $card['total_count'] ?> <?= $card['category'] === 'Sports' ? 'Courts' : 'Rooms' ?> &bull; <?= htmlspecialchars($card['location']) ?>
                        <?php else: ?>
                            <?= htmlspecialchars($card['facility_id']) ?> &bull; <?= htmlspecialchars($card['location']) ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($card['is_group'] && !empty($card['maint_names']) && $isAvailable): ?>
                        <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; border-radius: 10px; padding: 0.4rem 0.65rem; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.75rem;">
                            &#9888; <?= htmlspecialchars(t('status_maintenance')) ?>: <?= htmlspecialchars(implode(', ', $card['maint_names'])) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Details: Capacity & Reviews -->
                    <div style="display: flex; gap: 1rem; align-items: center; font-size: 0.85rem; color: var(--text-body); margin-bottom: 1.25rem; border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); padding: 0.6rem 0;">
                        <div>
                            <strong><?= htmlspecialchars(t('lbl_capacity')) ?></strong> <?= htmlspecialchars((string)$card['capacity']) ?> <?= htmlspecialchars(t('lbl_pax')) ?>
                        </div>
                        <div>&bull;</div>
                        <div>
                            <span style="color: #d97706; font-weight: 700;">★ <?= $card['avg_score'] ?></span>
                            <span style="color: var(--text-muted); font-size: 0.8rem;">(<?= $card['reviews_count'] ?> <?= htmlspecialchars(t('lbl_reviews_count')) ?>)</span>
                        </div>
                    </div>
                </div>

                <!-- Action Controls -->
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <?php if ($isAdmin): ?>
                        <form method="POST" action="index.php#facility-directory" style="flex: 1; margin: 0;">
                            <input type="hidden" name="action" value="toggle_facility_status">
                            <input type="hidden" name="facility_id" value="<?= htmlspecialchars($card['facility_id']) ?>">
                            <button type="submit" class="btn <?= $isAvailable ? 'btn-outline-blue' : 'btn-primary-blue' ?>" style="width: 100%; padding: 0.5rem 0.75rem; font-size: 0.82rem; font-weight: 600;">
                                <?= $isAvailable ? 'Set Maintenance' : 'Mark Available' ?>
                            </button>
                        </form>
                    <?php elseif ($penaltyStatus['is_banned']): ?>
                        <button type="button" disabled class="btn btn-cancel" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.82rem; cursor: not-allowed; opacity: 0.7; color: #dc2626;">
                            &#9940; <?= htmlspecialchars(t('ban_btn_disabled')) ?>
                        </button>
                    <?php elseif ($isAvailable): ?>
                        <?php if ($isLoggedIn): ?>
                            <a href="facility_details.php?group=<?= urlencode($card['group_param']) ?>" class="btn btn-primary-blue" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; font-weight: 600;">
                                <?= htmlspecialchars(t('btn_quick_book')) ?>
                            </a>
                        <?php else: ?>
                            <a href="modules/user/login.php?redirect=<?= urlencode('facility_details.php?group=' . $card['group_param']) ?>" class="btn btn-primary-blue" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; font-weight: 600; text-align: center;">
                                <?= htmlspecialchars(t('btn_quick_book')) ?>
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <button type="button" disabled class="btn btn-cancel" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; cursor: not-allowed; opacity: 0.6;">
                            <?= htmlspecialchars(t('btn_locked_maint')) ?>
                        </button>
                    <?php endif; ?>

                    <a href="modules/feedback/index.php?facility_id=<?= urlencode($card['facility_id']) ?>" class="btn btn-cancel" style="padding: 0.5rem 0.75rem; font-size: 0.85rem;">
                        <?= htmlspecialchars(t('btn_reviews')) ?>
                    </a>
                    <a href="modules/maintenance/report.php?facility_id=<?= urlencode($card['facility_id']) ?>" class="btn btn-cancel" style="padding: 0.5rem 0.75rem; font-size: 0.85rem;">
                        <?= htmlspecialchars(t('btn_report')) ?>
                    </a>
                    <?php if ($isAdmin): ?>
                        <form method="POST" action="index.php#facility-directory" onsubmit="return confirm(<?= js_attr('Delete facility ' . $card['display_name'] . '?') ?>);" style="margin: 0;">
                            <input type="hidden" name="action" value="delete_facility">
                            <input type="hidden" name="facility_id" value="<?= htmlspecialchars($card['facility_id']) ?>">
                            <button type="submit" class="btn btn-danger-red" style="padding: 0.5rem 0.75rem; font-size: 0.82rem;">
                                Delete
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="noFacilitiesMatchMsg" class="ui-card" style="display: none; text-align: center; padding: 2rem; color: var(--text-muted); margin-top: 1rem;">
        No facilities match your search or category filter.
    </div>
</div>
<?php endif; ?>

<!-- ======================================================== -->
<!-- SECTION 3: QUICK SERVICES TILES                          -->
<!-- ======================================================== -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; margin-top: 1rem;">
    <!-- Service 1: Report Defect -->
    <div class="ui-card" style="padding: 1.5rem; margin: 0; display: flex; flex-direction: column; justify-content: space-between;">
        <div>
            <div style="font-size: 1.75rem; margin-bottom: 0.5rem;">&#128295;</div>
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--text-heading); margin-bottom: 0.4rem;">
                <?= htmlspecialchars(t('srv_defect_title')) ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); line-height: 1.5; margin: 0 0 1rem 0;">
                <?= htmlspecialchars(t('srv_defect_desc')) ?>
            </p>
        </div>
        <a href="modules/maintenance/report.php" class="btn btn-primary-blue" style="font-size: 0.85rem; text-align: center;">
            <?= htmlspecialchars(t('srv_defect_btn')) ?>
        </a>
    </div>

    <!-- Service 2: Rate Session (or View Reviews for Guests) -->
    <div class="ui-card" style="padding: 1.5rem; margin: 0; display: flex; flex-direction: column; justify-content: space-between;">
        <div>
            <div style="font-size: 1.75rem; margin-bottom: 0.5rem;">&#11088;</div>
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--text-heading); margin-bottom: 0.4rem;">
                <?= $isLoggedIn ? htmlspecialchars(t('srv_rate_title')) : htmlspecialchars(t('btn_view_reviews')) ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); line-height: 1.5; margin: 0 0 1rem 0;">
                <?= $isLoggedIn ? htmlspecialchars(t('srv_rate_desc')) : 'Browse verified student ratings and facility reviews before making a booking. Sign in to submit your own review.' ?>
            </p>
        </div>
        <?php if ($isLoggedIn): ?>
            <a href="modules/feedback/completed.php" class="btn btn-primary-blue" style="font-size: 0.85rem; text-align: center;">
                <?= htmlspecialchars(t('srv_rate_btn')) ?>
            </a>
        <?php else: ?>
            <a href="modules/feedback/index.php" class="btn btn-outline-blue" style="font-size: 0.85rem; text-align: center;">
                View Facility Reviews &rarr;
            </a>
        <?php endif; ?>
    </div>

    <?php if ($isAdmin): ?>
    <!-- Service 3: Maintenance & Moderation Hub (Admin Only) -->
    <div class="ui-card" style="padding: 1.5rem; margin: 0; display: flex; flex-direction: column; justify-content: space-between;">
        <div>
            <div style="font-size: 1.75rem; margin-bottom: 0.5rem;">&#128203;</div>
            <h3 style="font-size: 1.1rem; font-weight: 700; color: var(--text-heading); margin-bottom: 0.4rem;">
                <?= htmlspecialchars(t('srv_logs_title')) ?>
            </h3>
            <p style="font-size: 0.88rem; color: var(--text-muted); line-height: 1.5; margin: 0 0 1rem 0;">
                <?= htmlspecialchars(t('srv_logs_desc')) ?>
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <a href="modules/maintenance/index.php" class="btn btn-cancel" style="flex: 1; font-size: 0.85rem; text-align: center;">
                <?= htmlspecialchars(t('srv_ticket_log')) ?>
            </a>
            <a href="modules/feedback/index.php" class="btn btn-cancel" style="flex: 1; font-size: 0.85rem; text-align: center;">
                <?= htmlspecialchars(t('srv_all_reviews')) ?>
            </a>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<!-- ======================================================== -->
<!-- ADMIN: ADD NEW FACILITY MODAL                            -->
<!-- ======================================================== -->
<div id="addFacilityModalOverlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 1rem;">
    <div style="background: var(--card-bg); color: var(--text-heading); border: 1px solid var(--border-color); border-radius: 24px; max-width: 460px; width: 100%; padding: 1.75rem; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); position: relative;">
        <button type="button" onclick="closeAddFacilityModal()" style="position: absolute; top: 1rem; right: 1rem; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #94a3b8; line-height: 1;">&times;</button>

        <h3 style="font-size: 1.2rem; font-weight: 800; color: var(--text-heading); margin: 0 0 0.25rem 0;">Add New Facility</h3>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin: 0 0 1.25rem 0;">Register a new campus sports court or academic room.</p>

        <form method="POST" action="index.php">
            <input type="hidden" name="action" value="create_facility">

            <div class="form-group">
                <label for="afName">Facility Name *</label>
                <input type="text" id="afName" name="facility_name" class="form-control" placeholder="e.g. Squash Court 1" maxlength="100" required>
            </div>

            <div class="form-grid-2col">
                <div class="form-group">
                    <label for="afCategory">Category *</label>
                    <select id="afCategory" name="category" class="form-select" required>
                        <option value="Sports">Sports</option>
                        <option value="Academic">Academic</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="afCapacity">Capacity (pax) *</label>
                    <input type="number" id="afCapacity" name="capacity" class="form-control" min="1" max="500" value="4" required>
                </div>
            </div>

            <div class="form-group">
                <label for="afBlock">Location Block *</label>
                <input type="text" id="afBlock" name="location_block" class="form-control" placeholder="e.g. Sports Complex Hall 2" maxlength="50" required>
            </div>

            <div style="display: flex; gap: 0.75rem; margin-top: 1.25rem;">
                <button type="button" onclick="closeAddFacilityModal()" class="btn btn-cancel" style="flex: 1;"><?= htmlspecialchars(t('btn_cancel')) ?></button>
                <button type="submit" class="btn btn-primary-blue" style="flex: 2; font-weight: 700;">Add Facility</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ======================================================== -->
<!-- QUICK BOOK MODAL (FOR TESTING QR CHECK-IN)               -->
<!-- ======================================================== -->
<div id="quickBookModalOverlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 1rem;">
    <div style="background: var(--card-bg); color: var(--text-heading); border: 1px solid var(--border-color); border-radius: 16px; max-width: 460px; width: 100%; padding: 1.75rem; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); position: relative;">
        <button type="button" onclick="closeQuickBookModal()" style="position: absolute; top: 1rem; right: 1rem; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #94a3b8; line-height: 1;">&times;</button>

        <h3 id="qbFacilityTitle" style="font-size: 1.2rem; font-weight: 800; color: var(--text-heading); margin: 0 0 0.25rem 0;">Book Facility</h3>
        <p style="font-size: 0.85rem; color: var(--text-muted); margin: 0 0 1.25rem 0;">Reserve a slot to test dynamic QR Check-In.</p>

        <form method="POST" action="index.php">
            <input type="hidden" name="action" value="quick_book">
            <input type="hidden" name="facility_id" id="qbFacilityIdInput" value="">

            <div class="form-group">
                <label>Booking Date</label>
                <input type="hidden" id="qbDate" name="booking_date" value="<?= date('Y-m-d') ?>">
                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem;">
                    <?php
                        $dateChoices = [
                            ['offset' => 0, 'tag' => 'Today'],
                            ['offset' => 1, 'tag' => 'Tomorrow'],
                            ['offset' => 2, 'tag' => date('D', strtotime('+2 days'))],
                        ];
                        foreach ($dateChoices as $idx => $dc):
                            $dVal = date('Y-m-d', strtotime("+{$dc['offset']} days"));
                            $dDisp = date('d M', strtotime("+{$dc['offset']} days"));
                    ?>
                        <button type="button"
                                class="btn <?= $idx === 0 ? 'btn-primary-blue' : 'btn-cancel' ?> qb-date-btn"
                                data-date="<?= $dVal ?>"
                                onclick="selectQuickBookDate(this)"
                                style="padding: 0.55rem 0.4rem; font-size: 0.82rem; display: flex; flex-direction: column; align-items: center; line-height: 1.25;">
                            <span style="font-weight: 700;"><?= htmlspecialchars($dc['tag']) ?></span>
                            <span style="font-size: 0.75rem; opacity: 0.85;"><?= htmlspecialchars($dDisp) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-grid-2col">
                <div class="form-group">
                    <label for="qbStart">Start Time (8:00 AM – 8:30 PM)</label>
                    <select id="qbStart" name="start_time" class="form-select" onchange="syncQuickBookEndOptions()" required>
                        <?php
                            for ($m = 8 * 60; $m <= 20 * 60 + 30; $m += 30):
                                $val = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                                $lbl = date('g:i A', strtotime("1970-01-01 {$val}:00"));
                        ?>
                            <option value="<?= $val ?>"><?= $lbl ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="qbEnd">End Time (up to 9:00 PM)</label>
                    <select id="qbEnd" name="end_time" class="form-select" required>
                        <?php
                            for ($m = 8 * 60 + 30; $m <= 21 * 60; $m += 30):
                                $val = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                                $lbl = date('g:i A', strtotime("1970-01-01 {$val}:00"));
                        ?>
                            <option value="<?= $val ?>"><?= $lbl ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>

            <div style="display: flex; gap: 0.75rem; margin-top: 1.25rem;">
                <button type="button" onclick="closeQuickBookModal()" class="btn btn-cancel" style="flex: 1;"><?= htmlspecialchars(t('btn_cancel')) ?></button>
                <button type="submit" class="btn btn-primary-blue" style="flex: 2; font-weight: 700;">Confirm Booking</button>
            </div>
        </form>
    </div>
</div>

<!-- ======================================================== -->
<!-- INTERACTIVE QR CODE CHECK-IN MODAL (UNIQUE FEATURE)      -->
<!-- ======================================================== -->
<div id="qrModalOverlay" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 1rem;">
    <div style="background: #ffffff; border-radius: 16px; max-width: 440px; width: 100%; padding: 2rem; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2); position: relative; text-align: center;">
        
        <!-- Close Button -->
        <button type="button" onclick="closeQrModal()" style="position: absolute; top: 1rem; right: 1rem; background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #94a3b8; line-height: 1;">&times;</button>

        <div style="display: inline-block; background: #eff6ff; color: #2563eb; font-weight: 700; font-size: 0.75rem; padding: 0.2rem 0.65rem; border-radius: 9999px; margin-bottom: 0.5rem; text-transform: uppercase;">
            Dynamic QR Check-In Pass
        </div>

        <h3 id="modalVenueTitle" style="font-size: 1.25rem; font-weight: 800; color: #0f172a; margin: 0 0 0.25rem 0;">
            Facility Name
        </h3>
        <p id="modalBookingSubtitle" style="color: #64748b; font-size: 0.85rem; margin: 0 0 1.25rem 0;">
            Booking #BK-XXXX &bull; Date &bull; Time
        </p>

        <!-- Dynamic QR Code Container -->
        <div id="modalQrCodeBox" style="background: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 12px; padding: 1.25rem; display: inline-block; margin-bottom: 1.25rem;">
            <!-- Generated SVG injected here -->
        </div>

        <p style="font-size: 0.82rem; color: #475569; margin: 0 0 1.5rem 0; line-height: 1.4;">
            Present this pass at the entrance scanner upon arrival. Check-in must be completed within <strong>15 minutes</strong> of session start.
        </p>

        <!-- Simulated Scan Action -->
        <form method="POST" action="index.php" id="modalScanForm">
            <input type="hidden" name="action" value="qr_check_in">
            <input type="hidden" name="booking_id" id="modalBookingIdInput" value="">
            <div style="display: flex; gap: 0.75rem;">
                <button type="button" onclick="closeQrModal()" class="btn btn-cancel" style="flex: 1;">
                    Close
                </button>
                <button type="submit" id="modalScanBtn" class="btn btn-primary-blue" style="flex: 2; font-weight: 700;">
                    &#128247; Simulate QR Scan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// QR Code Generator & Modal Handler
function generateSvgQr(bookingId) {
    const size = 180;
    const gridSize = 25;
    const cellSize = size / gridSize;
    
    // Hash simulation based on bookingId
    let hash = 0;
    for (let i = 0; i < bookingId.length; i++) {
        hash = ((hash << 5) - hash) + bookingId.charCodeAt(i);
        hash |= 0;
    }
    const hashStr = Math.abs(hash).toString(16).padStart(8, '0') + 'abcdef1234567890';

    let svg = '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 ' + size + ' ' + size + '">';
    svg += '<rect width="100%" height="100%" fill="#ffffff" rx="8"/>';

    function drawFinder(startX, startY) {
        const x = startX * cellSize;
        const y = startY * cellSize;
        const w = 7 * cellSize;
        svg += '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + w + '" fill="#0f172a" rx="4"/>';
        svg += '<rect x="' + (x + cellSize) + '" y="' + (y + cellSize) + '" width="' + (5 * cellSize) + '" height="' + (5 * cellSize) + '" fill="#ffffff" rx="2"/>';
        svg += '<rect x="' + (x + 2 * cellSize) + '" y="' + (y + 2 * cellSize) + '" width="' + (3 * cellSize) + '" height="' + (3 * cellSize) + '" fill="#0f172a" rx="2"/>';
    }

    drawFinder(1, 1);
    drawFinder(17, 1);
    drawFinder(1, 17);

    for (let r = 0; r < gridSize; r++) {
        for (let c = 0; c < gridSize; c++) {
            if ((r < 9 && c < 9) || (r < 9 && c >= 16) || (r >= 16 && c < 9)) continue;
            const bit = (r * gridSize + c) % hashStr.length;
            if (hashStr.charCodeAt(bit) % 2 === 0) {
                svg += '<rect x="' + (c * cellSize + 0.5) + '" y="' + (r * cellSize + 0.5) + '" width="' + (cellSize - 1) + '" height="' + (cellSize - 1) + '" fill="#1e293b" rx="1"/>';
            }
        }
    }

    // Center emblem
    const emSize = 6 * cellSize;
    const emOffset = (size - emSize) / 2;
    svg += '<rect x="' + emOffset + '" y="' + emOffset + '" width="' + emSize + '" height="' + emSize + '" fill="#ffffff" stroke="#2563eb" stroke-width="2" rx="4"/>';
    svg += '<text x="' + (size / 2) + '" y="' + (size / 2 + 4) + '" fill="#2563eb" font-family="system-ui, sans-serif" font-size="11" font-weight="800" text-anchor="middle">UE</text>';
    svg += '</svg>';
    return svg;
}

function openQrModal(bookingId, venueName, dateStr, timeStr, isAlreadyCheckedIn = false) {
    document.getElementById('modalVenueTitle').textContent = venueName;
    document.getElementById('modalBookingSubtitle').textContent = dateStr + ' • ' + timeStr;
    document.getElementById('modalBookingIdInput').value = bookingId;
    document.getElementById('modalQrCodeBox').innerHTML = generateSvgQr(bookingId);

    const scanBtn = document.getElementById('modalScanBtn');
    if (isAlreadyCheckedIn) {
        scanBtn.disabled = true;
        scanBtn.textContent = 'Already Checked In ✓';
        scanBtn.className = 'btn btn-cancel';
    } else {
        scanBtn.disabled = false;
        scanBtn.textContent = '📷 Simulate QR Scan';
        scanBtn.className = 'btn btn-primary-blue';
    }

    const modal = document.getElementById('qrModalOverlay');
    modal.style.display = 'flex';
}

function closeQrModal() {
    document.getElementById('qrModalOverlay').style.display = 'none';
}

function selectQuickBookDate(btn) {
    const dateInput = document.getElementById('qbDate');
    if (dateInput) {
        dateInput.value = btn.getAttribute('data-date');
    }
    document.querySelectorAll('.qb-date-btn').forEach(function(b) {
        b.classList.remove('btn-primary-blue');
        b.classList.add('btn-cancel');
    });
    btn.classList.remove('btn-cancel');
    btn.classList.add('btn-primary-blue');
}

function openQuickBookModal(facilityId, facilityName) {
    document.getElementById('qbFacilityIdInput').value = facilityId;
    document.getElementById('qbFacilityTitle').textContent = facilityName;

    // Default Start Time to current/nearest 30-min slot within 08:00–20:30
    const startSel = document.getElementById('qbStart');
    if (startSel) {
        const now = new Date();
        let mins = now.getHours() * 60 + (now.getMinutes() >= 30 ? 30 : 0);
        if (mins < 8 * 60) mins = 8 * 60;
        if (mins > 20 * 60 + 30) mins = 20 * 60 + 30;
        const hh = String(Math.floor(mins / 60)).padStart(2, '0');
        const mm = String(mins % 60).padStart(2, '0');
        startSel.value = hh + ':' + mm;
        syncQuickBookEndOptions();
    }

    document.getElementById('quickBookModalOverlay').style.display = 'flex';
}

function syncQuickBookEndOptions() {
    const startSel = document.getElementById('qbStart');
    const endSel = document.getElementById('qbEnd');
    if (!startSel || !endSel) return;

    const startVal = startSel.value;
    let firstValid = null;
    let twoHrTarget = null;

    const [sh, sm] = startVal.split(':').map(Number);
    const startMins = sh * 60 + sm;
    const preferredEndMins = Math.min(21 * 60, startMins + 120);

    Array.from(endSel.options).forEach(function(opt) {
        const [eh, em] = opt.value.split(':').map(Number);
        const endMins = eh * 60 + em;
        const valid = endMins > startMins;
        opt.disabled = !valid;
        opt.hidden = !valid;
        if (valid && !firstValid) {
            firstValid = opt.value;
        }
        if (valid && endMins === preferredEndMins) {
            twoHrTarget = opt.value;
        }
    });

    if (endSel.value <= startVal || !endSel.value) {
        endSel.value = twoHrTarget || firstValid || '21:00';
    }
}

function closeQuickBookModal() {
    document.getElementById('quickBookModalOverlay').style.display = 'none';
}

function openAddFacilityModal() {
    const el = document.getElementById('addFacilityModalOverlay');
    if (el) el.style.display = 'flex';
}

function closeAddFacilityModal() {
    const el = document.getElementById('addFacilityModalOverlay');
    if (el) el.style.display = 'none';
}

// Close modal on click outside
window.addEventListener('click', function(e) {
    const modal = document.getElementById('qrModalOverlay');
    const qbModal = document.getElementById('quickBookModalOverlay');
    const afModal = document.getElementById('addFacilityModalOverlay');
    if (e.target === modal) {
        closeQrModal();
    }
    if (e.target === qbModal) {
        closeQuickBookModal();
    }
    if (afModal && e.target === afModal) {
        closeAddFacilityModal();
    }
});

// Live 3-day penalty countdown timer
function updatePenaltyCountdowns() {
    const els = document.querySelectorAll('.penalty-countdown');
    const now = Date.now();
    els.forEach(function(el) {
        const target = new Date(el.getAttribute('data-ban-until')).getTime();
        const diff = Math.max(0, Math.floor((target - now) / 1000));
        if (diff <= 0) {
            el.textContent = '0d 00h 00m 00s';
            return;
        }
        const days = Math.floor(diff / 86400);
        const hrs  = Math.floor((diff % 86400) / 3600);
        const mins = Math.floor((diff % 3600) / 60);
        const secs = diff % 60;
        el.textContent = '⏱ ' + days + 'd ' + String(hrs).padStart(2, '0') + 'h ' + String(mins).padStart(2, '0') + 'm ' + String(secs).padStart(2, '0') + 's remaining';
    });
}
updatePenaltyCountdowns();
setInterval(updatePenaltyCountdowns, 1000);

// Real-time case-insensitive facility search & single category toggle (All -> Sports -> Academic)
const facilityCategories = [
    { key: 'ALL', label: '🏢 <?= addslashes(t('filter_all')) ?>', cls: 'btn btn-outline-blue' },
    { key: 'Sports', label: '🏸 <?= addslashes(t('filter_sports')) ?>', cls: 'btn btn-primary-blue' },
    { key: 'Academic', label: '📚 <?= addslashes(t('filter_academic')) ?>', cls: 'btn btn-primary-blue' }
];
let currentCategoryIdx = 0;

function cycleFacilityCategory() {
    currentCategoryIdx = (currentCategoryIdx + 1) % facilityCategories.length;
    const cat = facilityCategories[currentCategoryIdx];
    const btn = document.getElementById('categoryToggleBtn');
    if (btn) {
        btn.textContent = cat.label;
        btn.className = cat.cls;
    }
    filterFacilitiesLive();
}

function filterFacilitiesLive() {
    const searchInput = document.getElementById('facilitySearchInput');
    const q = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const activeCat = facilityCategories[currentCategoryIdx].key;
    const cards = document.querySelectorAll('.facility-card');
    let visibleCount = 0;

    cards.forEach(function(card) {
        const cardCat = card.getAttribute('data-category') || '';
        const name = card.getAttribute('data-name') || '';
        const block = card.getAttribute('data-block') || '';

        const catMatch = (activeCat === 'ALL' || cardCat === activeCat);
        let searchMatch = true;
        if (q !== '') {
            const nameWords = name.split(/\s+/);
            const blockWords = block.split(/\s+/);
            const cardText = (card.textContent || '').toLowerCase();
            searchMatch = name.startsWith(q)
                || block.startsWith(q)
                || cardText.includes(q)
                || nameWords.some(function(w) { return w.startsWith(q); })
                || blockWords.some(function(w) { return w.startsWith(q); });
        }

        if (catMatch && searchMatch) {
            card.style.display = 'flex';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    const emptyMsg = document.getElementById('noFacilitiesMatchMsg');
    if (emptyMsg) {
        emptyMsg.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

const searchEl = document.getElementById('facilitySearchInput');
if (searchEl) {
    searchEl.addEventListener('input', filterFacilitiesLive);
}

<?php if ($isLoggedIn && !empty($_GET['book_facility'])): ?>
    <?php
        $targetFacId = trim((string)$_GET['book_facility']);
        foreach ($facilities as $facItem) {
            if ($facItem['FacilityID'] === $targetFacId && $facItem['AvailabilityStatus'] === 'Available') {
                echo "document.addEventListener('DOMContentLoaded', function() { openQuickBookModal(" . js_str($facItem['FacilityID']) . ", " . js_str($facItem['FacilityName']) . "); });\n";
                break;
            }
        }
    ?>
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
