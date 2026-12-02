-- 009: vlastní videa (z Google Disku nebo nahraná na server), převedená pro tablet

CREATE TABLE library_videos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    source       VARCHAR(10)  NOT NULL,          -- drive | inbox
    source_id    VARCHAR(190) NOT NULL,          -- ID souboru na Disku / název souboru ve složce inbox
    source_rev   VARCHAR(64)  NOT NULL DEFAULT '', -- md5 nebo čas změny – při změně se video převede znovu
    source_name  VARCHAR(255) NOT NULL,
    source_size  BIGINT UNSIGNED NULL,
    title        VARCHAR(200) NOT NULL,
    status       VARCHAR(10)  NOT NULL DEFAULT 'pending', -- pending | ready | error | gone
    error        VARCHAR(500) NULL,
    attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    file         VARCHAR(64)  NULL,              -- <id>.mp4 ve storage/library
    file_size    BIGINT UNSIGNED NULL,
    duration_s   INT UNSIGNED NULL,
    position_s   INT UNSIGNED NOT NULL DEFAULT 0, -- kde máma skončila
    watched_at   DATETIME     NULL,
    hidden       TINYINT(1)   NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL,
    UNIQUE KEY uq_library_source (source, source_id),
    KEY idx_library_status (status, hidden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
