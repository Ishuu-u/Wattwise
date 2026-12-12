<?php
/**
 * WATTWISE - Practical Electricity Saving Tips
 */

require_once 'config.php';

$conn = getDB();
$metrics = getDashboardMetrics($conn);
$topAppliances = $metrics['appliance_summary']['records'];
$topApp = count($topAppliances) > 0 ? $topAppliances[0] : null;
$predictedUnits = $metrics['forecast']['predicted_monthly_units'];

$tips = [
    [
        'category' => 'Habits',
        'title'    => 'Switch Off Appliances When Not in Use',
        'impact'   => 'Save 8%–12% monthly',
        'detail'   => 'Turn off lights, fans, and room coolers whenever leaving a room for more than a few minutes. Small daily habits compound across an entire billing cycle.',
    ],
    [
        'category' => 'Lighting',
        'title'    => 'Use Energy-Efficient LED Lights',
        'impact'   => 'Up to 75% less lighting power',
        'detail'   => 'Replace incandescent (60W) and older CFL (15–20W) bulbs with 9W LEDs. Six LED bulbs running 6 hours daily consume under 10 kWh per month.',
    ],
    [
        'category' => 'Standby',
        'title'    => 'Avoid Unnecessary Standby Power',
        'impact'   => 'Save 5–15 kWh/month',
        'detail'   => 'Televisions, set-top boxes, microwaves, and chargers draw phantom vampire loads when left on standby. Use smart power strips or switch off at the wall socket.',
    ],
    [
        'category' => 'Cooling',
        'title'    => 'Use Air Conditioners Efficiently (24°C–26°C)',
        'impact'   => 'Save ~6% per 1°C increase',
        'detail'   => 'Set your AC thermostat to 24°C–26°C instead of 18°C–20°C, pair it with a ceiling fan for air circulation, and clean air filters every 2–4 weeks.',
    ],
    [
        'category' => 'Monitoring',
        'title'    => 'Monitor High-Consumption Appliances',
        'impact'   => 'Avoid top tariff slabs',
        'detail'   => 'Heaters, geysers (2000W), and ACs (1500W) push households past 200 or 300 units where slab rates jump sharply. Track runtimes in the Appliance Tracker.',
    ],
    [
        'category' => 'Heating',
        'title'    => 'Use Storage Geysers on Timers',
        'impact'   => 'Save 15–25 kWh/month',
        'detail'   => 'Switch on water heaters only 15–20 minutes before use rather than keeping water hot all day, preventing repeated thermostat reheating cycles.',
    ],
    [
        'category' => 'Kitchen',
        'title'    => 'Optimize Refrigerator Settings & Seals',
        'impact'   => 'Save 8–12 kWh/month',
        'detail'   => 'Keep fridge temperature at 3°C–5°C and freezer at -18°C, allow hot food to cool before storing, and check door gaskets for tight sealing.',
    ],
    [
        'category' => 'Laundry',
        'title'    => 'Run Full Loads & Cold-Water Wash Cycles',
        'impact'   => 'Cut laundry energy by 40%',
        'detail'   => 'Heating wash water accounts for most of a washing machine’s energy. Run full loads in cold or eco mode and air-dry clothes whenever possible.',
    ],
];

renderLayoutHeader(
    'Saving Tips',
    'tips',
    'Actionable strategies to lower daily kWh usage and stay within lower tariff slabs'
);
?>

<section class="banner banner-success">
    <div class="banner-body">
        <strong>Personalized Insight:</strong>
        <?php if ($topApp): ?>
            Your highest-consuming tracked appliance is <strong><?= e($topApp['appliance_name']) ?></strong>
            at <strong><?= e(formatUnits($topApp['estimated_units'])) ?></strong>.
        <?php endif; ?>
        <?php if ($predictedUnits > 200): ?>
            Your projected monthly usage (<strong><?= e(formatUnits($predictedUnits)) ?></strong>) crosses into higher tariff slabs—reducing heavy cooling or heating loads by just 15% can yield substantial bill savings.
        <?php else: ?>
            Maintaining daily consumption under 6.5 kWh/day helps keep your household within lower-cost tariff slabs.
        <?php endif; ?>
    </div>
</section>

<section class="panel">
    <div class="panel-header">
        <div>
            <h2>Practical Electricity-Saving Tips</h2>
            <p class="panel-subtitle">Filter tips by category to target your highest energy loads</p>
        </div>
        <div class="filter-pills" id="tipFilters" role="group" aria-label="Filter saving tips by category">
            <button type="button" class="filter-pill active" data-filter="all">All</button>
            <button type="button" class="filter-pill" data-filter="Cooling">Cooling</button>
            <button type="button" class="filter-pill" data-filter="Lighting">Lighting</button>
            <button type="button" class="filter-pill" data-filter="Standby">Standby</button>
            <button type="button" class="filter-pill" data-filter="Monitoring">Monitoring</button>
            <button type="button" class="filter-pill" data-filter="Heating">Heating</button>
            <button type="button" class="filter-pill" data-filter="Habits">Habits</button>
        </div>
    </div>

    <div class="tips-grid" id="tipsGrid">
        <?php foreach ($tips as $tip): ?>
            <article class="tip-card" data-category="<?= e($tip['category']) ?>">
                <div class="tip-card-top">
                    <span class="tip-category"><?= e($tip['category']) ?></span>
                    <span class="tip-impact"><?= e($tip['impact']) ?></span>
                </div>
                <h3><?= e($tip['title']) ?></h3>
                <p><?= e($tip['detail']) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<?php renderLayoutFooter(); ?>
