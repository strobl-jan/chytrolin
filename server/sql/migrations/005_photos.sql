-- 005: rodinné fotky ze sdílené složky na Google Disku

CREATE TABLE photos (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    drive_id      VARCHAR(128) NOT NULL UNIQUE,
    name          VARCHAR(255) NOT NULL,
    uploader      VARCHAR(150) NULL,             -- lastModifyingUser.displayName
    drive_created DATETIME     NULL,             -- kdy se fotka objevila na Disku
    taken_at      DATETIME     NULL,             -- EXIF datum pořízení
    md5           CHAR(32)     NULL,
    file          VARCHAR(100) NULL,             -- základ názvu ve storage/photos
    width         SMALLINT UNSIGNED NULL,
    height        SMALLINT UNSIGNED NULL,
    hidden        TINYINT(1)   NOT NULL DEFAULT 0, -- skryto v adminu
    deleted_at    DATETIME     NULL,             -- smazáno na Disku
    skipped       VARCHAR(255) NULL,             -- proč se nezpracovala (např. HEIC bez podpory)
    synced_at     DATETIME     NOT NULL,
    KEY idx_photos_visible (hidden, deleted_at, drive_created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
