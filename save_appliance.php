<?php
/**
 * WATTWISE - Save / Update / Delete Appliance Usage Endpoint (MySQLi)
 */

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('appliances.php');
}

if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Security check failed (invalid CSRF token). Please try again.');
    redirectTo('appliances.php');
}

$conn = getDB();
$action = $_POST['action'] ?? 'save';

if ($action === 'delete') {
    $recordId = isset($_POST['record_id']) ? (int) $_POST['record_id'] : 0;
    if ($recordId <= 0) {
        setFlash('danger', 'Invalid appliance record selected.');
        redirectTo('appliances.php');
    }

    $delStmt = $conn->prepare('DELETE FROM `appliance_usage` WHERE `id` = ?');
    $delStmt->bind_param('i', $recordId);
    $delStmt->execute();
    $affected = $delStmt->affected_rows;
    $delStmt->close();

    if ($affected > 0) {
        setFlash('success', 'Appliance usage record removed.');
    } else {
        setFlash('danger', 'Appliance usage record not found.');
    }
    redirectTo('appliances.php');
}

// Validate & save appliance usage record
$recordId = isset($_POST['record_id']) && $_POST['record_id'] !== '' ? (int) $_POST['record_id'] : 0;
$applianceName = trim((string) ($_POST['appliance_name'] ?? ''));
$category = trim((string) ($_POST['category'] ?? 'General'));
$rawWatts = trim((string) ($_POST['power_watts'] ?? ''));
$rawHours = trim((string) ($_POST['hours_per_day'] ?? ''));
$rawDays = trim((string) ($_POST['days_used'] ?? ''));
$recordedDate = trim((string) ($_POST['recorded_date'] ?? date('Y-m-d')));

if ($applianceName === '' || mb_strlen($applianceName) > 100) {
    setFlash('danger', 'Please enter an appliance name (1 to 100 characters).');
    redirectTo('appliances.php');
}

$allowedCategories = ['Cooling', 'Heating', 'Kitchen', 'Lighting', 'Laundry', 'Entertainment', 'Computing', 'General'];
if (!in_array($category, $allowedCategories, true)) {
    $category = 'General';
}

if (!is_numeric($rawWatts) || (float) $rawWatts <= 0 || (float) $rawWatts > 50000) {
    setFlash('danger', 'Power rating must be greater than 0 and up to 50,000 Watts.');
    redirectTo('appliances.php');
}

if (!is_numeric($rawHours) || (float) $rawHours <= 0 || (float) $rawHours > 24) {
    setFlash('danger', 'Hours used per day must be between 0.01 and 24.');
    redirectTo('appliances.php');
}

if (!is_numeric($rawDays) || (int) $rawDays < 1 || (int) $rawDays > 366) {
    setFlash('danger', 'Days used must be a whole number between 1 and 366.');
    redirectTo('appliances.php');
}

$dt = DateTimeImmutable::createFromFormat('Y-m-d', $recordedDate);
if (!$dt || $dt->format('Y-m-d') !== $recordedDate) {
    $recordedDate = date('Y-m-d');
}

$powerWatts = round((float) $rawWatts, 2);
$hoursPerDay = round((float) $rawHours, 2);
$daysUsed = (int) $rawDays;
$estimatedUnits = round(($powerWatts * $hoursPerDay * $daysUsed) / 1000, 2);

try {
    $conn->begin_transaction();

    $findApp = $conn->prepare('SELECT `id` FROM `appliances` WHERE `appliance_name` = ?');
    $findApp->bind_param('s', $applianceName);
    $findApp->execute();
    $found = $findApp->get_result()->fetch_assoc();
    $findApp->close();

    if ($found) {
        $applianceId = (int) $found['id'];
        $updApp = $conn->prepare('UPDATE `appliances` SET `category` = ?, `power_watts` = ? WHERE `id` = ?');
        $updApp->bind_param('sdi', $category, $powerWatts, $applianceId);
        $updApp->execute();
        $updApp->close();
    } else {
        $insApp = $conn->prepare('INSERT INTO `appliances` (`appliance_name`, `category`, `power_watts`) VALUES (?, ?, ?)');
        $insApp->bind_param('ssd', $applianceName, $category, $powerWatts);
        $insApp->execute();
        $applianceId = (int) $conn->insert_id;
        $insApp->close();
    }

    if ($recordId > 0) {
        $updUsage = $conn->prepare(
            'UPDATE `appliance_usage`
             SET `appliance_id` = ?, `hours_per_day` = ?, `days_used` = ?, `estimated_units` = ?, `recorded_date` = ?, `is_demo` = 0
             WHERE `id` = ?'
        );
        $updUsage->bind_param('ididsi', $applianceId, $hoursPerDay, $daysUsed, $estimatedUnits, $recordedDate, $recordId);
        $updUsage->execute();
        $updUsage->close();
        setFlash('success', sprintf('Updated "%s" (%.2f kWh estimated).', $applianceName, $estimatedUnits));
    } else {
        $insUsage = $conn->prepare(
            'INSERT INTO `appliance_usage` (`appliance_id`, `hours_per_day`, `days_used`, `estimated_units`, `recorded_date`, `is_demo`)
             VALUES (?, ?, ?, ?, ?, 0)'
        );
        $insUsage->bind_param('idids', $applianceId, $hoursPerDay, $daysUsed, $estimatedUnits, $recordedDate);
        $insUsage->execute();
        $insUsage->close();
        setFlash('success', sprintf('Added "%s" with estimated usage of %.2f kWh.', $applianceName, $estimatedUnits));
    }

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    setFlash('danger', 'Could not save appliance usage record. Please verify your inputs.');
}

redirectTo('appliances.php');
