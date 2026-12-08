-- "Sign out other devices": a session is valid only while its stored version equals the user's.
-- Changing the password or pressing "Sign out other devices" increments it.
ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER is_active;
ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL AFTER session_version;
