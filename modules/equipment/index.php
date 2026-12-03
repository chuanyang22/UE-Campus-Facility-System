<?php
/**
 * Module 4: Complimentary Equipment Borrowing & Inventory Management (Retrieve)
 * AMCS2194 Mini Project — Process 4.2
 * Student 3: Shivendra
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/EquipmentService.php';

$pageTitle = 'Equipment — UE Campus Facility Booking System';
$activeNav = 'equipment';

AuthService::requireLogin('modules/equipment/index.php');

// Technicians only handle defect/maintenance updates
if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

$eqService   = new EquipmentService();
$currentUser = AuthService::getCurrentUser();
$isAdmin     = AuthService::isAdmin();

// Filter parameters
$filters = [
    'search'     => trim((string)($_GET['search'] ?? '')),
    'category'   => trim((string)($_GET['category'] ?? 'ALL')),
    'status'     => trim((string)($_GET['status'] ?? 'ALL')),
    'booking_id' => trim((string)($_GET['booking_id'] ?? '')),
];

// Admins oversee all campus equipment records; Students/Staff only see their own borrow records
$targetUser = $isAdmin ? null : $currentUser['UserID'];

$loans   = $eqService->getAllLoans($filters, $targetUser);
$stats   = $isAdmin ? $eqService->getStatistics(null) : [];
$catalog = $isAdmin ? $eqService->getCatalog() : [];

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.eq-filter-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 1.1rem 1.25rem;
    margin-bottom: 1.5rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}
.eq-filter-form {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: 0.85rem;
}
.eq-filter-field {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}
.eq-filter-actions {
    display: flex;
    gap: 0.5rem;
    align-items: center;
}
.eq-table th,
.eq-table td {
    padding: 0.9rem 1.1rem;
    vertical-align: middle;
}
.eq-table th {
    white-space: nowrap;
}
</style>

<!-- Header with Role-Appropriate Actions -->
<div class="page-header-row">
    <div>
        <?php if ($isAdmin): ?>
            <h1 class="page-title">Equipment Inventory &amp; Borrow Management</h1>
            <p class="page-subtitle">Oversee campus-wide equipment loans, inspect returned items, and retire damaged gear.</p>
        <?php else: ?>
            <h1 class="page-title">My Borrowed Equipment</h1>
            <p class="page-subtitle">View your complimentary equipment borrow records for your campus facility bookings.</p>
        <?php endif; ?>
    </div>
    <div style="display: flex; gap: 0.65rem; align-items: center; flex-wrap: wrap;">
        <?php if (!$isAdmin): ?>
            <a href="borrow.php" class="btn btn-primary-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
                + Request Equipment
            </a>
        <?php endif; ?>
        <a href="../booking/index.php" class="btn btn-outline-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; gap: 0.4rem; box-sizing: border-box;">
            📅 <?= $isAdmin ? 'Manage Bookings' : 'My Bookings' ?>
        </a>
        <a href="../../index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
            ← Home
        </a>
    </div>
</div>

<?php if ($isAdmin): ?>
    <!-- Admin Only: 4 Inventory Summary Counters -->
    <div class="stat-row-4">
        <div class="stat-box">
            <div class="stat-box-title">Total Borrow Records</div>
            <div class="stat-box-num num-black"><?= (int)$stats['total'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Currently Borrowed</div>
            <div class="stat-box-num num-amber"><?= (int)$stats['active'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Returned in Good Order</div>
            <div class="stat-box-num num-green"><?= (int)$stats['returned'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Damaged / Lost Items</div>
            <div class="stat-box-num num-red"><?= (int)$stats['damaged'] ?></div>
        </div>
    </div>
<?php endif; ?>

<!-- Filters Bar -->
<div class="eq-filter-card">
    <form method="GET" action="index.php" class="eq-filter-form" onsubmit="return false;">
        <div class="eq-filter-field" style="flex: 2.2; min-width: 220px;">
            <label class="form-label" for="filterSearch" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Search</label>
            <input type="text" id="filterSearch" name="search" class="form-control"
                   style="height: 42px; box-sizing: border-box;"
                   oninput="applyEquipmentFilters()"
                   placeholder="<?= $isAdmin ? 'Item name, borrow ref (EQ-...), booking ID, borrower...' : 'Item name, borrow ref (EQ-...), booking ID...' ?>"
                   value="<?= htmlspecialchars($filters['search']) ?>">
        </div>

        <div class="eq-filter-field" style="flex: 1.2; min-width: 155px;">
            <label class="form-label" for="filterCategory" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Category</label>
            <select id="filterCategory" name="category" class="form-select" style="height: 42px; box-sizing: border-box;" onchange="applyEquipmentFilters()">
                <option value="ALL" <?= $filters['category'] === 'ALL' ? 'selected' : '' ?>>All Categories</option>
                <option value="Sports Gear" <?= $filters['category'] === 'Sports Gear' ? 'selected' : '' ?>>Sports Gear</option>
                <option value="AV Accessories" <?= $filters['category'] === 'AV Accessories' ? 'selected' : '' ?>>AV Accessories</option>
                <option value="Stationery" <?= $filters['category'] === 'Stationery' ? 'selected' : '' ?>>Stationery</option>
            </select>
        </div>

        <div class="eq-filter-field" style="flex: 1.2; min-width: 150px;">
            <label class="form-label" for="filterStatus" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Status</label>
            <select id="filterStatus" name="status" class="form-select" style="height: 42px; box-sizing: border-box;" onchange="applyEquipmentFilters()">
                <option value="ALL" <?= $filters['status'] === 'ALL' ? 'selected' : '' ?>>All Statuses</option>
                <option value="Borrowed" <?= $filters['status'] === 'Borrowed' ? 'selected' : '' ?>>Borrowed</option>
                <option value="Returned" <?= $filters['status'] === 'Returned' ? 'selected' : '' ?>>Returned</option>
                <option value="Damaged" <?= $filters['status'] === 'Damaged' ? 'selected' : '' ?>>Damaged</option>
                <option value="Lost" <?= $filters['status'] === 'Lost' ? 'selected' : '' ?>>Lost</option>
            </select>
        </div>

        <div class="eq-filter-actions">
            <button type="button" onclick="resetEquipmentFilters()" class="btn btn-cancel" style="height: 42px; padding: 0 1.15rem; box-sizing: border-box;">Reset</button>
        </div>
    </form>
</div>

<!-- Borrow Records Table -->
<div class="ui-card" style="padding: 0; overflow: hidden; margin-bottom: 2rem; border-radius: 12px;">
    <div style="padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                <?= $isAdmin ? 'Equipment Custody & Borrow Log' : 'My Borrow Records' ?>
                (<span id="eqLoanCount"><?= count($loans) ?></span> <?= count($loans) === 1 ? 'record' : 'records' ?>)
            </h3>
            <p style="margin: 0.2rem 0 0 0; font-size: 0.84rem; color: var(--text-muted);">
                <?= $isAdmin ? 'All active and past complimentary equipment loans across campus.' : 'Equipment borrowed under your facility bookings.' ?>
            </p>
        </div>
    </div>

    <?php if (empty($loans)): ?>
        <div style="padding: 3rem 1.5rem; text-align: center; color: var(--text-muted);">
            <div style="font-size: 2.25rem; margin-bottom: 0.5rem;">📦</div>
            <p style="font-size: 1.02rem; margin-bottom: <?= $isAdmin ? '0' : '1rem' ?>;">
                <?= $isAdmin ? 'No equipment borrow records found.' : 'You have not borrowed any equipment yet.' ?>
            </p>
            <?php if (!$isAdmin): ?>
                <a href="borrow.php" class="btn btn-primary-blue">Request Complimentary Equipment</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="ui-table-container" style="border: none; border-radius: 0;">
            <table class="ui-table eq-table">
                <thead>
                    <tr>
                        <th style="width: 110px;">Borrow Ref</th>
                        <th style="min-width: 180px;">Equipment Item</th>
                        <th style="min-width: 130px;">Category</th>
                        <th style="text-align: center; width: 70px;">Qty</th>
                        <th style="min-width: 210px;">Linked Booking &amp; Venue</th>
                        <?php if ($isAdmin): ?>
                            <th style="min-width: 140px;">Borrower</th>
                        <?php endif; ?>
                        <th style="min-width: 110px;">Status</th>
                        <th style="min-width: 150px;">Return Notes</th>
                        <?php if ($isAdmin): ?>
                            <th style="text-align: right; min-width: 150px;">Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($loans as $loan): ?>
                        <?php
                        $statusBadge = match ($loan['BorrowStatus']) {
                            'Returned' => 'pill-resolved',
                            'Damaged'  => 'pill-high',
                            'Lost'     => 'pill-critical',
                            default    => 'pill-in-progress',
                        };
                        $loanSearch = strtolower(trim(
                            ($loan['EquipmentID'] ?? '') . ' ' .
                            ($loan['ItemName'] ?? '') . ' ' .
                            ($loan['Category'] ?? '') . ' ' .
                            ($loan['BookingID'] ?? '') . ' ' .
                            ($loan['FacilityName'] ?? '') . ' ' .
                            ($loan['BorrowerName'] ?? '') . ' ' .
                            ($loan['UserID'] ?? '')
                        ));
                        ?>
                        <tr class="eq-loan-row"
                            data-search="<?= htmlspecialchars($loanSearch) ?>"
                            data-category="<?= htmlspecialchars($loan['Category'] ?? '') ?>"
                            data-status="<?= htmlspecialchars($loan['BorrowStatus'] ?? '') ?>">
                            <td style="white-space: nowrap;">
                                <strong style="color: var(--primary-blue);"><?= htmlspecialchars($loan['EquipmentID']) ?></strong>
                            </td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-color);">
                                    <?= htmlspecialchars($loan['ItemName']) ?>
                                </div>
                            </td>
                            <td style="white-space: nowrap;">
                                <span class="pill-badge pill-open">
                                    <?= htmlspecialchars($loan['Category']) ?>
                                </span>
                            </td>
                            <td style="text-align: center; font-weight: 700; white-space: nowrap;">
                                <?= (int)$loan['BorrowedQty'] ?>
                            </td>
                            <td>
                                <div>
                                    <a href="../booking/receipt.php?id=<?= urlencode($loan['BookingID']) ?>" style="font-weight: 700; color: var(--primary-blue); text-decoration: none;">
                                        <?= htmlspecialchars($loan['BookingID']) ?>
                                    </a>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">
                                    <?= htmlspecialchars($loan['FacilityName']) ?> &bull; <?= htmlspecialchars(date('d M Y', strtotime($loan['BookingDate']))) ?>
                                </div>
                            </td>
                            <?php if ($isAdmin): ?>
                                <td>
                                    <div style="font-weight: 600; color: var(--text-color);"><?= htmlspecialchars($loan['BorrowerName']) ?></div>
                                    <div style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($loan['UserID']) ?></div>
                                </td>
                            <?php endif; ?>
                            <td style="white-space: nowrap;">
                                <span class="pill-badge <?= $statusBadge ?>">
                                    <?= htmlspecialchars($loan['BorrowStatus']) ?>
                                </span>
                            </td>
                            <td>
                                <span style="font-size: 0.85rem; color: var(--text-muted);">
                                    <?= htmlspecialchars($loan['ConditionOnReturn'] ?? '—') ?>
                                </span>
                            </td>
                            <?php if ($isAdmin): ?>
                                <td style="text-align: right; white-space: nowrap;">
                                    <?php if ($loan['BorrowStatus'] === 'Borrowed'): ?>
                                        <a href="return.php?id=<?= urlencode($loan['EquipmentID']) ?>" class="btn btn-outline-blue" style="font-size: 0.78rem; padding: 0.35rem 0.75rem;">
                                            Inspect Return
                                        </a>
                                    <?php elseif (in_array($loan['BorrowStatus'], ['Returned', 'Damaged', 'Lost'], true)): ?>
                                        <a href="retire.php?id=<?= urlencode($loan['EquipmentID']) ?>"
                                           onclick="return confirm('Retire equipment record <?= htmlspecialchars($loan['EquipmentID']) ?> from the database?');"
                                           class="btn btn-danger-red" style="font-size: 0.78rem; padding: 0.35rem 0.75rem;">
                                            Retire
                                        </a>
                                    <?php else: ?>
                                        <span style="font-size: 0.82rem; color: var(--text-muted);">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
    <!-- Admin Only: Master Equipment Catalog Stock Overview -->
    <div class="section-title-wrap" style="margin-bottom: 0.85rem;">
        <h2 style="font-size: 1.2rem; font-weight: 700; margin: 0; color: var(--text-color);">
            📦 Campus Equipment Catalog &amp; Real-Time Stock
        </h2>
        <p style="font-size: 0.88rem; color: var(--text-muted); margin: 0.2rem 0 0 0;">
            Inventory availability across sports complexes and academic study blocks.
        </p>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.25rem; margin-bottom: 2rem;">
        <?php foreach ($catalog as $groupName => $items): ?>
            <div class="ui-card" style="border-top: 4px solid <?= $groupName === 'Sports Gear' ? '#16a34a' : ($groupName === 'AV Accessories' ? '#2563eb' : '#f59e0b') ?>; border-radius: 12px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                    <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                        <?= htmlspecialchars($groupName) ?>
                    </h3>
                    <span class="pill-badge pill-open">
                        <?= count($items) ?> items
                    </span>
                </div>

                <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                    <?php foreach ($items as $item): ?>
                        <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem;">
                            <div>
                                <div style="font-weight: 700; font-size: 0.95rem; color: var(--text-color);">
                                    <?= htmlspecialchars($item['name']) ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--text-muted); margin-top: 2px;">
                                    <?= htmlspecialchars($item['desc']) ?>
                                </div>
                            </div>
                            <div style="text-align: right; white-space: nowrap;">
                                <div style="font-size: 1.05rem; font-weight: 800; color: <?= $item['available_stock'] > 0 ? '#16a34a' : '#dc2626' ?>;">
                                    <?= (int)$item['available_stock'] ?> / <?= (int)$item['stock'] ?>
                                </div>
                                <div style="font-size: 0.75rem; color: var(--text-muted);">
                                    <?= htmlspecialchars($item['unit']) ?> free
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<script>
function applyEquipmentFilters() {
    var keyword  = (document.getElementById('filterSearch')?.value || '').trim().toLowerCase();
    var category = document.getElementById('filterCategory')?.value || 'ALL';
    var status   = document.getElementById('filterStatus')?.value || 'ALL';

    var visibleCount = 0;
    document.querySelectorAll('.eq-loan-row').forEach(function (row) {
        var matchSearch   = !keyword || (row.getAttribute('data-search') || '').includes(keyword);
        var matchCategory = (category === 'ALL') || (row.getAttribute('data-category') === category);
        var matchStatus   = (status === 'ALL') || (row.getAttribute('data-status') === status);

        var show = matchSearch && matchCategory && matchStatus;
        row.style.display = show ? '' : 'none';
        if (show) visibleCount++;
    });

    var countEl = document.getElementById('eqLoanCount');
    if (countEl) countEl.textContent = visibleCount;
}

function resetEquipmentFilters() {
    var s  = document.getElementById('filterSearch');
    var c  = document.getElementById('filterCategory');
    var st = document.getElementById('filterStatus');
    if (s) s.value = '';
    if (c) {
        c.value = 'ALL';
        c.dispatchEvent(new Event('change'));
    }
    if (st) {
        st.value = 'ALL';
        st.dispatchEvent(new Event('change'));
    }
    applyEquipmentFilters();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
