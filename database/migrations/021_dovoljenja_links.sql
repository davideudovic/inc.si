-- Dovoljenja page (/dovoljenja): in the menu after "Strategije", linked from the homepage licence band and the footer.
UPDATE templates SET body = REPLACE(body, '  <li><a href="/#strategije">Strategije</a></li>',
    '  <li><a href="/#strategije">Strategije</a></li>\n  <li><a href="/dovoljenja">Dovoljenja</a></li>')
 WHERE tkey = 'menu' AND body NOT LIKE '%href="/dovoljenja"%';

UPDATE templates SET body = REPLACE(body, '<p><strong>Dovoljenje ATVP</strong><br>št. 4092-1/2025-20, izdano 6. 11. 2025</p>',
    '<p><strong>Dovoljenje ATVP</strong><br>št. 4092-1/2025-20, izdano 6. 11. 2025</p>\n<p><a href="/dovoljenja">Več o dovoljenjih</a></p>')
 WHERE tkey = 'footer' AND body NOT LIKE '%href="/dovoljenja"%';

UPDATE content SET body = REPLACE(body, '<li><strong>MiCA</strong><span>Uredba (EU) o trgih kriptosredstev</span></li>\n</ul>\n</section>',
    '<li><strong>MiCA</strong><span>Uredba (EU) o trgih kriptosredstev</span></li>\n</ul>\n<p><a class="btn btn-outline" href="/dovoljenja">Več o dovoljenjih</a></p>\n</section>')
 WHERE id = 1 AND body NOT LIKE '%href="/dovoljenja"%';

UPDATE content SET body = REPLACE(body, 'MiCA zavezuje ponudnike k ločevanju sredstev strank od lastnih. Vaš denar ni nikoli izpostavljen poslovnemu tveganju podjetja.',
    'MiCA zavezuje ponudnike k ločevanju sredstev strank od lastnih. Vaša sredstva zato niso del premoženja podjetja.')
 WHERE slug = 'dovoljenja';
