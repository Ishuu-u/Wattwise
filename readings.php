<?php
/**
 * WATTWISE - Daily Electricity Meter Readings Management
 */

require_once 'config.php';

$conn = getDB();
$readings = getReadingsWithConsumption($conn);
$readingsDesc = array_reverse($readings);
$latestReading = count($readings) > 0 ? end($readings) : null;
$hasDemoReadings = count(array_filter($readings, static fn(array $r): bool => (int) $r['is_demo'] === 1)) > 0;

renderLayoutHeader(
    'Meter Readings',
    'readings',
    'Record daily kWh meter values, compute daily consumption, and prevent decreasing readings'
);
?>

<section class="two-col-asymmetric">
    <article class="panel" id="add-reading">
        <div class="panel-header">
            <div>
                <h2>Log Meter Reading</h2>
                <p class="panel-subtitle">Enter your meter display value in kWh</p>
            </div>
        </div>

        <form action="save_reading.php" method="POST" class="stack-form" id="meterReadingForm"
              data-latest-date="<?= e($latestReading ? $latestReading['reading_date'] : '') ?>"
              data-latest-kwh="<?= e($latestReading ? (string) $latestReading['meter_reading_kwh'] : '') ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save">

            <div class="form-group">
                <label for="reading_date">Reading Date</label>
                <input type="date" id="reading_date" name="reading_date"
                       value="<?= e(date('Y-m-d')) ?>"
                       max="<?= e(date('Y-m-d')) ?>" required>
            </div>

            <div class="form-group">
                <label for="meter_reading_kwh">Meter Reading (kWh)</label>
                <input type="number" id="meter_reading_kwh" name="meter_reading_kwh"
                       step="0.01" min="0" placeholder="e.g. 4470.50" required>
                <?php if ($latestReading): ?>
                    <small class="form-hint">
                        Latest recorded: <strong><?= e(number_format($latestReading['meter_reading_kwh'], 2)) ?> kWh</strong>
                        on <?= e($latestReading['reading_date']) ?>. Newer readings must be &ge; this value.
                    </small>
                <?php else: ?>
                    <small class="form-hint">First entry becomes your baseline meter reading.</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="notes">Notes (Optional)</label>
                <input type="text" id="notes" name="notes" maxlength="255" placeholder="e.g. Morning check / AC used overnight">
            </div>

            <div id="readingValidationMsg" class="inline-validation" role="alert" hidden></div>

            <button type="submit" class="btn btn-primary btn-block">Save Meter Reading</button>
        </form>

        <div class="divider"></div>

        <div class="demo-controls">
            <h3>Dataset Utilities</h3>
            <p class="panel-subtitle">Load sample data for testing or clear demonstration records.</p>
            <div class="btn-row">
                <form action="save_reading.php" method="POST" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="load_demo">
                    <button type="submit" class="btn btn-outline btn-sm">Load Demo Data</button>
                </form>

                <?php if ($hasDemoReadings): ?>
                    <form action="save_reading.php" method="POST" class="inline-form"
                          onsubmit="return confirm('Remove all demonstration readings and demo appliance records?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="clear_demo">
                        <button type="submit" class="btn btn-outline btn-sm">Clear Demo Only</button>
                    </form>
                <?php endif; ?>

                <?php if (count($readings) > 0): ?>
                    <form action="save_reading.php" method="POST" class="inline-form"
                          onsubmit="return confirm('Delete ALL meter readings permanently?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="clear_all_readings">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Clear All Readings</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <h2>Meter Reading History</h2>
                <p class="panel-subtitle"><?= e((string) count($readingsDesc)) ?> reading(s) stored in MySQL</p>
            </div>
        </div>

        <?php if (count($readingsDesc) > 0): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Meter (kWh)</th>
                            <th>Previous</th>
                            <th>Interval</th>
                            <th>Units Used</th>
                            <th>Daily Avg</th>
                            <th>Notes</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($readingsDesc as $row): ?>
                            <tr>
                                <td>
                                    <strong><?= e($row['reading_date']) ?></strong>
                                    <?php if ($row['is_demo']): ?>
                                        <span class="badge badge-demo">Demo</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(number_format($row['meter_reading_kwh'], 2)) ?></td>
                                <td><?= $row['previous_kwh'] !== null ? e(number_format($row['previous_kwh'], 2)) : '&mdash;' ?></td>
                                <td><?= $row['days_between'] !== null ? e($row['days_between'] . ' d') : '<span class="muted">Baseline</span>' ?></td>
                                <td>
                                    <?php if ($row['units_consumed'] !== null): ?>
                                        <span class="unit-pill"><?= e(number_format($row['units_consumed'], 2)) ?> kWh</span>
                                    <?php else: ?>
                                        &mdash;
                                    <?php endif; ?>
                                </td>
                                <td><?= $row['daily_average'] !== null ? e(number_format($row['daily_average'], 2) . ' kWh/d') : '&mdash;' ?></td>
                                <td class="notes-cell"><?= e($row['notes'] ?? '—') ?></td>
                                <td>
                                    <div class="table-actions">
                                        <button type="button"
                                                class="btn btn-outline btn-xs edit-reading-btn"
                                                data-id="<?= e((string) $row['id']) ?>"
                                                data-date="<?= e($row['reading_date']) ?>"
                                                data-kwh="<?= e((string) $row['meter_reading_kwh']) ?>"
                                                data-notes="<?= e((string) ($row['notes'] ?? '')) ?>">
                                            Edit
                                        </button>
                                        <form action="delete_reading.php" method="POST" class="inline-form"
                                              onsubmit="return confirm('Delete meter reading on <?= e($row['reading_date']) ?>?');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="id" value="<?= e((string) $row['id']) ?>">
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
            <div class="empty-state">
                No meter readings recorded yet. Enter your first reading on the left or click <strong>Load Demo Data</strong>.
            </div>
        <?php endif; ?>
    </article>
</section>

<!-- Edit Meter Reading Modal -->
<div class="modal-backdrop" id="editReadingModal" hidden aria-hidden="true">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editReadingTitle">
        <div class="modal-header">
            <h3 id="editReadingTitle">Edit Meter Reading</h3>
            <button type="button" class="modal-close" id="closeEditReadingModal" aria-label="Close modal">&times;</button>
        </div>
        <form action="save_reading.php" method="POST" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" id="edit_reading_id">

            <div class="form-group">
                <label for="edit_reading_date">Reading Date</label>
                <input type="date" id="edit_reading_date" name="reading_date" max="<?= e(date('Y-m-d')) ?>" required>
            </div>

            <div class="form-group">
                <label for="edit_meter_reading_kwh">Meter Reading (kWh)</label>
                <input type="number" id="edit_meter_reading_kwh" name="meter_reading_kwh" step="0.01" min="0" required>
            </div>

            <div class="form-group">
                <label for="edit_notes">Notes</label>
                <input type="text" id="edit_notes" name="notes" maxlength="255">
            </div>

            <div class="modal-actions">
                <button type="button" class="btn btn-outline" id="cancelEditReadingModal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Reading</button>
            </div>
        </form>
    </div>
</div>

<?php renderLayoutFooter(); ?>
