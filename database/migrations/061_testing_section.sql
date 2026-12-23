-- 2026-12-23 (user decision): the "INC Varuh" section was a mistake. It becomes "Testing" at /test: opened only with a
-- password (Settings -> General), never in search engines, sitemap, /objave or other lists; the API publishes there directly.
ALTER TABLE categories ADD COLUMN is_testing TINYINT(1) NOT NULL DEFAULT 0 AFTER show_date;
UPDATE categories SET name = 'Testing', slug = 'testing', url_prefix = 'test', description = 'Testne vsebine, dostopne samo z geslom.',
       noindex = 1, in_sitemap = 0, is_testing = 1 WHERE slug = 'inc-varuh';

-- URLs /inc-varuh/... -> /test/...: older redirects point straight to the new URL, published items get a 301.
UPDATE redirects SET target_url = CONCAT('/test', SUBSTRING(target_url, 11)) WHERE target_url = '/inc-varuh' OR target_url LIKE '/inc-varuh/%';
INSERT INTO redirects (source_path, target_url, status_code, is_auto)
SELECT c.path, CONCAT('/test', SUBSTRING(c.path, 11)), 301, 1 FROM content c JOIN categories cat ON cat.id = c.category_id
 WHERE cat.is_testing = 1 AND c.status = 'published' AND c.path LIKE '/inc-varuh/%'
ON DUPLICATE KEY UPDATE target_url = VALUES(target_url), status_code = 301;
INSERT IGNORE INTO redirects (source_path, target_url, status_code, is_auto) VALUES ('/inc-varuh', '/test', 301, 1);
UPDATE content c JOIN categories cat ON cat.id = c.category_id
   SET c.path = CONCAT('/test', SUBSTRING(c.path, 11)) WHERE cat.is_testing = 1 AND c.path LIKE '/inc-varuh/%';
UPDATE content c JOIN categories cat ON cat.id = c.category_id
   SET c.body = REPLACE(REPLACE(c.body, 'href="/inc-varuh/', 'href="/test/'), 'href="/inc-varuh"', 'href="/test"') WHERE cat.is_testing = 1;

-- Public articles must not send readers to a locked section: the three sentences linking to it go.
UPDATE content SET body = REPLACE(body, ' O varni hrambi pišemo tudi v rubriki <a href="/inc-varuh">INC Varuh</a>.', '') WHERE path = '/izobrazevalno/kako-kupiti-bitcoin';
UPDATE content SET body = REPLACE(body, ' Več o tem v rubriki <a href="/inc-varuh">INC Varuh</a>.', '') WHERE path = '/izobrazevalno/kako-prodati-bitcoin';
UPDATE content SET body = REPLACE(body, ' O varnosti pišemo v rubriki <a href="/inc-varuh">INC Varuh</a>.', '') WHERE body LIKE '%O varnosti pišemo v rubriki <a href="/inc-varuh">%';

-- Menu entry.
UPDATE templates SET body = REGEXP_REPLACE(body, '[ \\t]*<li><a href="/objave\\?vrsta=inc-varuh">INC Varuh</a></li>\\r?\\n?', '') WHERE tkey = 'menu';

-- API keys limited to certain sections.
UPDATE api_keys SET categories = REPLACE(categories, 'inc-varuh', 'testing') WHERE categories LIKE '%inc-varuh%';

-- Content rules for assistants (Admin -> API -> Instructions).
UPDATE settings SET value = REPLACE(REPLACE(REPLACE(value,
  '> Version 0.4.', '> Version 0.5.'),
  '- **Sections:** `/novice/` (news, short, dated) and `/izobrazevalno/` (evergreen explainers).',
  '- **Sections:** `/novice/` (news, short, dated) and `/izobrazevalno/` (evergreen explainers). `/test/` (category `testing`) is only for tests: behind a password, never in search engines or lists.'),
  '**Editing:** only the pages named in the prompt;',
  '**Testing:** when the prompt asks for a test, create it in category `testing`. It is published at once at `/test/<slug>`, also when your key may otherwise only save drafts, and opens only with the testing password. If the test needs page CSS or JavaScript, say what the code does, ask for a yes and only then send it with `confirm_code: true`. Never link to `/test/` from public content. To move a finished test to a public section, change `category`; it becomes a draft there until it is published. In the report, say that the page needs the testing password.\n\n**Editing:** only the pages named in the prompt;')
 WHERE name = 'api_rules';
UPDATE settings SET value = REPLACE(value, '`<script>` or page CSS/JS; if something', '`<script>` or page CSS/JS (exception: page CSS/JS in category `testing`, see below); if something') WHERE name = 'api_rules';
