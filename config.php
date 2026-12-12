<?php
/**
 * WATTWISE - Automatic MySQLi Database Connection & Schema Setup
 *
 * Connects to MySQL using PHP MySQLi, creates the `wattwise` database
 * and all required tables automatically if they do not exist, sets utf8mb4
 * encoding, and seeds default demonstration tariff slabs when empty.
 *
 * HOW TO CHANGE CREDENTIALS (if your XAMPP/MySQL uses a password or custom port):
 *   - Change DB_PASS below if your MySQL `root` user has a password setz
 *   - Change DB_PORT below (e.g., to 3307) if your XAMPP MySQL runs on another port.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

// Load user-saved local overrides if created by the setup helper
$localConfigFile = __DIR__ . '/config.local.php';
if (is_file($localConfigFile)) {
    require_once $localConfigFile;
}

// ============================================================================
// DATABASE CREDENTIALS (Default XAMPP settings)
// Edit ONLY these values if your local MySQL uses a password or custom port.
// ============================================================================
if (!defined('DB_HOST')) define('DB_HOST', 'localhost');
if (!defined('DB_PORT')) define('DB_PORT', 3306);
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');        // Default XAMPP MySQL root password is empty ('')
if (!defined('DB_NAME')) define('DB_NAME', 'wattwise');

define('APP_NAME', 'WATTWISE');
define('APP_SUBTITLE', 'Household Electricity Slab & Bill Forecaster');
define('CURRENCY_SYMBOL', '₹');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/**
 * Returns the single shared MySQLi connection to the `wattwise` database.
 * Automatically creates the database, tables, and default tariff slabs if needed.
 */
function getDB(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    $lastException = null;
    $attempts = [[DB_HOST, DB_PORT]];

    // If using default empty password on localhost, also try 127.0.0.1 and common alternate
    // XAMPP ports (3307/3308) in case IPv6/localhost differs or another MySQL uses 3306.
    if (DB_PASS === '' && (int) DB_PORT === 3306) {
        if (DB_HOST === 'localhost') {
            $attempts[] = ['127.0.0.1', 3306];
        }
        $attempts[] = ['127.0.0.1', 3307];
        $attempts[] = ['127.0.0.1', 3308];
    }

    foreach ($attempts as [$host, $port]) {
        try {
            $candidate = new mysqli($host, DB_USER, DB_PASS, '', (int) $port);
            if ($candidate->connect_error) {
                throw new mysqli_sql_exception($candidate->connect_error, $candidate->connect_errno);
            }
            $conn = $candidate;
            break;
        } catch (mysqli_sql_exception $e) {
            if ($lastException === null) {
                $lastException = $e;
            }
        }
    }

    if (!($conn instanceof mysqli)) {
        renderDatabaseErrorPage($lastException ?? new mysqli_sql_exception('Unable to connect to MySQL.'));
    }

    try {
        // 3. Set UTF-8 character encoding
        $conn->set_charset('utf8mb4');

        // 4. Automatically create the `wattwise` database if it does not exist
        $dbName = DB_NAME;
        $conn->query(
            "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        // 5. Select the `wattwise` database
        $conn->select_db($dbName);
        $conn->set_charset('utf8mb4');

        // 6. Automatically create all required tables & seed default slabs if empty
        initializeDatabaseTables($conn);
    } catch (mysqli_sql_exception $e) {
        renderDatabaseErrorPage($e);
    }

    return $conn;
}

/**
 * Creates all required WATTWISE tables automatically with primary keys,
 * unique constraints, and foreign keys, and seeds default tariff slabs
 * only when the `tariff_slabs` table is empty.
 */
function initializeDatabaseTables(mysqli $conn): void
{
    // Table 1: meter_readings
    $conn->query("
        CREATE TABLE IF NOT EXISTS `meter_readings` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `reading_date` DATE NOT NULL,
          `meter_reading_kwh` DECIMAL(10, 2) NOT NULL,
          `notes` VARCHAR(255) DEFAULT NULL,
          `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_meter_reading_date` (`reading_date`),
          KEY `idx_meter_reading_date` (`reading_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Table 2: appliances
    $conn->query("
        CREATE TABLE IF NOT EXISTS `appliances` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `appliance_name` VARCHAR(100) NOT NULL,
          `category` VARCHAR(50) NOT NULL DEFAULT 'General',
          `power_watts` DECIMAL(8, 2) NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_appliance_name` (`appliance_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Table 3: appliance_usage
    $conn->query("
        CREATE TABLE IF NOT EXISTS `appliance_usage` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `appliance_id` INT UNSIGNED NOT NULL,
          `hours_per_day` DECIMAL(5, 2) NOT NULL,
          `days_used` INT UNSIGNED NOT NULL,
          `estimated_units` DECIMAL(10, 2) NOT NULL,
          `recorded_date` DATE NOT NULL,
          `is_demo` TINYINT(1) NOT NULL DEFAULT 0,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_usage_appliance_id` (`appliance_id`),
          KEY `idx_usage_recorded_date` (`recorded_date`),
          CONSTRAINT `fk_usage_appliance`
            FOREIGN KEY (`appliance_id`) REFERENCES `appliances` (`id`)
            ON DELETE CASCADE
            ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Table 4: tariff_slabs
    $conn->query("
        CREATE TABLE IF NOT EXISTS `tariff_slabs` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `slab_name` VARCHAR(60) NOT NULL,
          `min_units` INT UNSIGNED NOT NULL,
          `max_units` INT UNSIGNED DEFAULT NULL,
          `rate_per_unit` DECIMAL(8, 2) NOT NULL,
          `sort_order` INT UNSIGNED NOT NULL,
          `is_demo` TINYINT(1) NOT NULL DEFAULT 1,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_tariff_sort_order` (`sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Table 5: monthly_bills
    $conn->query("
        CREATE TABLE IF NOT EXISTS `monthly_bills` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `billing_month` CHAR(7) NOT NULL,
          `total_units` DECIMAL(10, 2) NOT NULL,
          `estimated_bill` DECIMAL(10, 2) NOT NULL,
          `is_forecast` TINYINT(1) NOT NULL DEFAULT 0,
          `notes` VARCHAR(255) DEFAULT NULL,
          `calculated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_billing_month` (`billing_month`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Insert demonstration tariff slabs ONLY when tariff_slabs is empty
    $countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM `tariff_slabs`');
    $countStmt->execute();
    $countRow = $countStmt->get_result()->fetch_assoc();
    $countStmt->close();

    if ((int) ($countRow['total'] ?? 0) === 0) {
        seedDefaultTariffSlabs($conn);
    }
}

/**
 * Inserts the 4 default demonstration tariff slabs using a MySQLi prepared statement.
 */
function seedDefaultTariffSlabs(mysqli $conn): void
{
    $slabs = [
        ['Slab 1: First 100 Units', 0, 100, 3.00, 1, 1],
        ['Slab 2: Next 100 Units (101-200)', 101, 200, 4.50, 2, 1],
        ['Slab 3: Next 100 Units (201-300)', 201, 300, 6.00, 3, 1],
        ['Slab 4: Above 300 Units', 301, null, 7.50, 4, 1],
    ];

    $stmt = $conn->prepare(
        'INSERT INTO `tariff_slabs` (`slab_name`, `min_units`, `max_units`, `rate_per_unit`, `sort_order`, `is_demo`)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    foreach ($slabs as $slab) {
        $name = $slab[0];
        $min = $slab[1];
        $max = $slab[2];
        $rate = $slab[3];
        $order = $slab[4];
        $isDemo = $slab[5];
        $stmt->bind_param('siidii', $name, $min, $max, $rate, $order, $isDemo);
        $stmt->execute();
    }

    $stmt->close();
}

/**
 * Seeds optional demonstration meter readings and appliance usage records
 * when explicitly requested by the user via the "Load Demo Data" button.
 */
function seedDemonstrationData(mysqli $conn): void
{
    $readings = [
        [35, 4120.00, 'Demonstration baseline reading'],
        [32, 4147.40, 'Demonstration reading'],
        [29, 4175.80, 'Demonstration reading'],
        [26, 4203.10, 'Demonstration reading'],
        [23, 4231.50, 'Demonstration reading'],
        [20, 4260.00, 'Demonstration reading'],
        [17, 4288.20, 'Demonstration reading'],
        [14, 4316.90, 'Demonstration reading'],
        [11, 4345.00, 'Demonstration reading'],
        [8,  4374.10, 'Demonstration reading'],
        [6,  4393.50, 'Demonstration reading'],
        [4,  4412.80, 'Demonstration reading'],
        [3,  4422.40, 'Demonstration reading'],
        [2,  4432.10, 'Demonstration reading'],
        [1,  4441.90, 'Demonstration reading'],
        [0,  4461.40, 'Demonstration high-AC usage day (spike demo)'],
    ];

    $stmtReading = $conn->prepare(
        'INSERT IGNORE INTO `meter_readings` (`reading_date`, `meter_reading_kwh`, `notes`, `is_demo`)
         VALUES (?, ?, ?, 1)'
    );

    foreach ($readings as [$daysAgo, $kwh, $note]) {
        $date = date('Y-m-d', strtotime("-{$daysAgo} days"));
        $stmtReading->bind_param('sds', $date, $kwh, $note);
        $stmtReading->execute();
    }
    $stmtReading->close();

    $appliances = [
        ['Split Air Conditioner (1.5 Ton)', 'Cooling', 1500.00, 5.50, 30],
        ['Double-Door Refrigerator', 'Kitchen', 180.00, 24.00, 30],
        ['Storage Water Heater (Geyser)', 'Heating', 2000.00, 1.00, 30],
        ['LED Lighting (6 Bulbs)', 'Lighting', 54.00, 6.00, 30],
        ['Ceiling Fans (3 Units)', 'Cooling', 210.00, 10.00, 30],
        ['Washing Machine', 'Laundry', 500.00, 1.00, 15],
        ['Wi-Fi Router & Smart TV', 'Entertainment', 135.00, 5.00, 30],
    ];

    $findApp = $conn->prepare('SELECT `id` FROM `appliances` WHERE `appliance_name` = ?');
    $insertApp = $conn->prepare(
        'INSERT INTO `appliances` (`appliance_name`, `category`, `power_watts`) VALUES (?, ?, ?)'
    );
    $insertUsage = $conn->prepare(
        'INSERT INTO `appliance_usage` (`appliance_id`, `hours_per_day`, `days_used`, `estimated_units`, `recorded_date`, `is_demo`)
         VALUES (?, ?, ?, ?, ?, 1)'
    );

    $today = date('Y-m-d');
    foreach ($appliances as [$name, $category, $watts, $hours, $days]) {
        $findApp->bind_param('s', $name);
        $findApp->execute();
        $found = $findApp->get_result()->fetch_assoc();

        if ($found) {
            $appId = (int) $found['id'];
        } else {
            $insertApp->bind_param('ssd', $name, $category, $watts);
            $insertApp->execute();
            $appId = (int) $conn->insert_id;
        }

        $units = round(($watts * $hours * $days) / 1000, 2);
        $insertUsage->bind_param('idids', $appId, $hours, $days, $units, $today);
        $insertUsage->execute();
    }

    $findApp->close();
    $insertApp->close();
    $insertUsage->close();
}

/**
 * Displays a beginner-friendly HTML error screen with an interactive setup form
 * if MySQL connection fails (never silently ignores errors).
 */
function renderDatabaseErrorPage(mysqli_sql_exception $e): void
{
    $setupFeedback = '';
    $formHost = (string) ($_POST['setup_host'] ?? DB_HOST);
    $formPort = (int) ($_POST['setup_port'] ?? DB_PORT);
    $formUser = (string) ($_POST['setup_user'] ?? DB_USER);
    $formPass = (string) ($_POST['setup_pass'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['wattwise_db_setup'] ?? '') === '1') {
        $cleanHost = trim($formHost) !== '' ? trim($formHost) : 'localhost';
        $cleanPort = ($formPort > 0 && $formPort <= 65535) ? $formPort : 3306;
        $cleanUser = trim($formUser) !== '' ? trim($formUser) : 'root';
        $cleanPass = $formPass;

        try {
            $testConn = new mysqli($cleanHost, $cleanUser, $cleanPass, '', $cleanPort);
            if ($testConn->connect_error) {
                throw new mysqli_sql_exception($testConn->connect_error, $testConn->connect_errno);
            }
            $testConn->close();

            $localContent = "<?php\n"
                . "// Auto-generated by WATTWISE setup helper\n"
                . "define('DB_HOST', " . var_export($cleanHost, true) . ");\n"
                . "define('DB_PORT', " . var_export($cleanPort, true) . ");\n"
                . "define('DB_USER', " . var_export($cleanUser, true) . ");\n"
                . "define('DB_PASS', " . var_export($cleanPass, true) . ");\n";

            if (@file_put_contents(__DIR__ . '/config.local.php', $localContent) === false) {
                $setupFeedback = '<div class="err-box">Connected successfully, but could not write <code>config.local.php</code>. Please set <code>DB_PASS</code> in <code>config.php</code> manually.</div>';
            } else {
                header('Location: index.php');
                exit;
            }
        } catch (mysqli_sql_exception $testEx) {
            $setupFeedback = '<div class="err-box">Connection test failed: <code>'
                . htmlspecialchars($testEx->getMessage(), ENT_QUOTES, 'UTF-8')
                . '</code></div>';
        }
    }

    http_response_code(500);
    $errorMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    $code = (int) $e->getCode();
    $hostInfo = htmlspecialchars(DB_HOST . ':' . DB_PORT, ENT_QUOTES, 'UTF-8');
    $userInfo = htmlspecialchars(DB_USER, ENT_QUOTES, 'UTF-8');

    $specificTip = 'Make sure <strong>Apache</strong> and <strong>MySQL</strong> are both started (green) in the <strong>XAMPP Control Panel</strong>.';
    if ($code === 1045 || stripos($e->getMessage(), 'Access denied') !== false) {
        $specificTip = '<strong>Why this happens:</strong> Another MySQL Server on your Windows PC (such as <em>MySQL Server 8.0</em>) is running on port <code>3306</code> with a password, OR your MySQL <code>' . $userInfo . '</code> user has a password.<br><br>'
            . '<strong>Two easy ways to fix it:</strong><br>'
            . '1) Enter your MySQL password in the form below and click <strong>Connect &amp; Auto-Create Database</strong>.<br>'
            . '2) Or, if you want to use XAMPP\'s passwordless MySQL: press <code>Win + R</code> &rarr; type <code>services.msc</code> &rarr; stop <strong>MySQL80</strong> &rarr; restart <strong>MySQL</strong> in XAMPP Control Panel &rarr; refresh this page.';
    } elseif ($code === 2002) {
        $specificTip = 'MySQL server could not be reached on <code>' . $hostInfo . '</code>. Open the <strong>XAMPP Control Panel</strong> and click <strong>Start</strong> next to <strong>MySQL</strong>.';
    }

    die(
        '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">'
        . '<title>WATTWISE – Database Connection Setup</title>'
        . '<style>'
        . 'body{font-family:"Segoe UI",system-ui,sans-serif;background:#f8fafc;color:#0f172a;padding:32px 16px;margin:0;}'
        . '.card{max-width:680px;margin:0 auto;background:#fff;border-radius:14px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08);border-top:5px solid #ef4444;}'
        . 'h1{margin:0 0 8px;font-size:1.35rem;color:#b91c1c;}'
        . '.tip{background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;padding:14px 16px;border-radius:10px;margin:16px 0;line-height:1.55;font-size:.93rem;}'
        . '.err-box{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:12px 14px;border-radius:8px;margin:12px 0;font-size:.9rem;}'
        . '.setup-form{background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin-top:16px;}'
        . '.setup-form h2{margin:0 0 12px;font-size:1.02rem;color:#0f172a;}'
        . '.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;}'
        . 'label{display:block;font-size:.82rem;font-weight:600;color:#334155;margin-bottom:4px;}'
        . 'input{width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #cbd5e1;border-radius:8px;font-size:.92rem;}'
        . 'button{background:#0ea5e9;color:#fff;border:none;border-radius:8px;padding:10px 18px;font-weight:600;font-size:.93rem;cursor:pointer;}'
        . 'button:hover{background:#0284c7;}'
        . 'code{background:#f1f5f9;padding:2px 6px;border-radius:5px;font-size:.88em;}'
        . '.meta{font-size:.84rem;color:#475569;margin-top:14px;}'
        . '@media(max-width:560px){.grid{grid-template-columns:1fr;}}'
        . '</style></head><body><div class="card">'
        . '<h1>WATTWISE could not connect to MySQL</h1>'
        . '<p>WATTWISE tried to connect to MySQL automatically to create the <code>wattwise</code> database.</p>'
        . '<div class="tip">' . $specificTip . '</div>'
        . $setupFeedback
        . '<form method="POST" class="setup-form">'
        . '<h2>Enter Your MySQL Credentials (If Password Is Set)</h2>'
        . '<input type="hidden" name="wattwise_db_setup" value="1">'
        . '<div class="grid">'
        . '<div><label>MySQL Host</label><input type="text" name="setup_host" value="' . htmlspecialchars($formHost, ENT_QUOTES, 'UTF-8') . '" required></div>'
        . '<div><label>Port</label><input type="number" name="setup_port" value="' . htmlspecialchars((string) $formPort, ENT_QUOTES, 'UTF-8') . '" required></div>'
        . '<div><label>Username</label><input type="text" name="setup_user" value="' . htmlspecialchars($formUser, ENT_QUOTES, 'UTF-8') . '" required></div>'
        . '<div><label>Password (leave empty if none)</label><input type="password" name="setup_pass" placeholder="Enter your MySQL password"></div>'
        . '</div>'
        . '<button type="submit">Connect &amp; Auto-Create Database</button>'
        . '</form>'
        . '<p class="meta"><strong>Tried:</strong> Host <code>' . $hostInfo . '</code> &bull; User <code>' . $userInfo . '</code> &bull; Error (' . $code . '): <code>' . $errorMsg . '</code></p>'
        . '</div></body></html>'
    );
}

// Initialize the shared MySQLi connection immediately when config.php is included
$conn = getDB();

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/layout.php';
