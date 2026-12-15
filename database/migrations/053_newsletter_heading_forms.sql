-- 2026-12-15: 051 missed the newsletter heading - since 044 the newsletter markup lives in forms.markup (Forms → Newsletter),
-- not in templates. Same change: "Prijavite se na e-novice iz sveta financ in investiranja."
UPDATE forms SET markup = REPLACE(markup, 'Ne zamudite naslednjega dogodka.', 'Prijavite se na e-novice iz sveta financ in investiranja.')
 WHERE markup LIKE '%Ne zamudite naslednjega dogodka.%';
