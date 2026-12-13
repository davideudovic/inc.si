-- Settings → IPs (2026-12-13): notrack_ips (our offices, no statistics or trackers) and blacklist_ips (403).
-- The office address is added to Notrack on request.
INSERT INTO settings (name, value) VALUES ('notrack_ips', '213.172.234.77 # pisarna')
ON DUPLICATE KEY UPDATE value = IF(value = '', VALUES(value), value);
INSERT IGNORE INTO settings (name, value) VALUES ('blacklist_ips', '');
