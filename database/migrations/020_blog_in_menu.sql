-- Blog stays (user decision 2026-12-02): longer analyses, opinions and company news; shown in the menu after "Novice".
UPDATE categories SET description = 'Daljše analize, mnenja in novice iz Incrementuma.', sort_order = 6 WHERE url_prefix = 'blog';
UPDATE templates SET body = REPLACE(body, '  <li><a href="/novice">Novice</a></li>',
    '  <li><a href="/novice">Novice</a></li>\n  <li><a href="/blog">Blog</a></li>')
 WHERE tkey = 'menu' AND body NOT LIKE '%href="/blog"%';
