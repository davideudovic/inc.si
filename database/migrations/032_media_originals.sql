-- 2026-12-07: keep the original upload when an image is made web-ready (ImageOptimizer).
--   original_path  /uploads/originals/YYYY/MM/<name>-<random>.<ext>; the random part keeps it from being guessed
--                  from the public file name. Linked from Admin → Media → file. NULL = the file was stored as uploaded.
ALTER TABLE media ADD COLUMN original_path VARCHAR(255) DEFAULT NULL AFTER path,
                  ADD COLUMN original_size INT UNSIGNED DEFAULT NULL AFTER original_path;
