CREATE TABLE IF NOT EXISTS ticket_internal_notes (
    id INT NOT NULL AUTO_INCREMENT,
    ticket_id INT NOT NULL,
    author_id INT NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ticket_internal_notes_ticket_order (ticket_id, created_at, id),
    CONSTRAINT ticket_internal_notes_ticket_fk FOREIGN KEY (ticket_id) REFERENCES tickets (id),
    CONSTRAINT ticket_internal_notes_author_fk FOREIGN KEY (author_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
