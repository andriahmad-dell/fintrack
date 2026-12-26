ALTER TABLE income_records
    ADD COLUMN status ENUM('active', 'void') NOT NULL DEFAULT 'active';
