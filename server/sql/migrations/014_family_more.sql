-- 014: odpovědi mámy, srdíčka u fotek, notifikace do mobilu (Web Push), nákupní seznam,
--      zajímavosti (Dobré ráno), pokračování YouTube videí.

ALTER TABLE messages
    ADD COLUMN from_mom TINYINT(1)   NOT NULL DEFAULT 0 AFTER user_id,   -- 1 = odpověď mámy (user_id = komu)
    ADD COLUMN reply_to INT UNSIGNED NULL AFTER from_mom,
    ADD KEY idx_messages_user (user_id, created_at);

ALTER TABLE photos
    ADD COLUMN liked_at DATETIME NULL AFTER uploaded_by;                -- máma dala srdíčko

ALTER TABLE family_users
    ADD COLUMN can_shopping  TINYINT(1) NOT NULL DEFAULT 1 AFTER can_messages,
    ADD COLUMN notify_tablet TINYINT(1) NOT NULL DEFAULT 0 AFTER can_shopping;  -- upozornění na stav tabletu

CREATE TABLE push_subscriptions (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    endpoint    VARCHAR(600) NOT NULL,
    endpoint_hash CHAR(64)   NOT NULL UNIQUE,
    p256dh      VARCHAR(120) NOT NULL,
    auth        VARCHAR(40)  NOT NULL,
    user_agent  VARCHAR(200) NULL,
    created_at  DATETIME     NOT NULL,
    last_ok_at  DATETIME     NULL,
    fail_count  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    KEY idx_push_user (user_id),
    CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES family_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE shopping_items (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    text        VARCHAR(120) NOT NULL,
    added_by    VARCHAR(60)  NULL,                 -- NULL = máma (tablet / Chytrolín)
    created_at  DATETIME     NOT NULL,
    done_at     DATETIME     NULL,                 -- koupeno
    done_by     VARCHAR(60)  NULL,
    KEY idx_shopping_done (done_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE facts (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category       VARCHAR(30)  NOT NULL,
    text           VARCHAR(600) NOT NULL,
    active         TINYINT(1)   NOT NULL DEFAULT 1,
    shown_count    INT UNSIGNED NOT NULL DEFAULT 0,
    last_shown_on  DATE         NULL,
    created_at     DATETIME     NOT NULL,
    KEY idx_facts_pick (active, shown_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE youtube_positions (
    youtube_id  VARCHAR(20)  NOT NULL PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    position_s  INT UNSIGNED NOT NULL DEFAULT 0,
    duration_s  INT UNSIGNED NULL,
    updated_at  DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
