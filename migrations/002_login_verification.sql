CREATE TABLE IF NOT EXISTS login_verification (
    user_id INT NOT NULL,
    challenge CHAR(64) NOT NULL,
    code_hash VARCHAR(255) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    attempts_left TINYINT UNSIGNED NOT NULL,
    issued_at BIGINT UNSIGNED NOT NULL,
    window_start BIGINT UNSIGNED NOT NULL,
    issue_count TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id),
    CONSTRAINT login_verification_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
