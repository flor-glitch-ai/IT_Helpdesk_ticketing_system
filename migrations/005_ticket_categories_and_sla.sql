CREATE TABLE IF NOT EXISTS ticket_categories (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(500) NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO ticket_categories (name)
VALUES ('Hardware'),('Software'),('Network'),('Account Access'),('Email'),('Printer'),('Other')
ON DUPLICATE KEY UPDATE name = ticket_categories.name;

INSERT INTO ticket_categories (name)
SELECT DISTINCT TRIM(category) FROM tickets WHERE TRIM(category) <> ''
ON DUPLICATE KEY UPDATE name = ticket_categories.name;

CREATE TABLE IF NOT EXISTS ticket_sla_targets (
    ticket_id INT NOT NULL PRIMARY KEY,
    response_due_at DATETIME NOT NULL,
    resolution_due_at DATETIME NOT NULL,
    CONSTRAINT ticket_sla_targets_ticket_fk FOREIGN KEY (ticket_id) REFERENCES tickets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
