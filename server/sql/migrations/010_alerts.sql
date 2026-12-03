-- 010: upozornění / odpočty („upozorni mě za 10 minut“, „připomeň mi ve 20:00 léky“)

CREATE TABLE alerts (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    label        VARCHAR(150) NOT NULL DEFAULT '',   -- co připomenout; prázdné = jen budík
    due_at       DATETIME     NOT NULL,
    source       VARCHAR(10)  NOT NULL DEFAULT 'voice', -- voice | tablet
    snoozes      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_at   DATETIME     NOT NULL,
    dismissed_at DATETIME     NULL,
    KEY idx_alerts_active (dismissed_at, due_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
