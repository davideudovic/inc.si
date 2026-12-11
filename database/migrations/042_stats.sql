-- Own visitor statistics (decision 11. 12. 2026): no cookies for counting; a visitor is a daily-rotating hash of
-- IP + browser (the IP itself is never stored). Visitors who allow analytics cookies also send a long-term random id
-- (localStorage inc_vid) for new vs returning. Views are counted only from browsers that run the page script;
-- bots are kept apart in stat_bots. Kept forever (decision).
CREATE TABLE stat_views (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    day DATE NOT NULL,                              -- site time zone
    created_at DATETIME NOT NULL,                   -- UTC
    path VARCHAR(255) NOT NULL,
    content_id INT UNSIGNED NULL,
    visitor CHAR(16) NOT NULL,                      -- hash(daily salt, IP, user agent); changes every day
    session CHAR(16) NOT NULL,                      -- views of a visitor less than 30 minutes apart
    session_start TINYINT(1) NOT NULL DEFAULT 0,    -- first view of the session (entry page, source)
    returning_id CHAR(16) NULL,                     -- only with analytics consent
    source VARCHAR(20) NOT NULL DEFAULT 'Direct',   -- Direct, Search, Social, AI assistants, E-mail, Campaign, Referral, Internal
    referrer_host VARCHAR(120) NULL,
    utm_source VARCHAR(80) NULL,
    utm_medium VARCHAR(80) NULL,
    utm_campaign VARCHAR(120) NULL,
    device VARCHAR(10) NOT NULL DEFAULT 'desktop',
    browser VARCHAR(20) NOT NULL DEFAULT '',
    os VARCHAR(20) NOT NULL DEFAULT '',
    engaged_ms INT UNSIGNED NOT NULL DEFAULT 0,     -- active time on the page (tab visible, recent interaction)
    token CHAR(16) NOT NULL,                        -- lets the page report its time for this view only
    PRIMARY KEY (id),
    KEY idx_day (day),
    KEY idx_day_path (day, path),
    KEY idx_visitor (visitor, created_at),
    KEY idx_session (session)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stat_bots (
    day DATE NOT NULL,
    bot VARCHAR(60) NOT NULL,
    kind VARCHAR(20) NOT NULL,                      -- search, ai, seo, social, monitor, automated, other
    path VARCHAR(255) NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (day, bot, path),
    KEY idx_bot (bot, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
