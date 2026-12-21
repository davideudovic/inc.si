-- 2026-12-21 (user decision): old WordPress tag and date archives answer 410 Gone (Settings -> 404 -> Gone patterns).
-- Their entries leave the 404 log; new hits are not logged.
INSERT IGNORE INTO settings (name, value) VALUES ('gone_patterns', '/tag/*\n/[12][0-9][0-9][0-9]/*');
DELETE h FROM not_found_hits h JOIN not_found_log l ON l.id = h.log_id
 WHERE l.path LIKE '/tag/%' OR l.path REGEXP '^/[12][0-9]{3}/';
DELETE FROM not_found_log WHERE path LIKE '/tag/%' OR path REGEXP '^/[12][0-9]{3}/';
