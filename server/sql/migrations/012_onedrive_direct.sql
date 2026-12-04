-- 012: fotky a videa zůstávají jen na OneDrivu – server si pamatuje jen seznam.
-- Seznamy se smažou a cron je načte znovu (rozkoukaná místa ve videích se tím vynulují).

DELETE FROM photos;
ALTER TABLE photos
    DROP INDEX idx_photos_visible,
    DROP COLUMN file,
    DROP COLUMN width,
    DROP COLUMN height,
    DROP COLUMN skipped,
    DROP COLUMN deleted_at,
    DROP COLUMN taken_at,
    ADD KEY idx_photos_visible (hidden, added_at);

DELETE FROM library_videos;
ALTER TABLE library_videos
    DROP COLUMN file,
    DROP COLUMN file_size,
    ADD COLUMN play_path VARCHAR(255) NULL AFTER attempts,        -- co tablet hraje (cesta ve složce videí na OneDrivu)
    ADD COLUMN converted TINYINT(1) NOT NULL DEFAULT 0 AFTER play_path; -- 1 = převedená kopie v _prevedeno_pro_tablet/
