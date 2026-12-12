-- WATTWISE - Household Electricity Slab & Bill Forecaster
-- Optional SQL Backup File
-- Note: You do NOT need to import this manually. Opening http://localhost/wattwise/
-- automatically creates the database, all 5 tables, and default tariff slabs via config.php.

CREATE DATABASE IF NOT EXISTS `wattwise`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `wattwise`;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appliances` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appliance_name` VARCHAR(100) NOT NULL,
  `category` VARCHAR(50) NOT NULL DEFAULT 'General',
  `power_watts` DECIMAL(8, 2) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appliance_name` (`appliance_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `tariff_slabs` (`slab_name`, `min_units`, `max_units`, `rate_per_unit`, `sort_order`, `is_demo`) VALUES
('Slab 1: First 100 Units', 0, 100, 3.00, 1, 1),
('Slab 2: Next 100 Units (101-200)', 101, 200, 4.50, 2, 1),
('Slab 3: Next 100 Units (201-300)', 201, 300, 6.00, 3, 1),
('Slab 4: Above 300 Units', 301, NULL, 7.50, 4, 1);
