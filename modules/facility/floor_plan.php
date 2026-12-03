<?php
/**
 * Unique Feature: Interactive SVG Campus Floor Plan & Visual Selector
 * AMCS2194 Mini Project — Module 2 (FR-1.5 / Activity Diagram 2.1)
 * Student 1: Tee Chuan Yang
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/FacilityService.php';

$pageTitle = 'Interactive Campus Floor Plan — UE Campus Facility Booking System';
$activeNav = 'floor_plan';

$facilityService = new FacilityService();
$isLoggedIn      = AuthService::isLoggedIn();

$todayDate  = date('Y-m-d');
$maxDate    = date('Y-m-d', strtotime('+2 days'));
$targetDate = trim((string)($_GET['date'] ?? $todayDate));
if ($targetDate < $todayDate || $targetDate > $maxDate) {
    $targetDate = $todayDate;
}

$nowMins      = ((int)date('H')) * 60 + (int)date('i');
$nextSlotMins = (int)(ceil($nowMins / 30) * 30);
$earliestMin  = ($targetDate === $todayDate) ? max(8 * 60, $nextSlotMins) : 8 * 60;
if ($earliestMin > 20 * 60 + 30) {
    $earliestMin = 20 * 60 + 30;
}

$toMins = static function (string $hhmm): int {
    $parts = explode(':', $hhmm);
    return count($parts) >= 2 ? ((int)$parts[0] * 60 + (int)$parts[1]) : -1;
};
$toHHMM = static function (int $mins): string {
    return sprintf('%02d:%02d', intdiv($mins, 60), $mins % 60);
};
$toLabel = static function (int $mins): string {
    return date('g:i A', strtotime('1970-01-01 ' . sprintf('%02d:%02d:00', intdiv($mins, 60), $mins % 60)));
};

$reqStartMins = isset($_GET['start_time']) ? $toMins(trim((string)$_GET['start_time'])) : -1;
$startMins    = ($reqStartMins >= $earliestMin && $reqStartMins <= 20 * 60 + 30) ? $reqStartMins : $earliestMin;

$reqEndMins = isset($_GET['end_time']) ? $toMins(trim((string)$_GET['end_time'])) : -1;
$minEndMins = min(21 * 60, $startMins + 30);
$endMins    = ($reqEndMins >= $minEndMins && $reqEndMins <= 21 * 60) ? $reqEndMins : min(21 * 60, $startMins + 120);

$startTime  = $toHHMM($startMins);
$endTime    = $toHHMM($endMins);
$zoneFilter = trim((string)($_GET['zone'] ?? 'ALL'));

$floorData = $facilityService->getFloorPlanData($targetDate, $startTime, $endTime);

/**
 * Resolve which Building Zone a facility belongs to.
 * Existing seed locations map to the two main campus zones;
 * any new LocationBlock automatically creates its own Building Zone!
 */
function resolveBuildingZone(array $fac): string {
    $block = trim((string)($fac['LocationBlock'] ?? ''));
    $lower = strtolower($block);

    if (str_contains($lower, 'library block a')) {
        return 'Library Block A (Academic Rooms)';
    }
    if ($lower === 'sports complex hall 1' || $lower === 'outdoor sports zone') {
        return 'Sports Complex & Outdoor Zone';
    }
    return $block !== '' ? $block : 'Other Campus Facilities';
}

// Group all facilities by Building Zone
$allZones = [];
foreach ($floorData as $fid => $fac) {
    $zName = resolveBuildingZone($fac);
    $allZones[$zName][] = $fac;
}

// Build dropdown zone list from actual database facilities
$zoneOptions = array_keys($allZones);

// Filter zones based on selected Building Zone
$visibleZones = [];
foreach ($allZones as $zName => $items) {
    if ($zoneFilter === 'ALL' || $zoneFilter === $zName) {
        $visibleZones[$zName] = $items;
    }
}

// Compute dynamic SVG layout: up to 2 Building Zones per row, 2 rooms per row inside each zone
$zoneCount   = count($visibleZones);
$colsPerRow  = ($zoneCount <= 1) ? 1 : 2;
$zoneWidth   = 450;
$zoneGapX    = 20;
$zoneGapY    = 20;
$marginX     = 20;
$marginY     = 20;
$roomW       = 195;
$roomH       = 115;
$roomGapX    = 16;
$roomGapY    = 16;

$zoneBoxes = [];
$rowHeights = [];

$zIdx = 0;
foreach ($visibleZones as $zName => $items) {
    $zRow = intdiv($zIdx, $colsPerRow);
    $zCol = $zIdx % $colsPerRow;

    $roomRows = max(1, (int)ceil(count($items) / 2));
    $zHeight  = 65 + ($roomRows * $roomH) + (max(0, $roomRows - 1) * $roomGapY) + 22;

    if (!isset($rowHeights[$zRow]) || $zHeight > $rowHeights[$zRow]) {
        $rowHeights[$zRow] = $zHeight;
    }

    $zoneBoxes[] = [
        'name'  => $zName,
        'row'   => $zRow,
        'col'   => $zCol,
        'items' => $items,
    ];
    $zIdx++;
}

// Calculate Y offset for each row of Building Zones
$rowYOffsets = [];
$curY = $marginY;
foreach ($rowHeights as $rIdx => $rH) {
    $rowYOffsets[$rIdx] = $curY;
    $curY += $rH + $zoneGapY;
}

$svgWidth  = ($colsPerRow === 1) ? ($marginX * 2 + $zoneWidth) : ($marginX * 2 + $zoneWidth * 2 + $zoneGapX);
$svgHeight = max(240, $curY);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header-row">
    <div>
        <h1 class="page-title">Interactive Campus Floor Plan &amp; Visual Selector</h1>
        <p class="page-subtitle">Select a date and time window to inspect live room occupancy, then click any room or court to preview and book.</p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="index.php" class="btn btn-cancel">&larr; Facility Directory</a>
    </div>
</div>

<!-- Time Window & Zone Filter Bar -->
<style>
.fp-popup-menu {
    display: none;
    position: absolute;
    top: calc(100% + 6px);
    left: 0;
    right: 0;
    max-height: 220px;
    overflow-y: auto;
    background: var(--nav-bg, #fff);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.16);
    z-index: 950;
    padding: 0.35rem;
}
.fp-popup-item {
    display: block;
    width: 100%;
    text-align: left;
    padding: 0.5rem 0.75rem;
    border: none;
    border-radius: 8px;
    font-size: 0.88rem;
    font-family: inherit;
    cursor: pointer;
    background: transparent;
    color: var(--text-heading, #0f172a);
    font-weight: 500;
    transition: background-color 0.15s ease;
}
.fp-popup-item:hover {
    background-color: rgba(37, 99, 235, 0.08);
}
.fp-popup-item.is-active {
    background-color: #2563eb;
    color: #ffffff;
    font-weight: 700;
}
</style>
<div class="ui-card" style="padding: 1.25rem 1.5rem; overflow: visible;">
    <form method="GET" class="filter-bar-row" style="margin-bottom: 0; align-items: flex-end; overflow: visible;">
        <div style="flex: 1.25; min-width: 185px; position: relative;">
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Target Date</label>
            <input type="hidden" id="fpDate" name="date" value="<?= htmlspecialchars($targetDate) ?>">
            <?php
                $dateChoices = [
                    ['offset' => 0, 'prefix' => 'Today'],
                    ['offset' => 1, 'prefix' => 'Tomorrow'],
                    ['offset' => 2, 'prefix' => date('D', strtotime('+2 days'))],
                ];
                $selectedDateLabel = '';
                foreach ($dateChoices as &$dcRef) {
                    $dcRef['val'] = date('Y-m-d', strtotime("+{$dcRef['offset']} days"));
                    $dcRef['lbl'] = $dcRef['prefix'] . ' (' . date('d M Y', strtotime($dcRef['val'])) . ')';
                    if ($targetDate === $dcRef['val']) {
                        $selectedDateLabel = $dcRef['lbl'];
                    }
                }
                unset($dcRef);
            ?>
            <button type="button" id="fpDateBtn" onclick="toggleFpPopup('date', event)" class="form-control"
                    style="height: 42px; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; cursor: pointer; text-align: left;">
                <span id="fpDateLabel"><?= htmlspecialchars($selectedDateLabel) ?></span>
                <span style="opacity: 0.65; font-size: 0.78rem;">&#9662;</span>
            </button>
            <div id="fpDatePopup" class="fp-popup-menu">
                <?php foreach ($dateChoices as $dc): ?>
                    <button type="button"
                            class="fp-popup-item <?= $targetDate === $dc['val'] ? 'is-active' : '' ?>"
                            data-date-val="<?= htmlspecialchars($dc['val']) ?>"
                            onclick="selectFpDate('<?= htmlspecialchars($dc['val'], ENT_QUOTES) ?>', '<?= htmlspecialchars($dc['lbl'], ENT_QUOTES) ?>', event)">
                        <?= htmlspecialchars($dc['lbl']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Start Time Scrollable Popup -->
        <div style="flex: 1; min-width: 140px; position: relative;">
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Start Time</label>
            <input type="hidden" id="fpStart" name="start_time" value="<?= htmlspecialchars($startTime) ?>">
            <button type="button" id="fpStartBtn" onclick="toggleFpPopup('start', event)" class="form-control"
                    style="height: 42px; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; cursor: pointer; text-align: left;">
                <span id="fpStartLabel"><?= htmlspecialchars($toLabel($startMins)) ?></span>
                <span style="opacity: 0.65; font-size: 0.9rem;">&#128339;</span>
            </button>
            <div id="fpStartPopup" class="fp-popup-menu"></div>
        </div>

        <!-- End Time Scrollable Popup -->
        <div style="flex: 1; min-width: 140px; position: relative;">
            <label style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">End Time</label>
            <input type="hidden" id="fpEnd" name="end_time" value="<?= htmlspecialchars($endTime) ?>">
            <button type="button" id="fpEndBtn" onclick="toggleFpPopup('end', event)" class="form-control"
                    style="height: 42px; box-sizing: border-box; display: flex; align-items: center; justify-content: space-between; cursor: pointer; text-align: left;">
                <span id="fpEndLabel"><?= htmlspecialchars($toLabel($endMins)) ?></span>
                <span style="opacity: 0.65; font-size: 0.9rem;">&#128339;</span>
            </button>
            <div id="fpEndPopup" class="fp-popup-menu"></div>
        </div>

        <div style="flex: 1.3; min-width: 180px;">
            <label for="fpZone" style="display: block; font-size: 0.78rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.25rem;">Building Zone</label>
            <select id="fpZone" name="zone" class="form-select" style="height: 42px; box-sizing: border-box;">
                <option value="ALL" <?= $zoneFilter === 'ALL' ? 'selected' : '' ?>>All Campus Zones</option>
                <?php foreach ($zoneOptions as $zOpt): ?>
                    <option value="<?= htmlspecialchars($zOpt) ?>" <?= $zoneFilter === $zOpt ? 'selected' : '' ?>>
                        <?= htmlspecialchars($zOpt) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="display: flex; align-items: flex-end;">
            <button type="submit" class="btn btn-primary-blue" style="height: 42px; padding: 0 1.2rem; box-sizing: border-box;">Check Live Map</button>
        </div>
    </form>
</div>

<!-- Interactive SVG Map + Legend -->
<div class="ui-card">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
        <div style="font-weight: 700; color: var(--text-heading); font-size: 1rem;">
            Live Campus Map &mdash; <?= htmlspecialchars(date('d M Y', strtotime($targetDate))) ?> (<?= htmlspecialchars($startTime) ?> &ndash; <?= htmlspecialchars($endTime) ?>)
        </div>
        <div style="display: flex; gap: 1rem; flex-wrap: wrap; font-size: 0.84rem; font-weight: 600;">
            <span style="display: inline-flex; align-items: center; gap: 0.35rem;">
                <span style="width: 12px; height: 12px; border-radius: 3px; background: #dcfce7; border: 2px solid #16a34a; display: inline-block;"></span>
                Available
            </span>
            <span style="display: inline-flex; align-items: center; gap: 0.35rem;">
                <span style="width: 12px; height: 12px; border-radius: 3px; background: #fee2e2; border: 2px solid #dc2626; display: inline-block;"></span>
                Occupied
            </span>
            <span style="display: inline-flex; align-items: center; gap: 0.35rem;">
                <span style="width: 12px; height: 12px; border-radius: 3px; background: #fef3c7; border: 2px solid #d97706; display: inline-block;"></span>
                Maintenance / Closed
            </span>
        </div>
    </div>

    <div style="overflow-x: auto; border: 1px solid var(--border-color); border-radius: 12px; background: var(--body-bg); padding: 0.75rem;">
        <svg viewBox="0 0 <?= $svgWidth ?> <?= $svgHeight ?>" style="width: 100%; max-width: <?= $svgWidth ?>px; margin: 0 auto; height: auto; display: block;" xmlns="http://www.w3.org/2000/svg">
            <?php foreach ($zoneBoxes as $zb):
                $zx = $marginX + ($zb['col'] * ($zoneWidth + $zoneGapX));
                $zy = $rowYOffsets[$zb['row']];
                $zh = $rowHeights[$zb['row']];
            ?>
                <!-- Building Zone Box -->
                <rect x="<?= $zx ?>" y="<?= $zy ?>" width="<?= $zoneWidth ?>" height="<?= $zh ?>" rx="14" fill="#ffffff" stroke="#cbd5e1" stroke-width="2" />
                <text x="<?= $zx + 22 ?>" y="<?= $zy + 34 ?>" font-family="Segoe UI, sans-serif" font-size="15" font-weight="700" fill="#0f172a">
                    <?= htmlspecialchars(mb_strimwidth($zb['name'], 0, 42, '...')) ?>
                </text>

                <?php foreach ($zb['items'] as $rIdx => $f):
                    $rRow = intdiv($rIdx, 2);
                    $rCol = $rIdx % 2;
                    $rx = $zx + 22 + ($rCol * ($roomW + $roomGapX));
                    $ry = $zy + 54 + ($rRow * ($roomH + $roomGapY));

                    $colors = match ($f['live_state']) {
                        'available'   => ['fill' => '#dcfce7', 'stroke' => '#16a34a', 'text' => '#14532d'],
                        'occupied'    => ['fill' => '#fee2e2', 'stroke' => '#dc2626', 'text' => '#7f1d1d'],
                        default       => ['fill' => '#fef3c7', 'stroke' => '#d97706', 'text' => '#78350f'],
                    };
                    $payload = htmlspecialchars(json_encode([
                        'id'          => $f['FacilityID'],
                        'name'        => $f['FacilityName'],
                        'category'    => $f['Category'],
                        'block'       => $f['LocationBlock'],
                        'capacity'    => (int)$f['Capacity'],
                        'aircond'     => ((int)$f['HasAircond'] === 1) ? 'Yes' : 'No',
                        'hours'       => $f['OperatingHours'],
                        'live_state'  => $f['live_state'],
                        'live_label'  => $f['live_label'],
                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES);
                ?>
                    <g class="svg-room-node" onclick="openFloorPreview(<?= $payload ?>)" style="cursor: pointer;">
                        <rect x="<?= $rx ?>" y="<?= $ry ?>" width="<?= $roomW ?>" height="<?= $roomH ?>" rx="10"
                              fill="<?= $colors['fill'] ?>" stroke="<?= $colors['stroke'] ?>" stroke-width="2.5" />
                        <text x="<?= $rx + 14 ?>" y="<?= $ry + 26 ?>" font-family="Segoe UI, sans-serif" font-size="13" font-weight="800" fill="<?= $colors['text'] ?>">
                            <?= htmlspecialchars($f['FacilityID']) ?>
                        </text>
                        <text x="<?= $rx + 14 ?>" y="<?= $ry + 47 ?>" font-family="Segoe UI, sans-serif" font-size="13" font-weight="700" fill="#0f172a">
                            <?= htmlspecialchars(mb_strimwidth($f['FacilityName'], 0, 22, '...')) ?>
                        </text>
                        <text x="<?= $rx + 14 ?>" y="<?= $ry + 68 ?>" font-family="Segoe UI, sans-serif" font-size="11.5" fill="#475569">
                            Capacity: <?= (int)$f['Capacity'] ?> pax &bull; <?= ((int)$f['HasAircond'] === 1) ? 'A/C' : 'Open-Air' ?>
                        </text>
                        <text x="<?= $rx + 14 ?>" y="<?= $ry + 90 ?>" font-family="Segoe UI, sans-serif" font-size="11" font-weight="700" fill="<?= $colors['stroke'] ?>">
                            <?= htmlspecialchars(mb_strimwidth($f['live_label'], 0, 26, '...')) ?>
                        </text>
                    </g>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </svg>
    </div>
</div>

<!-- Room Preview Modal (Activity Diagram 2.1) -->
<div id="floorPreviewModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; justify-content: center; align-items: center; padding: 1rem;">
    <div style="background: var(--card-bg); color: var(--text-heading); border: 1px solid var(--border-color); border-radius: 16px; max-width: 460px; width: 100%; padding: 1.65rem; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.25);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem; margin-bottom: 1rem;">
            <div>
                <div id="fpModalId" style="font-size: 0.8rem; font-weight: 700; color: var(--primary-blue);">FAC-01</div>
                <h3 id="fpModalName" style="font-size: 1.2rem; font-weight: 800; margin: 0.15rem 0 0 0;">Room Name</h3>
            </div>
            <span id="fpModalBadge" class="pill-badge pill-resolved">Available</span>
        </div>

        <div style="display: flex; flex-direction: column; gap: 0.55rem; font-size: 0.9rem; margin-bottom: 1.35rem; background: var(--body-bg); padding: 1rem; border-radius: 10px; border: 1px solid var(--border-color);">
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Category</span>
                <strong id="fpModalCategory">-</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Location</span>
                <strong id="fpModalBlock">-</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Capacity</span>
                <strong id="fpModalCapacity">-</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Air-Conditioning</span>
                <strong id="fpModalAircond">-</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Operating Hours</span>
                <strong id="fpModalHours">-</strong>
            </div>
            <div style="display: flex; justify-content: space-between;">
                <span style="color: var(--text-muted);">Selected Slot</span>
                <strong><?= htmlspecialchars($targetDate) ?> (<?= htmlspecialchars($startTime) ?> - <?= htmlspecialchars($endTime) ?>)</strong>
            </div>
        </div>

        <div style="display: flex; gap: 0.75rem;">
            <button type="button" onclick="closeFloorPreview()" class="btn btn-cancel" style="flex: 1;">Close</button>
            <a id="fpProceedBookBtn" href="#" class="btn btn-primary-blue" style="flex: 2; text-align: center; font-weight: 700;">
                Proceed to Book &rarr;
            </a>
        </div>
    </div>
</div>

<script>
var fpIsLoggedIn = <?= $isLoggedIn ? 'true' : 'false' ?>;
var fpDate       = <?= json_encode($targetDate) ?>;
var fpStart      = <?= json_encode($startTime) ?>;
var fpEnd        = <?= json_encode($endTime) ?>;

function openFloorPreview(data) {
    document.getElementById('fpModalId').textContent = data.id;
    document.getElementById('fpModalName').textContent = data.name;
    document.getElementById('fpModalCategory').textContent = data.category;
    document.getElementById('fpModalBlock').textContent = data.block;
    document.getElementById('fpModalCapacity').textContent = data.capacity + ' pax';
    document.getElementById('fpModalAircond').textContent = data.aircond;
    document.getElementById('fpModalHours').textContent = data.hours;

    var badge = document.getElementById('fpModalBadge');
    badge.textContent = data.live_label;
    badge.className = 'pill-badge ' + (
        data.live_state === 'available' ? 'pill-resolved' :
        (data.live_state === 'occupied' ? 'pill-critical' : 'pill-medium')
    );

    var bookBtn = document.getElementById('fpProceedBookBtn');
    if (data.live_state === 'available') {
        var bookingQuery = 'facility_details.php?facility_id=' + encodeURIComponent(data.id)
            + '&date=' + encodeURIComponent(fpDate);
        bookBtn.href = fpIsLoggedIn
            ? '../../facility_details.php?facility_id=' + encodeURIComponent(data.id)
                + '&date=' + encodeURIComponent(fpDate)
            : '../user/login.php?redirect=' + encodeURIComponent(bookingQuery);
        bookBtn.style.display = 'inline-block';
    } else {
        bookBtn.style.display = 'none';
    }

    document.getElementById('floorPreviewModal').style.display = 'flex';
}

function closeFloorPreview() {
    document.getElementById('floorPreviewModal').style.display = 'none';
}

var fpTodayStr = <?= json_encode($todayDate) ?>;
var fpStartMins = <?= (int)$startMins ?>;
var fpEndMins   = <?= (int)$endMins ?>;

function fpMinsToHHMM(mins) {
    var h = Math.floor(mins / 60);
    var m = mins % 60;
    return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
}

function fpMinsToLabel(mins) {
    var h24 = Math.floor(mins / 60);
    var m   = mins % 60;
    var ap  = h24 >= 12 ? 'PM' : 'AM';
    var h12 = h24 % 12;
    if (h12 === 0) h12 = 12;
    return h12 + ':' + (m < 10 ? '0' : '') + m + ' ' + ap;
}

function getFpMinStartMins() {
    var dateEl = document.getElementById('fpDate');
    if (dateEl && dateEl.value === fpTodayStr) {
        var now = new Date();
        var nowMins = now.getHours() * 60 + now.getMinutes();
        var nextSlot = Math.ceil(nowMins / 30) * 30;
        return Math.min(20 * 60 + 30, Math.max(8 * 60, nextSlot));
    }
    return 8 * 60;
}

function renderFpTimePopups() {
    var minStart = getFpMinStartMins();
    if (fpStartMins < minStart) fpStartMins = minStart;
    var minEnd = Math.min(21 * 60, fpStartMins + 30);
    if (fpEndMins < minEnd) fpEndMins = Math.min(21 * 60, fpStartMins + 120);
    if (fpEndMins > 21 * 60) fpEndMins = 21 * 60;

    document.getElementById('fpStart').value = fpMinsToHHMM(fpStartMins);
    document.getElementById('fpStartLabel').textContent = fpMinsToLabel(fpStartMins);
    document.getElementById('fpEnd').value = fpMinsToHHMM(fpEndMins);
    document.getElementById('fpEndLabel').textContent = fpMinsToLabel(fpEndMins);

    var startPopup = document.getElementById('fpStartPopup');
    var endPopup   = document.getElementById('fpEndPopup');
    startPopup.innerHTML = '';
    endPopup.innerHTML   = '';

    for (var m = minStart; m <= 20 * 60 + 30; m += 30) {
        (function (slotMins) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'fp-popup-item' + (slotMins === fpStartMins ? ' is-active' : '');
            btn.textContent = fpMinsToLabel(slotMins);
            btn.onclick = function (e) {
                e.stopPropagation();
                fpStartMins = slotMins;
                renderFpTimePopups();
                closeFpPopups();
            };
            startPopup.appendChild(btn);
        })(m);
    }

    for (var em = minEnd; em <= 21 * 60; em += 30) {
        (function (slotMins) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'fp-popup-item' + (slotMins === fpEndMins ? ' is-active' : '');
            btn.textContent = fpMinsToLabel(slotMins);
            btn.onclick = function (e) {
                e.stopPropagation();
                fpEndMins = slotMins;
                renderFpTimePopups();
                closeFpPopups();
            };
            endPopup.appendChild(btn);
        })(em);
    }
}

function closeFpPopups() {
    ['fpDatePopup', 'fpStartPopup', 'fpEndPopup'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.style.display = 'none';
    });
}

function toggleFpPopup(which, ev) {
    if (ev) ev.stopPropagation();
    if (which === 'start' || which === 'end') {
        renderFpTimePopups();
    }
    var targetId = which === 'date' ? 'fpDatePopup' : (which === 'start' ? 'fpStartPopup' : 'fpEndPopup');
    var target = document.getElementById(targetId);
    var willOpen = target && (target.style.display === 'none' || target.style.display === '');
    closeFpPopups();
    if (target && willOpen) {
        target.style.display = 'block';
    }
}

function selectFpDate(val, label, ev) {
    if (ev) ev.stopPropagation();
    document.getElementById('fpDate').value = val;
    document.getElementById('fpDateLabel').textContent = label;
    document.querySelectorAll('#fpDatePopup .fp-popup-item').forEach(function (item) {
        item.classList.toggle('is-active', item.getAttribute('data-date-val') === val);
    });
    renderFpTimePopups();
    closeFpPopups();
}

document.addEventListener('click', closeFpPopups);
document.addEventListener('DOMContentLoaded', renderFpTimePopups);
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
