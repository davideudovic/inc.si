-- Mnenja page (/mnenja) in the menu after "Dovoljenja"; old WordPress URL redirects to it.
UPDATE templates SET body = REPLACE(body, '  <li><a href="/dovoljenja">Dovoljenja</a></li>',
    '  <li><a href="/dovoljenja">Dovoljenja</a></li>\n  <li><a href="/mnenja">Mnenja</a></li>')
 WHERE tkey = 'menu' AND body NOT LIKE '%href="/mnenja"%';
INSERT INTO redirects (source_path, target_url, status_code, is_auto)
SELECT '/mnenja-in-izkusnje', '/mnenja', 301, 0 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM redirects WHERE source_path = '/mnenja-in-izkusnje');
