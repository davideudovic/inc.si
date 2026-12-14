-- 2026-12-14 (user decision): the "Družbena omrežja" section is withdrawn, the idea is not ready yet.
-- Removed only while it holds no content; API keys limited to sections forget it.
DELETE FROM categories WHERE slug = 'druzbena-omrezja'
   AND NOT EXISTS (SELECT 1 FROM content c WHERE c.category_id = categories.id);
UPDATE api_keys SET categories = TRIM(BOTH ',' FROM REPLACE(CONCAT(',', categories, ','), ',druzbena-omrezja,', ','))
 WHERE categories LIKE '%druzbena-omrezja%';
