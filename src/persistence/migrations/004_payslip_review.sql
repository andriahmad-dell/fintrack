CREATE TABLE payslip_reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    salary_record_id BIGINT UNSIGNED NULL,
    file_name VARCHAR(255) NULL,
    file_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    source_file_reference CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    source_retention_choice ENUM('delete', 'retain') NOT NULL DEFAULT 'delete',
    extraction_status ENUM('uploaded', 'extracting', 'extracted', 'unavailable', 'failed')
        NOT NULL DEFAULT 'uploaded',
    extracted_fields JSON NULL,
    line_items JSON NULL,
    reviewed_fields JSON NULL,
    confidence_by_field JSON NULL,
    unknown_fields JSON NULL,
    corrections JSON NULL,
    approval_status ENUM('pending', 'approved', 'rejected', 'expired') NOT NULL DEFAULT 'pending',
    source_status ENUM('temporary', 'retained', 'delete_pending', 'deleted') NOT NULL DEFAULT 'temporary',
    source_text_reference CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL,
    draft_expires_at DATETIME NOT NULL,
    approved_at DATETIME NULL,
    retention_expires_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payslip_reviews_owner_id (owner_id, id),
    UNIQUE KEY uq_payslip_reviews_salary_record (salary_record_id),
    KEY ix_payslip_reviews_owner_expiry (owner_id, approval_status, draft_expires_at),
    KEY ix_payslip_reviews_source_cleanup (source_status, retention_expires_at),
    CONSTRAINT ck_payslip_reviews_approval_link
        CHECK (
            (approval_status = 'approved' AND salary_record_id IS NOT NULL AND approved_at IS NOT NULL)
            OR (approval_status <> 'approved' AND salary_record_id IS NULL AND approved_at IS NULL)
        ),
    CONSTRAINT ck_payslip_reviews_retention
        CHECK (
            (source_retention_choice = 'retain' AND approval_status = 'approved')
            OR (retention_expires_at IS NULL)
        ),
    CONSTRAINT ck_payslip_reviews_payload_scrubbed
        CHECK (
            approval_status NOT IN ('approved', 'expired')
            OR (
                file_name IS NULL
                AND file_hash IS NULL
                AND extracted_fields IS NULL
                AND line_items IS NULL
                AND reviewed_fields IS NULL
                AND confidence_by_field IS NULL
                AND unknown_fields IS NULL
                AND corrections IS NULL
                AND source_text_reference IS NULL
            )
        ),
    CONSTRAINT fk_payslip_reviews_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payslip_reviews_salary
        FOREIGN KEY (owner_id, salary_record_id)
        REFERENCES income_records (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
