-- Author contact (2026-12-13): optional public contact details per user, shown on the profile page and in the
-- author box under articles only when contact_enabled = 1 ("Available to contact" in Admin → Users).
-- contact = JSON {email, phone, whatsapp, viber, telegram, signal, linkedin, x, booking}; channels: App\Cms\AuthorContact.
ALTER TABLE users
    ADD COLUMN contact_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER is_organization,
    ADD COLUMN contact JSON NULL AFTER contact_enabled;
