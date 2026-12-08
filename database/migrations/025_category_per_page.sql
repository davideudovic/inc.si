-- Per-category posts per page on listings (NULL = global "Posts per page" setting). Izobraževalno and Novice: 9 (3x3 grid).
ALTER TABLE categories ADD COLUMN IF NOT EXISTS per_page SMALLINT UNSIGNED NULL DEFAULT NULL AFTER show_date;
UPDATE categories SET per_page = 9 WHERE slug IN ('izobrazevalno', 'novice');
