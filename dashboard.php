<?php
/**
 * WATTWISE - Main Electricity Monitoring Dashboard
 */

require_once 'config.php';

$conn = getDB();
$dbHealth = getDatabaseHealth($conn);
$metrics = getDashboardMetrics($conn);
$anomaly = $metrics['anomaly'];
$forecast = $metrics['forecast'];
$currentBill = $metrics['current_bill'];
$latest = $metrics['latest_reading'];
$applianceSummary = $metrics['appliance_summary'];
$dailySeries = $metrics['daily_series'];

$chartPayload = [
    'daily' => [
        'labels' => $dailySeries['labels'],
        'rates'  => $dailySeries['daily_rates'],
        'units'  => $dailySeries['interval_units'],
    ],
    'appliances' => [
        'labels' => $applianceSummary['chart_labels'],
        'values' => $applianceSummary['chart_values'],
    ],
];

$recentReadings = array_slice(array_reverse($metrics['readings']), 0, 5);
$topAppliances = array_slice($applianceSummary['records'], 0, 5);

renderLayoutHeader(
    'Dashboard',
    'dashboard',
    'Real-time household consumption overview, slab bill estimates, and anomaly monitoring'
);
?>

<section class="db-status-bar <?= $dbHealth['connected'] ? 'db-status-ok' : 'db-status-warn' ?>" aria-label="Database connection status">
    <div class="db-status-main">
        <span class="status-pill <?= $dbHealth['connected'] ? 'status-success' : 'status-danger' ?>">
            <?= $dbHealth['connected'] ? 'Database Connected' : 'Database Verification Warning' ?>
        </span>
        <span class="db-status-detail">
            Active DB: <strong><?= e($dbHealth['database']) ?></strong> &bull;
            Tables Ready: <strong><?= e((string) $dbHealth['tables_ready']) ?> / <?= e((string) $dbHealth['tables_total']) ?></strong> &bull;
            MySQL: <strong><?= e($dbHealth['server_version']) ?></strong>
        </span>
    </div>
    <span class="db-status-host"><?= e($dbHealth['host_info']) ?></span>
</section>

<?php if (count($metrics['readings']) === 0 && count($applianceSummary['records']) === 0): ?>
    <div class="banner banner-info">
        <div class="banner-body">
            <strong>Welcome to WATTWISE!</strong>
            Your MySQL database <code>wattwise</code> and all 5 tables were created automatically.
            Start by adding your own meter readings and appliances, or load sample demonstration data to preview charts right away.
        </div>
        <div class="btn-row">
            <a href="readings.php#add-reading" class="btn btn-primary btn-sm">+ Add First Reading</a>
            <form action="save_reading.php" method="POST" class="inline-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="load_demo">
                <input type="hidden" name="redirect_to" value="dashboard">
                <button type="submit" class="btn btn-outline btn-sm">Load Sample Demo Data</button>
            </form>
        </div>
    </div>
<?php elseif ($metrics['has_demo_data']): ?>
    <div class="banner banner-info">
        <div class="banner-body">
            <strong>Demonstration Dataset Active:</strong>
            Sample meter readings and appliances are loaded so you can preview live charts and alerts right away.
            Tariff slabs are also demonstration rates (editable in <a href="calculator.php">Bill Calculator</a>).
        </div>
        <form action="save_reading.php" method="POST" class="inline-form" onsubmit="return confirm('Remove all demonstration readings and appliance entries? Your own entries will stay.');">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="clear_demo">
            <input type="hidden" name="redirect_to" value="dashboard">
            <button type="submit" class="btn btn-outline btn-sm">Clear Demo Data</button>
        </form>
    </div>
<?php endif; ?>

<?php if ($anomaly['has_alert'] && $anomaly['latest_spike']): $spike = $anomaly['latest_spike']; ?>
    <div class="banner banner-danger" role="alert">
        <div class="banner-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                <line x1="12" y1="9" x2="12" y2="13"/>
                <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <div class="banner-body">
            <strong><?= e($anomaly['alert_headline']) ?></strong>
            <p class="banner-detail">
                Between <strong><?= e($spike['from_date']) ?></strong> and <strong><?= e($spike['to_date']) ?></strong>,
                consumption reached <strong><?= e(formatUnits($spike['units_consumed'])) ?></strong>
                (<strong><?= e(number_format($spike['daily_rate'], 2)) ?> kWh/day</strong>) compared to your normal baseline of
                <strong><?= e(number_format($spike['baseline_avg'], 2)) ?> kWh/day</strong>
                (<strong>+<?= e(number_format($spike['increase_pct'], 1)) ?>%</strong> above normal).
            </p>
        </div>
        <a href="reports.php#anomaly-section" class="btn btn-danger-outline btn-sm">Inspect Spike</a>
    </div>
<?php endif; ?>

<section class="kpi-grid" aria-label="Key electricity statistics">
    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Total Units Consumed</span>
            <span class="kpi-icon kpi-icon-blue" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(number_format($metrics['bill_basis_units'], 2)) ?> <span class="kpi-unit">kWh</span></div>
        <div class="kpi-meta">
            <?php if ($metrics['current_month_units'] > 0): ?>
                Current month &bull; <?= e(number_format($metrics['total_tracked_units'], 2)) ?> kWh all-time
            <?php else: ?>
                Across all recorded meter intervals
            <?php endif; ?>
        </div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Estimated Current Bill</span>
            <span class="kpi-icon kpi-icon-green" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 3h12"/><path d="M6 8h12"/><path d="M6 13l8.5 8"/><path d="M6 13h3a4 4 0 0 0 0-8"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(formatCurrency($currentBill['total_bill'])) ?></div>
        <div class="kpi-meta">
            Avg <?= e(formatCurrency($currentBill['effective_rate'])) ?>/unit
            <?php if ($currentBill['has_demo_slabs']): ?>
                <span class="badge badge-demo">Demo Rates</span>
            <?php endif; ?>
        </div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Avg Daily Consumption</span>
            <span class="kpi-icon kpi-icon-cyan" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(number_format($metrics['avg_daily'], 2)) ?> <span class="kpi-unit">kWh/day</span></div>
        <div class="kpi-meta">Computed from consecutive meter intervals</div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Predicted Monthly Usage</span>
            <span class="kpi-icon kpi-icon-indigo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>
            </span>
        </div>
        <div class="kpi-value"><?= e(number_format($forecast['predicted_monthly_units'], 2)) ?> <span class="kpi-unit">kWh</span></div>
        <div class="kpi-meta">
            Est. Bill: <strong><?= e(formatCurrency($forecast['predicted_monthly_bill'])) ?></strong>
            <span class="badge badge-estimate">Estimate</span>
        </div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Latest Meter Reading</span>
            <span class="kpi-icon kpi-icon-slate" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 10h10"/><path d="M7 14h4"/></svg>
            </span>
        </div>
        <?php if ($latest): ?>
            <div class="kpi-value"><?= e(number_format($latest['meter_reading_kwh'], 2)) ?> <span class="kpi-unit">kWh</span></div>
            <div class="kpi-meta">Recorded on <?= e($latest['reading_date']) ?></div>
        <?php else: ?>
            <div class="kpi-value">&mdash;</div>
            <div class="kpi-meta"><a href="readings.php">Add first meter reading</a></div>
        <?php endif; ?>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Usage Status</span>
            <span class="kpi-icon kpi-icon-amber" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </span>
        </div>
        <div class="kpi-status">
            <span class="status-pill <?= e($metrics['usage_status']['class']) ?>">
                <?= e($metrics['usage_status']['label']) ?>
            </span>
        </div>
        <div class="kpi-meta"><?= e($metrics['usage_status']['note']) ?></div>
    </article>
</section>

<section class="panel forecast-panel">
    <div class="panel-header">
        <div>
            <h2>Monthly Bill Forecast (<?= e($forecast['current_month_label']) ?>) <span class="badge badge-estimate">Estimated Projection</span></h2>
            <p class="panel-subtitle"><?= e($forecast['explanation']) ?></p>
        </div>
        <a href="calculator.php?units=<?= e((string) $forecast['predicted_monthly_units']) ?>" class="btn btn-outline btn-sm">Open Slab Breakdown</a>
    </div>
    <div class="forecast-grid">
        <div class="forecast-stat">
            <span class="stat-label">Predicted Monthly Units</span>
            <span class="stat-value"><?= e(formatUnits($forecast['predicted_monthly_units'])) ?></span>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Predicted Monthly Bill</span>
            <span class="stat-value text-green"><?= e(formatCurrency($forecast['predicted_monthly_bill'])) ?></span>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Recent Daily Average</span>
            <span class="stat-value"><?= e(number_format($forecast['recent_daily_avg'], 2)) ?> kWh/day</span>
        </div>
        <div class="forecast-stat">
            <span class="stat-label">Comparison vs <?= e($forecast['prev_month_label']) ?></span>
            <?php if ($forecast['has_prev_period']): ?>
                <?php $sign = $forecast['comparison_units_diff'] >= 0 ? '+' : ''; ?>
                <span class="stat-value <?= $forecast['comparison_units_diff'] > 0 ? 'text-amber' : 'text-green' ?>">
                    <?= e($sign . number_format($forecast['comparison_pct'], 1)) ?>%
                </span>
                <small class="stat-note">
                    Prev recorded: <?= e(formatUnits($forecast['prev_month_units'])) ?> (<?= e((string) $forecast['prev_month_days']) ?> days)
                </small>
            <?php else: ?>
                <span class="stat-value muted">Insufficient prior data</span>
                <small class="stat-note">Needs 3+ days in previous month</small>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="charts-grid two-col">
    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Daily Electricity Consumption</h2>
                <p class="panel-subtitle">kWh/day calculated from MySQL meter readings</p>
            </div>
            <a href="reports.php" class="text-link">Full Reports &rarr;</a>
        </div>
        <div class="chart-box">
            <?php if (count($dailySeries['labels']) > 0): ?>
                <canvas id="dashboardDailyChart"></canvas>
            <?php else: ?>
                <div class="empty-state">Add at least two meter readings to plot daily consumption.</div>
            <?php endif; ?>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Appliance Consumption Share</h2>
                <p class="panel-subtitle">Estimated kWh distribution (<?= e(formatUnits($applianceSummary['total_units'])) ?> total)</p>
            </div>
            <a href="appliances.php" class="text-link">Manage Appliances &rarr;</a>
        </div>
        <div class="chart-box">
            <?php if (count($applianceSummary['chart_labels']) > 0): ?>
                <canvas id="dashboardApplianceChart"></canvas>
            <?php else: ?>
                <div class="empty-state">No appliance usage recorded yet. <a href="appliances.php">Add appliances</a>.</div>
            <?php endif; ?>
        </div>
    </article>
</section>

<section class="charts-grid two-col">
    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Recent Meter Readings</h2>
                <p class="panel-subtitle">Latest consecutive meter logs</p>
            </div>
            <a href="readings.php" class="text-link">View All &rarr;</a>
        </div>
        <?php if (count($recentReadings) > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Meter (kWh)</th>
                            <th>Consumed</th>
                            <th>Daily Avg</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentReadings as $row): ?>
                            <tr>
                                <td>
                                    <?= e($row['reading_date']) ?>
                                    <?php if ($row['is_demo']): ?><span class="badge badge-demo">Demo</span><?php endif; ?>
                                </td>
                                <td><?= e(number_format($row['meter_reading_kwh'], 2)) ?></td>
                                <td>
                                    <?= $row['units_consumed'] !== null ? e(number_format($row['units_consumed'], 2) . ' kWh') : '<span class="muted">Baseline</span>' ?>
                                </td>
                                <td>
                                    <?= $row['daily_average'] !== null ? e(number_format($row['daily_average'], 2) . ' kWh/d') : '&mdash;' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">No meter readings stored yet. <a href="readings.php">Add your first reading</a>.</div>
        <?php endif; ?>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Top Energy-Consuming Appliances</h2>
                <p class="panel-subtitle">Ranked by estimated monthly kWh</p>
            </div>
            <a href="tips.php" class="text-link">Saving Tips &rarr;</a>
        </div>
        <?php if (count($topAppliances) > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Appliance</th>
                            <th>Power</th>
                            <th>Schedule</th>
                            <th>Est. Units</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topAppliances as $app): ?>
                            <tr>
                                <td>
                                    <strong><?= e($app['appliance_name']) ?></strong>
                                    <div class="sub-cell"><?= e($app['category']) ?></div>
                                </td>
                                <td><?= e(number_format($app['power_watts'], 0)) ?> W</td>
                                <td><?= e(number_format($app['hours_per_day'], 1)) ?>h &times; <?= e((string) $app['days_used']) ?>d</td>
                                <td><strong><?= e(number_format($app['estimated_units'], 2)) ?> kWh</strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">No appliances tracked yet. <a href="appliances.php">Record appliance usage</a>.</div>
        <?php endif; ?>
    </article>
</section>

<script type="application/json" id="dashboardChartData"><?= json_encode($chartPayload, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php renderLayoutFooter(); ?>
