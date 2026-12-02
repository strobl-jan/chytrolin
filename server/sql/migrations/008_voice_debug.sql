-- Ladění poslechu: jak začala a skončila nahrávka (a volitelně samotná nahrávka na pár dní).
ALTER TABLE assistant_log
    ADD COLUMN source     VARCHAR(10)  NULL AFTER mode,          -- wake | button | follow
    ADD COLUMN wake_text  VARCHAR(120) NULL AFTER source,        -- co rozpoznávač slyšel jako oslovení
    ADD COLUMN end_reason VARCHAR(12)  NULL AFTER wake_text,     -- silence | max | manual
    ADD COLUMN rec_ms     INT UNSIGNED NULL AFTER end_reason,    -- délka nahrávky
    ADD COLUMN speech_ms  INT UNSIGNED NULL AFTER rec_ms,        -- za jak dlouho od startu začala řeč
    ADD COLUMN levels     VARCHAR(40)  NULL AFTER speech_ms,     -- šum / práh / max hlasitost
    ADD COLUMN audio_file VARCHAR(60)  NULL AFTER levels;        -- jen při zapnutém ladění
