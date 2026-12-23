-- =====================================================================
-- TrueMargin - database update, 22 December 2026
--
-- For sites that already run and have no SSH or terminal.
-- Import in phpMyAdmin: choose your database -> Import -> this file
-- With SSH, run `php artisan migrate --force` after importing as well.
-- The forward compatibility migration is safe to run repeatedly.
--
-- It only adds new tables and seeds new API defaults with INSERT IGNORE.
-- Your existing tables and data are not touched,
-- and importing it twice does no harm.
-- =====================================================================

SET NAMES utf8mb4;

-- Tables Laravel needs when CACHE_STORE=database
CREATE TABLE IF NOT EXISTS `cache` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `value` MEDIUMTEXT NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

CREATE TABLE IF NOT EXISTS `cache_locks` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `owner` VARCHAR(255) NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

CREATE TABLE IF NOT EXISTS `failed_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `uuid` VARCHAR(255) NOT NULL,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- Superadmin-managed monthly price-check allowances and their audit history
CREATE TABLE IF NOT EXISTS `price_credit_accounts` (
  `workspace_id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `credit_limit` INT UNSIGNED NOT NULL,
  `updated_by` VARCHAR(36) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_settings
CREATE TABLE IF NOT EXISTS `api_settings` (
  `id` int(10) unsigned NOT NULL,
  `api_key` text COLLATE utf8mb4_unicode_ci,
  `provider_cost_paise_per_credit` int(10) unsigned NOT NULL DEFAULT '20',
  `markup_paise_per_credit` int(10) unsigned NOT NULL DEFAULT '10',
  `gst_percent` decimal(5,2) NOT NULL DEFAULT '18.00',
  `prices_include_gst` tinyint(1) NOT NULL DEFAULT '1',
  `enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_plans
CREATE TABLE IF NOT EXISTS `api_plans` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `credits` int(10) unsigned NOT NULL,
  `provider_price_paise` int(10) unsigned DEFAULT NULL,
  `validity_days` int(10) unsigned NOT NULL DEFAULT '30',
  `markup_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'fixed',
  `markup_paise_per_credit` int(10) unsigned DEFAULT NULL,
  `markup_percent` decimal(5,2) DEFAULT NULL,
  `is_estimate` tinyint(1) NOT NULL DEFAULT '0',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int(11) NOT NULL DEFAULT '0',
  `razorpay_plan_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razorpay_plan_price_paise` int(10) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `api_plans_kind_active_index` (`kind`,`active`),
  KEY `api_plans_razorpay_plan_id_index` (`razorpay_plan_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: contact_messages
CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_purchases
CREATE TABLE IF NOT EXISTS `api_purchases` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_plan_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `plan_kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `plan_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credits` int(10) unsigned NOT NULL,
  `validity_days` int(10) unsigned NOT NULL DEFAULT '30',
  `provider_price_paise` int(10) unsigned DEFAULT NULL,
  `markup_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `markup_paise_per_credit` int(10) unsigned DEFAULT NULL,
  `markup_percent` decimal(5,2) DEFAULT NULL,
  `markup_paise` int(10) unsigned NOT NULL DEFAULT '0',
  `base_price_paise` int(10) unsigned NOT NULL,
  `gst_percent` decimal(5,2) NOT NULL,
  `prices_include_gst` tinyint(1) NOT NULL DEFAULT '1',
  `gst_paise` int(10) unsigned NOT NULL DEFAULT '0',
  `gst_included_paise` int(10) unsigned NOT NULL DEFAULT '0',
  `price_paise` int(10) unsigned NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `fulfillment_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `razorpay_order_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razorpay_subscription_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razorpay_payment_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider_reference` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `starts_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `api_purchases_workspace_id_index` (`workspace_id`),
  KEY `api_purchases_api_plan_id_index` (`api_plan_id`),
  KEY `api_purchases_razorpay_order_id_index` (`razorpay_order_id`),
  KEY `api_purchases_razorpay_subscription_id_index` (`razorpay_subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_credit_accounts
CREATE TABLE IF NOT EXISTS `api_credit_accounts` (
  `workspace_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `balance` int(10) unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_credit_transactions
CREATE TABLE IF NOT EXISTS `api_credit_transactions` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_purchase_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `credits_delta` int(11) NOT NULL,
  `balance_after` int(10) unsigned NOT NULL,
  `note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `api_credit_transactions_workspace_id_index` (`workspace_id`),
  KEY `api_credit_transactions_api_purchase_id_index` (`api_purchase_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_subscriptions
CREATE TABLE IF NOT EXISTS `api_subscriptions` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_plan_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `api_purchase_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `credits_per_month` int(10) unsigned NOT NULL,
  `price_paise` int(10) unsigned NOT NULL,
  `current_period_start` timestamp NULL DEFAULT NULL,
  `current_period_end` timestamp NULL DEFAULT NULL,
  `razorpay_order_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razorpay_subscription_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `razorpay_plan_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider_status` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `total_count` int(10) unsigned NOT NULL DEFAULT '120',
  `cancel_at_period_end` tinyint(1) NOT NULL DEFAULT '0',
  `credits_through` timestamp NULL DEFAULT NULL,
  `last_provider_event_at` timestamp NULL DEFAULT NULL,
  `last_payment_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `api_subscriptions_workspace_id_index` (`workspace_id`),
  KEY `api_subscriptions_api_plan_id_index` (`api_plan_id`),
  KEY `api_subscriptions_api_purchase_id_index` (`api_purchase_id`),
  KEY `api_subscriptions_razorpay_order_id_index` (`razorpay_order_id`),
  KEY `api_subscriptions_razorpay_subscription_id_index` (`razorpay_subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- QuickCommerceAPI: api_webhook_events
CREATE TABLE IF NOT EXISTS `api_webhook_events` (
  `event_id` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_subscription_id` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `event_type` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `provider_event_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`event_id`),
  KEY `api_webhook_events_api_subscription_id_index` (`api_subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

-- Default API settings and plans. INSERT IGNORE is safe on repeated imports.
INSERT IGNORE INTO `api_settings` (`id`,`provider_cost_paise_per_credit`,`markup_paise_per_credit`,`gst_percent`,`prices_include_gst`,`enabled`,`created_at`,`updated_at`) VALUES (1,20,10,18.00,1,1,'2026-12-22 00:00:00','2026-12-22 00:00:00');
INSERT IGNORE INTO `api_plans` (`id`,`kind`,`name`,`description`,`credits`,`provider_price_paise`,`validity_days`,`markup_type`,`markup_paise_per_credit`,`markup_percent`,`is_estimate`,`active`,`sort_order`,`created_at`,`updated_at`) VALUES
  ('10000000-0000-4000-8000-000000000001','credit_pack','API Starter Pack',NULL,2500,50000,30,'fixed',10,NULL,0,1,1,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('10000000-0000-4000-8000-000000000002','credit_pack','API Growth Pack',NULL,10000,180000,30,'fixed',10,NULL,0,1,2,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('10000000-0000-4000-8000-000000000003','credit_pack','API Plus Pack',NULL,25000,450000,30,'fixed',10,NULL,0,1,3,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('10000000-0000-4000-8000-000000000004','credit_pack','API Pro Pack',NULL,50000,750000,45,'fixed',10,NULL,0,1,4,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('10000000-0000-4000-8000-000000000005','credit_pack','API Scale Pack',NULL,100000,1350000,60,'fixed',10,NULL,0,1,5,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('20000000-0000-4000-8000-000000000001','monthly','API Starter Monthly',NULL,2500,50000,30,'fixed',10,NULL,1,1,1,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('20000000-0000-4000-8000-000000000002','monthly','API Growth Monthly',NULL,10000,180000,30,'fixed',10,NULL,1,1,2,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('20000000-0000-4000-8000-000000000003','monthly','API Pro Monthly',NULL,50000,750000,30,'fixed',10,NULL,1,1,3,'2026-12-22 00:00:00','2026-12-22 00:00:00'),
  ('20000000-0000-4000-8000-000000000004','monthly','API Scale Monthly',NULL,100000,1350000,30,'fixed',10,NULL,1,1,4,'2026-12-22 00:00:00','2026-12-22 00:00:00');

-- Public website copy, editable only by the super-admin.
CREATE TABLE IF NOT EXISTS `site_content` (
  `key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_by` varchar(36) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

INSERT IGNORE INTO `site_content` (`key`,`value`,`updated_by`,`created_at`,`updated_at`) VALUES
  ('hero_eyebrow','Quick-commerce operations, simplified',NULL,NOW(),NOW()),
  ('hero_title','Know the price. Protect your margin.',NULL,NOW(),NOW()),
  ('hero_subtitle','TrueMargin brings competitor price intelligence, margin analysis, and authorized quick-commerce API access into one enterprise workspace for growing brands.',NULL,NOW(),NOW()),
  ('use_cases_title','From price changes to a clearer next step',NULL,NOW(),NOW()),
  ('use_cases_subtitle','Give every brand a shared operational view: what changed, where it happened, and what action will protect the margin.',NULL,NOW(),NOW()),
  ('platform_title','An enterprise workspace for quick-commerce teams',NULL,NOW(),NOW()),
  ('platform_subtitle','From authorized data collection to daily decisions, TrueMargin gives brands a reliable operating rhythm.',NULL,NOW(),NOW()),
  ('pricing_title','Simple plans, transparent API credits',NULL,NOW(),NOW()),
  ('pricing_subtitle','Dashboard SaaS plans and QuickCommerceAPI products are shown separately. All amounts are in Indian rupees.',NULL,NOW(),NOW()),
  ('resources_title','Authorized integrations. Clear controls.',NULL,NOW(),NOW()),
  ('resources_subtitle','Built for teams that need useful data without bypassing platform rules.',NULL,NOW(),NOW()),
  ('contact_title','Tell us what your brand needs',NULL,NOW(),NOW()),
  ('contact_subtitle','Ask about a plan, an API integration, onboarding, or a price-credit adjustment. Messages go to the TrueMargin team.',NULL,NOW(),NOW());

-- Tell Laravel these are done, so a later `php artisan migrate` skips them.
-- The 000010 compatibility migration stays pending for existing installations;
-- run the migrate command above after this import to narrow legacy provider IDs.
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000000_create_missing_cache_and_queue_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000000_create_missing_cache_and_queue_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000001_create_competitor_price_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000001_create_competitor_price_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000002_create_price_credit_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000002_create_price_credit_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000003_create_api_pricing_and_contact_tables', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000003_create_api_pricing_and_contact_tables');
INSERT INTO `migrations` (`migration`, `batch`)
  SELECT '2026_12_22_000011_create_site_content_table', 2 FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_12_22_000011_create_site_content_table');
