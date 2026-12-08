-- 2026-12-07: API for AI assistants (Admin → API). REST + OpenAPI at /api/v1/.
--   api_keys  one key pair per assistant: public id (inc_pk_…) + secret (shown once, stored as SHA-256).
--             expires_at NULL = permanent; new keys work for 1 hour. can_publish 0 = drafts only.
--             instructions_read_at: every endpoint except /instructions and /openapi.json answers 428 until the
--             assistant has read the instructions once.
--   api_log   every request; before_json keeps the content row as it was before an API update (Restore in Admin → API → Log).
CREATE TABLE api_keys (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                 VARCHAR(120) NOT NULL,
    public_id            VARCHAR(40)  NOT NULL,
    secret_hash          CHAR(64)     NOT NULL,
    secret_hint          VARCHAR(8)   NOT NULL,
    can_publish          TINYINT(1)   NOT NULL DEFAULT 0,
    author_id            INT UNSIGNED DEFAULT NULL,
    expires_at           DATETIME     DEFAULT NULL,
    revoked_at           DATETIME     DEFAULT NULL,
    instructions_read_at DATETIME     DEFAULT NULL,
    last_used_at         DATETIME     DEFAULT NULL,
    last_ip              VARCHAR(45)  DEFAULT NULL,
    created_by           INT UNSIGNED DEFAULT NULL,
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_public (public_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_log (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    key_id       INT UNSIGNED DEFAULT NULL,
    method       VARCHAR(8)   NOT NULL,
    path         VARCHAR(255) NOT NULL,
    status       SMALLINT UNSIGNED NOT NULL,
    content_id   INT UNSIGNED DEFAULT NULL,
    media_id     INT UNSIGNED DEFAULT NULL,
    summary      VARCHAR(255) DEFAULT NULL,
    before_json  MEDIUMTEXT   DEFAULT NULL,
    restored_at  DATETIME     DEFAULT NULL,
    ip           VARCHAR(45)  DEFAULT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_key_time (key_id, created_at),
    KEY idx_content (content_id),
    CONSTRAINT fk_apilog_key FOREIGN KEY (key_id) REFERENCES api_keys (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
