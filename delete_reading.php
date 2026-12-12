<?php
/**
 * WATTWISE - Delete Meter Reading Endpoint (MySQLi)
 */

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('readings.php');
}

if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Security check failed (invalid CSRF token). Please try again.');
    redirectTo('readings.php');
}

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    setFlash('danger', 'Invalid meter reading selected for deletion.');
    redirectTo('readings.php');
}

$conn = getDB();
$findStmt = $conn->prepare('SELECT `reading_date`, `meter_reading_kwh` FROM `meter_readings` WHERE `id` = ?');
$findStmt->bind_param('i', $id);
$findStmt->execute();
$row = $findStmt->get_result()->fetch_assoc();
$findStmt->close();

if (!$row) {
    setFlash('danger', 'Meter reading not found or already deleted.');
    redirectTo('readings.php');
}

$delStmt = $conn->prepare('DELETE FROM `meter_readings` WHERE `id` = ?');
$delStmt->bind_param('i', $id);
$delStmt->execute();
$delStmt->close();

setFlash(
    'success',
    sprintf('Deleted meter reading for %s (%.2f kWh).', $row['reading_date'], (float) $row['meter_reading_kwh'])
);
redirectTo('readings.php');
