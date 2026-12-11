-- MCP connector (/mcp) for Claude.ai and ChatGPT: OAuth 2.1 with dynamic client registration and PKCE.
-- Whoever connects confirms an API key on /oauth/authorize; tokens act with that key's permissions and stop working
-- when the key is revoked or expires. Only SHA-256 hashes of codes and tokens are stored.
CREATE TABLE oauth_clients (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    client_id VARCHAR(64) NOT NULL,
    name VARCHAR(120) NOT NULL DEFAULT '',
    redirect_uris TEXT NOT NULL,                 -- JSON list
    created_ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_client (client_id),
    KEY idx_ip_time (created_ip, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE oauth_codes (
    code_hash CHAR(64) NOT NULL,
    client_id VARCHAR(64) NOT NULL,
    api_key_id INT UNSIGNED NOT NULL,
    redirect_uri TEXT NOT NULL,
    code_challenge VARCHAR(128) NOT NULL,
    expires_at DATETIME NOT NULL,                -- UTC, 10 minutes
    used_at DATETIME NULL,
    PRIMARY KEY (code_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE oauth_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    token_hash CHAR(64) NOT NULL,
    kind ENUM('access','refresh') NOT NULL,
    grant_id CHAR(32) NOT NULL,                  -- one connection: its access and refresh tokens share it
    client_id VARCHAR(64) NOT NULL,
    api_key_id INT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,                -- UTC
    revoked_at DATETIME NULL,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token (token_hash),
    KEY idx_grant (grant_id),
    KEY idx_key (api_key_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
