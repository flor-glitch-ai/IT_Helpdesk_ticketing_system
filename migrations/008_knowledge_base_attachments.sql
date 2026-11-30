CREATE TABLE IF NOT EXISTS kb_revision_attachments (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    revision_id INT NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_path VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY kb_attachment_revision (revision_id, id),
    CONSTRAINT kb_attachment_revision_fk FOREIGN KEY (revision_id) REFERENCES kb_revisions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
