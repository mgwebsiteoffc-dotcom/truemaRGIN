-- =====================================================================
-- TrueMargin - Quick Commerce Lifeline Dashboard
-- MySQL database (schema + demo data)
-- Import in phpMyAdmin: choose your database -> Import -> this file
--
-- WARNING: this deletes and replaces all TrueMargin tables. For a site that
-- already runs, import truemargin-mysql-update.sql instead.
--
-- Engine: InnoDB, charset utf8mb4, ROW_FORMAT=DYNAMIC (MySQL 5.6 compatible)
-- After importing, run `php artisan migrate --force` for forward migrations.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";

--
-- Table `users`
--
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `email` VARCHAR(255) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NULL,
  `is_admin` TINYINT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `users_email_unique` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `users` (`id`, `email`, `password_hash`, `name`, `created_at`, `updated_at`, `is_admin`) VALUES
  ('9c65dae1-ada3-4b91-b266-2704ecf0047d', 'admin@truemargin.in', '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9', 'TrueMargin Admin', '2026-12-22 07:34:02', '2026-12-22 07:34:02', 1),
  ('ea812b90-3e0c-48b2-ba52-78a7c7c74060', 'demo@truemargin.in', 'd3ad9315b7be5dd53b31a273b3b3aba5defe700808305aa16a3062b76658a791', 'Aarav Sharma', '2026-12-22 07:34:02', '2026-12-22 07:34:02', 0);
--
-- Table `password_reset_tokens`
--
DROP TABLE IF EXISTS `password_reset_tokens`;
CREATE TABLE `password_reset_tokens` (
  `email` VARCHAR(255) NOT NULL PRIMARY KEY,
  `token` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `sessions`
--
DROP TABLE IF EXISTS `sessions`;
CREATE TABLE `sessions` (
  `id` VARCHAR(255) NOT NULL PRIMARY KEY,
  `user_id` VARCHAR(255) NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` TEXT NULL,
  `payload` LONGTEXT NOT NULL,
  `last_activity` INT NOT NULL,
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `workspaces`
--
DROP TABLE IF EXISTS `workspaces`;
CREATE TABLE `workspaces` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `user_id` VARCHAR(255) NOT NULL,
  `brand_name` VARCHAR(255) NOT NULL,
  `plan` VARCHAR(255) NOT NULL DEFAULT 'pro',
  `plan_status` VARCHAR(255) NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `workspaces` (`id`, `user_id`, `brand_name`, `plan`, `plan_status`, `created_at`, `updated_at`) VALUES
  ('4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ea812b90-3e0c-48b2-ba52-78a7c7c74060', 'GlowPure Naturals', 'pro', 'active', '2026-12-22 07:34:02', '2026-12-22 07:34:02');
--
-- Table `channels`
--
DROP TABLE IF EXISTS `channels`;
CREATE TABLE `channels` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `status` VARCHAR(255) NOT NULL DEFAULT 'connected',
  `last_sync` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `channels` (`id`, `workspace_id`, `name`, `status`, `last_sync`, `created_at`, `updated_at`) VALUES
  ('24c8a93d-78e8-4092-adca-94e628346eea', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'Blinkit', 'connected', '12 minutes ago', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('e32f7652-4824-4ed8-ac56-6d16741badb8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'Zepto', 'connected', '12 minutes ago', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('a69e1157-238f-4653-a871-542693b16821', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'Swiggy Instamart', 'connected', '12 minutes ago', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('ecd1cb4b-519b-4d12-8182-21329a76ea0e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'Flipkart Minutes', 'connected', '12 minutes ago', '2026-12-22 07:34:03', '2026-12-22 07:34:03');
--
-- Table `products`
--
DROP TABLE IF EXISTS `products`;
CREATE TABLE `products` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `code` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `mrp_paise` INT NOT NULL DEFAULT 0,
  `cost_paise` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `products_workspace_code_unique` (`workspace_id`, `code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `products` (`id`, `workspace_id`, `code`, `name`, `mrp_paise`, `cost_paise`, `created_at`, `updated_at`) VALUES
  ('25f16a21-328f-4840-96f1-617e988be906', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-VC-30', 'Vitamin C Serum 30ml', 49900, 17500, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('fa312440-d6c8-4080-ab97-4bee319a24e3', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-HY-50', 'Hyaluronic Serum 50ml', 69900, 24500, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('b1b7b6a8-621f-4327-8d16-43a4c860779f', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-CL-20', 'Cleanser 200ml', 34900, 12200, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-SU-15', 'Sunscreen SPF 50', 44900, 15700, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('6743e810-210c-4292-8056-ec607704b4ab', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-FW-15', 'Face Wash 150ml', 29900, 10500, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('cf80b625-338e-47bb-a5ba-7bc15b76db24', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-MO-10', 'Moisturizer 100ml', 39900, 14000, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('1ba97b24-ab83-4524-bbe7-ee228c76fa17', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-TN-10', 'Toner 100ml', 32900, 11500, '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('904d5cd6-fdd1-4952-bbda-5252110fb25e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'GC-SC-20', 'Scrub 100g', 27900, 9800, '2026-12-22 07:34:03', '2026-12-22 07:34:03');
--
-- Table `stores`
--
DROP TABLE IF EXISTS `stores`;
CREATE TABLE `stores` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `channel_id` VARCHAR(255) NULL,
  `store_code` VARCHAR(255) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `city` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `stores_workspace_code_unique` (`workspace_id`, `store_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `stores` (`id`, `workspace_id`, `channel_id`, `store_code`, `name`, `city`, `created_at`, `updated_at`) VALUES
  ('35bf4a41-b68d-49ce-8e34-f841a1eb46dc', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'BS-101', 'Blinkit - Ghaziabad', 'Ghaziabad', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('47c29e40-ef20-4a0a-80ce-60366f50406b', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'BS-102', 'Blinkit - Delhi', 'Delhi', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('a19180a3-c835-4bf1-bd61-0786abdba03f', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'BS-103', 'Blinkit - Noida', 'Noida', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('5f60a489-dfd7-4236-836e-e9b23e364efb', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'BS-104', 'Blinkit - Gurgaon', 'Gurgaon', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('7fff9cb9-4b7f-4fba-86ae-f721d8d38ef0', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'ZP-201', 'Zepto - Ghaziabad', 'Ghaziabad', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('c28654f6-9ab9-4426-abea-0f1de144a671', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'ZP-202', 'Zepto - Noida', 'Noida', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('d6ed7cc5-b310-45fb-8e42-13c8b6245434', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'ZP-203', 'Zepto - Delhi', 'Delhi', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('5a39fabc-8c00-4477-a706-db6b237d95ee', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'ZP-204', 'Zepto - Gurgaon', 'Gurgaon', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('f460cdf1-a5d2-40a8-bc9b-d0795395c891', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'IM-301', 'Instamart - Delhi', 'Delhi', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('794c9717-ce01-4b6e-b326-be87ef2b27f7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'IM-302', 'Instamart - Gurgaon', 'Gurgaon', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('133c4489-756a-41af-baa7-0478ca5fc30e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'IM-303', 'Instamart - Noida', 'Noida', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'FM-401', 'Flipkart Minutes - Ghaziabad', 'Ghaziabad', '2026-12-22 07:34:03', '2026-12-22 07:34:03');
--
-- Table `charge_entries`
--
DROP TABLE IF EXISTS `charge_entries`;
CREATE TABLE `charge_entries` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `channel_id` VARCHAR(255) NULL,
  `product_id` VARCHAR(255) NULL,
  `store_id` VARCHAR(255) NULL,
  `charge_type` VARCHAR(255) NOT NULL,
  `amount_paise` INT NOT NULL,
  `occurred_at` VARCHAR(255) NULL,
  `source` VARCHAR(255) NOT NULL DEFAULT 'seed',
  `external_ref` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `charge_entries` (`id`, `workspace_id`, `channel_id`, `product_id`, `store_id`, `charge_type`, `amount_paise`, `occurred_at`, `source`, `external_ref`, `created_at`, `updated_at`) VALUES
  ('3f8eb8e5-66fa-4bf6-9e54-4ab60838e57b', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '25f16a21-328f-4840-96f1-617e988be906', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'gross_sales', 96000000, '2025-12-10', 'seed', 'GC-VC-30-Zepto-gross_sales', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('6d12438a-64c9-43ea-8581-19c14f638bea', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '25f16a21-328f-4840-96f1-617e988be906', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'commission', -38400000, '2025-12-10', 'seed', 'GC-VC-30-Zepto-commission', '2026-12-22 07:34:03', '2026-12-22 07:34:03'),
  ('5a0aa2de-4a98-4ba0-b2e6-3b159accea55', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '25f16a21-328f-4840-96f1-617e988be906', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'promo_funding', -17280000, '2025-12-10', 'seed', 'GC-VC-30-Zepto-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('9ef23aa7-44ee-4164-bddd-dc7a1c4ac2f8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '25f16a21-328f-4840-96f1-617e988be906', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'returns', -15360000, '2025-12-10', 'seed', 'GC-VC-30-Zepto-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('b380233b-ba12-40f5-bedc-d2334d847de4', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '25f16a21-328f-4840-96f1-617e988be906', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'cogs', -33670000, '2025-12-10', 'seed', 'GC-VC-30-Zepto-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('d72646be-93a0-4efa-989d-d92fb083af16', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '25f16a21-328f-4840-96f1-617e988be906', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'gross_sales', 84000000, '2025-12-10', 'seed', 'GC-VC-30-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('7006a9ec-dcb3-460e-9a35-fdeab77e2bef', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '25f16a21-328f-4840-96f1-617e988be906', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'commission', -26880000, '2025-12-10', 'seed', 'GC-VC-30-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('92f89509-9510-4192-ae60-0a51e0da251a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '25f16a21-328f-4840-96f1-617e988be906', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'promo_funding', -6720000, '2025-12-10', 'seed', 'GC-VC-30-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('4bbdb8b1-54ac-478b-b393-5b440849a05a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '25f16a21-328f-4840-96f1-617e988be906', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'returns', -8400000, '2025-12-10', 'seed', 'GC-VC-30-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('706f3040-85fc-4f4e-8cb1-467612f63480', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '25f16a21-328f-4840-96f1-617e988be906', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'cogs', -29452500, '2025-12-10', 'seed', 'GC-VC-30-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('b7eb5255-65eb-4b5c-9652-809b9fef7e64', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5a39fabc-8c00-4477-a706-db6b237d95ee', 'gross_sales', 78000000, '2025-12-10', 'seed', 'GC-HY-50-Zepto-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('44a55509-5052-4a97-afe7-d6cecb97adc9', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5a39fabc-8c00-4477-a706-db6b237d95ee', 'commission', -29640000, '2025-12-10', 'seed', 'GC-HY-50-Zepto-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('ead64dd1-4e36-4620-a0c3-3c6fa8d36567', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5a39fabc-8c00-4477-a706-db6b237d95ee', 'promo_funding', -9360000, '2025-12-10', 'seed', 'GC-HY-50-Zepto-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f24290e0-d26f-4ad4-a07f-d57609e4d92a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5a39fabc-8c00-4477-a706-db6b237d95ee', 'returns', -9360000, '2025-12-10', 'seed', 'GC-HY-50-Zepto-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('ee8f07b6-94e1-42df-a044-c622e81bb0e9', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5a39fabc-8c00-4477-a706-db6b237d95ee', 'cogs', -27342000, '2025-12-10', 'seed', 'GC-HY-50-Zepto-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('b766f1c9-b877-4e3e-acca-59e145d0f42a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'gross_sales', 52000000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('9f513072-4fb8-47ba-9b73-c1fef3177013', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'commission', -18200000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('c4fd08d1-9b85-4308-8858-1581c496021b', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'promo_funding', -5200000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('57c5deb9-826b-4043-8f08-b1e4c22af758', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'returns', -7280000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('82785640-4ec7-41a4-abbc-7b1317e43fbd', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'cogs', -18178000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('57cb35ec-2171-462e-8758-5c2169599667', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'writeoff_expiry', -4200000, '2025-12-10', 'seed', 'GC-CL-20-Blinkit-writeoff_expiry', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('963b2456-1295-4be8-8d61-e04dcb2306ad', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'gross_sales', 62000000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('051427a8-4640-4adf-8947-8e9c749046a5', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'commission', -18600000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('ca59d895-6cc5-4f74-b98e-03f5f71fa337', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'promo_funding', -4960000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('268d15ec-82bd-47b0-bcc3-733d7063a2f7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'returns', -4960000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f6153dc9-9b46-46c3-b089-3edc4295e46f', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'cogs', -21681700, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('11eebf8e-97ad-4644-bbb1-792cd89d2dc7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'gross_sales', 41000000, '2025-12-10', 'seed', 'GC-MO-10-Flipkart Minutes-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f4947f83-9d8b-4b27-9679-00abad478755', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'commission', -12300000, '2025-12-10', 'seed', 'GC-MO-10-Flipkart Minutes-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('094313d9-4780-4574-936c-1e5a4f182861', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'promo_funding', -3280000, '2025-12-10', 'seed', 'GC-MO-10-Flipkart Minutes-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f5a498ea-014d-43ab-8ae2-8d81e6863fef', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'returns', -4100000, '2025-12-10', 'seed', 'GC-MO-10-Flipkart Minutes-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('8aa7cabd-4298-4ba5-a0ea-c837df4618d5', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'cogs', -14392000, '2025-12-10', 'seed', 'GC-MO-10-Flipkart Minutes-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f3a0c888-9cb4-4331-bea9-f4578b2a8b6d', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '6743e810-210c-4292-8056-ec607704b4ab', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'gross_sales', 39000000, '2025-12-10', 'seed', 'GC-FW-15-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('795e21ca-1ea1-4af1-9251-9ad5470597b4', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '6743e810-210c-4292-8056-ec607704b4ab', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'commission', -12480000, '2025-12-10', 'seed', 'GC-FW-15-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('6aa596ae-984d-4007-a2d3-dabe3da50d0e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '6743e810-210c-4292-8056-ec607704b4ab', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'promo_funding', -3120000, '2025-12-10', 'seed', 'GC-FW-15-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('759bf8c3-c51e-4368-8add-e2738a3e0f50', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '6743e810-210c-4292-8056-ec607704b4ab', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'returns', -3900000, '2025-12-10', 'seed', 'GC-FW-15-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f34102d3-d33f-48d8-b057-7cb9aaaa63f4', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '6743e810-210c-4292-8056-ec607704b4ab', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'cogs', -13692000, '2025-12-10', 'seed', 'GC-FW-15-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('93b4fbaf-d0ba-4cbf-b260-ad9a9001c16b', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1ba97b24-ab83-4524-bbe7-ee228c76fa17', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'gross_sales', 31000000, '2025-12-10', 'seed', 'GC-TN-10-Zepto-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('643b8a48-4b2a-47cf-b1b3-a52eeacecabc', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1ba97b24-ab83-4524-bbe7-ee228c76fa17', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'commission', -11780000, '2025-12-10', 'seed', 'GC-TN-10-Zepto-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('e9394ebb-8528-4587-b842-9c1bf2fdacab', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1ba97b24-ab83-4524-bbe7-ee228c76fa17', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'promo_funding', -4650000, '2025-12-10', 'seed', 'GC-TN-10-Zepto-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('a364d469-0cd0-42e4-bbce-be4920f4f146', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1ba97b24-ab83-4524-bbe7-ee228c76fa17', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'returns', -3720000, '2025-12-10', 'seed', 'GC-TN-10-Zepto-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('77404ffd-77c8-40f7-9309-d6c22e1a6911', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1ba97b24-ab83-4524-bbe7-ee228c76fa17', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'cogs', -10833000, '2025-12-10', 'seed', 'GC-TN-10-Zepto-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('07ca0253-d7be-43a4-9e9c-bf57587fe202', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '904d5cd6-fdd1-4952-bbda-5252110fb25e', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'gross_sales', 28000000, '2025-12-10', 'seed', 'GC-SC-20-Swiggy Instamart-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('4579b1e9-1fe9-42e7-a4e8-f7a852da5983', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '904d5cd6-fdd1-4952-bbda-5252110fb25e', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'commission', -8400000, '2025-12-10', 'seed', 'GC-SC-20-Swiggy Instamart-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('48bbc188-b066-4071-a9ec-75f512998924', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '904d5cd6-fdd1-4952-bbda-5252110fb25e', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'promo_funding', -2800000, '2025-12-10', 'seed', 'GC-SC-20-Swiggy Instamart-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('ea46d737-f311-4aa2-b0d7-90e6a6280425', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '904d5cd6-fdd1-4952-bbda-5252110fb25e', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'returns', -2800000, '2025-12-10', 'seed', 'GC-SC-20-Swiggy Instamart-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('3e87c286-9e20-4594-91db-80a6ddfbb89a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '904d5cd6-fdd1-4952-bbda-5252110fb25e', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'cogs', -9839200, '2025-12-10', 'seed', 'GC-SC-20-Swiggy Instamart-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('b78056a8-d099-4b31-824a-b436bdc8b80b', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'a19180a3-c835-4bf1-bd61-0786abdba03f', 'gross_sales', 45000000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('98158ad4-3c7a-45a2-ab27-6dbe57a212d7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'a19180a3-c835-4bf1-bd61-0786abdba03f', 'commission', -14400000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('dcb6532d-0335-4d01-9be8-e026d2f6d08c', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'a19180a3-c835-4bf1-bd61-0786abdba03f', 'promo_funding', -3600000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('a6ee7e85-b23e-442d-af2c-97569954f50d', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'a19180a3-c835-4bf1-bd61-0786abdba03f', 'returns', -3600000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('4cd5ab6b-dd17-4014-9493-baa09a0707ef', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'a19180a3-c835-4bf1-bd61-0786abdba03f', 'cogs', -15731400, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('7be1cbc6-667e-44e5-af0a-dcce55397fcb', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '25f16a21-328f-4840-96f1-617e988be906', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'gross_sales', 38000000, '2025-12-10', 'seed', 'GC-VC-30-Swiggy Instamart-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('14687202-ad17-4cf1-baca-a06cb6172a5c', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '25f16a21-328f-4840-96f1-617e988be906', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'commission', -11400000, '2025-12-10', 'seed', 'GC-VC-30-Swiggy Instamart-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('19d5e2ba-b742-4764-9e1c-5026f80294f3', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '25f16a21-328f-4840-96f1-617e988be906', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'promo_funding', -3040000, '2025-12-10', 'seed', 'GC-VC-30-Swiggy Instamart-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f26d9229-e238-4efe-8fbb-4d5085f9003c', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '25f16a21-328f-4840-96f1-617e988be906', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'returns', -3800000, '2025-12-10', 'seed', 'GC-VC-30-Swiggy Instamart-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('197ed256-12c8-48bd-ac17-824c5d372a04', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '25f16a21-328f-4840-96f1-617e988be906', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'cogs', -13335000, '2025-12-10', 'seed', 'GC-VC-30-Swiggy Instamart-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('31e85d08-615e-4b7a-84df-a8c5ea07e6ea', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5f60a489-dfd7-4236-836e-e9b23e364efb', 'gross_sales', 36000000, '2025-12-10', 'seed', 'GC-HY-50-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('17716c82-30f4-477f-8be8-6f9a7fd90af3', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5f60a489-dfd7-4236-836e-e9b23e364efb', 'commission', -11520000, '2025-12-10', 'seed', 'GC-HY-50-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('7be7e028-f3e5-473e-9072-e8c1f89841d1', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5f60a489-dfd7-4236-836e-e9b23e364efb', 'promo_funding', -3600000, '2025-12-10', 'seed', 'GC-HY-50-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('572ecb98-11ec-4b15-9b71-7447cd62da44', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5f60a489-dfd7-4236-836e-e9b23e364efb', 'returns', -3600000, '2025-12-10', 'seed', 'GC-HY-50-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('a20a8b25-995c-4f78-ac4e-661ef1504a82', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'fa312440-d6c8-4080-ab97-4bee319a24e3', '5f60a489-dfd7-4236-836e-e9b23e364efb', 'cogs', -12617500, '2025-12-10', 'seed', 'GC-HY-50-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('6f6fa9de-cbc0-4a7d-ad61-19e77bc7a4a4', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'gross_sales', 420000000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('6e990553-cfde-4e21-91a1-22cf981804a6', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'commission', -134400000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('15ca946a-cf7b-4f92-9a83-52ee154e847f', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'promo_funding', -33600000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('fe6b39db-e606-4fbf-87fe-b2f6a7935824', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'returns', -33600000, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('d9cb7578-ba62-4959-8d75-6d350d527891', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'cogs', -146857800, '2025-12-10', 'seed', 'GC-SU-15-Blinkit-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('f80b26d7-e52e-401f-83eb-eeff9bc787e0', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'gross_sales', 280000000, '2025-12-10', 'seed', 'GC-SU-15-Zepto-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('a462e4b0-89ec-4544-b65e-2424820fc7c7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'commission', -106400000, '2025-12-10', 'seed', 'GC-SU-15-Zepto-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('4afd533a-c631-4323-9fe7-2b54366c8c49', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'promo_funding', -39200000, '2025-12-10', 'seed', 'GC-SU-15-Zepto-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('d81b9217-a2f1-42f5-83d0-a787acaacc10', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'returns', -33600000, '2025-12-10', 'seed', 'GC-SU-15-Zepto-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('87260bd9-5c10-4129-abf7-3d0a5c02812e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'd6ed7cc5-b310-45fb-8e42-13c8b6245434', 'cogs', -97905200, '2025-12-10', 'seed', 'GC-SU-15-Zepto-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('10058b03-bebf-4c1d-b6d2-f3877a3f7fb8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'gross_sales', 260000000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('85b0210f-fce7-40b7-920b-c5ab47bd7ad7', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'commission', -78000000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('7b5c53e5-9a87-453e-ba5f-86f8e03ed1c3', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'promo_funding', -20800000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('0afe0fcb-05e4-4d48-80d8-b10d376cd699', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'returns', -20800000, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('4889453b-1614-468f-8bf7-999f4f977bc1', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'cogs', -90918700, '2025-12-10', 'seed', 'GC-SU-15-Swiggy Instamart-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('92948b68-6c61-4b98-92e4-d123201b9001', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'gross_sales', 160000000, '2025-12-10', 'seed', 'GC-SU-15-Flipkart Minutes-gross_sales', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('c1ffb76f-c280-4df8-99f9-99b9ea70475c', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'commission', -48000000, '2025-12-10', 'seed', 'GC-SU-15-Flipkart Minutes-commission', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('ced2c5ab-b151-4f8a-b041-4a597752d7f2', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'promo_funding', -12800000, '2025-12-10', 'seed', 'GC-SU-15-Flipkart Minutes-promo_funding', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('fc49e336-10e5-46f6-a1c9-5f9b8a965a41', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'returns', -16000000, '2025-12-10', 'seed', 'GC-SU-15-Flipkart Minutes-returns', '2026-12-22 07:34:04', '2026-12-22 07:34:04'),
  ('061d3071-e4e8-4c67-b8b9-d28a1b8ee913', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'cogs', -55939100, '2025-12-10', 'seed', 'GC-SU-15-Flipkart Minutes-cogs', '2026-12-22 07:34:04', '2026-12-22 07:34:04');
--
-- Table `inventory`
--
DROP TABLE IF EXISTS `inventory`;
CREATE TABLE `inventory` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `store_id` VARCHAR(255) NOT NULL,
  `product_id` VARCHAR(255) NOT NULL,
  `on_hand` INT NOT NULL DEFAULT 0,
  `age_days` INT NOT NULL DEFAULT 0,
  `expiry_in_days` INT NOT NULL DEFAULT 999,
  `value_paise` INT NOT NULL DEFAULT 0,
  `velocity_per_day` DOUBLE NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `inventory` (`id`, `workspace_id`, `store_id`, `product_id`, `on_hand`, `age_days`, `expiry_in_days`, `value_paise`, `velocity_per_day`, `created_at`, `updated_at`) VALUES
  ('375aee50-d7fd-4a20-8ec2-78f79b0e1086', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'b1b7b6a8-621f-4327-8d16-43a4c860779f', 420, 142, 28, 14700000, 3, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('7abf9313-6866-488d-ac83-950c00735c97', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'c28654f6-9ab9-4426-abea-0f1de144a671', '25f16a21-328f-4840-96f1-617e988be906', 280, 98, 38, 9800000, 2.9, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('5f73b8e0-0468-4251-845c-5a80630f0b34', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '47c29e40-ef20-4a0a-80ce-60366f50406b', 'fa312440-d6c8-4080-ab97-4bee319a24e3', 190, 76, 120, 7600000, 2.5, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('2b4eb798-3bae-4ea6-acd5-1563d851f1e8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '794c9717-ce01-4b6e-b326-be87ef2b27f7', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 150, 45, 200, 5250000, 3.3, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('8f11a3f0-f721-4b78-943f-7a063f95e1c3', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '47c29e40-ef20-4a0a-80ce-60366f50406b', '25f16a21-328f-4840-96f1-617e988be906', 320, 30, 180, 11200000, 10.7, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('454f0e33-b9c9-4470-97d6-f421349af396', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'f460cdf1-a5d2-40a8-bc9b-d0795395c891', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 400, 25, 210, 14000000, 16, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('dc087a15-ab8d-4f4a-894d-f463ae9ddcff', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '3ef1377e-be56-445b-b79f-a3e2a4d6a1a8', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', 220, 40, 150, 7700000, 5.5, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('5017ec89-2b94-44e0-8a12-70df220bfead', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '35bf4a41-b68d-49ce-8e34-f841a1eb46dc', 'cf80b625-338e-47bb-a5ba-7bc15b76db24', 0, 0, 999, 0, 0, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('fc696652-b998-4e60-afdb-258578b0681d', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'c28654f6-9ab9-4426-abea-0f1de144a671', 'b6e1f191-6ccd-4fed-aea3-484f37f9c6c8', 0, 0, 999, 0, 0, '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('78d819a4-48a4-4ddd-9751-85409e0b5631', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'c28654f6-9ab9-4426-abea-0f1de144a671', '6743e810-210c-4292-8056-ec607704b4ab', 0, 0, 999, 0, 0, '2026-12-22 07:34:05', '2026-12-22 07:34:05');
--
-- Table `payouts`
--
DROP TABLE IF EXISTS `payouts`;
CREATE TABLE `payouts` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `channel_id` VARCHAR(255) NOT NULL,
  `period_label` VARCHAR(255) NULL,
  `expected_paise` INT NOT NULL DEFAULT 0,
  `actual_paise` INT NOT NULL DEFAULT 0,
  `reason` VARCHAR(255) NULL,
  `due_date` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `payouts` (`id`, `workspace_id`, `channel_id`, `period_label`, `expected_paise`, `actual_paise`, `reason`, `due_date`, `created_at`, `updated_at`) VALUES
  ('6a73ac12-8596-4e80-a258-6dc35235f938', '4e5e4690-245a-4613-89ab-2dc7545e06b2', '24c8a93d-78e8-4092-adca-94e628346eea', '1-17 Dec', 48000000, 48000000, 'Full payment received', '2025-12-19', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('fb4738e2-79f4-4444-baa3-88eee80c33df', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'e32f7652-4824-4ed8-ac56-6d16741badb8', '1-17 Dec', 24000000, 24000000, 'Full payment received', '2025-12-20', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('368815cd-6a3c-46e3-95c8-677a01de4b00', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'a69e1157-238f-4653-a871-542693b16821', '1-17 Dec', 16000000, 15200000, 'Short by Rs 8,000 - expiry charges for 22 pieces', '2025-12-21', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('536ab958-6cb0-4caa-8324-a122aefdfd7a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'ecd1cb4b-519b-4d12-8182-21329a76ea0e', '1-17 Dec', 8000000, 8000000, 'Full payment received', '2025-12-21', '2026-12-22 07:34:05', '2026-12-22 07:34:05');
--
-- Table `alerts`
--
DROP TABLE IF EXISTS `alerts`;
CREATE TABLE `alerts` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `severity` VARCHAR(255) NOT NULL,
  `category` VARCHAR(255) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `detail` TEXT NOT NULL,
  `action_text` VARCHAR(255) NULL,
  `owner` VARCHAR(255) NULL,
  `state` VARCHAR(255) NOT NULL DEFAULT 'open',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `alerts` (`id`, `workspace_id`, `severity`, `category`, `title`, `detail`, `action_text`, `owner`, `state`, `created_at`, `updated_at`) VALUES
  ('6eedffff-f62b-473e-b291-cf844d6dd110', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'problem', 'product', 'Vitamin C Serum is losing money on Zepto for 7 days', 'You sold Rs 9.6 Lakh but lost Rs 96,000. Reason: Platform takes 40% and you give 18% discount. What to do: Increase price to Rs 599 or reduce discount to 10%.', 'Fix price or discount', 'Priya', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('2da21d0a-93c1-4dc6-9847-fe7e40b0ec17', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'problem', 'stock', 'Too much old stock in Blinkit Ghaziabad store', 'Rs 1.8 Lakh stock is more than 90 days old. 140 pieces will expire in 28 days. What to do: Stop ordering. Move 120 pieces to Delhi. Give discount to clear remaining.', 'Move stock to Delhi', 'Ops Team', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('b0bb82ae-a2f6-4cab-8936-c85ba8046fe8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'attention', 'store', '3 products out of stock in Zepto Noida for 5 days', 'Customers cannot buy Sunscreen, Face Wash and Moisturizer. You lost about Rs 48,000 sales this week. What to do: Send stock from Ghaziabad today.', 'Send stock today', 'Ops Team', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('c92deded-c93b-444f-a89c-b1feab64e63a', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'attention', 'product', 'Ad spending too high for Hyaluronic Serum on Zepto', 'You spend a lot on ads but profit is very low. What to do: Reduce ad spending by 30%.', 'Reduce ad spending', 'Marketing Team', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('b62f74e4-dabf-438b-8a92-7ac4a9461119', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'attention', 'stock', '340 pieces will expire in less than 45 days', 'Value at risk is Rs 85,000. Top product is Cleanser (140 pieces, 28 days left). What to do: Give discount this week to sell faster.', 'Give discount this week', 'Ops Team', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05'),
  ('5ccd7665-83e0-4f01-bf88-a10c381c880e', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'good', 'system', 'All 4 platforms are connected and working', 'Blinkit, Zepto, Instamart and Flipkart Minutes data is updated. No errors in last 7 days.', 'No action needed', 'System', 'open', '2026-12-22 07:34:05', '2026-12-22 07:34:05');
--
-- Table `import_jobs`
--
DROP TABLE IF EXISTS `import_jobs`;
CREATE TABLE `import_jobs` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `file_name` VARCHAR(255) NULL,
  `status` VARCHAR(255) NOT NULL DEFAULT 'uploaded',
  `rows_total` INT NOT NULL DEFAULT 0,
  `rows_valid` INT NOT NULL DEFAULT 0,
  `rows_rejected` INT NOT NULL DEFAULT 0,
  `errors_json` TEXT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `subscriptions`
--
DROP TABLE IF EXISTS `subscriptions`;
CREATE TABLE `subscriptions` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `plan` VARCHAR(255) NOT NULL DEFAULT 'pro',
  `status` VARCHAR(255) NOT NULL DEFAULT 'active',
  `razorpay_order_id` VARCHAR(255) NULL,
  `razorpay_payment_id` VARCHAR(255) NULL,
  `current_period_end` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `subscriptions_workspace_unique` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `subscriptions` (`id`, `workspace_id`, `plan`, `status`, `razorpay_order_id`, `razorpay_payment_id`, `current_period_end`, `created_at`, `updated_at`) VALUES
  ('ee2bb47f-8417-459c-a687-c2040cc51ea8', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 'pro', 'active', NULL, NULL, NULL, '2026-12-22 07:34:05', '2026-12-22 07:34:05');
--
-- Table `digest_subscriptions`
--
DROP TABLE IF EXISTS `digest_subscriptions`;
CREATE TABLE `digest_subscriptions` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `email_enabled` INT NOT NULL DEFAULT 1,
  `email_to` VARCHAR(255) NOT NULL DEFAULT '',
  `slack_enabled` INT NOT NULL DEFAULT 0,
  `slack_webhook` VARCHAR(255) NOT NULL DEFAULT '',
  `whatsapp_enabled` INT NOT NULL DEFAULT 0,
  `whatsapp_to` VARCHAR(255) NOT NULL DEFAULT '',
  `send_day` VARCHAR(255) NOT NULL DEFAULT 'Monday 8 AM',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  UNIQUE KEY `digest_subs_workspace_unique` (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `digest_subscriptions` (`id`, `workspace_id`, `email_enabled`, `email_to`, `slack_enabled`, `slack_webhook`, `whatsapp_enabled`, `whatsapp_to`, `send_day`, `created_at`, `updated_at`) VALUES
  ('9c7ff4f4-4c05-4a61-989e-6d5261e8d63c', '4e5e4690-245a-4613-89ab-2dc7545e06b2', 1, 'demo@truemargin.in', 0, '', 0, '', 'Monday 8 AM', '2026-12-22 07:34:06', '2026-12-22 07:34:06');
--
-- Table `digest_logs`
--
DROP TABLE IF EXISTS `digest_logs`;
CREATE TABLE `digest_logs` (
  `id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `workspace_id` VARCHAR(255) NOT NULL,
  `channel` VARCHAR(255) NOT NULL,
  `destination` VARCHAR(255) NULL,
  `status` VARCHAR(255) NOT NULL,
  `message_preview` TEXT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `cache`
--
DROP TABLE IF EXISTS `cache`;
CREATE TABLE `cache` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `value` MEDIUMTEXT NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `cache_locks`
--
DROP TABLE IF EXISTS `cache_locks`;
CREATE TABLE `cache_locks` (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  `owner` VARCHAR(255) NOT NULL,
  `expiration` INT NOT NULL,
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `jobs`
--
DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `queue` VARCHAR(255) NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL,
  `reserved_at` INT UNSIGNED NULL DEFAULT NULL,
  `available_at` INT UNSIGNED NOT NULL,
  `created_at` INT UNSIGNED NOT NULL,
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `job_batches`
--
DROP TABLE IF EXISTS `job_batches`;
CREATE TABLE `job_batches` (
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

--
-- Table `failed_jobs`
--
DROP TABLE IF EXISTS `failed_jobs`;
CREATE TABLE `failed_jobs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `uuid` VARCHAR(255) NOT NULL,
  `connection` TEXT NOT NULL,
  `queue` TEXT NOT NULL,
  `payload` LONGTEXT NOT NULL,
  `exception` LONGTEXT NOT NULL,
  `failed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `competitor_watches`
--
DROP TABLE IF EXISTS `competitor_watches`;
CREATE TABLE `competitor_watches` (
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

--
-- Table `competitor_products`
--
DROP TABLE IF EXISTS `competitor_products`;
CREATE TABLE `competitor_products` (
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

--
-- Table `competitor_prices`
--
DROP TABLE IF EXISTS `competitor_prices`;
CREATE TABLE `competitor_prices` (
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

--
-- Table `price_checks`
--
DROP TABLE IF EXISTS `price_checks`;
CREATE TABLE `price_checks` (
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

--
-- Table `price_credit_accounts`
--
DROP TABLE IF EXISTS `price_credit_adjustments`;
DROP TABLE IF EXISTS `price_credit_accounts`;
CREATE TABLE `price_credit_accounts` (
  `workspace_id` VARCHAR(36) NOT NULL PRIMARY KEY,
  `credit_limit` INT UNSIGNED NOT NULL,
  `updated_by` VARCHAR(36) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

--
-- Table `price_credit_adjustments`
--
CREATE TABLE `price_credit_adjustments` (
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

--
-- Table `api_settings`
--
DROP TABLE IF EXISTS `api_settings`;
CREATE TABLE `api_settings` (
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

--
-- Table `api_plans`
--
DROP TABLE IF EXISTS `api_plans`;
CREATE TABLE `api_plans` (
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

--
-- Table `contact_messages`
--
DROP TABLE IF EXISTS `contact_messages`;
CREATE TABLE `contact_messages` (
  `id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

--
-- Table `api_purchases`
--
DROP TABLE IF EXISTS `api_purchases`;
CREATE TABLE `api_purchases` (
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

--
-- Table `api_credit_accounts`
--
DROP TABLE IF EXISTS `api_credit_accounts`;
CREATE TABLE `api_credit_accounts` (
  `workspace_id` varchar(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `balance` int(10) unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`workspace_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci ROW_FORMAT=DYNAMIC;

--
-- Table `api_credit_transactions`
--
DROP TABLE IF EXISTS `api_credit_transactions`;
CREATE TABLE `api_credit_transactions` (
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

--
-- Table `api_subscriptions`
--
DROP TABLE IF EXISTS `api_subscriptions`;
CREATE TABLE `api_subscriptions` (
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

--
-- Table `api_webhook_events`
--
DROP TABLE IF EXISTS `api_webhook_events`;
CREATE TABLE `api_webhook_events` (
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
DROP TABLE IF EXISTS `site_content`;
CREATE TABLE `site_content` (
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

--
-- Table `migrations`
--
DROP TABLE IF EXISTS `migrations`;
CREATE TABLE `migrations` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `migration` VARCHAR(255) NOT NULL,
  `batch` INT NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
  (1, '0001_01_01_000000_create_users_table', 1),
  (2, '0001_01_01_000001_create_cache_table', 1),
  (3, '0001_01_01_000002_create_jobs_table', 1),
  (4, '2025_12_17_000000_create_truemargin_tables', 1),
  (5, '2025_12_18_000000_add_is_admin_to_users_table', 1),
  (6, '2026_12_22_000000_create_missing_cache_and_queue_tables', 1),
  (7, '2026_12_22_000001_create_competitor_price_tables', 1),
  (8, '2026_12_22_000002_create_price_credit_tables', 1),
  (9, '2026_12_22_000003_create_api_pricing_and_contact_tables', 1),
  (10, '2026_12_22_000011_create_site_content_table', 1);
