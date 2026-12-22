-- =====================================================================
-- TrueMargin - database update, 22 December 2026
--
-- For sites that already run and have no SSH or terminal.
-- Import in phpMyAdmin: choose your database -> Import -> this file
-- With SSH, run `php artisan migrate --force` instead. The result is the same.
--
-- It only adds new tables. Your existing tables and data are not touched,
-- and importing it twice does no harm.
-- =====================================================================

SET NAMES utf8mb4;

-- Tables Laravel needs when CACHE_STORE=database
CREATE TABLE IF NOT EXISTS `cache` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `value` MEDIUMTEXT NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `cache_locks` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `owner` VARCHAR(255) NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tables Laravel needs when QUEUE_CONNECTION=database
CREATE TABLE IF NOT EXISTS `jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `queue` VARCHAR(255) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL,
  `reserved_at` INT UNSIGNED NULL DEFAULT NULL,
  `available_at` INT UNSIGNED NOT NULL,
  `created_at` INT UNSIGNED NOT NULL,
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `job_batches` (
  `id` VARCHAR(255) NOT NULL PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `total_jobs` INT NOT NULL,
  `pending_jobs` INT NOT NULL,
  `failed_jobs` INT NOT NULL,
  `failed_job_ids` LONGTEXT NOT NULL,
  `options` MEDIUMTEXT NULL,
  `cancelled_at` INT NULL DEFAULT NULL,
  `created_at` INT NOT NULL,
  `finished_at` INT NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `failed_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `uuid` VARCHAR(255) NOT NULL,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Competitor prices: what each brand watches
CREATE TABLE IF NOT EXISTS `competitor_watches` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(36) NOT NULL,
  `product_id` VARCHAR(36) NULL DEFAULT NULL,
  `kind` VARCHAR(10) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `category_id` VARCHAR(100) NULL DEFAULT NULL,
  `platforms` TEXT NOT NULL,
  `places` TEXT NOT NULL,
  `pack_qty` DECIMAL(10,2) NULL DEFAULT NULL,
  `pack_unit` VARCHAR(5) NULL DEFAULT NULL,
  `every_hours` INT NOT NULL DEFAULT 24,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  KEY `competitor_watches_workspace_id_index` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Competitor prices: products the apps showed
CREATE TABLE IF NOT EXISTS `competitor_products` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(36) NOT NULL,
  `watch_id` VARCHAR(36) NOT NULL,
  `source` VARCHAR(20) NOT NULL,
  `platform` VARCHAR(40) NOT NULL,
  `external_id` VARCHAR(100) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `brand` VARCHAR(255) NULL DEFAULT NULL,
  `pack_label` VARCHAR(255) NULL DEFAULT NULL,
  `pack_qty` DECIMAL(10,2) NULL DEFAULT NULL,
  `pack_unit` VARCHAR(5) NULL DEFAULT NULL,
  `url` TEXT NULL,
  `role` VARCHAR(10) NOT NULL DEFAULT 'rival',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `competitor_products_watch_id_platform_external_id_unique` (`watch_id`, `platform`, `external_id`),
  KEY `competitor_products_workspace_id_index` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Competitor prices: price history
CREATE TABLE IF NOT EXISTS `competitor_prices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` VARCHAR(36) NOT NULL,
  `competitor_product_id` VARCHAR(36) NOT NULL,
  `pincode` VARCHAR(6) NOT NULL,
  `price_paise` INT NOT NULL,
  `mrp_paise` INT NULL DEFAULT NULL,
  `in_stock` TINYINT(1) NOT NULL DEFAULT 1,
  `previous_price_paise` INT NULL DEFAULT NULL,
  `is_current` TINYINT(1) NOT NULL DEFAULT 1,
  `first_seen_at` TIMESTAMP NULL DEFAULT NULL,
  `last_seen_at` TIMESTAMP NULL DEFAULT NULL,
  KEY `competitor_prices_competitor_product_id_pincode_index` (`competitor_product_id`, `pincode`),
  KEY `competitor_prices_workspace_id_is_current_index` (`workspace_id`, `is_current`),
  KEY `competitor_prices_workspace_id_first_seen_at_index` (`workspace_id`, `first_seen_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Competitor prices: every check, what it used and whether it worked
CREATE TABLE IF NOT EXISTS `price_checks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `workspace_id` VARCHAR(36) NOT NULL,
  `watch_id` VARCHAR(36) NULL DEFAULT NULL,
  `platform` VARCHAR(40) NOT NULL,
  `pincode` VARCHAR(6) NOT NULL,
  `source` VARCHAR(20) NOT NULL,
  `status` VARCHAR(10) NOT NULL,
  `items_found` INT NOT NULL DEFAULT 0,
  `credits_used` INT NOT NULL DEFAULT 0,
  `error` VARCHAR(255) NULL DEFAULT NULL,
  `checked_at` TIMESTAMP NULL DEFAULT NULL,
  KEY `price_checks_workspace_id_checked_at_index` (`workspace_id`, `checked_at`),
  KEY `price_checks_watch_id_platform_pincode_index` (`watch_id`, `platform`, `pincode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Superadmin-managed monthly price-check allowances and their audit history
CREATE TABLE IF NOT EXISTS `price_credit_accounts` (
  `workspace_id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `credit_limit` INT UNSIGNED NOT NULL,
  `updated_by` VARCHAR(36) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `price_credit_adjustments` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(36) NOT NULL,
  `admin_user_id` VARCHAR(36) NULL DEFAULT NULL,
  `amount` INT NOT NULL,
  `previous_limit` INT UNSIGNED NOT NULL,
  `new_limit` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  KEY `price_credit_adjustments_workspace_id_index` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tell Laravel these are done, so a later `php artisan migrate` skips them
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000000_create_missing_cache_and_queue_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000000_create_missing_cache_and_queue_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000001_create_competitor_price_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000001_create_competitor_price_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000002_create_price_credit_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000002_create_price_credit_tables');
