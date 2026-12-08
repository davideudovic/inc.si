-- 2026-12-04: Forms in admin (all sign-ups by form type) + e-mail automation.
--   forms              one row per form key (posvet, newsletter, eknjiga-…); created automatically on the first submission
--   email_automations  "when form X is submitted, send this e-mail after N minutes" (e.g. the e-book with the PDF attached)
--   email_queue        every planned/sent automated e-mail = the send log per submission (bin/cron.php sends the delayed ones)
--   email_unsubscribes addresses that clicked "Odjava": marketing automations skip them

CREATE TABLE forms (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    form_key    VARCHAR(60)  NOT NULL,
    name        VARCHAR(120) NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_form_key (form_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO forms (form_key, name) VALUES
    ('posvet', 'Prijava na posvet'),
    ('newsletter', 'E-novice'),
    ('eknjiga-od-zlata-do-bitcoina', 'E-knjiga: Od zlata do Bitcoina');
INSERT IGNORE INTO forms (form_key, name) SELECT DISTINCT form, form FROM form_submissions;

ALTER TABLE form_submissions ADD KEY idx_form_time (form, created_at);

CREATE TABLE email_automations (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name                 VARCHAR(120) NOT NULL,
    form_key             VARCHAR(60)  NOT NULL,
    is_active            TINYINT(1)   NOT NULL DEFAULT 1,
    delay_minutes        INT UNSIGNED NOT NULL DEFAULT 0,
    requires_marketing   TINYINT(1)   NOT NULL DEFAULT 0,
    subject              VARCHAR(200) NOT NULL,
    body                 TEXT         NOT NULL,
    attachment_media_ids VARCHAR(255) NOT NULL DEFAULT '',
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_form (form_key, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_queue (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    automation_id  INT UNSIGNED NOT NULL,
    submission_id  INT UNSIGNED NOT NULL,
    to_email       VARCHAR(190) NOT NULL,
    send_after     DATETIME     NOT NULL,
    status         ENUM('pending', 'sent', 'failed', 'skipped') NOT NULL DEFAULT 'pending',
    attempts       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    error          VARCHAR(500) DEFAULT NULL,
    sent_at        DATETIME     DEFAULT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_once (automation_id, submission_id),
    KEY idx_due (status, send_after),
    CONSTRAINT fk_queue_automation FOREIGN KEY (automation_id) REFERENCES email_automations (id) ON DELETE CASCADE,
    CONSTRAINT fk_queue_submission FOREIGN KEY (submission_id) REFERENCES form_submissions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_unsubscribes (
    email       VARCHAR(190) NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
