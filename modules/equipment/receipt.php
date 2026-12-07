<?php
/**
 * Module 4: Equipment Borrow Receipt (Process 4.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/EquipmentService.php';

AuthService::requireLogin($_SERVER['REQUEST_URI'] ?? '');

if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

$eqService   = new EquipmentService();
$currentUser = AuthService::getCurrentUser();
$isAdmin     = AuthService::isAdmin();

$equipmentId = trim((string)($_GET['id'] ?? ''));
$loan        = $equipmentId !== '' ? $eqService->getLoanById($equipmentId) : null;

if (!$loan) {
    AuthService::setFlash('danger', 'Equipment borrow record not found.');
    header('Location: index.php');
    exit;
}

if (!$isAdmin && $loan['UserID'] !== $currentUser['UserID']) {
    AuthService::setFlash('danger', 'Unauthorized: You can only view your own equipment borrow receipts.');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Equipment Borrow Receipt — ' . $loan['EquipmentID'];
$activeNav = 'equipment';

$statusBadge = match ($loan['BorrowStatus']) {
    'Returned' => 'pill-resolved',
    'Damaged'  => 'pill-high',
    'Lost'     => 'pill-critical',
    default    => 'pill-in-progress',
};

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
@media print {
    .navbar-top, .app-sidebar, .floating-open-tab, .footer-master, .no-print {
        display: none !important;
    }
    .app-content {
        margin: 0 !important;
        padding: 0 !important;
    }
}
</style>

<div class="page-header-row no-print">
    <div>
        <h1 class="page-title">Equipment Borrow Receipt</h1>
        <p class="page-subtitle">Official complimentary equipment borrow pass for counter collection and return.</p>
    </div>
    <div style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
        <button type="button" onclick="window.print()" class="btn btn-outline-blue" style="height: 40px; padding: 0 1.15rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600;">
            &#128424; Print Receipt
        </button>
        <a href="index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.15rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600;">
            &larr; Back to Equipment
        </a>
    </div>
</div>

<div class="ui-card" style="max-width: 680px; margin: 0 auto 2rem; border-top: 5px solid var(--primary-blue); border-radius: 14px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 0.75rem; padding-bottom: 1rem; border-bottom: 1px solid var(--border-color); margin-bottom: 1.25rem;">
        <div>
            <div style="font-size: 0.8rem; font-weight: 700; color: var(--primary-blue); text-transform: uppercase;">Borrow Reference</div>
            <h2 style="margin: 0.15rem 0 0 0; font-size: 1.45rem; font-weight: 800; color: var(--text-heading);">
                <?= htmlspecialchars($loan['EquipmentID']) ?>
            </h2>
        </div>
        <span class="pill-badge <?= $statusBadge ?>" style="font-size: 0.85rem;">
            <?= htmlspecialchars($loan['BorrowStatus']) ?>
        </span>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.25rem; font-size: 0.92rem;">
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Equipment Item</div>
            <div style="font-weight: 700; color: var(--text-heading);"><?= htmlspecialchars($loan['ItemName']) ?></div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Category &amp; Quantity</div>
            <div style="font-weight: 700; color: var(--text-heading);">
                <?= htmlspecialchars($loan['Category']) ?> &bull; <?= (int)$loan['BorrowedQty'] ?> unit(s)
            </div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Borrower</div>
            <div style="font-weight: 700; color: var(--text-heading);">
                <?= htmlspecialchars($loan['BorrowerName']) ?> (<?= htmlspecialchars($loan['UserID']) ?>)
            </div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Linked Facility Booking</div>
            <div style="font-weight: 700;">
                <a href="../booking/receipt.php?id=<?= urlencode($loan['BookingID']) ?>" style="color: var(--primary-blue); text-decoration: none;">
                    <?= htmlspecialchars($loan['BookingID']) ?> &mdash; <?= htmlspecialchars($loan['FacilityName']) ?>
                </a>
            </div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Session Date &amp; Time</div>
            <div style="font-weight: 700; color: var(--text-heading);">
                <?= htmlspecialchars(date('D, d M Y', strtotime($loan['BookingDate']))) ?>
                (<?= htmlspecialchars(date('g:i A', strtotime('1970-01-01 ' . $loan['StartTime']))) ?> &ndash; <?= htmlspecialchars(date('g:i A', strtotime('1970-01-01 ' . $loan['EndTime']))) ?>)
            </div>
        </div>
        <div>
            <div style="color: var(--text-muted); font-size: 0.8rem;">Condition Notes</div>
            <div style="font-weight: 600; color: var(--text-heading);"><?= htmlspecialchars($loan['ConditionOnReturn'] ?? 'Pending Return') ?></div>
        </div>
    </div>

    <div style="background: var(--body-bg); border: 1px solid var(--border-color); border-radius: 10px; padding: 0.85rem 1rem; font-size: 0.84rem; color: var(--text-muted);">
        <strong>Borrowing Terms:</strong> Equipment is borrowed free of charge for your booked session and must be returned to the campus counter in good condition. Replacement charges apply only if items are damaged or lost.
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
