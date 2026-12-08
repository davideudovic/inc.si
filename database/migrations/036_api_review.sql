-- API: page JavaScript from an AI assistant waits for a person (pending_js), as does publishing content that carries it
-- (pending_publish). The author is chosen per publication, so keys no longer carry one.
ALTER TABLE content
    ADD COLUMN pending_js MEDIUMTEXT NULL AFTER js,
    ADD COLUMN pending_publish TINYINT(1) NOT NULL DEFAULT 0 AFTER pending_js,
    ADD COLUMN pending_key_id INT UNSIGNED NULL AFTER pending_publish,
    ADD COLUMN pending_at DATETIME NULL AFTER pending_key_id;
ALTER TABLE api_keys DROP COLUMN author_id;
