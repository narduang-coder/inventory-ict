CREATE TABLE IF NOT EXISTS return_request_attachments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    return_request_id INT(11) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(150) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    file_data LONGBLOB NOT NULL,
    uploaded_by INT(11) NOT NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_return_request_attachments_request_id (return_request_id),
    KEY idx_return_request_attachments_uploaded_by (uploaded_by),
    CONSTRAINT fk_return_request_attachments_return
        FOREIGN KEY (return_request_id) REFERENCES return_requests (id) ON DELETE CASCADE,
    CONSTRAINT fk_return_request_attachments_user
        FOREIGN KEY (uploaded_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
