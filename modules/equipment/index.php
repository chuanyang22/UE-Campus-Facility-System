<?php
/**
 * Module 4: Complimentary Equipment Inventory & Loans Dashboard (Retrieve)
 * AMCS2194 Mini Project — Process 4.2
 * Student 3: Shivendra
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/EquipmentService.php';

$pageTitle = 'Complimentary Equipment Borrowing Management';
$activeNav = 'equipment';

$eqService   = new EquipmentService();
$currentUser = AuthService::getCurrentUser();
$isAdmin     = AuthService::isAdmin();
$isStaff     = AuthService::isMaintenanceStaff();

// Filter parameters
$filters = [
    'search'     => trim((string)($_GET['search'] ?? '')),
    'category'   => trim((string)($_GET['category'] ?? 'ALL')),
    'status'     => trim((string)($_GET['status'] ?? 'ALL')),
    'booking_id' => trim((string)($_GET['booking_id'] ?? '')),
];

// Role-based visibility
$viewAll = $isStaff && (isset($_GET['view_all']) ? $_GET['view_all'] === '1' : true);
$targetUser = $viewAll ? null : $currentUser['UserID'];

$loans   = $eqService->getAllLoans($filters, $targetUser);
$stats   = $eqService->getStatistics($targetUser);
$catalog = $eqService->getCatalog();

require_once __DIR__ . '/../../includes/header.php';
?>

<style>
.eq-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1rem;
    margin-bottom: 1.5rem;
}
@media (max-width: 960px) {
    .eq-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 560px) {
    .eq-stats-grid {
        grid-template-columns: 1fr;
    }
}
.eq-stat-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 1.15rem 1.25rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
}
.eq-stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.45rem;
}
.eq-stat-label {
    font-size: 0.85rem;
    font-weight: 600;
    color: var(--text-muted, #64748b);
}
.eq-stat-num {
    font-size: 1.75rem;
    font-weight: 800;
    line-height: 1.15;
    color: var(--text-color, #0f172a);
}
.eq-stat-sub {
    font-size: 0.78rem;
    color: var(--text-muted, #64748b);
    margin-top: 0.35rem;
}
.eq-filter-card {
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #e2e8f0);
    border-radius: 12px;
    padding: 1.15rem 1.25rem;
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
</style>

<!-- Header with Action Buttons -->
<div class="page-header-row">
    <div>
        <h1 class="page-title">Complimentary Equipment Borrowing &amp; Inventory</h1>
        <p class="page-subtitle">Borrow complimentary sports gear and AV equipment for your facility bookings at no charge (fees only apply if damaged or lost).</p>
    </div>
    <div style="display: flex; gap: 0.65rem; align-items: center; flex-wrap: wrap;">
        <a href="borrow.php" class="btn btn-primary-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
            + Request Equipment
        </a>
        <a href="../booking/index.php" class="btn btn-outline-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; gap: 0.4rem; box-sizing: border-box;">
            📅 Facility Bookings
        </a>
        <a href="../../index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
            ← Home
        </a>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="eq-stats-grid">
    <div class="eq-stat-card" style="border-top: 3px solid #2563eb;">
        <div class="eq-stat-top">
            <span class="eq-stat-label">Total Borrow Records</span>
            <span style="font-size: 0.75rem; font-weight: 600; color: #2563eb; background: #eff6ff; padding: 2px 8px; border-radius: 999px;">All</span>
        </div>
        <div class="eq-stat-num stat-blue"><?= (int)$stats['total'] ?></div>
        <div class="eq-stat-sub">
            <?= $viewAll ? 'All campus borrowed items' : 'Your personal borrowed items' ?>
        </div>
    </div>

    <div class="eq-stat-card" style="border-top: 3px solid #eab308;">
        <div class="eq-stat-top">
            <span class="eq-stat-label">Currently Borrowed</span>
            <span style="font-size: 0.75rem; font-weight: 600; color: #a16207; background: #fefce8; padding: 2px 8px; border-radius: 999px;">Active</span>
        </div>
        <div class="eq-stat-num stat-yellow"><?= (int)$stats['active'] ?></div>
        <div class="eq-stat-sub">In custody of users</div>
    </div>

    <div class="eq-stat-card" style="border-top: 3px solid #16a34a;">
        <div class="eq-stat-top">
            <span class="eq-stat-label">Returned in Good Order</span>
            <span style="font-size: 0.75rem; font-weight: 600; color: #15803d; background: #f0fdf4; padding: 2px 8px; border-radius: 999px;">Clear</span>
        </div>
        <div class="eq-stat-num stat-completed"><?= (int)$stats['returned'] ?></div>
        <div class="eq-stat-sub">Checked back into inventory</div>
    </div>

    <div class="eq-stat-card" style="border-top: 3px solid #dc2626;">
        <div class="eq-stat-top">
            <span class="eq-stat-label">Damaged / Lost Items</span>
            <span style="font-size: 0.75rem; font-weight: 600; color: #b91c1c; background: #fef2f2; padding: 2px 8px; border-radius: 999px;">Alert</span>
        </div>
        <div class="eq-stat-num stat-critical"><?= (int)$stats['damaged'] ?></div>
        <div class="eq-stat-sub">Requires repair or retirement</div>
    </div>
</div>

<!-- Filters Bar -->
<div class="eq-filter-card">
    <form method="GET" action="index.php" class="eq-filter-form" onsubmit="return false;" style="align-items: flex-end;">
        <?php if ($isStaff): ?>
            <input type="hidden" name="view_all" value="<?= $viewAll ? '1' : '0' ?>">
        <?php endif; ?>

        <div class="eq-filter-field" style="flex: 2.2; min-width: 220px;">
            <label class="form-label" for="filterSearch" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Search Equipment</label>
            <input type="text" id="filterSearch" name="search" class="form-control"
                   style="height: 42px; box-sizing: border-box;"
                   oninput="applyEquipmentFilters()"
                   placeholder="Item name, borrow ref (EQ-...), booking ID, borrower..."
                   value="<?= htmlspecialchars($filters['search']) ?>">
        </div>

        <div class="eq-filter-field" style="flex: 1.2; min-width: 155px;">
            <label class="form-label" for="filterCategory" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Category</label>
            <select id="filterCategory" name="category" class="form-select" onchange="applyEquipmentFilters()">
                <option value="ALL" <?= $filters['category'] === 'ALL' ? 'selected' : '' ?>>All Categories</option>
                <option value="Sports Gear" <?= $filters['category'] === 'Sports Gear' ? 'selected' : '' ?>>Sports Gear</option>
                <option value="AV Accessories" <?= $filters['category'] === 'AV Accessories' ? 'selected' : '' ?>>AV Accessories</option>
                <option value="Stationery" <?= $filters['category'] === 'Stationery' ? 'selected' : '' ?>>Stationery</option>
            </select>
        </div>

        <div class="eq-filter-field" style="flex: 1.2; min-width: 150px;">
            <label class="form-label" for="filterStatus" style="margin-bottom: 0; font-size: 0.82rem; font-weight: 600;">Borrow Status</label>
            <select id="filterStatus" name="status" class="form-select" onchange="applyEquipmentFilters()">
                <option value="ALL" <?= $filters['status'] === 'ALL' ? 'selected' : '' ?>>All Statuses</option>
                <option value="Borrowed" <?= $filters['status'] === 'Borrowed' ? 'selected' : '' ?>>Borrowed (Active)</option>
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

<!-- Loan Records Table -->
<div class="ui-card" style="padding: 0; overflow: hidden; margin-bottom: 2rem; border-radius: 12px;">
    <div style="padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                Equipment Custody &amp; Borrow Log (<span id="eqLoanCount"><?= count($loans) ?></span> records)
            </h3>
            <p style="margin: 0.2rem 0 0 0; font-size: 0.84rem; color: var(--text-muted);">
                Showing <?= $viewAll ? 'all active and past borrowed equipment campus-wide' : 'your personal borrowed items' ?>.
            </p>
        </div>

        <?php if ($isStaff): ?>
            <div>
                <?php if ($viewAll): ?>
                    <a href="index.php?view_all=0" class="btn btn-outline-blue" style="font-size: 0.82rem; padding: 0.35rem 0.75rem;">
                        👤 View Only My Borrowed Items
                    </a>
                <?php else: ?>
                    <a href="index.php?view_all=1" class="btn btn-outline-blue" style="font-size: 0.82rem; padding: 0.35rem 0.75rem; background: #eff6ff;">
                        🌐 View All Campus Borrowed Items
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($loans)): ?>
        <div style="padding: 3rem 1.5rem; text-align: center; color: var(--text-muted);">
            <div style="font-size: 2.25rem; margin-bottom: 0.5rem;">📦</div>
            <p style="font-size: 1.02rem; margin-bottom: 1rem;">No equipment borrow records match your current filters.</p>
            <a href="borrow.php" class="btn btn-primary-blue">Request Complimentary Equipment</a>
        </div>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table class="table-custom">
                <thead>
                    <tr>
                        <th style="width: 100px;">Borrow Ref</th>
                        <th>Equipment Item</th>
                        <th>Category</th>
                        <th style="text-align: center; width: 60px;">Qty</th>
                        <th>Linked Booking &amp; Venue</th>
                        <th>Borrower</th>
                        <th>Status</th>
                        <th>Return Condition</th>
                        <th style="text-align: right; width: 140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($loans as $loan): ?>
                        <?php
                        $statusClass = 'badge-confirmed';
                        if ($loan['BorrowStatus'] === 'Returned') $statusClass = 'badge-completed';
                        elseif ($loan['BorrowStatus'] === 'Damaged') $statusClass = 'badge-high';
                        elseif ($loan['BorrowStatus'] === 'Lost') $statusClass = 'badge-critical';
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
                            <td>
                                <strong style="color: #2563eb;"><?= htmlspecialchars($loan['EquipmentID']) ?></strong>
                            </td>
                            <td>
                                <div style="font-weight: 700; color: var(--text-color);">
                                    <?= htmlspecialchars($loan['ItemName']) ?>
                                </div>
                            </td>
                            <td>
                                <span style="font-size: 0.8rem; background: #f1f5f9; color: #475569; padding: 2px 7px; border-radius: 4px; font-weight: 600;">
                                    <?= htmlspecialchars($loan['Category']) ?>
                                </span>
                            </td>
                            <td style="text-align: center; font-weight: 700;">
                                <?= (int)$loan['BorrowedQty'] ?>
                            </td>
                            <td>
                                <div>
                                    <a href="../booking/receipt.php?id=<?= urlencode($loan['BookingID']) ?>" style="font-weight: 700; color: #2563eb;">
                                        <?= htmlspecialchars($loan['BookingID']) ?>
                                    </a>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--text-muted);">
                                    <?= htmlspecialchars($loan['FacilityName']) ?> (<?= htmlspecialchars(date('d M', strtotime($loan['BookingDate']))) ?>)
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($loan['BorrowerName']) ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-muted);"><?= htmlspecialchars($loan['UserID']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $statusClass ?>">
                                    <?= htmlspecialchars($loan['BorrowStatus']) ?>
                                </span>
                            </td>
                            <td>
                                <span style="font-size: 0.85rem; color: var(--text-color);">
                                    <?= htmlspecialchars($loan['ConditionOnReturn'] ?? '—') ?>
                                </span>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($isStaff && $loan['BorrowStatus'] === 'Borrowed'): ?>
                                    <a href="return.php?id=<?= urlencode($loan['EquipmentID']) ?>" class="btn btn-outline-blue" style="font-size: 0.78rem; padding: 0.35rem 0.65rem;">
                                        🔍 Inspect Return
                                    </a>
                                <?php elseif ($isAdmin && in_array($loan['BorrowStatus'], ['Returned', 'Damaged', 'Lost'], true)): ?>
                                    <a href="retire.php?id=<?= urlencode($loan['EquipmentID']) ?>"
                                       onclick="return confirm('Retire equipment record <?= htmlspecialchars($loan['EquipmentID']) ?> from the database?');"
                                       class="btn btn-danger-red" style="font-size: 0.78rem; padding: 0.35rem 0.65rem;">
                                        Retire
                                    </a>
                                <?php else: ?>
                                    <span style="font-size: 0.82rem; color: var(--text-muted);">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Master Equipment Catalog Stock Overview -->
<div class="section-title-wrap" style="margin-bottom: 0.85rem;">
    <h2 style="font-size: 1.25rem; font-weight: 700; margin: 0; color: var(--text-color);">
        📦 Available Campus Equipment Catalog &amp; Real-Time Stock
    </h2>
    <p style="font-size: 0.88rem; color: var(--text-muted); margin: 0.2rem 0 0 0;">
        Complimentary items available across sports complexes and academic study blocks.
    </p>
</div>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 1.25rem; margin-bottom: 2rem;">
    <?php foreach ($catalog as $groupName => $items): ?>
        <div class="ui-card" style="border-top: 4px solid <?= $groupName === 'Sports Gear' ? '#16a34a' : ($groupName === 'AV Accessories' ? '#2563eb' : '#f59e0b') ?>; border-radius: 12px;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-color);">
                    <?= htmlspecialchars($groupName) ?>
                </h3>
                <span style="font-size: 0.78rem; font-weight: 600; padding: 2px 8px; border-radius: 9999px; background: #f1f5f9; color: #475569;">
                    <?= count($items) ?> items
                </span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                <?php foreach ($items as $item): ?>
                    <div style="padding-bottom: 0.75rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: flex-start; gap: 0.5rem;">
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

            <div style="margin-top: 1rem; text-align: center;">
                <a href="borrow.php?category=<?= urlencode($groupName) ?>" class="btn btn-outline-blue" style="font-size: 0.85rem; padding: 0.4rem 0.9rem; width: 100%;">
                    Borrow from this Category &rarr;
                </a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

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