<?php
/**
 * Module 3: Reschedule Facility Booking (Process 3.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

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

$todayDate = date('Y-m-d');
$maxDate   = date('Y-m-d', strtotime('+2 days'));
$selDate   = trim((string)($_POST['BookingDate'] ?? $booking['BookingDate']));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($selDate < $todayDate || $selDate > $maxDate)) {
    $selDate = $todayDate;
}

$selStart = trim((string)($_POST['StartTime'] ?? substr($booking['StartTime'], 0, 5)));
$selEnd   = trim((string)($_POST['EndTime'] ?? substr($booking['EndTime'], 0, 5)));

$errorMsg = '';
$suggestions = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = $bookingService->rescheduleBooking($bookingId, $currentUser['UserID'], $selDate, $selStart, $selEnd, $isAdmin);
    if ($res['success']) {
        AuthService::setFlash('success', $res['message']);
        header('Location: index.php' . ($isAdmin ? '?user_id=' . urlencode($booking['UserID']) : ''));
        exit;
    }
    $errorMsg = $res['message'];
    $suggestions = $res['suggestions'] ?? null;
}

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
        <a href="index.php<?= $isAdmin ? '?user_id=' . urlencode($booking['UserID']) : '' ?>" class="btn btn-cancel">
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

    <?php if (!empty($suggestions['nearest_slots'])): ?>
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
            <select id="BookingDate" name="BookingDate" class="form-select">
                <?php for ($offset = 0; $offset <= 2; $offset++):
                    $dVal = date('Y-m-d', strtotime("+{$offset} days"));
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
                <select id="StartTime" name="StartTime" class="form-select">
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
                <select id="EndTime" name="EndTime" class="form-select">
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
            <a href="index.php<?= $isAdmin ? '?user_id=' . urlencode($booking['UserID']) : '' ?>" class="btn btn-cancel">Cancel</a>
            <button type="submit" class="btn btn-primary-blue" style="font-weight: 700;">Confirm Reschedule</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
