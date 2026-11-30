CREATE TABLE IF NOT EXISTS login_rate_limits (
    bucket CHAR(64) NOT NULL PRIMARY KEY,
    window_started BIGINT UNSIGNED NOT NULL,
    attempt_count INT UNSIGNED NOT NULL,
    KEY login_rate_limits_age (window_started)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
