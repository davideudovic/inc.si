-- The site menu becomes its own template ("Menu"), written as an HTML list in the code editor.
-- Content moved from the header's "nav" field; the header keeps logo, phone and the CTA button.
INSERT INTO templates (name, tkey, body, data, is_active, is_system)
SELECT 'Menu', 'menu', CONCAT(
'<ul>\n',
'  <li><a href="/#strategije">Strategije</a></li>\n',
'  <li><a href="/#zakaj">Zakaj Incrementum</a></li>\n',
'  <li><a href="/#potek">Potek</a></li>\n',
'  <li><a href="/#ekipa">Ekipa</a></li>\n',
'  <li><a href="/#faq">Vprašanja</a></li>\n',
'  <li><a href="/#kontakt">Kontakt</a></li>\n',
'</ul>\n'), '{}', 1, 1
WHERE NOT EXISTS (SELECT 1 FROM templates WHERE tkey = 'menu');

UPDATE templates SET data = JSON_REMOVE(JSON_REMOVE(data, '$.nav'), '$.logo_align')
 WHERE tkey = 'header' AND JSON_CONTAINS_PATH(data, 'one', '$.nav', '$.logo_align');
