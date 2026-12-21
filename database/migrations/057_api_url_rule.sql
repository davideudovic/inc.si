-- 2026-12-21 (user decision): no separate "lock URL" permission. URL of a draft: any key may change it;
-- URL of published content: only a key that may publish (301 from the old URL is added automatically).
ALTER TABLE api_keys DROP COLUMN lock_seo;
