-- Account lock after 5 failed sign-ins in a row (from any IP). The user gets an e-mail with an unlock link
-- (only its SHA-256 is stored); an administrator can also unlock in Users. Decision 8. 12. 2026.
ALTER TABLE users
    ADD COLUMN failed_logins SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_login_at,  -- failed sign-ins since the last success or unlock
    ADD COLUMN locked_at DATETIME NULL AFTER failed_logins,                             -- NULL = not locked
    ADD COLUMN unlock_token_hash CHAR(64) NULL AFTER locked_at,
    ADD COLUMN unlock_expires_at DATETIME NULL AFTER unlock_token_hash,                 -- UTC
    ADD UNIQUE KEY uq_unlock_token (unlock_token_hash);
