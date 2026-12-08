CREATE TABLE IF NOT EXISTS form_submissions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form        VARCHAR(60)  NOT NULL DEFAULT 'kontakt',
    data        JSON         NOT NULL,
    page        VARCHAR(500) NULL,
    ip          VARCHAR(45)  NOT NULL,
    user_agent  VARCHAR(255) NULL,
    mail_status ENUM('sent','failed','spam') NOT NULL DEFAULT 'sent',
    mail_error  VARCHAR(500) NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ip_time (ip, created_at),
    INDEX idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
