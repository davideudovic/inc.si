-- Form submissions forwarded to the central lead system (Settings → Email & forms → Central lead system).
ALTER TABLE form_submissions
    ADD COLUMN webhook_status ENUM('sent','failed') NULL DEFAULT NULL AFTER mail_error,
    ADD COLUMN webhook_tries TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER webhook_status,
    ADD COLUMN webhook_error VARCHAR(500) NULL DEFAULT NULL AFTER webhook_tries,
    ADD INDEX idx_webhook (webhook_status, created_at);
