-- 2026-12-16: site search log (Statistics → Searches). Every search on /iskanje with the phrase, number of results
-- and the visitor's IP (user decision; the GDPR basis is handled at company level, like stat_views.ip).
-- Not logged: bots, signed-in admin users, Notrack IPs, result pages 2+ and the same IP repeating a phrase within 10 minutes.
CREATE TABLE IF NOT EXISTS stat_searches (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    day        DATE         NOT NULL,             -- site time zone
    created_at DATETIME     NOT NULL,             -- UTC
    query      VARCHAR(100) NOT NULL,             -- as typed (spaces collapsed)
    query_norm VARCHAR(100) NOT NULL,             -- lower case, no diacritics: groups "Naložbe" and "nalozbe"
    results    INT UNSIGNED NOT NULL DEFAULT 0,
    ip         VARCHAR(45)  NULL,
    referrer   VARCHAR(255) NULL,                 -- path of the page the search started on (own site only)
    PRIMARY KEY (id),
    KEY idx_day (day),
    KEY idx_norm (query_norm),
    KEY idx_ip (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
