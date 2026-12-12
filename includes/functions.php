<?php
/**
 * WATTWISE - Core Domain Logic & MySQLi Helper Functions
 *
 * Uses PHP MySQLi prepared statements for all database queries and handles
 * empty tables gracefully.
 */

/**
 * Escapes text safely for HTML output.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Formats an amount in Indian Rupees (e.g., ₹1,234.50).
 */
function formatCurrency(float $amount): string
{
    return CURRENCY_SYMBOL . number_format($amount, 2);
}

/**
 * Formats electricity units in kWh.
 */
function formatUnits(float $units): string
{
    return number_format($units, 2) . ' kWh';
}

/**
 * Generates or returns the session CSRF token.
 */
function csrfToken(): string
{
    if (empty($_SESSION['wattwise_csrf'])) {
        $_SESSION['wattwise_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['wattwise_csrf'];
}

/**
 * Validates a submitted CSRF token.
 */
function verifyCsrf(?string $token): bool
{
    if (empty($_SESSION['wattwise_csrf']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['wattwise_csrf'], $token);
}

/**
 * Stores a flash notification message in session.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['wattwise_flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieves and clears all queued flash messages.
 */
function getFlashes(): array
{
    $flashes = $_SESSION['wattwise_flashes'] ?? [];
    unset($_SESSION['wattwise_flashes']);
    return $flashes;
}

/**
 * Redirects safely to a local page.
 */
function redirectTo(string $location): void
{
    header('Location: ' . $location);
    exit;
}

/**
 * Fetches ordered tariff slabs from MySQL using a MySQLi prepared statement.
 */
function getTariffSlabs(mysqli $conn): array
{
    $stmt = $conn->prepare(
        'SELECT `id`, `slab_name`, `min_units`, `max_units`, `rate_per_unit`, `sort_order`, `is_demo`, `updated_at`
         FROM `tariff_slabs`
         ORDER BY `sort_order` ASC'
    );
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/**
 * Calculates progressive tiered electricity bill for a given number of kWh units.
 */
function calculateProgressiveBill(float $totalUnits, array $slabs): array
{
    $totalUnits = max(0.0, round($totalUnits, 2));
    $remaining = $totalUnits;
    $totalBill = 0.0;
    $breakdown = [];
    $hasDemoSlabs = false;

    foreach ($slabs as $slab) {
        if ((int) $slab['is_demo'] === 1) {
            $hasDemoSlabs = true;
        }

        $min = (int) $slab['min_units'];
        $max = $slab['max_units'] !== null ? (int) $slab['max_units'] : null;
        $rate = (float) $slab['rate_per_unit'];

        if ($max === null) {
            $capacity = INF;
            $rangeLabel = $min . '+ units';
        } else {
            $slabStart = $min > 0 ? ($min - 1) : 0;
            $capacity = (float) max(0, $max - $slabStart);
            $rangeLabel = $min . '–' . $max . ' units';
        }

        $unitsInSlab = ($capacity === INF) ? $remaining : min($remaining, $capacity);
        $unitsInSlab = round($unitsInSlab, 2);
        $slabCost = round($unitsInSlab * $rate, 2);

        $totalBill = round($totalBill + $slabCost, 2);
        $remaining = round(max(0.0, $remaining - $unitsInSlab), 2);

        $breakdown[] = [
            'id'            => (int) $slab['id'],
            'slab_name'     => $slab['slab_name'],
            'range_label'   => $rangeLabel,
            'min_units'     => $min,
            'max_units'     => $max,
            'rate_per_unit' => $rate,
            'units_billed'  => $unitsInSlab,
            'slab_cost'     => $slabCost,
        ];
    }

    $effectiveRate = $totalUnits > 0 ? round($totalBill / $totalUnits, 2) : 0.0;

    return [
        'total_units'    => $totalUnits,
        'total_bill'     => $totalBill,
        'effective_rate' => $effectiveRate,
        'breakdown'      => $breakdown,
        'has_demo_slabs' => $hasDemoSlabs,
    ];
}

/**
 * Fetches all meter readings in chronological order via a MySQLi prepared statement
 * and computes interval and daily average consumption between consecutive readings.
 */
function getReadingsWithConsumption(mysqli $conn): array
{
    $stmt = $conn->prepare(
        'SELECT `id`, `reading_date`, `meter_reading_kwh`, `notes`, `is_demo`, `created_at`, `updated_at`
         FROM `meter_readings`
         ORDER BY `reading_date` ASC'
    );
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $result = [];
    $prevRow = null;

    foreach ($rows as $row) {
        $currentKwh = (float) $row['meter_reading_kwh'];
        $daysBetween = null;
        $unitsConsumed = null;
        $dailyAverage = null;

        if ($prevRow !== null) {
            $prevDate = new DateTimeImmutable($prevRow['reading_date']);
            $currDate = new DateTimeImmutable($row['reading_date']);
            $daysBetween = max(1, (int) $prevDate->diff($currDate)->days);
            $unitsConsumed = round($currentKwh - (float) $prevRow['meter_reading_kwh'], 2);
            $dailyAverage = round($unitsConsumed / $daysBetween, 2);
        }

        $result[] = [
            'id'                => (int) $row['id'],
            'reading_date'      => $row['reading_date'],
            'meter_reading_kwh' => $currentKwh,
            'notes'             => $row['notes'],
            'is_demo'           => (int) $row['is_demo'],
            'previous_date'     => $prevRow ? $prevRow['reading_date'] : null,
            'previous_kwh'      => $prevRow ? (float) $prevRow['meter_reading_kwh'] : null,
            'days_between'      => $daysBetween,
            'units_consumed'    => $unitsConsumed,
            'daily_average'     => $dailyAverage,
        ];

        $prevRow = $row;
    }

    return $result;
}

/**
 * Builds daily consumption chart points from consecutive meter readings.
 */
function getDailyConsumptionSeries(array $readingsWithConsumption): array
{
    $labels = [];
    $dailyRates = [];
    $intervalUnits = [];
    $meta = [];

    foreach ($readingsWithConsumption as $item) {
        if ($item['units_consumed'] === null) {
            continue;
        }
        $labels[] = date('M d', strtotime($item['reading_date']));
        $dailyRates[] = $item['daily_average'];
        $intervalUnits[] = $item['units_consumed'];
        $meta[] = [
            'from'           => $item['previous_date'],
            'to'             => $item['reading_date'],
            'days'           => $item['days_between'],
            'units_consumed' => $item['units_consumed'],
            'daily_average'  => $item['daily_average'],
        ];
    }

    return [
        'labels'         => $labels,
        'daily_rates'    => $dailyRates,
        'interval_units' => $intervalUnits,
        'meta'           => $meta,
    ];
}

/**
 * Aggregates interval consumption into calendar months (`YYYY-MM`).
 */
function getMonthlyConsumptionSummary(array $readingsWithConsumption, array $slabs): array
{
    $months = [];

    foreach ($readingsWithConsumption as $item) {
        if ($item['units_consumed'] === null || $item['previous_date'] === null) {
            continue;
        }

        $start = new DateTimeImmutable($item['previous_date']);
        $end = new DateTimeImmutable($item['reading_date']);
        $days = max(1, (int) $start->diff($end)->days);
        $perDay = $item['units_consumed'] / $days;

        for ($i = 1; $i <= $days; $i++) {
            $dayDate = $start->modify("+{$i} day");
            $ym = $dayDate->format('Y-m');
            if (!isset($months[$ym])) {
                $months[$ym] = [
                    'billing_month' => $ym,
                    'label'         => $dayDate->format('M Y'),
                    'total_units'   => 0.0,
                    'days_covered'  => 0,
                ];
            }
            $months[$ym]['total_units'] += $perDay;
            $months[$ym]['days_covered'] += 1;
        }
    }

    ksort($months);

    foreach ($months as &$month) {
        $month['total_units'] = round($month['total_units'], 2);
        $bill = calculateProgressiveBill($month['total_units'], $slabs);
        $month['estimated_bill'] = $bill['total_bill'];
    }
    unset($month);

    return $months;
}

/**
 * Detects abnormal electricity usage spikes by comparing recent daily rates
 * against earlier baseline readings. Never triggers with insufficient history.
 */
function detectAbnormalUsage(array $readingsWithConsumption): array
{
    $intervals = array_values(array_filter(
        $readingsWithConsumption,
        static fn(array $r): bool => $r['units_consumed'] !== null
    ));

    $intervalCount = count($intervals);
    if ($intervalCount < 5) {
        return [
            'status'          => 'insufficient_data',
            'has_alert'       => false,
            'interval_count'  => $intervalCount,
            'message'         => 'Insufficient historical data for anomaly detection (at least 6 meter readings / 5 consumption intervals are required).',
            'alert_headline'  => '',
            'latest_spike'    => null,
            'spikes'          => [],
            'baseline_avg'    => 0.0,
        ];
    }

    $spikes = [];
    for ($i = 4; $i < $intervalCount; $i++) {
        $priorSlice = array_slice($intervals, 0, $i);
        $priorRates = array_column($priorSlice, 'daily_average');
        $baselineAvg = count($priorRates) > 0 ? array_sum($priorRates) / count($priorRates) : 0.0;

        $current = $intervals[$i];
        $currentRate = (float) $current['daily_average'];

        if ($baselineAvg > 0 && $currentRate >= ($baselineAvg * 1.45) && ($currentRate - $baselineAvg) >= 3.0) {
            $increasePct = round((($currentRate - $baselineAvg) / $baselineAvg) * 100, 1);
            $spikes[] = [
                'from_date'      => $current['previous_date'],
                'to_date'        => $current['reading_date'],
                'days_between'   => $current['days_between'],
                'units_consumed' => $current['units_consumed'],
                'daily_rate'     => round($currentRate, 2),
                'baseline_avg'   => round($baselineAvg, 2),
                'increase_pct'   => $increasePct,
                'is_latest'      => ($i === $intervalCount - 1),
            ];
        }
    }

    $earlierRates = array_column(array_slice($intervals, 0, -1), 'daily_average');
    $overallBaseline = count($earlierRates) > 0 ? round(array_sum($earlierRates) / count($earlierRates), 2) : 0.0;

    $recentThresholdDate = date('Y-m-d', strtotime('-3 days'));
    $recentSpikes = array_values(array_filter(
        $spikes,
        static fn(array $s): bool => $s['is_latest'] || $s['to_date'] >= $recentThresholdDate
    ));

    $hasAlert = count($recentSpikes) > 0;
    $latestSpike = $hasAlert ? end($recentSpikes) : null;

    return [
        'status'         => $hasAlert ? 'alert' : 'normal',
        'has_alert'      => $hasAlert,
        'interval_count' => $intervalCount,
        'message'        => $hasAlert
            ? 'Unusual electricity consumption detected. Your recent usage is higher than your normal usage.'
            : 'Recent electricity consumption is within your normal historical range.',
        'alert_headline' => $hasAlert
            ? 'Unusual electricity consumption detected. Your recent usage is higher than your normal usage.'
            : '',
        'latest_spike'   => $latestSpike,
        'spikes'         => array_reverse($spikes),
        'baseline_avg'   => $overallBaseline,
    ];
}

/**
 * Forecasts monthly electricity consumption and estimated bill using
 * historical meter readings and progressive tariff slabs.
 */
function calculateMonthlyForecast(
    array $readingsWithConsumption,
    array $monthlySummary,
    array $slabs
): array {
    $intervals = array_values(array_filter(
        $readingsWithConsumption,
        static fn(array $r): bool => $r['units_consumed'] !== null
    ));

    $currentMonthKey = date('Y-m');
    $currentMonthLabel = date('F Y');
    $daysInMonth = (int) date('t');
    $prevMonthKey = date('Y-m', strtotime('first day of last month'));
    $prevMonthLabel = date('F Y', strtotime('first day of last month'));

    if (count($intervals) === 0) {
        return [
            'has_enough_data'         => false,
            'is_estimate'             => true,
            'current_month_label'     => $currentMonthLabel,
            'days_in_month'           => $daysInMonth,
            'recent_daily_avg'        => 0.0,
            'current_month_units'     => 0.0,
            'current_month_days'      => 0,
            'remaining_days'          => $daysInMonth,
            'predicted_monthly_units' => 0.0,
            'predicted_monthly_bill'  => 0.0,
            'bill_breakdown'          => calculateProgressiveBill(0.0, $slabs),
            'has_prev_period'         => false,
            'prev_month_label'        => $prevMonthLabel,
            'prev_month_units'        => 0.0,
            'prev_month_bill'         => 0.0,
            'prev_month_days'         => 0,
            'comparison_units_diff'   => 0.0,
            'comparison_pct'          => 0.0,
            'explanation'             => 'Add at least two meter readings on different dates to generate a monthly consumption and bill forecast.',
        ];
    }

    $cutoffDate = date('Y-m-d', strtotime('-30 days'));
    $recentIntervals = array_values(array_filter(
        $intervals,
        static fn(array $i): bool => $i['reading_date'] >= $cutoffDate
    ));
    if (count($recentIntervals) === 0) {
        $recentIntervals = $intervals;
    }

    $recentUnitsSum = array_sum(array_column($recentIntervals, 'units_consumed'));
    $recentDaysSum = array_sum(array_column($recentIntervals, 'days_between'));
    $recentDailyAvg = $recentDaysSum > 0 ? round($recentUnitsSum / $recentDaysSum, 2) : 0.0;

    $currentMonthData = $monthlySummary[$currentMonthKey] ?? null;
    $currentMonthUnits = $currentMonthData ? (float) $currentMonthData['total_units'] : 0.0;
    $currentMonthDays = $currentMonthData ? (int) $currentMonthData['days_covered'] : 0;

    if ($currentMonthDays > 0 && $currentMonthDays <= $daysInMonth) {
        $remainingDays = max(0, $daysInMonth - $currentMonthDays);
        $predictedUnits = round($currentMonthUnits + ($recentDailyAvg * $remainingDays), 2);
        $explanation = sprintf(
            'Estimated from your actual %s usage of %.2f kWh over %d recorded day(s), plus %d remaining day(s) projected at your recent average of %.2f kWh/day.',
            $currentMonthLabel,
            $currentMonthUnits,
            $currentMonthDays,
            $remainingDays,
            $recentDailyAvg
        );
    } else {
        $remainingDays = $daysInMonth;
        $predictedUnits = round($recentDailyAvg * $daysInMonth, 2);
        $explanation = sprintf(
            'Estimated by multiplying your historical daily average of %.2f kWh/day by %d days in %s.',
            $recentDailyAvg,
            $daysInMonth,
            $currentMonthLabel
        );
    }

    $forecastBill = calculateProgressiveBill($predictedUnits, $slabs);

    $prevMonthData = $monthlySummary[$prevMonthKey] ?? null;
    $hasPrevPeriod = $prevMonthData !== null && $prevMonthData['days_covered'] >= 3;
    $prevUnits = $prevMonthData ? (float) $prevMonthData['total_units'] : 0.0;
    $prevBill = $prevMonthData ? (float) $prevMonthData['estimated_bill'] : 0.0;
    $prevDays = $prevMonthData ? (int) $prevMonthData['days_covered'] : 0;

    $unitsDiff = 0.0;
    $pctDiff = 0.0;
    if ($hasPrevPeriod && $prevUnits > 0) {
        $unitsDiff = round($predictedUnits - $prevUnits, 2);
        $pctDiff = round(($unitsDiff / $prevUnits) * 100, 1);
    }

    return [
        'has_enough_data'         => true,
        'is_estimate'             => true,
        'current_month_label'     => $currentMonthLabel,
        'days_in_month'           => $daysInMonth,
        'recent_daily_avg'        => $recentDailyAvg,
        'current_month_units'     => round($currentMonthUnits, 2),
        'current_month_days'      => $currentMonthDays,
        'remaining_days'          => $remainingDays,
        'predicted_monthly_units' => $predictedUnits,
        'predicted_monthly_bill'  => $forecastBill['total_bill'],
        'bill_breakdown'          => $forecastBill,
        'has_prev_period'         => $hasPrevPeriod,
        'prev_month_label'        => $prevMonthLabel,
        'prev_month_units'        => round($prevUnits, 2),
        'prev_month_bill'         => round($prevBill, 2),
        'prev_month_days'         => $prevDays,
        'comparison_units_diff'   => $unitsDiff,
        'comparison_pct'          => $pctDiff,
        'explanation'             => $explanation,
    ];
}

/**
 * Fetches appliance usage records joined with appliance metadata via MySQLi prepared statement.
 */
function getApplianceUsageSummary(mysqli $conn, array $slabs): array
{
    $stmt = $conn->prepare(
        'SELECT r.`id`, r.`appliance_id`, a.`appliance_name`, a.`category`, a.`power_watts`,
                r.`hours_per_day`, r.`days_used`, r.`estimated_units`, r.`recorded_date`, r.`is_demo`
         FROM `appliance_usage` r
         INNER JOIN `appliances` a ON a.`id` = r.`appliance_id`
         ORDER BY r.`estimated_units` DESC, r.`id` DESC'
    );
    $stmt->execute();
    $records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $totalUnits = 0.0;
    $byAppliance = [];
    $hasDemo = false;

    foreach ($records as &$rec) {
        $rec['power_watts'] = (float) $rec['power_watts'];
        $rec['hours_per_day'] = (float) $rec['hours_per_day'];
        $rec['days_used'] = (int) $rec['days_used'];
        $rec['estimated_units'] = (float) $rec['estimated_units'];
        if ((int) $rec['is_demo'] === 1) {
            $hasDemo = true;
        }

        $totalUnits += $rec['estimated_units'];
        $name = $rec['appliance_name'];
        if (!isset($byAppliance[$name])) {
            $byAppliance[$name] = 0.0;
        }
        $byAppliance[$name] += $rec['estimated_units'];
    }
    unset($rec);

    $totalUnits = round($totalUnits, 2);
    $estimatedBill = calculateProgressiveBill($totalUnits, $slabs);

    arsort($byAppliance);

    return [
        'records'        => $records,
        'total_units'    => $totalUnits,
        'estimated_bill' => $estimatedBill['total_bill'],
        'chart_labels'   => array_keys($byAppliance),
        'chart_values'   => array_map(static fn($v) => round($v, 2), array_values($byAppliance)),
        'has_demo'       => $hasDemo,
    ];
}

/**
 * Aggregates all dashboard KPIs, charts, forecasts, and anomaly checks.
 */
function getDashboardMetrics(mysqli $conn): array
{
    $slabs = getTariffSlabs($conn);
    $readings = getReadingsWithConsumption($conn);
    $monthlySummary = getMonthlyConsumptionSummary($readings, $slabs);
    $anomaly = detectAbnormalUsage($readings);
    $forecast = calculateMonthlyForecast($readings, $monthlySummary, $slabs);
    $applianceSummary = getApplianceUsageSummary($conn, $slabs);

    $currentMonthKey = date('Y-m');
    $currentMonthUnits = isset($monthlySummary[$currentMonthKey])
        ? (float) $monthlySummary[$currentMonthKey]['total_units']
        : 0.0;

    $totalTrackedUnits = 0.0;
    $totalTrackedDays = 0;
    $hasDemoReadings = false;

    foreach ($readings as $r) {
        if ((int) $r['is_demo'] === 1) {
            $hasDemoReadings = true;
        }
        if ($r['units_consumed'] !== null) {
            $totalTrackedUnits += $r['units_consumed'];
            $totalTrackedDays += $r['days_between'];
        }
    }

    $billBasisUnits = $currentMonthUnits > 0 ? $currentMonthUnits : round($totalTrackedUnits, 2);
    $currentBill = calculateProgressiveBill($billBasisUnits, $slabs);

    $avgDaily = $totalTrackedDays > 0 ? round($totalTrackedUnits / $totalTrackedDays, 2) : 0.0;
    $latestReading = count($readings) > 0 ? end($readings) : null;

    if ($anomaly['has_alert']) {
        $usageStatus = [
            'label' => 'High Usage Alert',
            'class' => 'status-danger',
            'note'  => 'Recent spike above normal baseline',
        ];
    } elseif ($anomaly['status'] === 'insufficient_data') {
        $usageStatus = [
            'label' => count($readings) > 0 ? 'Building Baseline' : 'No Readings Yet',
            'class' => 'status-neutral',
            'note'  => 'Add 6+ readings to enable spike detection',
        ];
    } else {
        $usageStatus = [
            'label' => 'Normal Usage',
            'class' => 'status-success',
            'note'  => 'Within normal historical baseline',
        ];
    }

    return [
        'slabs'               => $slabs,
        'readings'            => $readings,
        'daily_series'        => getDailyConsumptionSeries($readings),
        'monthly_summary'     => $monthlySummary,
        'anomaly'             => $anomaly,
        'forecast'            => $forecast,
        'appliance_summary'   => $applianceSummary,
        'total_tracked_units' => round($totalTrackedUnits, 2),
        'current_month_units' => round($currentMonthUnits, 2),
        'bill_basis_units'    => round($billBasisUnits, 2),
        'current_bill'        => $currentBill,
        'avg_daily'           => $avgDaily,
        'latest_reading'      => $latestReading,
        'usage_status'        => $usageStatus,
        'has_demo_data'       => ($hasDemoReadings || $applianceSummary['has_demo']),
    ];
}

/**
 * Verifies live MySQL connectivity, active database, and presence of all 5 required tables.
 * Executes real SQL queries so connection status is never assumed or hardcoded.
 */
function getDatabaseHealth(mysqli $conn): array
{
    $requiredTables = [
        'meter_readings',
        'appliances',
        'appliance_usage',
        'tariff_slabs',
        'monthly_bills',
    ];

    $infoStmt = $conn->prepare('SELECT DATABASE() AS active_db, VERSION() AS server_version');
    $infoStmt->execute();
    $info = $infoStmt->get_result()->fetch_assoc();
    $infoStmt->close();

    $tablesStmt = $conn->prepare('SHOW TABLES');
    $tablesStmt->execute();
    $tableRows = $tablesStmt->get_result()->fetch_all(MYSQLI_NUM);
    $tablesStmt->close();

    $existingTables = array_map(static fn(array $r): string => (string) $r[0], $tableRows);
    $missingTables = array_values(array_diff($requiredTables, $existingTables));

    $activeDb = (string) ($info['active_db'] ?? '');
    $tablesReady = count($requiredTables) - count($missingTables);
    $isHealthy = ($activeDb === DB_NAME) && (count($missingTables) === 0);

    return [
        'connected'      => $isHealthy,
        'database'       => $activeDb !== '' ? $activeDb : DB_NAME,
        'server_version' => (string) ($info['server_version'] ?? 'Unknown'),
        'host_info'      => (string) $conn->host_info,
        'tables_ready'   => $tablesReady,
        'tables_total'   => count($requiredTables),
        'missing_tables' => $missingTables,
    ];
}
