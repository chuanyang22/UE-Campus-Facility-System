<?php
/**
 * Facility Catalog & Directory Management
 * AMCS2194 Mini Project — Module 2 (FR-2.2 Retrieve)
 * Student 1: Tee Chuan Yang
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/FacilityService.php';

$pageTitle = 'Facility Catalog & Directory — UE Campus Facility Booking System';
$activeNav = 'facility_dir';

$facilityService = new FacilityService();
if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

$isLoggedIn      = AuthService::isLoggedIn();
$isAdmin         = AuthService::isAdmin();

// Allow Admins to pick a venue on behalf of a selected user (?for_user_id=...)
$forUser = null;
$requestedForUserId = trim((string)($_GET['for_user_id'] ?? ''));
if ($isAdmin && $requestedForUserId !== '') {
    $uStmt = getDB()->prepare("SELECT UserID, FullName FROM user WHERE UserID = ? AND AccountStatus = 'Active' AND UserRole IN ('Student', 'Staff') LIMIT 1");
    $uStmt->execute([$requestedForUserId]);
    $forUser = $uStmt->fetch() ?: null;
}
$forUserQuery = $forUser ? '&for_user_id=' . urlencode($forUser['UserID']) : '';

$filters = [
    'search'       => $_GET['search'] ?? '',
    'category'     => $_GET['category'] ?? '',
    'min_capacity' => $_GET['min_capacity'] ?? '',
    'aircond'      => $_GET['aircond'] ?? '',
    'status'       => $_GET['status'] ?? '',
];

$facilities = $facilityService->getFacilities($filters);
$stats      = $facilityService->getStatistics();

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">Facility Catalog &amp; Directory</h1>
        <p class="page-subtitle">Browse all campus academic rooms and sports courts, filter by capacity or air-conditioning, and view live status.</p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="floor_plan.php" class="btn btn-outline-blue">&#128506; Interactive Floor Plan</a>
        <?php if ($isAdmin && !$forUser): ?>
            <a href="usage_report.php" class="btn btn-outline-blue">&#128202; Usage Report</a>
            <a href="manage.php?mode=create" class="btn btn-primary-blue">+ Add New Facility</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($forUser): ?>
    <div style="background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; border-radius: 10px; padding: 0.9rem 1.2rem; margin-bottom: 1.25rem; font-size: 0.92rem; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
        <div>
            <strong>Admin Assisted Booking:</strong> Select a venue below to book on behalf of
            <strong><?= htmlspecialchars($forUser['FullName']) ?> (<?= htmlspecialchars($forUser['UserID']) ?>)</strong>.
        </div>
        <a href="../booking/index.php?user_id=<?= urlencode($forUser['UserID']) ?>" class="btn btn-outline-blue" style="padding: 0.35rem 0.75rem; font-size: 0.82rem; background: #fff;">
            ← Back to User Bookings
        </a>
    </div>
<?php endif; ?>

<?php if ($isAdmin && !$forUser): ?>
    <!-- 4 Stat Metric Counters (Admin Only) -->
    <div class="stat-row-4">
        <div class="stat-box">
            <div class="stat-box-title">Total Facilities</div>
            <div class="stat-box-num num-black"><?= $stats['total_facilities'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Available</div>
            <div class="stat-box-num num-green"><?= $stats['available_count'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Under Maintenance</div>
            <div class="stat-box-num num-amber"><?= $stats['maintenance_count'] ?></div>
        </div>
        <div class="stat-box">
            <div class="stat-box-title">Closed / Archived</div>
            <div class="stat-box-num num-red"><?= $stats['closed_count'] ?></div>
        </div>
    </div>
<?php endif; ?>

<!-- Filter Bar Card -->
<div class="ui-card" style="padding: 1.1rem 1.25rem; margin-bottom: 1.5rem;">
    <form method="GET" onsubmit="return false;" style="display: flex; gap: 0.65rem; align-items: flex-end; flex-wrap: wrap;">
        <div style="flex: 2; min-width: 180px;">
            <label for="fSearch" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Search</label>
            <input type="text" id="fSearch" name="search" class="form-control"
                   style="height: 42px; box-sizing: border-box;"
                   oninput="applyFacilityDirFilters()"
                   placeholder="ID, name, or block..."
                   value="<?= htmlspecialchars($filters['search']) ?>">
        </div>
        <div style="flex: 1; min-width: 105px;">
            <label for="fCategory" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Category</label>
            <select id="fCategory" name="category" class="form-select" onchange="applyFacilityDirFilters()">
                <option value="">All</option>
                <option value="Academic" <?= $filters['category'] === 'Academic' ? 'selected' : '' ?>>Academic</option>
                <option value="Sports" <?= $filters['category'] === 'Sports' ? 'selected' : '' ?>>Sports</option>
            </select>
        </div>
        <div style="flex: 1; min-width: 105px;">
            <label for="fCap" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Min Capacity</label>
            <select id="fCap" name="min_capacity" class="form-select" onchange="applyFacilityDirFilters()">
                <option value="">Any</option>
                <option value="4" <?= $filters['min_capacity'] === '4' ? 'selected' : '' ?>>4+ pax</option>
                <option value="6" <?= $filters['min_capacity'] === '6' ? 'selected' : '' ?>>6+ pax</option>
                <option value="8" <?= $filters['min_capacity'] === '8' ? 'selected' : '' ?>>8+ pax</option>
                <option value="10" <?= $filters['min_capacity'] === '10' ? 'selected' : '' ?>>10+ pax</option>
            </select>
        </div>
        <div style="flex: 1; min-width: 105px;">
            <label for="fAircond" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Air-Cond</label>
            <select id="fAircond" name="aircond" class="form-select" onchange="applyFacilityDirFilters()">
                <option value="">Any</option>
                <option value="1" <?= $filters['aircond'] === '1' ? 'selected' : '' ?>>Yes (A/C)</option>
                <option value="0" <?= $filters['aircond'] === '0' ? 'selected' : '' ?>>No (Open)</option>
            </select>
        </div>
        <div style="flex: 1; min-width: 115px;">
            <label for="fStatus" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Status</label>
            <select id="fStatus" name="status" class="form-select" onchange="applyFacilityDirFilters()">
                <option value="">All</option>
                <option value="Available" <?= $filters['status'] === 'Available' ? 'selected' : '' ?>>Available</option>
                <option value="Under Maintenance" <?= $filters['status'] === 'Under Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                <option value="Closed" <?= $filters['status'] === 'Closed' ? 'selected' : '' ?>>Closed</option>
            </select>
        </div>
        <div style="display: flex; flex-shrink: 0;">
            <button type="button" onclick="resetFacilityDirFilters()" class="btn btn-cancel" style="height: 42px; padding: 0 1.15rem; box-sizing: border-box; white-space: nowrap;">Reset</button>
        </div>
    </form>
</div>

<!-- Facility Card Grid (Browse Facilities Style) -->
<?php if (empty($facilities)): ?>
    <div class="ui-card" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
        No facilities found matching your filter criteria.
    </div>
<?php else: ?>
    <?php
        $cardsToRender = [];
        foreach ($facilities as $f) {
            $cardsToRender[] = [
                'is_group'        => false,
                'display_name'    => $f['FacilityName'],
                'group_param'     => $f['FacilityName'],
                'facility_id'     => $f['FacilityID'],
                'category'        => $f['Category'],
                'location'        => $f['LocationBlock'],
                'capacity'        => (int)$f['Capacity'],
                'has_aircond'     => ((int)$f['HasAircond'] === 1),
                'operating_hours' => $f['OperatingHours'],
                'avail_count'     => $f['AvailabilityStatus'] === 'Available' ? 1 : 0,
                'total_count'     => 1,
                'maint_names'     => $f['AvailabilityStatus'] !== 'Available' ? [$f['FacilityName']] : [],
                'status_label'    => $f['AvailabilityStatus'],
            ];
        }
    ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 1.25rem;">
        <?php foreach ($cardsToRender as $card): ?>
            <?php
                $isAvailable = ($card['avail_count'] > 0);
                $isMaint     = (!$isAvailable && $card['status_label'] === 'Under Maintenance');
                $isSports    = ($card['category'] === 'Sports');
                $catStyle    = $isSports
                    ? 'color: #c2410c; background: #fff7ed;'
                    : 'color: #2563eb; background: #eff6ff;';
                $statusBadge = $isAvailable ? 'pill-low' : ($isMaint ? 'pill-medium' : 'pill-critical');
                $statusIcon  = $isAvailable ? '&#10003;' : ($isMaint ? '&#9888;' : '&#10005;');
                $searchBlob  = strtolower(trim($card['facility_id'] . ' ' . $card['display_name'] . ' ' . $card['location'] . ' ' . $card['category']));
            ?>
            <div class="ui-card fac-dir-card"
                 data-search="<?= htmlspecialchars($searchBlob) ?>"
                 data-category="<?= htmlspecialchars($card['category']) ?>"
                 data-capacity="<?= (int)$card['capacity'] ?>"
                 data-aircond="<?= $card['has_aircond'] ? '1' : '0' ?>"
                 data-status="<?= htmlspecialchars($card['status_label']) ?>"
                 style="margin: 0; padding: 1.45rem; display: flex; flex-direction: column; justify-content: space-between; border-radius: 12px;">
                <div>
                    <!-- Top Category & Status Badges -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem;">
                        <span style="font-size: 0.78rem; font-weight: 700; padding: 0.22rem 0.65rem; border-radius: 6px; <?= $catStyle ?>">
                            <?= htmlspecialchars($card['category']) ?>
                        </span>
                        <span class="pill-badge <?= $statusBadge ?>" style="font-size: 0.78rem;">
                            <?= $statusIcon ?>
                            <?php if ($isAvailable && $card['total_count'] > 1): ?>
                                <?= $card['avail_count'] ?> / <?= $card['total_count'] ?> Available
                            <?php else: ?>
                                <?= htmlspecialchars($card['status_label']) ?>
                            <?php endif; ?>
                        </span>
                    </div>

                    <!-- Facility Name & Location -->
                    <h3 style="font-size: 1.15rem; font-weight: 800; color: var(--text-heading); margin: 0 0 0.3rem 0;">
                        <?= htmlspecialchars($card['display_name']) ?>
                    </h3>
                    <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.85rem;">
                        <?php if ($card['is_group']): ?>
                            <?= $card['total_count'] ?> <?= $isSports ? 'Courts' : 'Rooms' ?> &bull; <?= htmlspecialchars($card['location']) ?>
                        <?php else: ?>
                            <?= htmlspecialchars($card['facility_id']) ?> &bull; <?= htmlspecialchars($card['location']) ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($card['is_group'] && !empty($card['maint_names']) && $isAvailable): ?>
                        <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; border-radius: 10px; padding: 0.4rem 0.65rem; font-size: 0.78rem; font-weight: 600; margin-bottom: 0.75rem;">
                            &#9888; Under Maintenance: <?= htmlspecialchars(implode(', ', $card['maint_names'])) ?>
                        </div>
                    <?php endif; ?>

                    <!-- Capacity, Air-Cond & Operating Hours -->
                    <div style="display: flex; flex-wrap: wrap; gap: 0.65rem 1rem; align-items: center; font-size: 0.83rem; color: var(--text-body); margin-bottom: 1.2rem; border-top: 1px solid var(--border-color); border-bottom: 1px solid var(--border-color); padding: 0.6rem 0;">
                        <div><strong>Capacity:</strong> <?= (int)$card['capacity'] ?> pax</div>
                        <div>&bull;</div>
                        <div><strong>Air-Cond:</strong> <?= $card['has_aircond'] ? 'Yes' : 'No' ?></div>
                        <div>&bull;</div>
                        <div><strong>Hours:</strong> <?= htmlspecialchars(FacilityService::formatOperatingHours((string)$card['operating_hours'])) ?></div>
                    </div>
                </div>

                <!-- Action Controls -->
                <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                    <?php if ($isAdmin && !$forUser): ?>
                        <a href="manage.php?id=<?= urlencode($card['facility_id']) ?>" class="btn btn-outline-blue" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; font-weight: 600;">
                            Manage / Edit
                        </a>
                    <?php elseif ($isAvailable): ?>
                        <?php if ($isLoggedIn): ?>
                            <a href="../../facility_details.php?group=<?= urlencode($card['group_param']) ?><?= htmlspecialchars($forUserQuery) ?>" class="btn btn-primary-blue" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; font-weight: 600;">
                                Book Now
                            </a>
                        <?php else: ?>
                            <a href="../user/login.php?redirect=<?= urlencode('facility_details.php?group=' . $card['group_param']) ?>" class="btn btn-primary-blue" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; font-weight: 600; text-align: center;">
                                Book Now
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <button type="button" disabled class="btn btn-cancel" style="flex: 1; padding: 0.5rem 0.75rem; font-size: 0.85rem; cursor: not-allowed; opacity: 0.6;">
                            Unavailable
                        </button>
                    <?php endif; ?>

                    <a href="../feedback/index.php?facility_id=<?= urlencode($card['facility_id']) ?>" class="btn btn-cancel" style="padding: 0.5rem 0.85rem; font-size: 0.85rem;">
                        Reviews
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="facDirEmptyMsg" class="ui-card" style="display: none; text-align: center; padding: 2.5rem; color: var(--text-muted); margin-top: 1.25rem;">
        No facilities found matching your filter criteria.
    </div>
<?php endif; ?>

<script>
function applyFacilityDirFilters() {
    var keyword  = (document.getElementById('fSearch')?.value || '').trim().toLowerCase();
    var category = document.getElementById('fCategory')?.value || '';
    var minCap   = parseInt(document.getElementById('fCap')?.value || '0', 10) || 0;
    var aircond  = document.getElementById('fAircond')?.value || '';
    var status   = document.getElementById('fStatus')?.value || '';

    var visible = 0;
    document.querySelectorAll('.fac-dir-card').forEach(function (card) {
        var cSearch   = card.getAttribute('data-search') || '';
        var cCategory = card.getAttribute('data-category') || '';
        var cCap      = parseInt(card.getAttribute('data-capacity') || '0', 10) || 0;
        var cAircond  = card.getAttribute('data-aircond') || '';
        var cStatus   = card.getAttribute('data-status') || '';

        var cText     = (card.textContent || '').toLowerCase();
        var ok = (!keyword || cSearch.includes(keyword) || cText.includes(keyword))
            && (!category || cCategory === category)
            && (!minCap || cCap >= minCap)
            && (aircond === '' || cAircond === aircond)
            && (!status || cStatus === status);

        card.style.display = ok ? 'flex' : 'none';
        if (ok) visible++;
    });

    var emptyEl = document.getElementById('facDirEmptyMsg');
    if (emptyEl) emptyEl.style.display = (visible === 0) ? 'block' : 'none';
}

function resetFacilityDirFilters() {
    var s = document.getElementById('fSearch');
    if (s) s.value = '';
    ['fCategory', 'fCap', 'fAircond', 'fStatus'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) {
            el.value = '';
            el.dispatchEvent(new Event('change'));
        }
    });
    applyFacilityDirFilters();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
