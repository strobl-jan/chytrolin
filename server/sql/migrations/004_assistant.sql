-- 004: hlasový asistent – log dotazů (retence 30 dní) a akce čekající na potvrzení

CREATE TABLE assistant_log (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    device_id      INT UNSIGNED NULL,
    created_at     DATETIME     NOT NULL,
    mode           ENUM('query','dictation','photo','confirm') NOT NULL DEFAULT 'query',
    transcript     TEXT         NULL,
    reply          TEXT         NULL,
    tools          VARCHAR(500) NULL,
    status         ENUM('ok','error','limit','off') NOT NULL DEFAULT 'ok',
    error          VARCHAR(500) NULL,
    duration_ms    INT UNSIGNED NULL,
    input_tokens   INT UNSIGNED NULL,
    output_tokens  INT UNSIGNED NULL,
    KEY idx_log_created (created_at),
    KEY idx_log_device (device_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

CREATE TABLE assistant_pending (
    token       CHAR(32)     NOT NULL PRIMARY KEY,
    device_id   INT UNSIGNED NOT NULL,
    tool        VARCHAR(40)  NOT NULL,
    args        TEXT         NOT NULL,          -- JSON
    summary     VARCHAR(500) NOT NULL,
    created_at  DATETIME     NOT NULL,
    expires_at  DATETIME     NOT NULL,
    KEY idx_pending_device (device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
