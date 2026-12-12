<?php
/**
 * WATTWISE - Shared Page Layout (Sidebar, Topbar, Alerts, Footer)
 */

/**
 * Renders the opening HTML, dark navy sidebar, top header bar, and flash notifications.
 */
function renderLayoutHeader(string $pageTitle, string $activePage, string $pageSubtitle = ''): void
{
    $navItems = [
        [
            'key'   => 'dashboard',
            'label' => 'Dashboard',
            'href'  => 'dashboard.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
        ],
        [
            'key'   => 'readings',
            'label' => 'Meter Readings',
            'href'  => 'readings.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/></svg>',
        ],
        [
            'key'   => 'appliances',
            'label' => 'Appliance Tracker',
            'href'  => 'appliances.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v6"/><path d="M8 2v6"/><path d="M16 2v6"/><rect x="6" y="8" width="12" height="8" rx="3"/><path d="M12 16v6"/></svg>',
        ],
        [
            'key'   => 'calculator',
            'label' => 'Bill Calculator',
            'href'  => 'calculator.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="8.01" y2="10"/><line x1="12" y1="10" x2="12.01" y2="10"/><line x1="16" y1="10" x2="16.01" y2="10"/><line x1="8" y1="14" x2="8.01" y2="14"/><line x1="12" y1="14" x2="12.01" y2="14"/><line x1="16" y1="14" x2="16.01" y2="14"/><line x1="8" y1="18" x2="16" y2="18"/></svg>',
        ],
        [
            'key'   => 'reports',
            'label' => 'Reports',
            'href'  => 'reports.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>',
        ],
        [
            'key'   => 'tips',
            'label' => 'Saving Tips',
            'href'  => 'tips.php',
            'icon'  => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/></svg>',
        ],
    ];

    $flashes = getFlashes();
    $dbHealth = getDatabaseHealth(getDB());
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
    <script src="script.js" defer></script>
</head>
<body>
<div class="app-shell">
    <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>

    <aside class="sidebar" id="appSidebar" aria-label="Main navigation">
        <div class="sidebar-brand">
            <div class="brand-logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                </svg>
            </div>
            <div>
                <div class="brand-name"><?= e(APP_NAME) ?></div>
                <div class="brand-tagline">Slab &amp; Bill Forecaster</div>
            </div>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Navigation</div>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['href']) ?>"
                   class="nav-link <?= $activePage === $item['key'] ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-info-card">
                <div class="info-pill <?= $dbHealth['connected'] ? '' : 'info-pill-warn' ?>">
                    <span class="pulse-dot <?= $dbHealth['connected'] ? '' : 'pulse-dot-warn' ?>"></span>
                    <span>
                        <?= $dbHealth['connected']
                            ? 'MySQL Connected (' . e($dbHealth['database']) . ')'
                            : 'DB Check: ' . e((string) $dbHealth['tables_ready']) . '/' . e((string) $dbHealth['tables_total']) . ' Tables' ?>
                    </span>
                </div>
                <p class="sidebar-note">
                    <?= e((string) $dbHealth['tables_ready']) ?>/<?= e((string) $dbHealth['tables_total']) ?> tables active &bull; Demo slabs configurable in Bill Calculator.
                </p>
            </div>
        </div>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle navigation menu" aria-expanded="false">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
                <div>
                    <h1 class="page-title"><?= e($pageTitle) ?></h1>
                    <?php if ($pageSubtitle !== ''): ?>
                        <p class="page-subtitle"><?= e($pageSubtitle) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="topbar-right">
                <span class="date-badge"><?= e(date('D, d M Y')) ?></span>
                <a href="readings.php#add-reading" class="btn btn-primary btn-sm">+ Log Meter Reading</a>
            </div>
        </header>

        <main class="main-content">
            <?php if (!empty($flashes)): ?>
                <div class="flash-stack" role="status" aria-live="polite">
                    <?php foreach ($flashes as $flash): ?>
                        <div class="alert alert-<?= e($flash['type']) ?>">
                            <span class="alert-text"><?= e($flash['message']) ?></span>
                            <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Dismiss">&times;</button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
    <?php
}

/**
 * Renders the closing page tags and footer.
 */
function renderLayoutFooter(): void
{
    ?>
        </main>
        <footer class="app-footer">
            <span><strong><?= e(APP_NAME) ?></strong> &mdash; <?= e(APP_SUBTITLE) ?></span>
            <span>Tariff rates &amp; forecasts are estimates for household monitoring.</span>
        </footer>
    </div>
</div>
</body>
</html>
    <?php
}
