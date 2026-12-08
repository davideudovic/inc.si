-- Site/page titles use "|" as the separator (user rule 2026-12-02).
UPDATE content SET meta_title = 'Incrementum | Vaša varna pot v svet kriptosredstev'
 WHERE id = 1 AND meta_title = 'Incrementum - Vaša varna pot v svet kriptosredstev';
UPDATE content SET meta_title = REPLACE(meta_title, ' - ', ' | ') WHERE meta_title LIKE '% - %';
UPDATE content SET meta_title = REPLACE(meta_title, ' – ', ' | ') WHERE meta_title LIKE '% – %';
