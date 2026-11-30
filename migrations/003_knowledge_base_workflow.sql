CREATE TABLE IF NOT EXISTS kb_articles (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL UNIQUE,
    author_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT kb_article_author_fk FOREIGN KEY (author_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kb_categories (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT TRUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS kb_revisions (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    article_id INT NOT NULL,
    version INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    summary VARCHAR(500) NOT NULL DEFAULT '',
    content MEDIUMTEXT NOT NULL,
    category_id INT NOT NULL,
    status ENUM('Draft','Pending Approval','Changes Requested','Rejected','Approved','Published','Archived') NOT NULL,
    reviewer_id INT NULL,
    feedback TEXT NULL,
    submitted_at TIMESTAMP NULL,
    approved_at TIMESTAMP NULL,
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    views INT UNSIGNED NOT NULL DEFAULT 0,
    UNIQUE KEY kb_revision_version (article_id, version),
    KEY kb_revision_status (status, submitted_at),
    CONSTRAINT kb_revision_article_fk FOREIGN KEY (article_id) REFERENCES kb_articles (id),
    CONSTRAINT kb_revision_category_fk FOREIGN KEY (category_id) REFERENCES kb_categories (id),
    CONSTRAINT kb_revision_reviewer_fk FOREIGN KEY (reviewer_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS kb_review_history (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    revision_id INT NOT NULL,
    actor_id INT NULL,
    action VARCHAR(30) NOT NULL,
    feedback TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY kb_history_revision (revision_id, id),
    CONSTRAINT kb_history_revision_fk FOREIGN KEY (revision_id) REFERENCES kb_revisions (id),
    CONSTRAINT kb_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO kb_categories (name)
VALUES ('Hardware'),('Software'),('Network'),('Account Access'),('Email'),('Printer'),('Other')
ON DUPLICATE KEY UPDATE name = kb_categories.name;

INSERT INTO kb_categories (name)
SELECT DISTINCT TRIM(category) FROM knowledge_base WHERE TRIM(category) <> ''
ON DUPLICATE KEY UPDATE name = kb_categories.name;

INSERT INTO kb_articles (legacy_id, author_id, created_at)
SELECT id, created_by, COALESCE(created_at, CURRENT_TIMESTAMP) FROM knowledge_base
ON DUPLICATE KEY UPDATE legacy_id = kb_articles.legacy_id;

INSERT INTO kb_revisions (article_id, version, title, content, category_id, status, submitted_at, views)
SELECT a.id, 1, k.title, COALESCE(k.content, ''), c.id, 'Pending Approval', CURRENT_TIMESTAMP, GREATEST(COALESCE(k.views, 0), 0)
FROM knowledge_base k JOIN kb_articles a ON a.legacy_id = k.id
JOIN kb_categories c ON c.name = COALESCE(NULLIF(TRIM(k.category), ''), 'Other')
ON DUPLICATE KEY UPDATE article_id = kb_revisions.article_id;
