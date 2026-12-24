CREATE DATABASE IF NOT EXISTS elimuhub_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE elimuhub_db;

CREATE TABLE IF NOT EXISTS educational_resources (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(180) NOT NULL,
    description TEXT NULL,
    educational_level ENUM('Primary', 'O-Level', 'A-Level') NOT NULL,
    class_name VARCHAR(30) NOT NULL,
    subject VARCHAR(120) NOT NULL,
    resource_type ENUM('Notes', 'Textbooks', 'Past Papers', 'Revision Materials') NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(100) NOT NULL,
    cover_filename VARCHAR(100) NULL,
    file_extension ENUM('pdf', 'doc', 'docx', 'pptx') NOT NULL,
    mime_type VARCHAR(120) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL,
    upload_date DATE NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_educational_resources_stored_filename (stored_filename),
    KEY idx_resources_title (title),
    KEY idx_resources_author (author),
    KEY idx_resources_level (educational_level),
    KEY idx_resources_subject (subject),
    KEY idx_resources_type (resource_type),
    KEY idx_resources_upload_date (upload_date),
    CONSTRAINT chk_resources_file_size CHECK (file_size <= 52428800),
    CONSTRAINT chk_resources_class_level CHECK (
        (educational_level = 'Primary' AND class_name IN
            ('Standard I','Standard II','Standard III','Standard IV','Standard V','Standard VI','Standard VII'))
        OR
        (educational_level = 'O-Level' AND class_name IN ('Form I','Form II','Form III','Form IV'))
        OR
        (educational_level = 'A-Level' AND class_name IN ('Form V','Form VI'))
    )
) ENGINE=InnoDB;
