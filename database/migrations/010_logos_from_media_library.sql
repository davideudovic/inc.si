-- Point the site's logos at the media library (category "Logotipi") so usage tracking sees them.
-- Header: logo_media_id → primary logo; footer: negative logo path; SEO organization logo → primary logo.
UPDATE templates t JOIN media m ON m.path = '/uploads/2026/12/incrementum-logotip-primarni.png'
   SET t.data = JSON_SET(t.data, '$.logo_media_id', CAST(m.id AS CHAR))
 WHERE t.tkey = 'header' AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(t.data, '$.logo_media_id')), '') = '';

UPDATE templates SET body = REPLACE(body, '/assets/brand/logo-incrementum-negative.png', '/uploads/2026/12/incrementum-logotip-negativ.png')
 WHERE tkey = 'footer' AND EXISTS (SELECT 1 FROM media WHERE path = '/uploads/2026/12/incrementum-logotip-negativ.png');

INSERT INTO settings (name, value)
SELECT 'org_logo_media_id', CAST(id AS CHAR) FROM media WHERE path = '/uploads/2026/12/incrementum-logotip-primarni.png'
ON DUPLICATE KEY UPDATE value = IF(COALESCE(settings.value, '') = '', VALUES(value), settings.value);
