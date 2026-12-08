-- Article sections in the menu: "Izobraževalno" (/izobrazevalno) and "Novice" (/novice), dated like blog posts.
INSERT INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, sort_order)
SELECT 'Izobraževalno', 'izobrazevalno', 'izobrazevalno', 'Izobraževalni članki o kriptosredstvih, naložbah in osebnih financah.', 0, 1, 1, 4
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE url_prefix = 'izobrazevalno');
INSERT INTO categories (name, slug, url_prefix, description, noindex, in_sitemap, show_date, sort_order)
SELECT 'Novice', 'novice', 'novice', 'Novice s kripto in finančnih trgov ter iz Incrementuma.', 0, 1, 1, 5
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE url_prefix = 'novice');

UPDATE templates SET body = REPLACE(body, '  <li><a href="/#kontakt">Kontakt</a></li>',
    '  <li><a href="/izobrazevalno">Izobraževalno</a></li>\n  <li><a href="/novice">Novice</a></li>\n  <li><a href="/#kontakt">Kontakt</a></li>')
 WHERE tkey = 'menu' AND body NOT LIKE '%href="/novice"%';
