CREATE TABLE IF NOT EXISTS ticket_sla_events (
    ticket_id INT NOT NULL,
    event ENUM('response_warning', 'response_breach', 'resolution_warning', 'resolution_breach') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (ticket_id, event),
    CONSTRAINT ticket_sla_events_ticket_fk FOREIGN KEY (ticket_id) REFERENCES tickets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
