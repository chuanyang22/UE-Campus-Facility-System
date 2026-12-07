<?php
/**
 * Module 4: Complimentary Equipment Borrowing & Inventory Management (Retrieve)
 * AMCS2194 Mini Project — Process 4.2
 * Student 3: Shivendra
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
AuthService::enforceCsrf('index.php?tab=catalog');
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
$activeTab   = ($isAdmin && ($_GET['tab'] ?? '') === 'catalog') ? 'catalog' : 'logs';

// Handle Admin Catalog CRUD POST actions
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));
    $res = null;

    if ($postAction === 'add_catalog') {
        $catData = $_POST;
        if (($catData['Category'] ?? '') === '__CUSTOM__') {
            $catData['Category'] = trim((string)($_POST['CustomCategory'] ?? ''));
        }
        $res = $eqService->addCatalogItem($catData);
    } elseif ($postAction === 'update_catalog') {
        $catId = (int)($_POST['CatalogID'] ?? 0);
        $catData = $_POST;
        if (($catData['Category'] ?? '') === '__CUSTOM__') {
            $catData['Category'] = trim((string)($_POST['CustomCategory'] ?? ''));
        }
        $res = $eqService->updateCatalogItem($catId, $catData);
    } elseif ($postAction === 'delete_catalog') {
        $catId = (int)($_POST['CatalogID'] ?? 0);
        $res = $eqService->deleteCatalogItem($catId);
    }

    if ($res !== null) {
        AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);
        header('Location: index.php?tab=catalog');
        exit;
    }
}

// Filter parameters
$filters = [
    'search'     => trim((string)($_GET['search'] ?? '')),
    'category'   => trim((string)($_GET['category'] ?? 'ALL')),
    'status'     => trim((string)($_GET['status'] ?? 'ALL')),
    'booking_id' => trim((string)($_GET['booking_id'] ?? '')),
];

// Admins oversee all campus equipment records; Students/Staff only see their own borrow records
$targetUser   = $isAdmin ? null : $currentUser['UserID'];
$loans        = $eqService->getAllLoans($filters, $targetUser);
$stats        = $isAdmin ? $eqService->getStatistics(null) : [];
$catalog      = $isAdmin ? $eqService->getCatalog() : [];
$eqCategories = $eqService->getCatalogCategories();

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
        <?php if ($isAdmin): ?>
            <div style="display: inline-flex; background: var(--bg-soft, #f1f5f9); border: 1px solid var(--border-color); border-radius: 10px; padding: 3px; gap: 3px;">
                <a href="index.php?tab=logs"
                   class="btn <?= $activeTab === 'logs' ? 'btn-primary-blue' : '' ?>"
                   style="height: 34px; padding: 0 0.95rem; font-size: 0.85rem; border-radius: 7px; font-weight: 600; <?= $activeTab !== 'logs' ? 'background: transparent; color: var(--text-heading); border-color: transparent;' : '' ?>">
                    📋 Borrow Logs
                </a>
                <a href="index.php?tab=catalog"
                   class="btn <?= $activeTab === 'catalog' ? 'btn-primary-blue' : '' ?>"
                   style="height: 34px; padding: 0 0.95rem; font-size: 0.85rem; border-radius: 7px; font-weight: 600; <?= $activeTab !== 'catalog' ? 'background: transparent; color: var(--text-heading); border-color: transparent;' : '' ?>">
                    📦 Manage Equipment Catalog
                </a>
            </div>
        <?php else: ?>
            <a href="borrow.php" class="btn btn-primary-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600; box-sizing: border-box;">
                + Request Equipment
            </a>
        <?php endif; ?>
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

<?php if (!$isAdmin || $activeTab === 'logs'): ?>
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
                <?php foreach ($eqCategories as $catOpt): ?>
                    <option value="<?= htmlspecialchars($catOpt) ?>" <?= $filters['category'] === $catOpt ? 'selected' : '' ?>>
                        <?= htmlspecialchars($catOpt) ?>
                    </option>
                <?php endforeach; ?>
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
                <?= $isAdmin ? 'All active and past complimentary equipment borrow records across campus.' : 'Equipment borrowed under your facility bookings.' ?>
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
            <table class="ui-table eq-table" style="width: 100%; table-layout: auto;">
                <thead>
                    <tr>
                        <th style="padding: 0.8rem 1.1rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Ref</th>
                        <th style="padding: 0.8rem 1rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Equipment Item</th>
                        <th style="padding: 0.8rem 0.85rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Category</th>
                        <th style="padding: 0.8rem 0.6rem; text-align: center; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Qty</th>
                        <th style="padding: 0.8rem 1rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Booking &amp; Venue</th>
                        <?php if ($isAdmin): ?>
                            <th style="padding: 0.8rem 1rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Borrower</th>
                        <?php endif; ?>
                        <th style="padding: 0.8rem 0.85rem; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Status</th>
                        <th style="padding: 0.8rem 1.1rem; text-align: left; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em;">Action</th>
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
                            <td style="padding: 0.9rem 1.1rem; white-space: nowrap;">
                                <strong style="color: var(--primary-blue); font-size: 0.9rem;"><?= htmlspecialchars($loan['EquipmentID']) ?></strong>
                            </td>
                            <td style="padding: 0.9rem 1rem;">
                                <div style="font-weight: 700; color: var(--text-color); font-size: 0.92rem;">
                                    <?= htmlspecialchars($loan['ItemName']) ?>
                                </div>
                            </td>
                            <td style="padding: 0.9rem 0.85rem; white-space: nowrap;">
                                <span class="pill-badge pill-open" style="font-size: 0.75rem;">
                                    <?= htmlspecialchars($loan['Category']) ?>
                                </span>
                            </td>
                            <td style="padding: 0.9rem 0.6rem; text-align: center; font-weight: 700; white-space: nowrap;">
                                <?= (int)$loan['BorrowedQty'] ?>
                            </td>
                            <td style="padding: 0.9rem 1rem;">
                                <div>
                                    <a href="../booking/receipt.php?id=<?= urlencode($loan['BookingID']) ?>" style="font-weight: 700; color: var(--primary-blue); text-decoration: none; font-size: 0.9rem;">
                                        <?= htmlspecialchars($loan['BookingID']) ?>
                                    </a>
                                </div>
                                <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;">
                                    <?= htmlspecialchars($loan['FacilityName']) ?> &bull; <?= htmlspecialchars(date('d M Y', strtotime($loan['BookingDate']))) ?>
                                </div>
                            </td>
                            <?php if ($isAdmin): ?>
                                <td style="padding: 0.9rem 1rem;">
                                    <div style="font-weight: 600; color: var(--text-color); font-size: 0.9rem;"><?= htmlspecialchars($loan['BorrowerName']) ?></div>
                                    <div style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($loan['UserID']) ?></div>
                                </td>
                            <?php endif; ?>
                            <td style="padding: 0.9rem 0.85rem; white-space: nowrap;">
                                <span class="pill-badge <?= $statusBadge ?>">
                                    <?= htmlspecialchars($loan['BorrowStatus']) ?>
                                </span>
                            </td>
                            <td style="padding: 0.9rem 1.1rem; text-align: left; white-space: nowrap;">
                                <div style="display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap;">
                                    <a href="receipt.php?id=<?= urlencode($loan['EquipmentID']) ?>" class="btn btn-cancel" style="font-size: 0.78rem; padding: 0.35rem 0.65rem;">
                                        Receipt
                                    </a>
                                    <?php if ($isAdmin): ?>
                                        <?php if ($loan['BorrowStatus'] === 'Borrowed'): ?>
                                            <a href="return.php?id=<?= urlencode($loan['EquipmentID']) ?>" class="btn btn-outline-blue" style="font-size: 0.78rem; padding: 0.35rem 0.7rem;">
                                                Inspect Return
                                            </a>
                                        <?php elseif (in_array($loan['BorrowStatus'], ['Returned', 'Damaged', 'Lost'], true)): ?>
                                            <form method="POST" action="retire.php" style="margin: 0;" onsubmit="return confirm(<?= js_attr('Retire equipment record ' . $loan['EquipmentID'] . ' from the database?') ?>);">
                                                <input type="hidden" name="id" value="<?= htmlspecialchars($loan['EquipmentID']) ?>">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(AuthService::getCsrfToken()) ?>">
                                                <button type="submit" class="btn btn-danger-red" style="font-size: 0.78rem; padding: 0.35rem 0.7rem;">
                                                    Retire
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php elseif ($loan['BorrowStatus'] === 'Borrowed' && !in_array($loan['BookingStatus'], ['Checked-In', 'Completed'], true) && strtotime($loan['BookingDate'] . ' ' . $loan['EndTime']) > time()): ?>
                                        <form method="POST" action="cancel.php" style="margin: 0;" onsubmit="return confirm(<?= js_attr('Cancel borrowed item ' . $loan['ItemName'] . ' (' . $loan['EquipmentID'] . ')?') ?>);">
                                            <input type="hidden" name="id" value="<?= htmlspecialchars($loan['EquipmentID']) ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(AuthService::getCsrfToken()) ?>">
                                            <button type="submit" class="btn btn-danger-red" style="font-size: 0.78rem; padding: 0.35rem 0.65rem;">
                                                Cancel
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php else: ?>
    <!-- Admin: Manage Equipment Catalog (Full CRUD) -->
    <div class="section-title-wrap" style="margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <h2 style="font-size: 1.25rem; font-weight: 800; margin: 0; color: var(--text-heading);">
                📦 Equipment Catalog &amp; Stock Management
            </h2>
            <p style="font-size: 0.88rem; color: var(--text-muted); margin: 0.2rem 0 0 0;">
                Add new equipment, adjust total stock quantities, categorize items, or remove unused gear.
            </p>
        </div>
        <button type="button" onclick="openEqCatalogModal('add')" class="btn btn-primary-blue" style="height: 40px; padding: 0 1.2rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600;">
            + Add Equipment
        </button>
    </div>

    <?php if (empty($catalog)): ?>
        <div class="ui-card" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
            No equipment items in the catalog yet. Click <strong>+ Add Equipment</strong> to create one.
        </div>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.25rem; margin-bottom: 2rem;">
            <?php foreach ($catalog as $groupName => $items): ?>
                <?php
                    $accentColor = match ($groupName) {
                        'Sports Gear'    => '#16a34a',
                        'AV Accessories' => '#2563eb',
                        'Stationery'     => '#f59e0b',
                        default          => '#7c3aed',
                    };
                ?>
                <div class="ui-card" style="margin: 0; border-top: 4px solid <?= $accentColor ?>; border-radius: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                        <h3 style="margin: 0; font-size: 1.1rem; font-weight: 700; color: var(--text-heading);">
                            <?= htmlspecialchars($groupName) ?>
                        </h3>
                        <span class="pill-badge pill-open">
                            <?= count($items) ?> items
                        </span>
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 0.9rem;">
                        <?php foreach ($items as $item): ?>
                            <div style="padding-bottom: 0.85rem; border-bottom: 1px solid var(--border-color); display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem;">
                                <div style="min-width: 0; flex: 1;">
                                    <div style="font-weight: 700; font-size: 0.95rem; color: var(--text-heading);">
                                        <?= htmlspecialchars($item['name']) ?>
                                    </div>
                                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 2px;">
                                        Venue: <strong><?= htmlspecialchars($item['suitable']) ?></strong>
                                        <?php if ($item['desc'] !== ''): ?>
                                            &bull; <?= htmlspecialchars($item['desc']) ?>
                                        <?php endif; ?>
                                    </div>
                                    <div style="display: flex; gap: 0.45rem; margin-top: 0.55rem;">
                                        <button type="button"
                                                onclick='openEqCatalogModal("edit", <?= json_encode([
                                                    "CatalogID"   => $item["catalog_id"],
                                                    "ItemName"    => $item["name"],
                                                    "Category"    => $item["category"],
                                                    "TotalStock"  => $item["stock"],
                                                    "UnitLabel"   => $item["unit"],
                                                    "SuitableFor" => $item["suitable"],
                                                    "Description" => $item["desc"],
                                                ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                                class="btn btn-outline-blue"
                                                style="font-size: 0.76rem; padding: 0.25rem 0.65rem;">
                                            Edit / Stock
                                        </button>
                                        <form method="POST" style="margin: 0;" onsubmit="return confirm(<?= js_attr('Delete ' . $item['name'] . ' from the catalog?') ?>);">
                                            <input type="hidden" name="action" value="delete_catalog">
                                            <input type="hidden" name="CatalogID" value="<?= (int)$item['catalog_id'] ?>">
                                            <button type="submit" class="btn btn-danger-red" style="font-size: 0.76rem; padding: 0.25rem 0.65rem;">
                                                Delete
                                            </button>
                                        </form>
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

    <!-- Add / Edit Equipment Catalog Modal -->
    <div id="eqCatalogModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 1rem;">
        <div style="background: var(--card-bg); color: var(--text-heading); border: 1px solid var(--border-color); border-radius: 16px; max-width: 520px; width: 100%; padding: 1.65rem; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.25);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                <h3 id="eqModalTitle" style="margin: 0; font-size: 1.2rem; font-weight: 800;">Add Equipment Item</h3>
                <button type="button" onclick="closeEqCatalogModal()" style="background: none; border: none; font-size: 1.35rem; cursor: pointer; color: var(--text-muted);">&times;</button>
            </div>

            <form method="POST" id="eqCatalogForm">
                <input type="hidden" name="action" id="eqFormAction" value="add_catalog">
                <input type="hidden" name="CatalogID" id="eqFormCatalogId" value="">

                <div class="form-group">
                    <label for="eqFormName">Equipment Name *</label>
                    <input type="text" id="eqFormName" name="ItemName" class="form-control" maxlength="120" required placeholder="e.g. Table Tennis Paddle Set">
                </div>

                <div class="form-grid-2col">
                    <div class="form-group">
                        <label for="eqFormCategory">Category *</label>
                        <select id="eqFormCategory" name="Category" class="form-select" onchange="toggleEqCustomCategory(this.value)">
                            <?php foreach ($eqCategories as $catOpt): ?>
                                <option value="<?= htmlspecialchars($catOpt) ?>"><?= htmlspecialchars($catOpt) ?></option>
                            <?php endforeach; ?>
                            <option value="__CUSTOM__">+ Create New Category...</option>
                        </select>
                        <input type="text" id="eqFormCustomCategory" name="CustomCategory" class="form-control" maxlength="60" placeholder="Enter new category name..." style="display: none; margin-top: 0.45rem;">
                    </div>

                    <div class="form-group">
                        <label for="eqFormSuitable">Suitable Venue *</label>
                        <select id="eqFormSuitable" name="SuitableFor" class="form-select">
                            <option value="All">All Venues</option>
                            <option value="Sports">Sports Only</option>
                            <option value="Academic">Academic Only</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid-2col">
                    <div class="form-group">
                        <label for="eqFormStock">Total Stock *</label>
                        <input type="number" id="eqFormStock" name="TotalStock" class="form-control" min="0" max="1000" value="10" required>
                    </div>

                    <div class="form-group">
                        <label for="eqFormUnit">Unit Label *</label>
                        <input type="text" id="eqFormUnit" name="UnitLabel" class="form-control" maxlength="30" value="units" placeholder="e.g. pairs, units, sets" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="eqFormDesc">Description</label>
                    <textarea id="eqFormDesc" name="Description" class="form-control" rows="2" maxlength="500" placeholder="Short description of this item..."></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 0.65rem; margin-top: 1rem;">
                    <button type="button" onclick="closeEqCatalogModal()" class="btn btn-cancel">Cancel</button>
                    <button type="submit" id="eqFormSubmitBtn" class="btn btn-primary-blue" style="font-weight: 700;">Save Equipment</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
function toggleEqCustomCategory(val) {
    var inp = document.getElementById('eqFormCustomCategory');
    if (inp) {
        inp.style.display = (val === '__CUSTOM__') ? 'block' : 'none';
        inp.required = (val === '__CUSTOM__');
    }
}

function openEqCatalogModal(mode, item) {
    var modal = document.getElementById('eqCatalogModal');
    if (!modal) return;
    var isEdit = (mode === 'edit' && item);

    document.getElementById('eqModalTitle').textContent = isEdit ? 'Edit Equipment: ' + item.ItemName : 'Add New Equipment';
    document.getElementById('eqFormAction').value = isEdit ? 'update_catalog' : 'add_catalog';
    document.getElementById('eqFormCatalogId').value = isEdit ? item.CatalogID : '';
    document.getElementById('eqFormName').value = isEdit ? item.ItemName : '';
    document.getElementById('eqFormStock').value = isEdit ? item.TotalStock : 10;
    document.getElementById('eqFormUnit').value = isEdit ? item.UnitLabel : 'units';
    document.getElementById('eqFormDesc').value = isEdit ? (item.Description || '') : '';
    document.getElementById('eqFormSubmitBtn').textContent = isEdit ? 'Save Changes' : 'Add Equipment';

    var catSel = document.getElementById('eqFormCategory');
    if (catSel) {
        catSel.value = isEdit ? item.Category : (catSel.options[0] ? catSel.options[0].value : '');
        catSel.dispatchEvent(new Event('change'));
    }
    var suitSel = document.getElementById('eqFormSuitable');
    if (suitSel) {
        suitSel.value = isEdit ? item.SuitableFor : 'All';
        suitSel.dispatchEvent(new Event('change'));
    }
    toggleEqCustomCategory(catSel ? catSel.value : '');
    modal.style.display = 'flex';
}

function closeEqCatalogModal() {
    var modal = document.getElementById('eqCatalogModal');
    if (modal) modal.style.display = 'none';
}
function applyEquipmentFilters() {
    var keyword  = (document.getElementById('filterSearch')?.value || '').trim().toLowerCase();
    var category = document.getElementById('filterCategory')?.value || 'ALL';
    var status   = document.getElementById('filterStatus')?.value || 'ALL';

    var visibleCount = 0;
    document.querySelectorAll('.eq-loan-row').forEach(function (row) {
        var matchSearch   = !keyword || (row.getAttribute('data-search') || '').includes(keyword) || (row.textContent || '').toLowerCase().includes(keyword);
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
