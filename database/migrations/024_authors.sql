-- Authors: users get an optional photo, title, short bio and a public profile page in the "Avtorji" category.
-- Role "author" = public profile only (no sign-in): email and password are optional for them.
ALTER TABLE users
    MODIFY email VARCHAR(190) NULL,
    ADD COLUMN job_title VARCHAR(160) NOT NULL DEFAULT '' AFTER name,
    ADD COLUMN bio VARCHAR(600) NOT NULL DEFAULT '' AFTER job_title,
    ADD COLUMN avatar_media_id INT UNSIGNED NULL AFTER bio,
    ADD COLUMN is_organization TINYINT(1) NOT NULL DEFAULT 0 AFTER avatar_media_id,
    ADD COLUMN profile_content_id INT UNSIGNED NULL AFTER is_organization,
    ADD UNIQUE KEY uq_users_profile (profile_content_id),
    ADD CONSTRAINT fk_users_avatar FOREIGN KEY (avatar_media_id) REFERENCES media (id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_users_profile FOREIGN KEY (profile_content_id) REFERENCES content (id) ON DELETE SET NULL;

INSERT INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, sort_order)
SELECT 'Avtorji', 'avtorji', 'avtorji', 'Strokovnjaki Incrementuma, ki pišejo naše novice in izobraževalne vsebine.', 0, 1, 0, 7 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'avtorji');
