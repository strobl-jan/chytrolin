-- Aktuální struktura databáze (jen pro přehled). Databázi vytvářejte přes: php server/bin/migrate.php
-- Vygenerováno z migrací 001–002 příkazem mysqldump --no-data.

/*M!999999\- enable the sandbox mode */ 

CREATE TABLE `admin_users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(64) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL,
  `last_login_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `devices` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `battery_pct` tinyint(3) unsigned DEFAULT NULL,
  `is_charging` tinyint(1) DEFAULT NULL,
  `web_version` varchar(64) DEFAULT NULL,
  `apk_version` varchar(32) DEFAULT NULL,
  `pending_action` varchar(32) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token_hash` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `events` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(150) NOT NULL,
  `note` text DEFAULT NULL,
  `starts_at` datetime NOT NULL,
  `ends_at` datetime DEFAULT NULL,
  `all_day` tinyint(1) NOT NULL DEFAULT 0,
  `recurrence` enum('none','yearly') NOT NULL DEFAULT 'none',
  `remind_minutes` int(10) unsigned DEFAULT NULL,
  `source` enum('admin','tablet','assistant') NOT NULL DEFAULT 'admin',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_events_start` (`starts_at`),
  KEY `idx_events_recurrence` (`recurrence`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `namedays` (
  `month` tinyint(3) unsigned NOT NULL,
  `day` tinyint(3) unsigned NOT NULL,
  `names` varchar(150) NOT NULL DEFAULT '',
  `note` varchar(150) DEFAULT NULL,
  PRIMARY KEY (`month`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `recipe_categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `sort` smallint(6) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `recipes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int(10) unsigned DEFAULT NULL,
  `title` varchar(150) NOT NULL,
  `ingredients` text NOT NULL,
  `steps` longtext NOT NULL,
  `minutes` smallint(5) unsigned DEFAULT NULL,
  `servings` varchar(40) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `photo` varchar(100) DEFAULT NULL,
  `status` enum('draft','published') NOT NULL DEFAULT 'published',
  `source` enum('admin','dictation','photo') NOT NULL DEFAULT 'admin',
  `search_text` text NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_recipes_category` (`category_id`),
  KEY `idx_recipes_status` (`status`),
  CONSTRAINT `fk_recipes_category` FOREIGN KEY (`category_id`) REFERENCES `recipe_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `reminders_sent` (
  `event_id` int(10) unsigned NOT NULL,
  `occurrence_date` date NOT NULL,
  `shown_at` datetime NOT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  PRIMARY KEY (`event_id`,`occurrence_date`),
  CONSTRAINT `fk_reminders_event` FOREIGN KEY (`event_id`) REFERENCES `events` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `schema_version` (
  `version` int(10) unsigned NOT NULL,
  `name` varchar(190) NOT NULL,
  `applied_at` datetime NOT NULL,
  PRIMARY KEY (`version`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
CREATE TABLE `settings` (
  `name` varchar(64) NOT NULL,
  `value` text NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


