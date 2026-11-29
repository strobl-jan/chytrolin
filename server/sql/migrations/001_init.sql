-- 001: základní tabulky fáze 1
-- Časy jsou v místním čase (Europe/Prague), DATETIME bez zóny.

CREATE TABLE settings (
    name        VARCHAR(64)  NOT NULL PRIMARY KEY,
    value       TEXT         NOT NULL,          -- JSON
    updated_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE admin_users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    username       VARCHAR(64)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    created_at     DATETIME     NOT NULL,
    last_login_at  DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE devices (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    token_hash      CHAR(64)     NOT NULL UNIQUE,   -- sha256 tokenu, token sám se neukládá
    created_at      DATETIME     NOT NULL,
    last_seen_at    DATETIME     NULL,
    last_ip         VARCHAR(45)  NULL,
    battery_pct     TINYINT UNSIGNED NULL,          -- plní heartbeat (fáze 2)
    is_charging     TINYINT(1)   NULL,
    web_version     VARCHAR(64)  NULL,
    apk_version     VARCHAR(32)  NULL,
    pending_action  VARCHAR(32)  NULL               -- např. 'reload' z adminu
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE events (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(150) NOT NULL,
    note            TEXT         NULL,
    starts_at       DATETIME     NOT NULL,
    ends_at         DATETIME     NULL,              -- u celodenních poslední den (včetně)
    all_day         TINYINT(1)   NOT NULL DEFAULT 0,
    recurrence      ENUM('none','yearly') NOT NULL DEFAULT 'none',
    remind_minutes  INT UNSIGNED NULL,              -- NULL = bez připomenutí
    source          ENUM('admin','tablet','assistant') NOT NULL DEFAULT 'admin',
    created_at      DATETIME     NOT NULL,
    updated_at      DATETIME     NOT NULL,
    KEY idx_events_start (starts_at),
    KEY idx_events_recurrence (recurrence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE reminders_sent (
    event_id         INT UNSIGNED NOT NULL,
    occurrence_date  DATE         NOT NULL,
    shown_at         DATETIME     NOT NULL,
    acknowledged_at  DATETIME     NULL,
    PRIMARY KEY (event_id, occurrence_date),
    CONSTRAINT fk_reminders_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE recipe_categories (
    id    INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(80)  NOT NULL UNIQUE,
    sort  SMALLINT     NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE recipes (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id  INT UNSIGNED NULL,
    title        VARCHAR(150) NOT NULL,
    ingredients  TEXT         NOT NULL,             -- jedna surovina na řádek
    steps        LONGTEXT     NOT NULL,             -- JSON pole kroků
    minutes      SMALLINT UNSIGNED NULL,
    servings     VARCHAR(40)  NULL,
    note         TEXT         NULL,
    photo        VARCHAR(100) NULL,                 -- základ názvu souboru ve storage/recipes
    status       ENUM('draft','published') NOT NULL DEFAULT 'published',
    source       ENUM('admin','dictation','photo') NOT NULL DEFAULT 'admin',
    search_text  TEXT         NOT NULL,             -- bez diakritiky, pro hledání
    created_at   DATETIME     NOT NULL,
    updated_at   DATETIME     NOT NULL,
    KEY idx_recipes_category (category_id),
    KEY idx_recipes_status (status),
    CONSTRAINT fk_recipes_category FOREIGN KEY (category_id) REFERENCES recipe_categories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

INSERT INTO recipe_categories (name, sort) VALUES
    ('Polévky', 10),
    ('Hlavní jídla', 20),
    ('Přílohy', 30),
    ('Saláty', 40),
    ('Moučníky a buchty', 50),
    ('Cukroví', 60),
    ('Ostatní', 90);
