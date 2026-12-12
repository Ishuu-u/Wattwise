<?php
/**
 * WATTWISE - Save / Update Meter Reading & Demo Data Actions (MySQLi)
 */

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('readings.php');
}

if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Security check failed (invalid CSRF token). Please try again.');
    redirectTo('readings.php');
}

$conn = getDB();
$action = $_POST['action'] ?? 'save';
$redirectTarget = ($_POST['redirect_to'] ?? '') === 'dashboard' ? 'dashboard.php' : 'readings.php';

if ($action === 'load_demo') {
    seedDemonstrationData($conn);
    setFlash('success', 'Sample demonstration meter readings and appliance records have been loaded.');
    redirectTo($redirectTarget);
}

if ($action === 'clear_demo') {
    $demoFlag = 1;

    $stmt1 = $conn->prepare('DELETE FROM `meter_readings` WHERE `is_demo` = ?');
    $stmt1->bind_param('i', $demoFlag);
    $stmt1->execute();
    $deletedReadings = $stmt1->affected_rows;
    $stmt1->close();

    $stmt2 = $conn->prepare('DELETE FROM `appliance_usage` WHERE `is_demo` = ?');
    $stmt2->bind_param('i', $demoFlag);
    $stmt2->execute();
    $deletedAppliances = $stmt2->affected_rows;
    $stmt2->close();

    setFlash(
        'success',
        sprintf('Removed demonstration records (%d readings, %d appliance entries).', $deletedReadings, $deletedAppliances)
    );
    redirectTo($redirectTarget);
}

if ($action === 'clear_all_readings') {
    $stmt = $conn->prepare('DELETE FROM `meter_readings`');
    $stmt->execute();
    $stmt->close();
    setFlash('info', 'All meter readings have been cleared.');
    redirectTo('readings.php');
}

// Validate & save (insert or update) meter reading
$readingId = isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : 0;
$readingDate = trim((string) ($_POST['reading_date'] ?? ''));
$rawKwh = trim((string) ($_POST['meter_reading_kwh'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));

$dt = DateTimeImmutable::createFromFormat('Y-m-d', $readingDate);
if (!$dt || $dt->format('Y-m-d') !== $readingDate) {
    setFlash('danger', 'Please enter a valid reading date (YYYY-MM-DD).');
    redirectTo('readings.php');
}

if ($readingDate > date('Y-m-d')) {
    setFlash('danger', 'Reading date cannot be in the future.');
    redirectTo('readings.php');
}

if ($rawKwh === '' || !is_numeric($rawKwh)) {
    setFlash('danger', 'Please enter a valid numeric electricity meter reading in kWh.');
    redirectTo('readings.php');
}

$meterKwh = round((float) $rawKwh, 2);
if ($meterKwh < 0 || $meterKwh > 9999999.99) {
    setFlash('danger', 'Meter reading must be between 0 and 9,999,999.99 kWh.');
    redirectTo('readings.php');
}

if (mb_strlen($notes) > 255) {
    $notes = mb_substr($notes, 0, 255);
}
$notesValue = $notes !== '' ? $notes : null;

// Verify editing record exists
if ($readingId > 0) {
    $existsStmt = $conn->prepare('SELECT `id` FROM `meter_readings` WHERE `id` = ?');
    $existsStmt->bind_param('i', $readingId);
    $existsStmt->execute();
    $exists = $existsStmt->get_result()->fetch_assoc();
    $existsStmt->close();

    if (!$exists) {
        setFlash('danger', 'The meter reading you tried to edit was not found.');
        redirectTo('readings.php');
    }
}

// Check duplicate date
$dupStmt = $conn->prepare('SELECT `id` FROM `meter_readings` WHERE `reading_date` = ? AND `id` != ?');
$dupStmt->bind_param('si', $readingDate, $readingId);
$dupStmt->execute();
$dup = $dupStmt->get_result()->fetch_assoc();
$dupStmt->close();

if ($dup) {
    setFlash('danger', "A meter reading already exists for {$readingDate}. Please edit that entry instead.");
    redirectTo('readings.php');
}

// Prevent decreasing readings relative to earlier dates
$prevStmt = $conn->prepare(
    'SELECT `reading_date`, `meter_reading_kwh`
     FROM `meter_readings`
     WHERE `reading_date` < ? AND `id` != ?
     ORDER BY `reading_date` DESC
     LIMIT 1'
);
$prevStmt->bind_param('si', $readingDate, $readingId);
$prevStmt->execute();
$prevRow = $prevStmt->get_result()->fetch_assoc();
$prevStmt->close();

if ($prevRow && $meterKwh < (float) $prevRow['meter_reading_kwh']) {
    setFlash(
        'danger',
        sprintf(
            'Invalid reading: %.2f kWh is lower than the previous reading of %.2f kWh recorded on %s. Meter readings cannot decrease.',
            $meterKwh,
            (float) $prevRow['meter_reading_kwh'],
            $prevRow['reading_date']
        )
    );
    redirectTo('readings.php');
}

// Prevent reading exceeding a later recorded date
$nextStmt = $conn->prepare(
    'SELECT `reading_date`, `meter_reading_kwh`
     FROM `meter_readings`
     WHERE `reading_date` > ? AND `id` != ?
     ORDER BY `reading_date` ASC
     LIMIT 1'
);
$nextStmt->bind_param('si', $readingDate, $readingId);
$nextStmt->execute();
$nextRow = $nextStmt->get_result()->fetch_assoc();
$nextStmt->close();

if ($nextRow && $meterKwh > (float) $nextRow['meter_reading_kwh']) {
    setFlash(
        'danger',
        sprintf(
            'Invalid reading: %.2f kWh exceeds the subsequent reading of %.2f kWh recorded on %s.',
            $meterKwh,
            (float) $nextRow['meter_reading_kwh'],
            $nextRow['reading_date']
        )
    );
    redirectTo('readings.php');
}

if ($readingId > 0) {
    $updateStmt = $conn->prepare(
        'UPDATE `meter_readings`
         SET `reading_date` = ?, `meter_reading_kwh` = ?, `notes` = ?, `is_demo` = 0
         WHERE `id` = ?'
    );
    $updateStmt->bind_param('sdsi', $readingDate, $meterKwh, $notesValue, $readingId);
    $updateStmt->execute();
    $updateStmt->close();
    setFlash('success', sprintf('Updated meter reading for %s to %.2f kWh.', $readingDate, $meterKwh));
} else {
    $insertStmt = $conn->prepare(
        'INSERT INTO `meter_readings` (`reading_date`, `meter_reading_kwh`, `notes`, `is_demo`)
         VALUES (?, ?, ?, 0)'
    );
    $insertStmt->bind_param('sds', $readingDate, $meterKwh, $notesValue);
    $insertStmt->execute();
    $insertStmt->close();
    setFlash('success', sprintf('Saved meter reading for %s (%.2f kWh).', $readingDate, $meterKwh));
}

redirectTo('readings.php');
