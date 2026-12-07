<?php
/**
 * Module 5: Close / Delete Voided Ticket (Delete)
 * AMCS2194 Mini Project — Process 5.4
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/MaintenanceService.php';

$service = new MaintenanceService();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    AuthService::setFlash('danger', 'Invalid request method. Maintenance tickets must be deleted via POST.');
    header('Location: index.php');
    exit;
}

if (!AuthService::isAdmin()) {
    AuthService::setFlash('danger', 'Unauthorized: Only Facility Administrators can delete maintenance tickets.');
    header('Location: ../../index.php');
    exit;
}

if (!AuthService::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    AuthService::setFlash('danger', 'Invalid or expired security token.');
    header('Location: index.php');
    exit;
}

$ticketId = trim((string)($_POST['id'] ?? $_POST['MaintenanceID'] ?? ''));

if ($ticketId !== '') {
    $result = $service->deleteTicket($ticketId);
    if ($result['success']) {
        AuthService::setFlash('success', $result['message']);
    } else {
        AuthService::setFlash('danger', $result['message']);
    }
} else {
    AuthService::setFlash('danger', 'No ticket ID specified for deletion.');
}

header('Location: index.php');
exit;
