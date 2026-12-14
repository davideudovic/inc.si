-- 2026-12-14
-- 1) 404 & Redirects: individual hits of a 404 path (time, IP, browser, referrer) so scanners can be blacklisted.
--    Personal data (IP): kept 30 days (cron) and at most 50 latest hits per path (user decision 14. 12. 2026).
CREATE TABLE IF NOT EXISTS not_found_hits (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    log_id     INT UNSIGNED NOT NULL,
    ip         VARCHAR(45)  NOT NULL,
    user_agent VARCHAR(255) NULL,
    referrer   VARCHAR(500) NULL,
    created_at DATETIME     NOT NULL,             -- UTC
    PRIMARY KEY (id),
    KEY idx_log (log_id, id),
    KEY idx_ip (ip),
    KEY idx_created (created_at),
    CONSTRAINT fk_nfh_log FOREIGN KEY (log_id) REFERENCES not_found_log(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Reader feedback under articles (like / dislike). No IP and no cookie: the voter is the same daily hash as in
--    Statistics; the browser remembers its own vote in localStorage. Counts are shown only in the admin.
CREATE TABLE IF NOT EXISTS content_votes (
    content_id INT UNSIGNED NOT NULL,
    day        DATE         NOT NULL,             -- site time zone
    voter      CHAR(16)     NOT NULL,             -- hash(daily salt, IP, user agent)
    vote       TINYINT      NOT NULL,             -- 1 = like, -1 = dislike
    created_at DATETIME     NOT NULL,             -- UTC
    PRIMARY KEY (content_id, day, voter),
    KEY idx_day (day),
    CONSTRAINT fk_vote_content FOREIGN KEY (content_id) REFERENCES content(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) New public, dated article section "Družbena omrežja" (/druzbena-omrezja), listed in /objave like Novice.
--    Withdrawn the same day (idea not ready): removed again by 050_remove_druzbena_omrezja.sql.
INSERT INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, per_page, sort_order)
SELECT 'Družbena omrežja', 'druzbena-omrezja', 'druzbena-omrezja', 'Objave Incrementuma z družbenih omrežij.', 0, 1, 1, 9, 6
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE slug = 'druzbena-omrezja' OR url_prefix = 'druzbena-omrezja');
