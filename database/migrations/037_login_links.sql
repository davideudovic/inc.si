-- Sign-in links: an invite for a new user or a reset by another administrator. A link works for 3 days and may be used
-- several times; after that the user must have set a password. There is no self-service "forgot password".
CREATE TABLE user_login_links (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    purpose ENUM('invite','reset') NOT NULL,
    expires_at DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    uses INT UNSIGNED NOT NULL DEFAULT 0,
    last_used_at DATETIME NULL,
    closed_at DATETIME NULL,
    closed_reason VARCHAR(60) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token (token_hash),
    KEY idx_user (user_id, closed_at),
    CONSTRAINT fk_link_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1 = signed in with a link and has not chosen a password yet (password_hash holds an unusable random value).
ALTER TABLE users ADD COLUMN needs_password TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash;
