-- 013: rodinná appka v mobilu (/rodina/) – účty rodiny, přihlášení, zprávy pro mámu, kdo přidal událost.

CREATE TABLE family_users (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(60)  NOT NULL,                 -- jak se ukáže mámě („Jan ti posílá zprávu“)
    username       VARCHAR(60)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    can_calendar   TINYINT(1)   NOT NULL DEFAULT 1,
    can_photos     TINYINT(1)   NOT NULL DEFAULT 1,
    can_messages   TINYINT(1)   NOT NULL DEFAULT 1,
    active         TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL,
    last_login_at  DATETIME     NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE family_sessions (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    token_hash    CHAR(64)     NOT NULL UNIQUE,            -- sha256 tokenu z cookie
    user_agent    VARCHAR(200) NULL,
    created_at    DATETIME     NOT NULL,
    last_seen_at  DATETIME     NOT NULL,
    expires_at    DATETIME     NOT NULL,
    KEY idx_family_sessions_user (user_id),
    CONSTRAINT fk_family_sessions_user FOREIGN KEY (user_id) REFERENCES family_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE messages (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NULL,                       -- odesílatel z rodiny
    sender_name   VARCHAR(60)  NOT NULL,
    kind          VARCHAR(10)  NOT NULL,                   -- voice | text
    text          VARCHAR(1000) NULL,
    file          VARCHAR(64)  NULL,                       -- hlasová zpráva ve storage/messages
    mime          VARCHAR(40)  NULL,
    duration_s    SMALLINT UNSIGNED NULL,
    created_at    DATETIME     NOT NULL,
    shown_at      DATETIME     NULL,                       -- tablet ji ukázal
    heard_at      DATETIME     NULL,                       -- máma ji přehrála / potvrdila
    KEY idx_messages_heard (heard_at, created_at),
    CONSTRAINT fk_messages_user FOREIGN KEY (user_id) REFERENCES family_users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

ALTER TABLE events
    MODIFY source ENUM('admin','tablet','assistant','family') NOT NULL DEFAULT 'admin',
    ADD COLUMN created_by VARCHAR(60) NULL AFTER source;

ALTER TABLE photos
    ADD COLUMN uploaded_by INT UNSIGNED NULL AFTER uploader;   -- nahráno z rodinné appky (kdo smí smazat)
