-- 003: Android obal – stav zařízení a vydání APK

ALTER TABLE devices
    ADD COLUMN apk_version_code INT UNSIGNED NULL AFTER apk_version,
    ADD COLUMN last_heartbeat_at DATETIME NULL AFTER last_seen_at;

CREATE TABLE apk_releases (
    version_code  INT UNSIGNED NOT NULL PRIMARY KEY,
    version_name  VARCHAR(32)  NOT NULL,
    file_name     VARCHAR(100) NOT NULL,
    sha256        CHAR(64)     NOT NULL,
    size_bytes    INT UNSIGNED NOT NULL,
    notes         VARCHAR(500) NULL,
    created_at    DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
