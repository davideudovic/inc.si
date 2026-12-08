-- More dark bands and the warm cream band (#FBF8F1) on the homepage and Dovoljenja (user request 2. 12. 2026).
-- Rhythm: never two dark bands in a row; global CSS only (no page CSS).
UPDATE content SET body = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(body,
    '<ul class="stats">', '<section class="is-dark" aria-label="Incrementum v številkah">\n<ul class="stats">'),
    '<li><strong>25+</strong> Let izkušenj skupaj</li>\n</ul>', '<li><strong>25+</strong> Let izkušenj skupaj</li>\n</ul>\n</section>'),
    '<section id="potek">', '<section id="potek" class="is-cream">'),
    '<section id="mnenja">', '<section id="mnenja" class="is-dark">'),
    '<section id="faq">', '<section id="faq" class="is-cream">')
 WHERE id = 1 AND body NOT LIKE '%Incrementum v številkah%';

UPDATE content SET body = REPLACE(REPLACE(body,
    '<section class="hero hero--split">', '<section class="hero hero--split is-dark">'),
    '<section>\n<p class="eyebrow">Kaj to pomeni za vas</p>', '<section class="is-cream">\n<p class="eyebrow">Kaj to pomeni za vas</p>')
 WHERE slug = 'dovoljenja' AND body NOT LIKE '%hero--split is-dark%';
