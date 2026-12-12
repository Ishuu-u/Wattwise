# WATTWISE – Household Electricity Slab & Bill Forecaster

A complete PHP + MySQLi household electricity monitoring, tariff slab billing, forecasting, and anomaly detection web application built for **XAMPP**.

---

## Quick Start (3 Simple Steps)

1. Copy the `wattwise` folder into `C:\xampp\htdocs\wattwise`.
2. Start **Apache** and **MySQL** in the **XAMPP Control Panel**.
3. Open `http://localhost/wattwise/` in your browser.

The database `wattwise`, all 5 tables, and the demonstration tariff slabs are created **automatically** on first load by `config.php` — no manual SQL setup required.

---

## Changing MySQL Credentials (Only If Needed)

By default, `config.php` uses standard XAMPP settings:
- Host: `localhost`
- Port: `3306`
- Username: `root`
- Password: `''` (empty)

If your XAMPP MySQL `root` user has a password set, or uses a different port (for example `3307` if another MySQL installation is using `3306`), edit lines 20–24 in `config.php`:

```php
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_USER', 'root');
define('DB_PASS', '');        // Put your MySQL password inside the quotes if needed
define('DB_NAME', 'wattwise');
```

---

## Project Files

- `config.php` — Automatic MySQLi connection, database/table creation, UTF-8 setup, and default tariff slab seeding
- `index.php` — Entry point (`dashboard.php`)
- `dashboard.php` — Live electricity KPIs, forecast summary, anomaly alert banner, and Chart.js previews
- `readings.php` — Daily meter reading entry, edit modal, delete, and consecutive consumption history
- `appliances.php` — Appliance wattage/runtime tracker (`Units = (Watts × Hours × Days) / 1000`) + doughnut chart
- `calculator.php` — Progressive tiered slab calculator, bill snapshot saver, and administrator slab editor
- `reports.php` — 4 Chart.js reports, monthly forecast comparison, abnormal spike history, and saved bill snapshots
- `tips.php` — Filterable electricity-saving tips and personalized insights
- `save_reading.php`, `delete_reading.php`, `save_appliance.php`, `save_tariffs.php` — MySQLi prepared-statement POST endpoints
- `includes/functions.php` & `includes/layout.php` — Shared calculation helpers and responsive layout
- `style.css` & `script.js` — Responsive UI styling, validation, live calculations, and Chart.js rendering
- `database.sql` — Optional SQL backup file (auto-created by `config.php` at runtime)
