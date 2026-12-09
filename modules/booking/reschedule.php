<?php
/**
 * Module 3: Reschedule Facility Booking (Process 3.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');

require_once __DIR__ . '/../../includes/auth.php';
AuthService::enforceCsrf('index.php');
require_once __DIR__ . '/../../services/BookingService.php';

AuthService::requireLogin($_SERVER['REQUEST_URI'] ?? '');

if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

$bookingService = new BookingService();
$currentUser    = AuthService::getCurrentUser();
$isAdmin        = AuthService::isAdmin();

$bookingId = trim((string)($_REQUEST['id'] ?? ''));
$booking   = $bookingId !== '' ? $bookingService->getBookingDetails($bookingId) : null;

if (!$booking) {
    AuthService::setFlash('danger', 'Selected booking was not found.');
    header('Location: index.php');
    exit;
}

if (!$isAdmin && $booking['UserID'] !== $currentUser['UserID']) {
    AuthService::setFlash('danger', 'Unauthorized: You can only reschedule your own bookings.');
    header('Location: index.php');
    exit;
}

if ($booking['BookingStatus'] !== 'Confirmed') {
    AuthService::setFlash('danger', "Only Confirmed bookings can be rescheduled (current status: {$booking['BookingStatus']}).");
    header('Location: index.php' . ($isAdmin ? '?user_id=' . urlencode($booking['UserID']) : ''));
    exit;
}

$tz = new DateTimeZone('Asia/Kuala_Lumpur');
$nowDt = new DateTimeImmutable('now', $tz);

$rawStart = (string)($booking['StartTime'] ?? '00:00:00');
if (strlen($rawStart) === 5) {
    $rawStart .= ':00';
}
$bookingStartDt = DateTimeImmutable::createFromFormat(
    'Y-m-d H:i:s',
    (string)$booking['BookingDate'] . ' ' . $rawStart,
    $tz
);

$isWithin24Hours = false;
if ($bookingStartDt instanceof DateTimeImmutable) {
    $secondsUntilStart = $bookingStartDt->getTimestamp() - $nowDt->getTimestamp();
    $isWithin24Hours = !$isAdmin && ($secondsUntilStart < 86400);
}

$cutoffErrorMsg = 'Modifications are strictly locked within 24 hours of your scheduled booking start time. Please contact facility helpdesk.';

$todayDate = $nowDt->format('Y-m-d');
$maxDate   = $nowDt->modify('+2 days')->format('Y-m-d');
$selDate   = trim((string)($_POST['BookingDate'] ?? $booking['BookingDate']));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($selDate < $todayDate || $selDate > $maxDate)) {
    $selDate = $todayDate;
}

$selStart = trim((string)($_POST['StartTime'] ?? substr((string)$booking['StartTime'], 0, 5)));
$selEnd   = trim((string)($_POST['EndTime'] ?? substr((string)$booking['EndTime'], 0, 5)));

$errorMsg = $isWithin24Hours ? $cutoffErrorMsg : '';
$suggestions = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isWithin24Hours) {
        $errorMsg = $cutoffErrorMsg;
    } else {
        $res = $bookingService->rescheduleBooking($bookingId, $currentUser['UserID'], $selDate, $selStart, $selEnd, $isAdmin);
        if ($res['success']) {
            AuthService::setFlash('success', $res['message']);
            header('Location: index.php' . ($isAdmin ? '?user_id=' . urlencode($booking['UserID']) : ''));
            exit;
        }
        $errorMsg = $res['message'];
        $suggestions = $res['suggestions'] ?? null;
    }
}

$backUrl = 'index.php' . ($isAdmin ? '?user_id=' . urlencode($booking['UserID']) : '');
$lockedBtnStyle = 'background: #e5e7eb; color: #6b7280; border: 1px solid #d1d5db; cursor: not-allowed; pointer-events: none; opacity: 0.85;';

$pageTitle = 'Reschedule Booking — ' . $bookingId;
$activeNav = 'bookings';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">Reschedule Booking: <?= htmlspecialchars($booking['BookingID']) ?></h1>
        <p class="page-subtitle">Select a new date and time window (8:00 AM – 9:00 PM, up to 3 hours).</p>
    </div>
    <div>
        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-cancel">
            &larr; Back to Bookings
        </a>
    </div>
</div>

<div class="ui-card" style="max-width: 680px;">
    <div style="background: var(--body-bg); border: 1px solid var(--border-color); border-radius: 10px; padding: 1rem 1.15rem; margin-bottom: 1.35rem; font-size: 0.9rem;">
        <div style="font-weight: 800; font-size: 1.05rem; color: var(--text-heading); margin-bottom: 0.25rem;">
            <?= htmlspecialchars($booking['FacilityName']) ?> (<?= htmlspecialchars($booking['FacilityID']) ?>)
        </div>
        <div style="color: var(--text-muted);">
            Current Slot: <strong><?= htmlspecialchars(date('D, d M Y', strtotime($booking['BookingDate']))) ?></strong>
            &bull; <strong><?= htmlspecialchars(date('g:i A', strtotime('1970-01-01 ' . $booking['StartTime']))) ?> &ndash; <?= htmlspecialchars(date('g:i A', strtotime('1970-01-01 ' . $booking['EndTime']))) ?></strong>
        </div>
    </div>

    <?php if ($errorMsg !== ''): ?>
        <div class="alert-banner-red" style="padding: 0.85rem 1rem; border-radius: 8px; margin-bottom: 1.25rem;">
            <?= htmlspecialchars($errorMsg) ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($suggestions['nearest_slots']) && !$isWithin24Hours): ?>
        <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 0.9rem 1rem; margin-bottom: 1.25rem;">
            <div style="font-size: 0.84rem; font-weight: 700; color: #92400e; margin-bottom: 0.5rem;">
                &#128161; Suggested Free Slots on <?= htmlspecialchars(date('d M Y', strtotime($selDate))) ?>:
            </div>
            <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <?php foreach ($suggestions['nearest_slots'] as $ns): ?>
                    <button type="button" class="btn btn-outline-blue" style="font-size: 0.8rem; padding: 0.35rem 0.75rem;"
                            onclick="document.getElementById('StartTime').value='<?= htmlspecialchars($ns['StartTime'], ENT_QUOTES) ?>'; document.getElementById('EndTime').value='<?= htmlspecialchars($ns['EndTime'], ENT_QUOTES) ?>'; document.getElementById('StartTime').dispatchEvent(new Event('change')); document.getElementById('EndTime').dispatchEvent(new Event('change'));">
                        <?= htmlspecialchars($ns['StartTime'] . ' – ' . $ns['EndTime']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <form method="POST">
        <input type="hidden" name="id" value="<?= htmlspecialchars($booking['BookingID']) ?>">

        <div class="form-group">
            <label for="BookingDate">New Date (Today &ndash; 2 Days Ahead) *</label>
            <select id="BookingDate" name="BookingDate" class="form-select" <?= $isWithin24Hours ? 'disabled' : '' ?>>
                <?php for ($offset = 0; $offset <= 2; $offset++):
                    $dVal = $nowDt->modify("+{$offset} days")->format('Y-m-d');
                    $tag  = $offset === 0 ? 'Today' : ($offset === 1 ? 'Tomorrow' : date('D', strtotime($dVal)));
                    $lbl  = "{$tag} (" . date('d M Y', strtotime($dVal)) . ')';
                ?>
                    <option value="<?= htmlspecialchars($dVal) ?>" <?= $selDate === $dVal ? 'selected' : '' ?>>
                        <?= htmlspecialchars($lbl) ?>
                    </option>
                <?php endfor; ?>
            </select>
        </div>

        <div class="form-grid-2col">
            <div class="form-group">
                <label for="StartTime">New Start Time *</label>
                <select id="StartTime" name="StartTime" class="form-select" <?= $isWithin24Hours ? 'disabled' : '' ?>>
                    <?php for ($m = 8 * 60; $m <= 20 * 60 + 30; $m += 30):
                        $val = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                        $lbl = date('g:i A', strtotime("1970-01-01 {$val}:00"));
                    ?>
                        <option value="<?= $val ?>" <?= $selStart === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="EndTime">New End Time *</label>
                <select id="EndTime" name="EndTime" class="form-select" <?= $isWithin24Hours ? 'disabled' : '' ?>>
                    <?php for ($m = 8 * 60 + 30; $m <= 21 * 60; $m += 30):
                        $val = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
                        $lbl = date('g:i A', strtotime("1970-01-01 {$val}:00"));
                    ?>
                        <option value="<?= $val ?>" <?= $selEnd === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                    <?php endfor; ?>
                </select>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 0.75rem; margin-top: 1.25rem;">
            <?php if ($isWithin24Hours): ?>
                <span class="btn btn-cancel" aria-disabled="true" style="<?= $lockedBtnStyle ?>">Cancel</span>
                <button type="submit" class="btn btn-primary-blue" style="font-weight: 700; <?= $lockedBtnStyle ?>" disabled>Confirm Reschedule</button>
            <?php else: ?>
                <a href="<?= htmlspecialchars($backUrl) ?>" class="btn btn-cancel">Cancel</a>
                <button type="submit" class="btn btn-primary-blue" style="font-weight: 700;">Confirm Reschedule</button>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>