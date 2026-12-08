-- Prose uses the spaced en dash "–" (allowed); em dashes were first replaced with "-" in 012 (user decision 2026-12-02).
UPDATE content SET body = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(body,
    'kriptosredstev - skladno', 'kriptosredstev – skladno'),
    'primernosti - pri nas', 'primernosti – pri nas'),
    'naložbe - z mobilnega', 'naložbe – z mobilnega'),
    'Incrementum podkast - Boštjan Romih', 'Incrementum podkast – Boštjan Romih'),
    'Izdajatelj - Slovenija', 'Izdajatelj – Slovenija');
UPDATE media SET alt = REPLACE(alt, 'Incrementum podkast - Boštjan Romih', 'Incrementum podkast – Boštjan Romih');
