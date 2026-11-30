-- 006: párování tabletu krátkým kódem (zadává se na tabletu, platí 30 minut)
ALTER TABLE devices
    ADD COLUMN pair_code_hash CHAR(64) NULL AFTER token_hash,
    ADD COLUMN pair_code_expires DATETIME NULL AFTER pair_code_hash;
