CREATE TABLE IF NOT EXISTS user_temporary_passwords (
    user_id INT NOT NULL PRIMARY KEY,
    password_hash VARCHAR(255) NOT NULL,
    expires_at BIGINT UNSIGNED NOT NULL,
    CONSTRAINT temporary_passwords_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
