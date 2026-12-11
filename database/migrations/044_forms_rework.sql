-- Forms rework (2026-12-11): e-mail automations removed (sequences are run from the central system via Make),
-- per-form settings in Admin → Forms → Forms: send to the central lead system, thank-you e-mail, and the
-- newsletter form markup (moved here from Templates → Newsletter).
ALTER TABLE forms
    ADD COLUMN lead_system TINYINT(1) NOT NULL DEFAULT 0 AFTER name,
    ADD COLUMN thankyou_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER lead_system,
    ADD COLUMN thankyou_subject VARCHAR(200) NOT NULL DEFAULT '' AFTER thankyou_enabled,
    ADD COLUMN thankyou_body TEXT NULL AFTER thankyou_subject,
    ADD COLUMN markup MEDIUMTEXT NULL AFTER thankyou_body,
    ADD COLUMN options TEXT NULL AFTER markup,
    ADD COLUMN updated_at DATETIME NULL AFTER created_at;

UPDATE forms SET lead_system = 1
 WHERE FIND_IN_SET(form_key, REPLACE(COALESCE((SELECT value FROM settings WHERE name = 'lead_webhook_forms'), 'posvet'), ' ', '')) > 0
    OR form_key LIKE 'eknjiga-%';

INSERT IGNORE INTO forms (form_key, name) VALUES ('newsletter', 'E-novice');
UPDATE forms f JOIN templates t ON t.tkey = 'newsletter' SET f.markup = t.body, f.options = t.data WHERE f.form_key = 'newsletter';
DELETE FROM templates WHERE tkey = 'newsletter';

UPDATE forms SET thankyou_enabled = 1,
    thankyou_subject = 'Hvala za prijavo na e-novice {site_name}',
    thankyou_body = 'Pozdravljeni,\n\nhvala za prijavo na e-novice {site_name}. Med prvimi boste izvedeli za naše izobraževalne večere, predavanja in nove vsebine o kriptosredstvih, plemenitih kovinah in investiranju.\n\nDo takrat vas vabimo, da prelistate naše zadnje objave: https://inc.si/objave\n\nLep pozdrav,\nekipa Incrementum\n\n--\nČe se niste prijavili vi ali e-novic ne želite več prejemati, se odjavite tukaj: {odjava}'
 WHERE form_key = 'newsletter' AND thankyou_body IS NULL;

DELETE FROM settings WHERE name IN ('lead_webhook_forms', 'form_send_confirmation', 'form_confirmation_text');

DROP TABLE IF EXISTS email_queue;
DROP TABLE IF EXISTS email_automation_steps;
DROP TABLE IF EXISTS email_automations;
