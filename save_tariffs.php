<?php
/**
 * WATTWISE - Tariff Slab Configuration & Monthly Bill Snapshot Endpoint (MySQLi)
 */

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectTo('calculator.php');
}

if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
    setFlash('danger', 'Security check failed (invalid CSRF token). Please try again.');
    redirectTo('calculator.php');
}

$conn = getDB();
$action = $_POST['action'] ?? '';

if ($action === 'reset_slabs') {
    try {
        $conn->begin_transaction();
        $delStmt = $conn->prepare('DELETE FROM `tariff_slabs`');
        $delStmt->execute();
        $delStmt->close();

        seedDefaultTariffSlabs($conn);
        $conn->commit();
        setFlash('success', 'Tariff slabs reset to the default demonstration rates (₹3.00 / ₹4.50 / ₹6.00 / ₹7.50).');
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('danger', 'Failed to reset tariff slabs.');
    }
    redirectTo('calculator.php');
}

if ($action === 'update_slabs') {
    $ids = $_POST['slab_id'] ?? [];
    $names = $_POST['slab_name'] ?? [];
    $maxUnitsArr = $_POST['max_units'] ?? [];
    $rates = $_POST['rate_per_unit'] ?? [];

    if (!is_array($ids) || count($ids) === 0) {
        setFlash('danger', 'No tariff slabs submitted.');
        redirectTo('calculator.php');
    }

    $parsed = [];
    $prevMax = 0;
    $count = count($ids);

    for ($i = 0; $i < $count; $i++) {
        $id = (int) ($ids[$i] ?? 0);
        $name = trim((string) ($names[$i] ?? ''));
        $rawRate = trim((string) ($rates[$i] ?? ''));
        $rawMax = isset($maxUnitsArr[$i]) ? trim((string) $maxUnitsArr[$i]) : '';
        $isLast = ($i === $count - 1);

        if ($id <= 0 || $name === '' || mb_strlen($name) > 60) {
            setFlash('danger', 'Each tariff slab must have a valid name (1 to 60 characters).');
            redirectTo('calculator.php');
        }

        if ($rawRate === '' || !is_numeric($rawRate) || (float) $rawRate < 0 || (float) $rawRate > 500) {
            setFlash('danger', "Invalid rate per unit for \"{$name}\". Enter a value between 0 and 500.");
            redirectTo('calculator.php');
        }

        $minUnits = ($i === 0) ? 0 : ($prevMax + 1);
        $maxUnits = null;

        if (!$isLast) {
            if ($rawMax === '' || !is_numeric($rawMax)) {
                setFlash('danger', "Please specify an upper unit limit for \"{$name}\".");
                redirectTo('calculator.php');
            }
            $maxUnits = (int) $rawMax;
            if ($maxUnits <= $minUnits) {
                setFlash('danger', "Upper unit limit for \"{$name}\" must be greater than {$minUnits}.");
                redirectTo('calculator.php');
            }
            $prevMax = $maxUnits;
        }

        $parsed[] = [
            'id'            => $id,
            'slab_name'     => $name,
            'min_units'     => $minUnits,
            'max_units'     => $maxUnits,
            'rate_per_unit' => round((float) $rawRate, 2),
        ];
    }

    try {
        $conn->begin_transaction();
        $stmt = $conn->prepare(
            'UPDATE `tariff_slabs`
             SET `slab_name` = ?, `min_units` = ?, `max_units` = ?, `rate_per_unit` = ?, `is_demo` = 0
             WHERE `id` = ?'
        );
        foreach ($parsed as $row) {
            $stmt->bind_param(
                'siidi',
                $row['slab_name'],
                $row['min_units'],
                $row['max_units'],
                $row['rate_per_unit'],
                $row['id']
            );
            $stmt->execute();
        }
        $stmt->close();
        $conn->commit();
        setFlash('success', 'Tariff slab rates and thresholds updated in MySQL.');
    } catch (Throwable $e) {
        $conn->rollback();
        setFlash('danger', 'Could not update tariff slabs.');
    }
    redirectTo('calculator.php');
}

if ($action === 'save_monthly_bill') {
    $billingMonth = trim((string) ($_POST['billing_month'] ?? date('Y-m')));
    $rawUnits = trim((string) ($_POST['total_units'] ?? ''));
    $isForecast = isset($_POST['is_forecast']) && $_POST['is_forecast'] === '1' ? 1 : 0;
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if (!preg_match('/^\d{4}-\d{2}$/', $billingMonth)) {
        setFlash('danger', 'Billing month must be in YYYY-MM format.');
        redirectTo('calculator.php');
    }
    if ($rawUnits === '' || !is_numeric($rawUnits) || (float) $rawUnits < 0) {
        setFlash('danger', 'Units must be a non-negative number.');
        redirectTo('calculator.php');
    }

    $units = round((float) $rawUnits, 2);
    $slabs = getTariffSlabs($conn);
    $calc = calculateProgressiveBill($units, $slabs);
    $notesVal = $notes !== '' ? mb_substr($notes, 0, 255) : null;

    $stmt = $conn->prepare(
        'INSERT INTO `monthly_bills` (`billing_month`, `total_units`, `estimated_bill`, `is_forecast`, `notes`)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           `total_units` = VALUES(`total_units`),
           `estimated_bill` = VALUES(`estimated_bill`),
           `is_forecast` = VALUES(`is_forecast`),
           `notes` = VALUES(`notes`),
           `calculated_at` = CURRENT_TIMESTAMP'
    );
    $stmt->bind_param('sddis', $billingMonth, $units, $calc['total_bill'], $isForecast, $notesVal);
    $stmt->execute();
    $stmt->close();

    setFlash(
        'success',
        sprintf('Saved %s bill snapshot (%.2f kWh = %s) to MySQL.', $billingMonth, $units, formatCurrency($calc['total_bill']))
    );
    redirectTo('reports.php');
}

redirectTo('calculator.php');
