-- 2026-12-22 (user decision): new article section "INC Varuh" at /inc-varuh, next to Novice and Izobraževalno.
-- Dated articles like the other two; the user moves some existing articles there. API keys: ApiGuide::CATEGORY_SLUGS.
INSERT IGNORE INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, per_page, sort_order)
VALUES ('INC Varuh', 'inc-varuh', 'inc-varuh', 'Članki INC Varuh.', 0, 1, 1, 9, 6);
