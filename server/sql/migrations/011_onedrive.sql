-- 011: Google Disk skončil, fotky i videa jdou z OneDrivu přes rclone.
-- Záznamy z Google Disku se smažou (soubory v storage/photos a storage/library zůstanou jako neškodné zbytky).

DELETE FROM library_videos WHERE source = 'drive';
DELETE FROM photos;

ALTER TABLE photos
    DROP INDEX idx_photos_visible,
    DROP INDEX drive_id,
    CHANGE drive_id      source_id  VARCHAR(190) NOT NULL,          -- cesta k souboru ve složce na OneDrivu
    CHANGE drive_created added_at   DATETIME     NULL,              -- kdy jsme fotku poprvé uviděli
    CHANGE md5           source_rev VARCHAR(64)  NULL,              -- velikost + čas změny (při změně znovu zpracovat)
    ADD UNIQUE KEY uq_photos_source (source_id),
    ADD KEY idx_photos_visible (hidden, deleted_at, added_at);
