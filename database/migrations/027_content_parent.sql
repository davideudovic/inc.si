-- Parent-child content (2026-12-03): a child's URL is its parent's URL + its own slug (/posvet/hvala).
-- Category still decides listing, noindex and sitemap. Deleting a parent moves its children up one level (app code).
ALTER TABLE content ADD COLUMN IF NOT EXISTS parent_id INT UNSIGNED NULL DEFAULT NULL AFTER category_id;
ALTER TABLE content ADD CONSTRAINT fk_content_parent FOREIGN KEY (parent_id) REFERENCES content (id) ON DELETE SET NULL;
