-- Existing rows remain readable without backfilling or changing the legacy enum.
CREATE TABLE IF NOT EXISTS maintenance_details (
    maintenance_id INT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    scheduled_time TIME NULL,
    ticket_id INT NULL,
    workflow_status ENUM('Rescheduled','In Progress','Cancelled') NULL,
    audience ENUM('Private','Requester','All') NOT NULL DEFAULT 'Private',
    announcement TEXT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    submission_key CHAR(64) UNIQUE,
    CONSTRAINT maintenance_parent_fk FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
    CONSTRAINT maintenance_ticket_fk FOREIGN KEY (ticket_id) REFERENCES tickets(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS maintenance_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    maintenance_id INT NOT NULL,
    actor_id INT NOT NULL,
    action VARCHAR(32) NOT NULL,
    previous_status VARCHAR(24) NULL,
    new_status VARCHAR(24) NOT NULL,
    notes TEXT NULL,
    findings TEXT NULL,
    work_performed TEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX maintenance_timeline (maintenance_id, id),
    CONSTRAINT maintenance_history_record_fk FOREIGN KEY (maintenance_id) REFERENCES maintenance_records(id),
    CONSTRAINT maintenance_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
