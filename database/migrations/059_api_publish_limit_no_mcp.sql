-- 2026-12-22 (user decision): assistants connect only through the REST API (one copy-paste message); the MCP connector
-- and its OAuth tables are removed. The daily limit of a key now counts publications (api_log.published), not new drafts.
DROP TABLE IF EXISTS oauth_tokens;
DROP TABLE IF EXISTS oauth_codes;
DROP TABLE IF EXISTS oauth_clients;
ALTER TABLE api_log ADD COLUMN published TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
