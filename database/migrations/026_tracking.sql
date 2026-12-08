-- Web tracking (2026-12-03): Meta Pixel, Google Ads, LinkedIn Insight, Microsoft UET next to GA4/GTM.
-- Placeholder IDs (only 0 or X) = dry run: nothing loads, events are logged to the browser console.
INSERT INTO settings (name, value) VALUES
    ('ga4_measurement_id', 'G-XXXXXXXXXX'),
    ('meta_pixel_id', '000000000000000'),
    ('google_ads_id', 'AW-0000000000'),
    ('google_ads_lead_label', 'XXXXXXXXXXXXXXXXXXXX'),
    ('linkedin_partner_id', '0000000'),
    ('linkedin_lead_conversion_id', '00000000'),
    ('uet_tag_id', '000000000')
ON DUPLICATE KEY UPDATE value = IF(value = '', VALUES(value), value);
-- Cookie notice: third button + per-category switches; text now names marketing too.
UPDATE templates SET
    data = JSON_SET(data, '$.settings_label', 'Nastavitve', '$.save_label', 'Shrani izbiro',
        '$.analytics_text', 'Anonimna statistika obiska (Google Analytics), da vemo, katere vsebine so uporabne.',
        '$.marketing_text', 'Merjenje uspešnosti oglasov in prikaz oglasov (Google Ads, Meta, LinkedIn, Microsoft).'),
    body = '<p>Piškotke uporabljamo za statistiko obiska in, z vašim dovoljenjem, za merjenje oglaševanja. Izbiro lahko kadar koli spremenite v nastavitvah piškotkov.</p>'
WHERE tkey = 'cookie-notice';
