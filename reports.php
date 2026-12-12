<?php
/**
 * WATTWISE - Usage Reports, Monthly Forecast & Anomaly Detection
 */

require_once 'config.php';

$conn = getDB();
$metrics = getDashboardMetrics($conn);
$slabs = $metrics['slabs'];
$dailySeries = $metrics['daily_series'];
$monthlySummary = $metrics['monthly_summary'];
$applianceSummary = $metrics['appliance_summary'];
$forecast = $metrics['forecast'];
$anomaly = $metrics['anomaly'];

// Use forecasted monthly units (or current month units) for slab breakdown chart
$billChartUnits = $forecast['predicted_monthly_units'] > 0
    ? $forecast['predicted_monthly_units']
    : $metrics['bill_basis_units'];
$billBreakdown = calculateProgressiveBill($billChartUnits, $slabs);

// Saved monthly bill snapshots from MySQL using MySQLi prepared statement
$savedBillsStmt = $conn->prepare(
    'SELECT `billing_month`, `total_units`, `estimated_bill`, `is_forecast`, `notes`, `calculated_at`
     FROM `monthly_bills`
     ORDER BY `billing_month` DESC'
);
$savedBillsStmt->execute();
$savedBills = $savedBillsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$savedBillsStmt->close();

$reportsChartPayload = [
    'daily' => [
        'labels' => $dailySeries['labels'],
        'rates'  => $dailySeries['daily_rates'],
    ],
    'monthly' => [
        'labels' => array_column(array_values($monthlySummary), 'label'),
        'units'  => array_column(array_values($monthlySummary), 'total_units'),
        'bills'  => array_column(array_values($monthlySummary), 'estimated_bill'),
    ],
    'appliances' => [
        'labels' => $applianceSummary['chart_labels'],
        'values' => $applianceSummary['chart_values'],
    ],
    'billBreakdown' => [
        'labels' => array_column($billBreakdown['breakdown'], 'slab_name'),
        'costs'  => array_column($billBreakdown['breakdown'], 'slab_cost'),
        'units'  => array_column($billBreakdown['breakdown'], 'units_billed'),
    ],
];

renderLayoutHeader(
    'Usage Reports',
    'reports',
    'Database-driven Chart.js visualizations, monthly forecasts, and abnormal spike history'
);
?>

<section class="charts-grid two-col">
    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>1. Daily Electricity Consumption</h2>
                <p class="panel-subtitle">Average kWh/day across consecutive meter readings</p>
            </div>
        </div>
        <div class="chart-box">
            <?php if (count($dailySeries['labels']) > 0): ?>
                <canvas id="reportDailyChart"></canvas>
            <?php else: ?>
                <div class="empty-state">Need at least 2 meter readings to render the daily line chart.</div>
            <?php endif; ?>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>2. Monthly Consumption &amp; Bill</h2>
                <p class="panel-subtitle">Aggregated monthly kWh and estimated slab charges</p>
            </div>
        </div>
        <div class="chart-box">
            <?php if (count($monthlySummary) > 0): ?>
                <canvas id="reportMonthlyChart"></canvas>
            <?php else: ?>
                <div class="empty-state">No monthly interval totals available yet.</div>
            <?php endif; ?>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>3. Appliance-Wise Consumption</h2>
                <p class="panel-subtitle">Share of estimated usage by tracked appliance</p>
            </div>
        </div>
        <div class="chart-box">
            <?php if (count($applianceSummary['chart_labels']) > 0): ?>
                <canvas id="reportApplianceChart"></canvas>
            <?php else: ?>
                <div class="empty-state">No appliance usage entries found in MySQL.</div>
            <?php endif; ?>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>4. Electricity Bill Breakdown</h2>
                <p class="panel-subtitle">
                    Slab-wise cost for <?= e(formatUnits($billBreakdown['total_units'])) ?>
                    (Total: <?= e(formatCurrency($billBreakdown['total_bill'])) ?>)
                </p>
            </div>
        </div>
        <div class="chart-box">
            <canvas id="reportBillChart"></canvas>
        </div>
    </article>
</section>

<section class="panel" id="forecast-section">
    <div class="panel-header">
        <div>
            <h2>Monthly Bill Forecast &amp; Period Comparison <span class="badge badge-estimate">Estimate</span></h2>
            <p class="panel-subtitle"><?= e($forecast['explanation']) ?></p>
        </div>
    </div>

    <div class="forecast-grid">
        <div class="forecast-stat">
            <span class="stat-label">Predicted Units (<?= e($forecast['current_month_label']) ?>)</span>
            <span class="stat-value"><?= e(formatUnits($forecast['predicted_monthly_units'])) ?></span>
            <small class="stat-note">Recorded so far: <?= e(formatUnits($forecast['current_month_units'])) ?> (<?= e((string) $forecast['current_month_days']) ?> days)</small>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Predicted Monthly Bill (Estimate)</span>
            <span class="stat-value text-green"><?= e(formatCurrency($forecast['predicted_monthly_bill'])) ?></span>
            <small class="stat-note">Based on active tiered tariff slabs</small>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Previous Period (<?= e($forecast['prev_month_label']) ?>)</span>
            <?php if ($forecast['has_prev_period']): ?>
                <span class="stat-value"><?= e(formatUnits($forecast['prev_month_units'])) ?></span>
                <small class="stat-note">Est. Bill: <?= e(formatCurrency($forecast['prev_month_bill'])) ?> (<?= e((string) $forecast['prev_month_days']) ?> days)</small>
            <?php else: ?>
                <span class="stat-value muted">Insufficient Data</span>
                <small class="stat-note">Requires 3+ recorded days in prior month</small>
            <?php endif; ?>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Projected Variance</span>
            <?php if ($forecast['has_prev_period']): ?>
                <?php $sign = $forecast['comparison_units_diff'] >= 0 ? '+' : ''; ?>
                <span class="stat-value <?= $forecast['comparison_units_diff'] > 0 ? 'text-amber' : 'text-green' ?>">
                    <?= e($sign . number_format($forecast['comparison_units_diff'], 2)) ?> kWh
                </span>
                <small class="stat-note"><?= e($sign . number_format($forecast['comparison_pct'], 1)) ?>% vs previous period</small>
            <?php else: ?>
                <span class="stat-value muted">&mdash;</span>
                <small class="stat-note">Comparison appears once prior month data exists</small>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="panel" id="anomaly-section">
    <div class="panel-header">
        <div>
            <h2>Abnormal Usage Detection</h2>
            <p class="panel-subtitle">Flags intervals &ge;45% and &ge;3.0 kWh/day above your preceding historical average</p>
        </div>
        <span class="status-pill <?= e($metrics['usage_status']['class']) ?>">
            <?= e($metrics['usage_status']['label']) ?>
        </span>
    </div>

    <?php if ($anomaly['status'] === 'insufficient_data'): ?>
        <div class="banner banner-neutral">
            <div class="banner-body"><?= e($anomaly['message']) ?></div>
        </div>
    <?php elseif ($anomaly['has_alert']): ?>
        <div class="banner banner-danger">
            <div class="banner-body">
                <strong><?= e($anomaly['alert_headline']) ?></strong>
                <?php if ($anomaly['latest_spike']): $sp = $anomaly['latest_spike']; ?>
                    <p class="banner-detail">
                        Latest spike: <strong><?= e($sp['from_date']) ?></strong> &rarr; <strong><?= e($sp['to_date']) ?></strong>
                        consumed <strong><?= e(formatUnits($sp['units_consumed'])) ?></strong>
                        (<strong><?= e(number_format($sp['daily_rate'], 2)) ?> kWh/day</strong> vs normal
                        <strong><?= e(number_format($sp['baseline_avg'], 2)) ?> kWh/day</strong>,
                        <strong>+<?= e(number_format($sp['increase_pct'], 1)) ?>%</strong>).
                    </p>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="banner banner-success">
            <div class="banner-body"><?= e($anomaly['message']) ?> Normal baseline average: <strong><?= e(number_format($anomaly['baseline_avg'], 2)) ?> kWh/day</strong>.</div>
        </div>
    <?php endif; ?>

    <?php if (count($anomaly['spikes']) > 0): ?>
        <div class="table-responsive mt-md">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Period</th>
                        <th>Days</th>
                        <th>Units Consumed</th>
                        <th>Daily Rate</th>
                        <th>Prior Baseline Avg</th>
                        <th>Increase</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($anomaly['spikes'] as $sp): ?>
                        <tr>
                            <td><strong><?= e($sp['from_date']) ?></strong> &rarr; <strong><?= e($sp['to_date']) ?></strong></td>
                            <td><?= e((string) $sp['days_between']) ?> d</td>
                            <td><?= e(formatUnits($sp['units_consumed'])) ?></td>
                            <td><span class="unit-pill unit-pill-danger"><?= e(number_format($sp['daily_rate'], 2)) ?> kWh/d</span></td>
                            <td><?= e(number_format($sp['baseline_avg'], 2)) ?> kWh/d</td>
                            <td><strong class="text-danger">+<?= e(number_format($sp['increase_pct'], 1)) ?>%</strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (count($savedBills) > 0): ?>
    <section class="panel">
        <div class="panel-header">
            <div>
                <h2>Saved Monthly Bill Snapshots</h2>
                <p class="panel-subtitle">Records saved from the Bill Calculator into MySQL</p>
            </div>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Billing Month</th>
                        <th>Total Units</th>
                        <th>Estimated Bill</th>
                        <th>Type</th>
                        <th>Saved At</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($savedBills as $sb): ?>
                        <tr>
                            <td><strong><?= e($sb['billing_month']) ?></strong></td>
                            <td><?= e(formatUnits((float) $sb['total_units'])) ?></td>
                            <td><strong><?= e(formatCurrency((float) $sb['estimated_bill'])) ?></strong></td>
                            <td>
                                <?php if ((int) $sb['is_forecast'] === 1): ?>
                                    <span class="badge badge-estimate">Estimate</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Actual</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($sb['calculated_at']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>

<script type="application/json" id="reportsChartData"><?= json_encode($reportsChartPayload, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php renderLayoutFooter(); ?>
