-- Per-key permissions for the content API (Admin -> API).
ALTER TABLE api_keys
    ADD COLUMN author_id INT UNSIGNED NULL AFTER can_publish,                       -- fixed author of everything the key writes; NULL = the assistant chooses
    ADD COLUMN can_create TINYINT(1) NOT NULL DEFAULT 1 AFTER author_id,             -- may create new articles/pages
    ADD COLUMN edit_scope ENUM('none','own','author','all') NOT NULL DEFAULT 'own' AFTER can_create, -- which existing content it may change
    ADD COLUMN categories VARCHAR(255) NOT NULL DEFAULT '' AFTER edit_scope,          -- allowed category slugs, comma separated; '' = all API categories
    ADD COLUMN can_automations TINYINT(1) NOT NULL DEFAULT 0 AFTER categories,        -- forms and e-mail automations
    ADD COLUMN review_live TINYINT(1) NOT NULL DEFAULT 1 AFTER can_automations,       -- changes to published content wait for an administrator
    ADD COLUMN lock_seo TINYINT(1) NOT NULL DEFAULT 1 AFTER review_live,              -- may not change URL (slug, parent, category) of existing content
    ADD COLUMN notify_admins TINYINT(1) NOT NULL DEFAULT 0 AFTER lock_seo,           -- e-mail administrators on every create/change
    ADD COLUMN daily_limit SMALLINT UNSIGNED NULL AFTER notify_admins;               -- new items per 24 hours; NULL = no limit

ALTER TABLE content
    ADD COLUMN created_by_key_id INT UNSIGNED NULL AFTER pending_at,                 -- API key that created the item (edit scope "own", daily limit)
    ADD COLUMN pending_changes MEDIUMTEXT NULL AFTER created_by_key_id,              -- JSON {key_id, at, fields}: API changes to a published item awaiting approval
    ADD KEY idx_created_by_key (created_by_key_id);

-- Items created through the API so far, from the request log.
UPDATE content c
JOIN (SELECT content_id, MIN(key_id) AS key_id FROM api_log
      WHERE method = 'POST' AND path = '/api/v1/content' AND status = 201 AND content_id IS NOT NULL AND key_id IS NOT NULL
      GROUP BY content_id) l ON l.content_id = c.id
SET c.created_by_key_id = l.key_id;

-- Existing keys start restricted (decision 8. 12. 2026): drafts only, edit only what they created, no automations,
-- changes to live content need approval, URL locked. Loosen per key in Admin -> API.
UPDATE api_keys SET can_publish = 0, can_create = 1, edit_scope = 'own', categories = '', can_automations = 0,
                    review_live = 1, lock_seo = 1, notify_admins = 0, daily_limit = NULL;
