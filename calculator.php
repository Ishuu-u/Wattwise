<?php
/**
 * WATTWISE - Progressive Electricity Bill Calculator & Tariff Slab Admin
 */

require_once 'config.php';

$conn = getDB();
$metrics = getDashboardMetrics($conn);
$slabs = $metrics['slabs'];

$defaultUnits = $metrics['forecast']['predicted_monthly_units'] > 0
    ? $metrics['forecast']['predicted_monthly_units']
    : ($metrics['bill_basis_units'] > 0 ? $metrics['bill_basis_units'] : 250.0);

$inputUnits = isset($_GET['units']) && is_numeric($_GET['units']) && (float) $_GET['units'] >= 0
    ? round((float) $_GET['units'], 2)
    : round((float) $defaultUnits, 2);

$bill = calculateProgressiveBill($inputUnits, $slabs);

$slabChartData = [
    'slabs'  => $bill['breakdown'],
    'labels' => array_column($bill['breakdown'], 'slab_name'),
    'costs'  => array_column($bill['breakdown'], 'slab_cost'),
    'units'  => array_column($bill['breakdown'], 'units_billed'),
];

renderLayoutHeader(
    'Bill Calculator',
    'calculator',
    'Progressive tiered tariff bill calculation and administrator slab configuration'
);
?>

<div class="banner banner-info">
    <div class="banner-body">
        <strong><?= $bill['has_demo_slabs'] ? 'Demonstration Tariff Slabs Active:' : 'Custom Tariff Slabs Active:' ?></strong>
        <?= $bill['has_demo_slabs']
            ? 'Rates below (₹3.00 / ₹4.50 / ₹6.00 / ₹7.50) are demonstration values. An administrator can modify them below.'
            : 'Custom administrator tariff slabs are active. You can edit them or reset to demonstration rates anytime.' ?>
    </div>
</div>

<section class="two-col-asymmetric">
    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Calculate Progressive Bill</h2>
                <p class="panel-subtitle">Each rate applies only to units within its slab</p>
            </div>
        </div>

        <form action="calculator.php" method="GET" class="stack-form" id="billCalculatorForm">
            <div class="form-group">
                <label for="calc_units">Total Electricity Units (kWh)</label>
                <input type="number" id="calc_units" name="units" step="0.01" min="0"
                       value="<?= e((string) $inputUnits) ?>" required>
            </div>

            <div class="quick-fill-row">
                <span class="quick-label">Load from DB:</span>
                <button type="button" class="btn btn-outline btn-xs quick-unit-btn"
                        data-units="<?= e((string) $metrics['bill_basis_units']) ?>">
                    Current Month (<?= e(number_format($metrics['bill_basis_units'], 1)) ?>)
                </button>
                <button type="button" class="btn btn-outline btn-xs quick-unit-btn"
                        data-units="<?= e((string) $metrics['forecast']['predicted_monthly_units']) ?>">
                    Predicted Month (<?= e(number_format($metrics['forecast']['predicted_monthly_units'], 1)) ?>)
                </button>
                <button type="button" class="btn btn-outline btn-xs quick-unit-btn"
                        data-units="<?= e((string) $metrics['appliance_summary']['total_units']) ?>">
                    Appliances (<?= e(number_format($metrics['appliance_summary']['total_units'], 1)) ?>)
                </button>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Calculate Slab Breakdown</button>
        </form>

        <div class="divider"></div>

        <div class="calc-summary-box">
            <div class="calc-summary-row">
                <span>Total Units</span>
                <strong id="calcSummaryUnits"><?= e(formatUnits($bill['total_units'])) ?></strong>
            </div>
            <div class="calc-summary-row">
                <span>Effective Avg Rate</span>
                <strong id="calcSummaryRate"><?= e(formatCurrency($bill['effective_rate'])) ?> / kWh</strong>
            </div>
            <div class="calc-summary-row total-row">
                <span>Estimated Total Bill</span>
                <strong id="calcSummaryTotal" class="text-green"><?= e(formatCurrency($bill['total_bill'])) ?></strong>
            </div>
        </div>

        <form action="save_tariffs.php" method="POST" class="stack-form mt-md">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_monthly_bill">
            <input type="hidden" name="total_units" id="snapshot_units" value="<?= e((string) $bill['total_units']) ?>">

            <div class="form-row">
                <div class="form-group">
                    <label for="billing_month">Save Snapshot for Month</label>
                    <input type="month" id="billing_month" name="billing_month" value="<?= e(date('Y-m')) ?>" required>
                </div>
                <div class="form-group">
                    <label for="is_forecast">Record Type</label>
                    <select id="is_forecast" name="is_forecast">
                        <option value="1">Forecast / Estimate</option>
                        <option value="0">Actual / Finalized</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn btn-outline btn-block">Save Monthly Bill Snapshot</button>
        </form>
    </article>

    <div class="stack-panels">
        <article class="panel">
            <div class="panel-header">
                <div>
                    <h2>Progressive Bill Breakdown</h2>
                    <p class="panel-subtitle">Tiered slab-by-slab calculation for <span id="breakdownUnitsHeading"><?= e(formatUnits($bill['total_units'])) ?></span></p>
                </div>
            </div>

            <div class="table-responsive">
                <table class="data-table" id="slabBreakdownTable">
                    <thead>
                        <tr>
                            <th>Tariff Slab</th>
                            <th>Range</th>
                            <th>Rate / Unit</th>
                            <th>Units in Slab</th>
                            <th>Slab Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bill['breakdown'] as $row): ?>
                            <tr>
                                <td><strong><?= e($row['slab_name']) ?></strong></td>
                                <td><?= e($row['range_label']) ?></td>
                                <td><?= e(formatCurrency($row['rate_per_unit'])) ?></td>
                                <td><?= e(number_format($row['units_billed'], 2)) ?> kWh</td>
                                <td><strong><?= e(formatCurrency($row['slab_cost'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3">Total Estimated Bill</th>
                            <th id="breakdownTotalUnits"><?= e(number_format($bill['total_units'], 2)) ?> kWh</th>
                            <th id="breakdownTotalCost" class="text-green"><?= e(formatCurrency($bill['total_bill'])) ?></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </article>

        <article class="panel">
            <div class="panel-header">
                <div>
                    <h2>Bill Breakdown Chart</h2>
                    <p class="panel-subtitle">Cost contribution per tariff slab</p>
                </div>
            </div>
            <div class="chart-box chart-box-sm">
                <canvas id="calculatorBreakdownChart"></canvas>
            </div>
        </article>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Administrator Tariff Slab Configuration <span class="badge badge-demo">Configurable Slabs</span></h2>
            <p class="panel-subtitle">Modify demonstration rates or slab thresholds in MySQL. Changes apply immediately to all forecasts and bills.</p>
        </div>
        <form action="save_tariffs.php" method="POST" class="inline-form"
              onsubmit="return confirm('Reset tariff slabs to default demonstration values (₹3.00, ₹4.50, ₹6.00, ₹7.50)?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="reset_slabs">
            <button type="submit" class="btn btn-outline btn-sm">Reset to Demo Slabs</button>
        </form>
    </div>

    <form action="save_tariffs.php" method="POST">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="update_slabs">

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Slab Name</th>
                        <th>From Units</th>
                        <th>Up To Units (Max)</th>
                        <th>Rate per Unit (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $slabCount = count($slabs); ?>
                    <?php foreach ($slabs as $idx => $slab): $isLast = ($idx === $slabCount - 1); ?>
                        <tr>
                            <td>
                                <?= e((string) ($idx + 1)) ?>
                                <input type="hidden" name="slab_id[]" value="<?= e((string) $slab['id']) ?>">
                            </td>
                            <td>
                                <input type="text" name="slab_name[]" class="table-input"
                                       value="<?= e($slab['slab_name']) ?>" maxlength="60" required>
                            </td>
                            <td>
                                <span class="muted"><?= e((string) $slab['min_units']) ?></span>
                            </td>
                            <td>
                                <?php if ($isLast): ?>
                                    <span class="muted">Unlimited (Above previous slab)</span>
                                    <input type="hidden" name="max_units[]" value="">
                                <?php else: ?>
                                    <input type="number" name="max_units[]" class="table-input table-input-sm"
                                           min="<?= e((string) ($slab['min_units'] + 1)) ?>"
                                           value="<?= e((string) $slab['max_units']) ?>" required>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="number" name="rate_per_unit[]" class="table-input table-input-sm"
                                       step="0.01" min="0" max="500"
                                       value="<?= e(number_format((float) $slab['rate_per_unit'], 2, '.', '')) ?>" required>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="form-actions-right mt-md">
            <button type="submit" class="btn btn-primary">Save Tariff Slabs</button>
        </div>
    </form>
</section>

<script type="application/json" id="calculatorChartData"><?= json_encode($slabChartData, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="application/json" id="activeTariffSlabs"><?= json_encode($slabs, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php renderLayoutFooter(); ?>
