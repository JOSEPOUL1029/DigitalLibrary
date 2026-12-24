USE elimuhub_db;

ALTER TABLE educational_resources
    ADD COLUMN cover_filename VARCHAR(100) NULL AFTER stored_filename;
