<?php
/**
 * WATTWISE - Appliance Usage Tracker
 */

require_once 'config.php';

$conn = getDB();
$slabs = getTariffSlabs($conn);
$summary = getApplianceUsageSummary($conn, $slabs);
$records = $summary['records'];
$topAppliance = count($records) > 0 ? $records[0] : null;

$chartData = [
    'labels' => $summary['chart_labels'],
    'values' => $summary['chart_values'],
];

$presets = [
    ['name' => 'Split Air Conditioner (1.5 Ton)', 'category' => 'Cooling', 'watts' => 1500, 'hours' => 6, 'days' => 30],
    ['name' => 'Double-Door Refrigerator', 'category' => 'Kitchen', 'watts' => 180, 'hours' => 24, 'days' => 30],
    ['name' => 'Storage Water Heater (Geyser)', 'category' => 'Heating', 'watts' => 2000, 'hours' => 1, 'days' => 30],
    ['name' => 'Ceiling Fan', 'category' => 'Cooling', 'watts' => 70, 'hours' => 10, 'days' => 30],
    ['name' => 'LED Bulb (9W)', 'category' => 'Lighting', 'watts' => 9, 'hours' => 6, 'days' => 30],
    ['name' => 'Washing Machine', 'category' => 'Laundry', 'watts' => 500, 'hours' => 1, 'days' => 15],
    ['name' => 'Desktop / Laptop Workstation', 'category' => 'Computing', 'watts' => 90, 'hours' => 8, 'days' => 26],
];

renderLayoutHeader(
    'Appliance Tracker',
    'appliances',
    'Estimate appliance-level electricity consumption using wattage, daily hours, and days used'
);
?>

<section class="kpi-grid four-col">
    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Total Appliance Usage</span>
        </div>
        <div class="kpi-value"><?= e(number_format($summary['total_units'], 2)) ?> <span class="kpi-unit">kWh</span></div>
        <div class="kpi-meta">Sum of all tracked appliances</div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Estimated Slab Cost</span>
        </div>
        <div class="kpi-value"><?= e(formatCurrency($summary['estimated_bill'])) ?></div>
        <div class="kpi-meta">Using current tariff slabs</div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Tracked Entries</span>
        </div>
        <div class="kpi-value"><?= e((string) count($records)) ?></div>
        <div class="kpi-meta">Saved in MySQL</div>
    </article>

    <article class="kpi-card">
        <div class="kpi-header">
            <span class="kpi-label">Top Energy Consumer</span>
        </div>
        <?php if ($topAppliance): ?>
            <div class="kpi-value kpi-value-sm"><?= e($topAppliance['appliance_name']) ?></div>
            <div class="kpi-meta"><?= e(formatUnits($topAppliance['estimated_units'])) ?></div>
        <?php else: ?>
            <div class="kpi-value">&mdash;</div>
            <div class="kpi-meta">Add an appliance below</div>
        <?php endif; ?>
    </article>
</section>

<section class="two-col-asymmetric">
    <article class="panel">
        <div class="panel-header">
            <div>
                <h2 id="applianceFormTitle">Add Appliance Usage</h2>
                <p class="panel-subtitle">Formula: Units = (Watts &times; Hours &times; Days) / 1000</p>
            </div>
        </div>

        <div class="form-group">
            <label for="appliancePresetSelect">Quick Preset (Optional)</label>
            <select id="appliancePresetSelect">
                <option value="">-- Choose a common household appliance --</option>
                <?php foreach ($presets as $preset): ?>
                    <option value="<?= e(json_encode($preset)) ?>">
                        <?= e($preset['name']) ?> (<?= e((string) $preset['watts']) ?>W)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <form action="save_appliance.php" method="POST" class="stack-form" id="applianceForm">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="record_id" id="app_record_id" value="">

            <div class="form-group">
                <label for="appliance_name">Appliance Name</label>
                <input type="text" id="appliance_name" name="appliance_name" maxlength="100"
                       placeholder="e.g. Split Air Conditioner" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category">
                        <?php foreach (['Cooling', 'Heating', 'Kitchen', 'Lighting', 'Laundry', 'Entertainment', 'Computing', 'General'] as $cat): ?>
                            <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="power_watts">Power Rating (Watts)</label>
                    <input type="number" id="power_watts" name="power_watts" step="0.01" min="1" max="50000"
                           placeholder="e.g. 1500" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="hours_per_day">Hours Used / Day</label>
                    <input type="number" id="hours_per_day" name="hours_per_day" step="0.01" min="0.1" max="24"
                           placeholder="e.g. 5" required>
                </div>

                <div class="form-group">
                    <label for="days_used">Days Used</label>
                    <input type="number" id="days_used" name="days_used" min="1" max="366" value="30" required>
                </div>
            </div>

            <div class="form-group">
                <label for="recorded_date">Recorded Date</label>
                <input type="date" id="recorded_date" name="recorded_date" value="<?= e(date('Y-m-d')) ?>" required>
            </div>

            <div class="formula-preview" id="applianceFormulaPreview">
                <span>Live Estimate:</span>
                <strong id="liveApplianceUnits">0.00 kWh</strong>
            </div>

            <div class="btn-row">
                <button type="submit" class="btn btn-primary" id="applianceSubmitBtn">Save Appliance Record</button>
                <button type="button" class="btn btn-outline" id="resetApplianceFormBtn" hidden>Cancel Edit</button>
            </div>
        </form>
    </article>

    <div class="stack-panels">
        <article class="panel">
            <div class="panel-header">
                <div>
                    <h2>Appliance-Wise Consumption Chart</h2>
                    <p class="panel-subtitle">Share of estimated electricity usage across appliances</p>
                </div>
            </div>
            <div class="chart-box chart-box-sm">
                <?php if (count($summary['chart_labels']) > 0): ?>
                    <canvas id="applianceDoughnutChart"></canvas>
                <?php else: ?>
                    <div class="empty-state">Add appliances on the left to visualize consumption share.</div>
                <?php endif; ?>
            </div>
        </article>

        <article class="panel">
            <div class="panel-header">
                <div>
                    <h2>Recorded Appliance Usage</h2>
                    <p class="panel-subtitle">Calculated using (Watts &times; Hours &times; Days) / 1000</p>
                </div>
            </div>

            <?php if (count($records) > 0): ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Appliance</th>
                                <th>Power</th>
                                <th>Hours/Day</th>
                                <th>Days</th>
                                <th>Est. Units</th>
                                <th>Share</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $rec): ?>
                                <?php $sharePct = $summary['total_units'] > 0 ? round(($rec['estimated_units'] / $summary['total_units']) * 100, 1) : 0; ?>
                                <tr>
                                    <td>
                                        <strong><?= e($rec['appliance_name']) ?></strong>
                                        <div class="sub-cell">
                                            <?= e($rec['category']) ?>
                                            <?php if ((int) $rec['is_demo'] === 1): ?>
                                                &bull; <span class="badge badge-demo">Demo</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= e(number_format($rec['power_watts'], 0)) ?> W</td>
                                    <td><?= e(number_format($rec['hours_per_day'], 2)) ?> h</td>
                                    <td><?= e((string) $rec['days_used']) ?> d</td>
                                    <td><span class="unit-pill"><?= e(number_format($rec['estimated_units'], 2)) ?> kWh</span></td>
                                    <td><?= e(number_format($sharePct, 1)) ?>%</td>
                                    <td>
                                        <div class="table-actions">
                                            <button type="button"
                                                    class="btn btn-outline btn-xs edit-appliance-btn"
                                                    data-record-id="<?= e((string) $rec['id']) ?>"
                                                    data-name="<?= e($rec['appliance_name']) ?>"
                                                    data-category="<?= e($rec['category']) ?>"
                                                    data-watts="<?= e((string) $rec['power_watts']) ?>"
                                                    data-hours="<?= e((string) $rec['hours_per_day']) ?>"
                                                    data-days="<?= e((string) $rec['days_used']) ?>"
                                                    data-date="<?= e($rec['recorded_date']) ?>">
                                                Edit
                                            </button>
                                            <form action="save_appliance.php" method="POST" class="inline-form"
                                                  onsubmit="return confirm('Delete <?= e($rec['appliance_name']) ?> record?');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="record_id" value="<?= e((string) $rec['id']) ?>">
                                                <button type="submit" class="btn btn-danger-outline btn-xs">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">No appliance usage entries recorded yet.</div>
            <?php endif; ?>
        </article>
    </div>
</section>

<script type="application/json" id="applianceChartData"><?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php renderLayoutFooter(); ?>
