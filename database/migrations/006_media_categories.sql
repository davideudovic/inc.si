CREATE TABLE IF NOT EXISTS media_categories (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(80)  NOT NULL,
    slug       VARCHAR(80)  NOT NULL UNIQUE,
    sort_order INT          NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO media_categories (name, slug, sort_order) VALUES
 ('Stock', 'stock', 1), ('Fotografije', 'fotografije', 2), ('Ikone', 'ikone', 3),
 ('Logotipi', 'logotipi', 4), ('Grafike', 'grafike', 5), ('Video', 'video', 6);

ALTER TABLE media ADD COLUMN category_id INT UNSIGNED NULL AFTER kind;
ALTER TABLE media ADD CONSTRAINT fk_media_category FOREIGN KEY (category_id) REFERENCES media_categories(id) ON DELETE SET NULL;
ALTER TABLE media ADD INDEX idx_category (category_id);

-- Existing files from incgrowth.eu: photos of people/events → Fotografije; promo graphics → Grafike.
UPDATE media SET category_id = (SELECT id FROM media_categories WHERE slug = 'fotografije') WHERE path REGEXP '(klinec|pucelj|marinc|samotorcan|culk|gospeti|vecer|podkast|predavanje|konferenci)';
UPDATE media SET category_id = (SELECT id FROM media_categories WHERE slug = 'grafike') WHERE path REGEXP '(incrementum-kriptosredstva|incrementum-predstavitev)'
