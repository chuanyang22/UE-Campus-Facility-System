<?php
/**
 * Module 4: Cancel Borrowed Equipment & Release Stock (Process 4.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/EquipmentService.php';

AuthService::requireLogin('modules/equipment/index.php');

if (AuthService::isTechnician()) {
    header('Location: ../maintenance/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    AuthService::setFlash('danger', 'Invalid request method. Equipment borrow cancellation must use POST.');
    header('Location: index.php');
    exit;
}

if (!AuthService::verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    AuthService::setFlash('danger', 'Invalid or expired security token.');
    header('Location: index.php');
    exit;
}

$equipmentId = trim((string)($_POST['id'] ?? ''));
if ($equipmentId === '') {
    AuthService::setFlash('danger', 'Invalid equipment borrow ID.');
    header('Location: index.php');
    exit;
}

$eqService   = new EquipmentService();
$currentUser = AuthService::getCurrentUser();
$isAdmin     = AuthService::isAdmin();

$res = $eqService->cancelEquipmentBorrow($equipmentId, $currentUser['UserID'], $isAdmin);
AuthService::setFlash($res['success'] ? 'success' : 'danger', $res['message']);

header('Location: index.php');
exit;
