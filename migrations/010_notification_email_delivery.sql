CREATE TABLE IF NOT EXISTS notification_email_baseline (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    initial_notification_id INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO notification_email_baseline (id, initial_notification_id)
SELECT 1, COALESCE(MAX(id), 0) FROM notifications
ON DUPLICATE KEY UPDATE initial_notification_id = notification_email_baseline.initial_notification_id;

CREATE TABLE IF NOT EXISTS notification_email_deliveries (
    notification_id INT NOT NULL PRIMARY KEY,
    status ENUM('queued','sending','delivered','failed','skipped') NOT NULL DEFAULT 'queued',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    available_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY notification_email_ready (status, available_at, attempts),
    CONSTRAINT notification_email_notification_fk FOREIGN KEY (notification_id) REFERENCES notifications (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
