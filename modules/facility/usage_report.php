<?php
/**
 * Module 2: Facility Usage Report for Administrators (Process 2.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/FacilityService.php';

if (!AuthService::isAdmin()) {
    AuthService::setFlash('danger', 'Administrator access is required to view facility usage reports.');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Facility Usage Report — UE Campus Facility Booking System';
$activeNav = 'facility_dir';

$facilityService = new FacilityService();
$rows            = $facilityService->getUsageReport();

$totalBookings  = 0;
$totalHours     = 0.0;
$totalCompleted = 0;
$totalNoShows   = 0;
foreach ($rows as $r) {
    $totalBookings  += (int)$r['total_bookings'];
    $totalHours     += (float)$r['total_hours'];
    $totalCompleted += (int)$r['completed_bookings'];
    $totalNoShows   += (int)$r['no_show_count'];
}
$noShowRate = $totalBookings > 0 ? round(($totalNoShows / $totalBookings) * 100, 1) : 0.0;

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

<div class="page-header-row">
    <div>
        <h1 class="page-title">Facility Usage Report</h1>
        <p class="page-subtitle">Utilization summary across all campus academic rooms and sports courts.</p>
    </div>
    <div class="no-print" style="display: flex; gap: 0.6rem; flex-wrap: wrap;">
        <button type="button" onclick="window.print()" class="btn btn-outline-blue" style="height: 40px; padding: 0 1.15rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600;">
            &#128424; Print Report
        </button>
        <a href="index.php" class="btn btn-cancel" style="height: 40px; padding: 0 1.15rem; font-size: 0.9rem; border-radius: 8px; font-weight: 600;">
            &larr; Back to Facilities
        </a>
    </div>
</div>

<!-- Summary KPI Row -->
<div class="stat-row-4">
    <div class="stat-box">
        <div class="stat-box-title">Total Bookings</div>
        <div class="stat-box-num num-black"><?= $totalBookings ?></div>
    </div>
    <div class="stat-box">
        <div class="stat-box-title">Total Booked Hours</div>
        <div class="stat-box-num num-amber"><?= number_format($totalHours, 1) ?> hrs</div>
    </div>
    <div class="stat-box">
        <div class="stat-box-title">Completed Sessions</div>
        <div class="stat-box-num num-green"><?= $totalCompleted ?></div>
    </div>
    <div class="stat-box">
        <div class="stat-box-title">No-Show Rate</div>
        <div class="stat-box-num <?= $noShowRate >= 20 ? 'num-red' : 'num-black' ?>"><?= $noShowRate ?>%</div>
    </div>
</div>

<!-- Usage Table -->
<div class="ui-card" style="padding: 0; overflow: hidden; border-radius: 12px;">
    <div style="padding: 1.15rem 1.5rem; border-bottom: 1px solid var(--border-color);">
        <h2 style="margin: 0; font-size: 1.1rem; font-weight: 800; color: var(--text-heading);">
            Per-Facility Utilization Breakdown
        </h2>
    </div>
    <div class="ui-table-container" style="border: none; border-radius: 0;">
        <table class="ui-table" style="width: 100%; table-layout: auto;">
            <thead>
                <tr>
                    <th style="padding: 0.8rem 1rem;">ID</th>
                    <th style="padding: 0.8rem 1rem;">Facility</th>
                    <th style="padding: 0.8rem 0.85rem;">Category</th>
                    <th style="padding: 0.8rem 0.85rem;">Status</th>
                    <th style="padding: 0.8rem 0.85rem; text-align: center;">Total</th>
                    <th style="padding: 0.8rem 0.85rem; text-align: center;">Active</th>
                    <th style="padding: 0.8rem 0.85rem; text-align: center;">Completed</th>
                    <th style="padding: 0.8rem 0.85rem; text-align: center;">No-Show</th>
                    <th style="padding: 0.8rem 1rem; text-align: right;">Hours Used</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 2rem; color: var(--text-muted);">
                            No facilities found in the database.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <?php
                            $st = $r['AvailabilityStatus'];
                            $stPill = $st === 'Available' ? 'pill-low' : ($st === 'Under Maintenance' ? 'pill-medium' : 'pill-critical');
                            $catPill = $r['Category'] === 'Sports' ? 'pill-high' : 'pill-open';
                        ?>
                        <tr>
                            <td style="padding: 0.85rem 1rem; white-space: nowrap;"><strong><?= htmlspecialchars($r['FacilityID']) ?></strong></td>
                            <td style="padding: 0.85rem 1rem;">
                                <div style="font-weight: 700; color: var(--text-heading);"><?= htmlspecialchars($r['FacilityName']) ?></div>
                                <div style="font-size: 0.78rem; color: var(--text-muted);"><?= htmlspecialchars($r['LocationBlock']) ?></div>
                            </td>
                            <td style="padding: 0.85rem 0.85rem;"><span class="pill-badge <?= $catPill ?>"><?= htmlspecialchars($r['Category']) ?></span></td>
                            <td style="padding: 0.85rem 0.85rem;"><span class="pill-badge <?= $stPill ?>"><?= htmlspecialchars($st) ?></span></td>
                            <td style="padding: 0.85rem 0.85rem; text-align: center; font-weight: 700;"><?= (int)$r['total_bookings'] ?></td>
                            <td style="padding: 0.85rem 0.85rem; text-align: center;"><?= (int)$r['active_bookings'] ?></td>
                            <td style="padding: 0.85rem 0.85rem; text-align: center; color: #16a34a; font-weight: 600;"><?= (int)$r['completed_bookings'] ?></td>
                            <td style="padding: 0.85rem 0.85rem; text-align: center; color: <?= (int)$r['no_show_count'] > 0 ? '#dc2626' : 'var(--text-muted)' ?>; font-weight: 600;"><?= (int)$r['no_show_count'] ?></td>
                            <td style="padding: 0.85rem 1rem; text-align: right; font-weight: 700; white-space: nowrap;"><?= number_format((float)$r['total_hours'], 1) ?> hrs</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
