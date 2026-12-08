-- E-mail automations become sequences: one automation (trigger form) has several e-mails (steps) in order.
-- Step 1 waits delay_minutes after the form, every later step delay_minutes after the previous e-mail.
-- Existing automations are converted into a sequence with one step. A sequence stops for a person when the same
-- address sends one of the stop_on_forms (comma separated form keys; default: posvet) or the automation is switched off.

CREATE TABLE email_automation_steps (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    automation_id INT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    delay_minutes INT UNSIGNED NOT NULL DEFAULT 0,
    requires_marketing TINYINT(1) NOT NULL DEFAULT 0,
    subject VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    attachment_media_ids VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_automation_position (automation_id, position),
    CONSTRAINT fk_step_automation FOREIGN KEY (automation_id) REFERENCES email_automations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO email_automation_steps (automation_id, position, delay_minutes, requires_marketing, subject, body, attachment_media_ids, created_at)
SELECT id, 1, delay_minutes, requires_marketing, subject, body, attachment_media_ids, created_at FROM email_automations;

ALTER TABLE email_automations ADD COLUMN stop_on_forms VARCHAR(255) NOT NULL DEFAULT '' AFTER is_active;
UPDATE email_automations SET stop_on_forms = 'posvet' WHERE form_key <> 'posvet';

-- Queue rows point at the step they send; removing a step keeps the send log (step_id becomes NULL).
ALTER TABLE email_queue ADD COLUMN step_id INT UNSIGNED NULL AFTER automation_id, ADD KEY idx_queue_automation (automation_id);
UPDATE email_queue q JOIN email_automation_steps s ON s.automation_id = q.automation_id SET q.step_id = s.id;
ALTER TABLE email_queue DROP INDEX uq_once, ADD UNIQUE KEY uq_once (step_id, submission_id),
    ADD CONSTRAINT fk_queue_step FOREIGN KEY (step_id) REFERENCES email_automation_steps (id) ON DELETE SET NULL;

ALTER TABLE email_automations DROP COLUMN delay_minutes, DROP COLUMN requires_marketing, DROP COLUMN subject,
    DROP COLUMN body, DROP COLUMN attachment_media_ids;
