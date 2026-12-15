-- 2026-12-15 (user decision): the source line under the homepage market figures is set apart, centred and smaller
-- (class .stats-source in site.css).
UPDATE content SET body = REPLACE(body, '<p>Podatki do {{market:date}}.', '<p class="stats-source">Podatki do {{market:date}}.')
 WHERE path = '/domov' AND body LIKE '%<p>Podatki do {{market:date}}.%';
