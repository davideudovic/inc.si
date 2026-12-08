-- 2026-12-03: the Blog category is removed at the user's request (it never had published posts).
-- Articles live in Izobraževalno and Novice. The guard keeps this a no-op if content was added meanwhile.
DELETE FROM categories WHERE slug = 'posts' AND NOT EXISTS (SELECT 1 FROM content WHERE content.category_id = categories.id);
DELETE FROM not_found_log WHERE path LIKE '/blog%';
