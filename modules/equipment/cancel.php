<?php
/**
 * Module 4: Cancel Borrowed Equipment & Release Stock (Process 4.0 DFD)
 * AMCS2194 Mini Project
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../services/EquipmentService.php';

AuthService::requireLogin('modules/equipment/index.php');

$equipmentId = trim((string)($_GET['id'] ?? ''));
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
