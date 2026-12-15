-- 2026-12-15 (user decision): newsletter heading "Ne zamudite naslednjega dogodka." becomes
-- "Prijavite se na e-novice iz sveta financ in investiranja." (Templates → Newsletter: footer band, article sidebar, {{block:newsletter}}).
UPDATE templates SET body = REPLACE(body, 'Ne zamudite naslednjega dogodka.', 'Prijavite se na e-novice iz sveta financ in investiranja.')
 WHERE body LIKE '%Ne zamudite naslednjega dogodka.%';
UPDATE content SET body = REPLACE(body, 'Ne zamudite naslednjega dogodka.', 'Prijavite se na e-novice iz sveta financ in investiranja.')
 WHERE body LIKE '%Ne zamudite naslednjega dogodka.%';
