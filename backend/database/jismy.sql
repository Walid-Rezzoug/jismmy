-- ============================================================================
-- JISMY - Intelligent Personalized Nutrition Platform
-- Complete MySQL / MariaDB Installation Script (phpMyAdmin Compatible)
-- Charset: utf8mb4 | Engine: InnoDB | Default Timezone: Africa/Algiers
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `jismy_v2`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `jismy_v2`;

-- ----------------------------------------------------------------------------
-- 1. USERS & AUTHENTICATION
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL,
  `email` VARCHAR(191) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  `first_name` VARCHAR(100) NOT NULL,
  `preferred_language` ENUM('fr', 'en', 'ar') NOT NULL DEFAULT 'fr',
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'Africa/Algiers',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `email_verified_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_uuid` (`uuid`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_resets_token` (`token_hash`),
  KEY `idx_password_resets_user` (`user_id`),
  CONSTRAINT `fk_password_resets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. USER PROFILES, PREFERENCES & ONBOARDING ANSWERS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `user_profiles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `nickname` VARCHAR(100) NULL DEFAULT NULL,
  `age` TINYINT UNSIGNED NOT NULL,
  `biological_sex` ENUM('male', 'female') NOT NULL,
  `height_cm` DECIMAL(5,2) NOT NULL,
  `current_weight_kg` DECIMAL(5,2) NOT NULL,
  `target_weight_kg` DECIMAL(5,2) NULL DEFAULT NULL,
  `waist_cm` DECIMAL(5,2) NULL DEFAULT NULL,
  `body_fat_percentage` DECIMAL(4,1) NULL DEFAULT NULL,
  `body_type_self_desc` ENUM('slim', 'athletic', 'average', 'higher_body_fat', 'skinny_fat') NOT NULL DEFAULT 'average',
  `fat_storage_areas` JSON NULL DEFAULT NULL,
  `goal` ENUM('lose_fat', 'build_muscle', 'recomposition', 'maintain', 'gain_weight') NOT NULL DEFAULT 'maintain',
  `activity_level` ENUM('sedentary', 'lightly_active', 'moderately_active', 'very_active', 'extremely_active') NOT NULL DEFAULT 'moderately_active',
  `daily_steps_avg` INT UNSIGNED NULL DEFAULT NULL,
  `occupation` VARCHAR(120) NULL DEFAULT NULL,
  `training_frequency_weekly` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `training_type` VARCHAR(120) NULL DEFAULT NULL,
  `workout_duration_min` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `clinical_care_flag` TINYINT(1) NOT NULL DEFAULT 0,
  `is_pregnant` TINYINT(1) NOT NULL DEFAULT 0,
  `medical_conditions` JSON NULL DEFAULT NULL,
  `medications` TEXT NULL DEFAULT NULL,
  `health_notes` TEXT NULL DEFAULT NULL,
  `onboarding_completed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_profiles_user` (`user_id`),
  CONSTRAINT `fk_user_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_preferences` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `country` VARCHAR(100) NOT NULL DEFAULT 'Algeria',
  `currency` VARCHAR(10) NOT NULL DEFAULT 'DZD',
  `daily_budget` DECIMAL(10,2) NULL DEFAULT NULL,
  `meals_per_day` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `cooking_equipment` JSON NULL DEFAULT NULL,
  `cooking_time_level` ENUM('minimal', 'moderate', 'extensive') NOT NULL DEFAULT 'moderate',
  `preferred_meal_times` JSON NULL DEFAULT NULL,
  `dietary_restrictions` JSON NULL DEFAULT NULL,
  `allergies` JSON NULL DEFAULT NULL,
  `liked_foods` JSON NULL DEFAULT NULL,
  `disliked_foods` JSON NULL DEFAULT NULL,
  `forbidden_foods` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_preferences_user` (`user_id`),
  CONSTRAINT `fk_user_preferences_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `onboarding_answers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `step_number` TINYINT UNSIGNED NOT NULL,
  `step_key` VARCHAR(64) NOT NULL,
  `payload` JSON NOT NULL,
  `completed_at` DATETIME NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_onboarding_user_step` (`user_id`, `step_key`),
  KEY `idx_onboarding_user` (`user_id`),
  CONSTRAINT `fk_onboarding_answers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. NUTRITION TARGETS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `nutrition_targets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `bmi` DECIMAL(5,2) NOT NULL,
  `bmi_category` VARCHAR(64) NOT NULL,
  `bmr` DECIMAL(7,2) NOT NULL,
  `tdee` DECIMAL(7,2) NOT NULL,
  `activity_factor` DECIMAL(4,3) NOT NULL,
  `calorie_target` INT UNSIGNED NOT NULL,
  `protein_g` INT UNSIGNED NOT NULL,
  `carbs_g` INT UNSIGNED NOT NULL,
  `fat_g` INT UNSIGNED NOT NULL,
  `fiber_g` INT UNSIGNED NOT NULL DEFAULT 28,
  `deficit_or_surplus_kcal` INT NOT NULL DEFAULT 0,
  `goal` ENUM('lose_fat', 'build_muscle', 'recomposition', 'maintain', 'gain_weight') NOT NULL,
  `formula_version` VARCHAR(32) NOT NULL DEFAULT 'mifflin_st_jeor_v1',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT NULL DEFAULT NULL,
  `calculated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_nutrition_targets_user_active` (`user_id`, `is_active`),
  CONSTRAINT `fk_nutrition_targets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. FOOD CATEGORIES, FOOD DATABASE & EXTERNAL API CACHE
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `food_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(64) NOT NULL,
  `name_fr` VARCHAR(100) NOT NULL,
  `name_en` VARCHAR(100) NOT NULL,
  `name_ar` VARCHAR(100) NOT NULL,
  `icon` VARCHAR(64) NULL DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_food_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `foods` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `external_id` VARCHAR(128) NULL DEFAULT NULL,
  `source` ENUM('internal', 'usda', 'open_food_facts') NOT NULL DEFAULT 'internal',
  `category_id` INT UNSIGNED NULL DEFAULT NULL,
  `name_fr` VARCHAR(191) NOT NULL,
  `name_en` VARCHAR(191) NOT NULL,
  `name_ar` VARCHAR(191) NULL DEFAULT NULL,
  `brand` VARCHAR(120) NULL DEFAULT NULL,
  `calories_per_100g` DECIMAL(7,2) NOT NULL,
  `protein_per_100g` DECIMAL(6,2) NOT NULL,
  `carbs_per_100g` DECIMAL(6,2) NOT NULL,
  `fat_per_100g` DECIMAL(6,2) NOT NULL,
  `fiber_per_100g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `default_serving_g` DECIMAL(6,2) NOT NULL DEFAULT 100.00,
  `cooking_state` ENUM('raw', 'cooked', 'ready') NOT NULL DEFAULT 'raw',
  `raw_to_cooked_ratio` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  `budget_tier` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'low',
  `region_tags` JSON NULL DEFAULT NULL,
  `is_estimated` TINYINT(1) NOT NULL DEFAULT 0,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_foods_source_ext` (`source`, `external_id`),
  KEY `idx_foods_category` (`category_id`),
  KEY `idx_foods_name_fr` (`name_fr`),
  KEY `idx_foods_name_en` (`name_en`),
  KEY `idx_foods_budget` (`budget_tier`),
  CONSTRAINT `fk_foods_category` FOREIGN KEY (`category_id`) REFERENCES `food_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_foods_creator` FOREIGN KEY (`created_by_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `food_api_cache` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cache_key` CHAR(64) NOT NULL,
  `source` ENUM('usda', 'open_food_facts') NOT NULL,
  `query_text` VARCHAR(255) NOT NULL,
  `response_json` LONGTEXT NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_food_api_cache_key` (`cache_key`),
  KEY `idx_food_api_cache_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. WEEKLY MEAL PLANS, MEALS & MEAL ITEMS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `weekly_meal_plans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `nutrition_target_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `title` VARCHAR(191) NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `goal` ENUM('lose_fat', 'build_muscle', 'recomposition', 'maintain', 'gain_weight') NOT NULL,
  `daily_calorie_target` INT UNSIGNED NOT NULL,
  `status` ENUM('active', 'archived') NOT NULL DEFAULT 'active',
  `generation_meta` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_weekly_meal_plans_user_status` (`user_id`, `status`),
  CONSTRAINT `fk_weekly_meal_plans_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_weekly_meal_plans_target` FOREIGN KEY (`nutrition_target_id`) REFERENCES `nutrition_targets` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `meals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `meal_plan_id` BIGINT UNSIGNED NOT NULL,
  `day_number` TINYINT UNSIGNED NOT NULL,
  `meal_date` DATE NOT NULL,
  `meal_slot` ENUM('breakfast', 'morning_snack', 'lunch', 'afternoon_snack', 'dinner', 'evening_snack') NOT NULL,
  `meal_name_fr` VARCHAR(150) NOT NULL,
  `meal_name_en` VARCHAR(150) NOT NULL,
  `meal_name_ar` VARCHAR(150) NOT NULL,
  `recommended_time` TIME NOT NULL,
  `total_calories` DECIMAL(7,2) NOT NULL DEFAULT 0.00,
  `total_protein_g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `total_carbs_g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `total_fat_g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_meals_plan_day` (`meal_plan_id`, `day_number`),
  CONSTRAINT `fk_meals_plan` FOREIGN KEY (`meal_plan_id`) REFERENCES `weekly_meal_plans` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `meal_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `meal_id` BIGINT UNSIGNED NOT NULL,
  `food_id` BIGINT UNSIGNED NOT NULL,
  `quantity_g` DECIMAL(7,2) NOT NULL,
  `cooking_state` ENUM('raw', 'cooked', 'ready') NOT NULL DEFAULT 'raw',
  `calories` DECIMAL(7,2) NOT NULL,
  `protein_g` DECIMAL(6,2) NOT NULL,
  `carbs_g` DECIMAL(6,2) NOT NULL,
  `fat_g` DECIMAL(6,2) NOT NULL,
  `fiber_g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `substitute_group` VARCHAR(64) NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_meal_items_meal` (`meal_id`),
  KEY `idx_meal_items_food` (`food_id`),
  CONSTRAINT `fk_meal_items_meal` FOREIGN KEY (`meal_id`) REFERENCES `meals` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_meal_items_food` FOREIGN KEY (`food_id`) REFERENCES `foods` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. DAILY FOOD LOGS & PROGRESS HISTORY
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `daily_food_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `food_id` BIGINT UNSIGNED NOT NULL,
  `log_date` DATE NOT NULL,
  `meal_slot` ENUM('breakfast', 'morning_snack', 'lunch', 'afternoon_snack', 'dinner', 'evening_snack') NOT NULL DEFAULT 'lunch',
  `quantity_g` DECIMAL(7,2) NOT NULL,
  `cooking_state` ENUM('raw', 'cooked', 'ready') NOT NULL DEFAULT 'cooked',
  `calories` DECIMAL(7,2) NOT NULL,
  `protein_g` DECIMAL(6,2) NOT NULL,
  `carbs_g` DECIMAL(6,2) NOT NULL,
  `fat_g` DECIMAL(6,2) NOT NULL,
  `fiber_g` DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_daily_food_logs_user_date` (`user_id`, `log_date`),
  KEY `idx_daily_food_logs_food` (`food_id`),
  CONSTRAINT `fk_daily_food_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_daily_food_logs_food` FOREIGN KEY (`food_id`) REFERENCES `foods` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `weight_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `recorded_date` DATE NOT NULL,
  `weight_kg` DECIMAL(5,2) NOT NULL,
  `waist_cm` DECIMAL(5,2) NULL DEFAULT NULL,
  `energy_level` TINYINT UNSIGNED NULL DEFAULT NULL,
  `hunger_level` TINYINT UNSIGNED NULL DEFAULT NULL,
  `training_performance` TINYINT UNSIGNED NULL DEFAULT NULL,
  `adherence_score` TINYINT UNSIGNED NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_weight_history_user_date` (`user_id`, `recorded_date`),
  CONSTRAINT `fk_weight_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `waist_history` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `recorded_date` DATE NOT NULL,
  `waist_cm` DECIMAL(5,2) NOT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_waist_history_user_date` (`user_id`, `recorded_date`),
  CONSTRAINT `fk_waist_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. SHOPPING LISTS
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `shopping_lists` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `meal_plan_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `title` VARCHAR(191) NOT NULL,
  `week_start_date` DATE NOT NULL,
  `status` ENUM('active', 'completed', 'archived') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_shopping_lists_user` (`user_id`, `status`),
  CONSTRAINT `fk_shopping_lists_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_shopping_lists_plan` FOREIGN KEY (`meal_plan_id`) REFERENCES `weekly_meal_plans` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `shopping_list_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `shopping_list_id` BIGINT UNSIGNED NOT NULL,
  `food_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `category_name` VARCHAR(100) NOT NULL,
  `food_name` VARCHAR(191) NOT NULL,
  `total_quantity_g` DECIMAL(9,2) NOT NULL,
  `unit` VARCHAR(24) NOT NULL DEFAULT 'g',
  `estimated_price` DECIMAL(10,2) NULL DEFAULT NULL,
  `currency` VARCHAR(10) NULL DEFAULT NULL,
  `is_purchased` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_shopping_items_list` (`shopping_list_id`),
  CONSTRAINT `fk_shopping_items_list` FOREIGN KEY (`shopping_list_id`) REFERENCES `shopping_lists` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_shopping_items_food` FOREIGN KEY (`food_id`) REFERENCES `foods` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. AI CHATBOT CONVERSATIONS & MESSAGES
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `chat_conversations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `title` VARCHAR(191) NOT NULL DEFAULT 'Nutrition Assistant',
  `language` ENUM('fr', 'en', 'ar') NOT NULL DEFAULT 'fr',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_conversations_user` (`user_id`),
  CONSTRAINT `fk_chat_conversations_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `chat_messages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `conversation_id` BIGINT UNSIGNED NOT NULL,
  `role` ENUM('user', 'assistant', 'system') NOT NULL,
  `content` TEXT NOT NULL,
  `metadata` JSON NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_chat_messages_conv` (`conversation_id`, `created_at`),
  CONSTRAINT `fk_chat_messages_conv` FOREIGN KEY (`conversation_id`) REFERENCES `chat_conversations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. RATE LIMITING
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `rate_limits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rate_key` VARCHAR(191) NOT NULL,
  `hits` INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rate_limits_key` (`rate_key`),
  KEY `idx_rate_limits_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- INITIAL SEED DATA
-- ============================================================================

INSERT INTO `users` (`uuid`, `email`, `password_hash`, `role`, `first_name`, `preferred_language`, `timezone`, `is_active`, `email_verified_at`)
VALUES (
  '00000000-0000-4000-8000-000000000001',
  'admin@jismy.local',
  '$2y$12$.mZy0nLrza4oF2M.WayqwO8geLFGpLqzoOTtO8jKwFFkFce6dwgkq',
  'admin',
  'Jismy Admin',
  'fr',
  'Africa/Algiers',
  1,
  NOW()
) ON DUPLICATE KEY UPDATE `email` = VALUES(`email`);

INSERT INTO `food_categories` (`id`, `slug`, `name_fr`, `name_en`, `name_ar`, `icon`, `sort_order`) VALUES
(1,  'chicken',    'Volaille',           'Chicken & Poultry', 'الدواجن',           'drumstick', 1),
(2,  'meat',       'Viandes',            'Meat',              'اللحوم',            'beef',      2),
(3,  'fish',       'Poissons & Fruits de mer', 'Fish & Seafood', 'الأسماك',       'fish',      3),
(4,  'eggs',       'Œufs',               'Eggs',              'البيض',             'egg',       4),
(5,  'dairy',      'Produits laitiers',  'Dairy',             'الألبان والأجبان',   'milk',      5),
(6,  'rice',       'Riz & Céréales',     'Rice & Grains',     'الأرز والحبوب',     'wheat',     6),
(7,  'pasta',      'Pâtes & Couscous',   'Pasta & Couscous',  'المعكرونة والكسكس', 'utensils',  7),
(8,  'potatoes',   'Pommes de terre',    'Potatoes & Tubers', 'البطاطا',           'sprout',    8),
(9,  'bread',      'Pains & Boulangerie','Bread',             'الخبز',             'croissant', 9),
(10, 'legumes',    'Légumineuses',       'Legumes',           'البقوليات',         'bean',      10),
(11, 'vegetables', 'Légumes',            'Vegetables',        'الخضروات',          'salad',     11),
(12, 'fruits',     'Fruits',             'Fruits',            'الفواكه',           'apple',     12),
(13, 'nuts',       'Noix & Huiles',      'Nuts & Healthy Fats','المكسرات والزيوت',  'nut',       13)
ON DUPLICATE KEY UPDATE `name_fr` = VALUES(`name_fr`), `name_en` = VALUES(`name_en`), `name_ar` = VALUES(`name_ar`);

INSERT INTO `foods` (
  `id`, `external_id`, `source`, `category_id`, `name_fr`, `name_en`, `name_ar`,
  `calories_per_100g`, `protein_per_100g`, `carbs_per_100g`, `fat_per_100g`, `fiber_per_100g`,
  `default_serving_g`, `cooking_state`, `raw_to_cooked_ratio`, `budget_tier`, `region_tags`, `is_estimated`, `is_verified`
) VALUES
(1,  'INT-001', 'internal', 1, 'Blanc de poulet (cru)', 'Chicken breast (raw)', 'صدر دجاج نيء',
 120.00, 22.50, 0.00, 2.60, 0.00, 150.00, 'raw', 0.75, 'low', '["global","algeria","france"]', 0, 1),
(2,  'INT-002', 'internal', 1, 'Blanc de poulet grillé (cuit)', 'Chicken breast (grilled, cooked)', 'صدر دجاج مشوي مطبوخ',
 165.00, 31.00, 0.00, 3.60, 0.00, 150.00, 'cooked', 0.75, 'low', '["global","algeria","france"]', 0, 1),
(3,  'INT-003', 'internal', 1, 'Escalope de dinde (crue)', 'Turkey breast (raw)', 'شرائح ديك رومي نيئة',
 114.00, 24.00, 0.00, 1.50, 0.00, 150.00, 'raw', 0.75, 'medium', '["global","algeria","france"]', 0, 1),
(4,  'INT-004', 'internal', 1, 'Cuisse de poulet sans peau (cuite)', 'Chicken thigh skinless (cooked)', 'فخذ دجاج بدون جلد مطبوخ',
 195.00, 25.00, 0.00, 10.00, 0.00, 150.00, 'cooked', 0.72, 'low', '["global","algeria","france"]', 0, 1),
(5,  'INT-005', 'internal', 2, 'Viande hachée 5% MG (crue)', 'Lean ground beef 5% fat (raw)', 'لحم مفروم قليل الدسم نيء',
 137.00, 21.40, 0.00, 5.00, 0.00, 150.00, 'raw', 0.75, 'high', '["global","algeria","france"]', 0, 1),
(6,  'INT-006', 'internal', 2, 'Steak de bœuf maigre grillé (cuit)', 'Lean beef steak (cooked)', 'شريحة لحم بقري مشوية',
 187.00, 28.00, 0.00, 7.60, 0.00, 140.00, 'cooked', 0.72, 'high', '["global","algeria","france"]', 0, 1),
(7,  'INT-007', 'internal', 3, 'Sardines fraîches grillées (cuites)', 'Grilled sardines (cooked)', 'سردين مشوي',
 208.00, 24.60, 0.00, 11.50, 0.00, 140.00, 'cooked', 0.80, 'low', '["algeria","mediterranean","global"]', 0, 1),
(8,  'INT-008', 'internal', 3, 'Thon au naturel (égoutté)', 'Canned tuna in water (drained)', 'تونة بالماء مصفاة',
 116.00, 25.50, 0.00, 0.80, 0.00, 120.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(9,  'INT-009', 'internal', 3, 'Filet de merlan / colin (cuit)', 'Whiting / white fish fillet (cooked)', 'فيليه سمك أبيض مطبوخ',
 112.00, 23.00, 0.00, 1.80, 0.00, 160.00, 'cooked', 0.80, 'medium', '["algeria","france","global"]', 0, 1),
(10, 'INT-010', 'internal', 3, 'Saumon atlantique (cuit)', 'Atlantic salmon (cooked)', 'سلمون مطبوخ',
 206.00, 22.10, 0.00, 12.40, 0.00, 140.00, 'cooked', 0.82, 'high', '["global","france"]', 0, 1),
(11, 'INT-011', 'internal', 4, 'Œuf entier (cru)', 'Whole egg (raw)', 'بيض كامل نيء',
 143.00, 12.60, 0.70, 9.50, 0.00, 120.00, 'raw', 0.95, 'low', '["global","algeria","france"]', 0, 1),
(12, 'INT-012', 'internal', 4, 'Œuf dur (cuit)', 'Hard-boiled egg (cooked)', 'بيض مسلوق',
 155.00, 12.60, 1.10, 10.60, 0.00, 120.00, 'cooked', 0.98, 'low', '["global","algeria","france"]', 0, 1),
(13, 'INT-013', 'internal', 4, 'Blanc d''œuf (cuit)', 'Egg white (cooked)', 'بياض البيض مطبوخ',
 52.00, 10.90, 0.70, 0.20, 0.00, 100.00, 'cooked', 0.92, 'low', '["global","algeria","france"]', 0, 1),
(14, 'INT-014', 'internal', 5, 'Yaourt nature 0% MG', 'Plain non-fat yogurt', 'زبادي طبيعي خالي الدسم',
 56.00, 5.70, 7.60, 0.20, 0.00, 150.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(15, 'INT-015', 'internal', 5, 'Fromage blanc 0% / Yaourt grec maigre', 'Low-fat Greek yogurt / Quark', 'جبن أبيض / زبادي يوناني قليل الدسم',
 59.00, 10.30, 3.60, 0.40, 0.00, 150.00, 'ready', 1.00, 'medium', '["global","france","algeria"]', 0, 1),
(16, 'INT-016', 'internal', 5, 'Lait demi-écrémé', 'Semi-skimmed milk', 'حليب نصف دسم',
 46.00, 3.30, 4.80, 1.50, 0.00, 250.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(17, 'INT-017', 'internal', 5, 'Lben (lait fermenté traditionnel)', 'Traditional buttermilk (Lben)', 'لبن طبيعي',
 40.00, 3.20, 4.50, 1.00, 0.00, 250.00, 'ready', 1.00, 'low', '["algeria","maghreb"]', 0, 1),
(18, 'INT-018', 'internal', 6, 'Riz basmati (cru)', 'Basmati rice (raw)', 'أرز بسمتي نيء',
 354.00, 7.50, 77.50, 0.80, 1.30, 70.00, 'raw', 2.80, 'low', '["global","algeria","france"]', 0, 1),
(19, 'INT-019', 'internal', 6, 'Riz basmati (cuit)', 'Basmati rice (cooked)', 'أرز بسمتي مطبوخ',
 128.00, 2.70, 28.00, 0.30, 0.50, 200.00, 'cooked', 2.80, 'low', '["global","algeria","france"]', 0, 1),
(20, 'INT-020', 'internal', 6, 'Flocons d''avoine (crus)', 'Rolled oats (dry)', 'شوفان جاف',
 379.00, 13.20, 67.70, 6.50, 10.10, 60.00, 'raw', 2.50, 'low', '["global","algeria","france"]', 0, 1),
(21, 'INT-021', 'internal', 6, 'Riz complet (cuit)', 'Brown rice (cooked)', 'أرز بني مطبوخ',
 123.00, 2.70, 25.60, 1.00, 1.60, 180.00, 'cooked', 2.60, 'medium', '["global","france"]', 0, 1),
(22, 'INT-022', 'internal', 7, 'Pâtes de blé dur (crues)', 'Durum wheat pasta (dry/raw)', 'معكرونة جافة',
 359.00, 12.50, 71.00, 1.50, 3.20, 80.00, 'raw', 2.40, 'low', '["global","algeria","france"]', 0, 1),
(23, 'INT-023', 'internal', 7, 'Pâtes de blé dur (cuites)', 'Durum wheat pasta (cooked)', 'معكرونة مطبوخة',
 149.00, 5.20, 29.60, 0.60, 1.40, 200.00, 'cooked', 2.40, 'low', '["global","algeria","france"]', 0, 1),
(24, 'INT-024', 'internal', 7, 'Couscous de blé (cuit)', 'Wheat couscous (cooked)', 'كسكس مطبوخ',
 112.00, 3.80, 23.20, 0.20, 1.40, 200.00, 'cooked', 2.50, 'low', '["algeria","maghreb","france"]', 0, 1),
(25, 'INT-025', 'internal', 7, 'Couscous complet (sec)', 'Whole wheat couscous (dry)', 'كسكس كامل جاف',
 356.00, 13.00, 71.00, 1.50, 7.50, 75.00, 'raw', 2.50, 'low', '["algeria","maghreb","france"]', 0, 1),
(26, 'INT-026', 'internal', 8, 'Pomme de terre (crue)', 'White potato (raw)', 'بطاطا نيئة',
 77.00, 2.00, 17.50, 0.10, 2.20, 250.00, 'raw', 0.90, 'low', '["global","algeria","france"]', 0, 1),
(27, 'INT-027', 'internal', 8, 'Pomme de terre bouillie (cuite)', 'Boiled potato (cooked)', 'بطاطا مسلوقة',
 86.00, 1.90, 20.00, 0.10, 1.80, 250.00, 'cooked', 0.90, 'low', '["global","algeria","france"]', 0, 1),
(28, 'INT-028', 'internal', 8, 'Patate douce cuite au four', 'Baked sweet potato (cooked)', 'بطاطا حلوة مشوية',
 90.00, 2.00, 20.70, 0.15, 3.30, 200.00, 'cooked', 0.85, 'medium', '["global","algeria","france"]', 0, 1),
(29, 'INT-029', 'internal', 9, 'Pain complet artisanal', 'Whole wheat bread', 'خبز قمح كامل',
 247.00, 9.80, 44.00, 2.60, 6.80, 60.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(30, 'INT-030', 'internal', 9, 'Pain blanc / Baguette', 'White baguette bread', 'خبز أبيض',
 274.00, 8.90, 56.00, 1.20, 2.40, 60.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(31, 'INT-031', 'internal', 9, 'Galette de semoule (Kesra)', 'Traditional semolina flatbread (Kesra)', 'كسرة سميد',
 285.00, 8.20, 53.00, 4.20, 3.50, 70.00, 'ready', 1.00, 'low', '["algeria","maghreb"]', 1, 1),
(32, 'INT-032', 'internal', 10, 'Lentilles brunes/vertes (cuites)', 'Cooked lentils', 'عدس مطبوخ',
 116.00, 9.00, 20.10, 0.40, 7.90, 180.00, 'cooked', 2.40, 'low', '["global","algeria","france"]', 0, 1),
(33, 'INT-033', 'internal', 10, 'Pois chiches (cuits)', 'Cooked chickpeas', 'حمص مطبوخ',
 164.00, 8.90, 27.40, 2.60, 7.60, 150.00, 'cooked', 2.20, 'low', '["global","algeria","france"]', 0, 1),
(34, 'INT-034', 'internal', 10, 'Haricots blancs (cuits)', 'Cooked white beans', 'فاصوليا بيضاء مطبوخة',
 139.00, 9.70, 25.10, 0.40, 6.30, 150.00, 'cooked', 2.30, 'low', '["global","algeria","france"]', 0, 1),
(35, 'INT-035', 'internal', 11, 'Brocoli cuit à la vapeur', 'Steamed broccoli', 'بروكلي مطبوخ على البخار',
 35.00, 2.40, 7.20, 0.40, 3.30, 150.00, 'cooked', 0.90, 'medium', '["global","france"]', 0, 1),
(36, 'INT-036', 'internal', 11, 'Tomates fraîches', 'Fresh tomatoes', 'طماطم طازجة',
 18.00, 0.90, 3.90, 0.20, 1.20, 150.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(37, 'INT-037', 'internal', 11, 'Concombre frais', 'Fresh cucumber', 'خيار طازج',
 15.00, 0.70, 3.60, 0.10, 0.50, 150.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(38, 'INT-038', 'internal', 11, 'Courgettes cuites', 'Cooked zucchini', 'كوسة مطبوخة',
 17.00, 1.20, 3.10, 0.30, 1.00, 180.00, 'cooked', 0.85, 'low', '["global","algeria","france"]', 0, 1),
(39, 'INT-039', 'internal', 11, 'Haricots verts (cuits)', 'Cooked green beans', 'لوبيا خضراء مطبوخة',
 35.00, 1.90, 7.90, 0.30, 3.20, 150.00, 'cooked', 0.90, 'low', '["global","algeria","france"]', 0, 1),
(40, 'INT-040', 'internal', 11, 'Épinards frais / cuits', 'Cooked spinach', 'سبانخ مطبوخة',
 23.00, 3.00, 3.80, 0.30, 2.40, 150.00, 'cooked', 0.70, 'low', '["global","algeria","france"]', 0, 1),
(41, 'INT-041', 'internal', 11, 'Carottes crues / râpées', 'Fresh carrots', 'جزر طازج',
 41.00, 0.90, 9.60, 0.20, 2.80, 120.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(42, 'INT-042', 'internal', 11, 'Poivrons grillés', 'Grilled bell peppers', 'فلفل حلو مشوي',
 26.00, 1.00, 6.00, 0.20, 2.00, 120.00, 'cooked', 0.85, 'low', '["global","algeria","france"]', 0, 1),
(43, 'INT-043', 'internal', 12, 'Banane', 'Banana', 'موز',
 89.00, 1.10, 22.80, 0.30, 2.60, 120.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(44, 'INT-044', 'internal', 12, 'Pomme', 'Apple', 'تفاح',
 52.00, 0.30, 13.80, 0.20, 2.40, 150.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(45, 'INT-045', 'internal', 12, 'Orange', 'Orange', 'برتقال',
 47.00, 0.90, 11.80, 0.10, 2.40, 150.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(46, 'INT-046', 'internal', 12, 'Dattes Deglet Nour', 'Deglet Nour dates', 'تمر دقلة نور',
 282.00, 2.50, 75.00, 0.40, 8.00, 30.00, 'ready', 1.00, 'low', '["algeria","maghreb","global"]', 0, 1),
(47, 'INT-047', 'internal', 12, 'Fraises', 'Strawberries', 'فراولة',
 32.00, 0.70, 7.70, 0.30, 2.00, 150.00, 'ready', 1.00, 'medium', '["global","algeria","france"]', 0, 1),
(48, 'INT-048', 'internal', 13, 'Huile d''olive extra vierge', 'Extra virgin olive oil', 'زيت زيتون بكر ممتاز',
 884.00, 0.00, 0.00, 100.00, 0.00, 10.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(49, 'INT-049', 'internal', 13, 'Amandes naturelles', 'Raw almonds', 'لوز طبيعي',
 579.00, 21.20, 21.60, 49.90, 12.50, 20.00, 'ready', 1.00, 'medium', '["global","algeria","france"]', 0, 1),
(50, 'INT-050', 'internal', 13, 'Beurre de cacahuète naturel', 'Natural peanut butter', 'زبدة الفول السوداني الطبيعية',
 588.00, 25.10, 20.00, 50.00, 6.00, 20.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(51, 'INT-051', 'internal', 13, 'Cacahuètes grillées sans sel', 'Roasted unsalted peanuts', 'فول سوداني محمص بدون ملح',
 585.00, 24.40, 21.30, 49.70, 8.40, 25.00, 'ready', 1.00, 'low', '["global","algeria","france"]', 0, 1),
(52, 'INT-052', 'internal', 13, 'Noix de Grenoble', 'Walnuts', 'جوز',
 654.00, 15.20, 13.70, 65.20, 6.70, 20.00, 'ready', 1.00, 'high', '["global","algeria","france"]', 0, 1)
ON DUPLICATE KEY UPDATE
  `name_fr` = VALUES(`name_fr`),
  `name_en` = VALUES(`name_en`),
  `name_ar` = VALUES(`name_ar`),
  `calories_per_100g` = VALUES(`calories_per_100g`);

SET FOREIGN_KEY_CHECKS = 1;
