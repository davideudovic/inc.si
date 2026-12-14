-- 2026-12-14 (user decision): IP addresses are stored with page views and article votes and shown in the admin
-- (Statistics → Visitors, blacklist from there). The GDPR basis is handled at company level.
ALTER TABLE stat_views ADD COLUMN IF NOT EXISTS ip VARCHAR(45) NULL AFTER visitor;
ALTER TABLE stat_views ADD INDEX IF NOT EXISTS idx_ip (ip);
ALTER TABLE content_votes ADD COLUMN IF NOT EXISTS ip VARCHAR(45) NULL AFTER voter;
