-- API: e-mail automations can be read and edited by AI assistants; the log keeps the version before each change.
ALTER TABLE api_log
    ADD COLUMN automation_id INT UNSIGNED NULL AFTER media_id,
    ADD KEY api_log_automation (automation_id);
