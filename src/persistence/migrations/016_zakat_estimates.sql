CREATE TABLE zakat_settings (
    owner_id BIGINT UNSIGNED NOT NULL,
    salary_rate VARCHAR(29) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    rental_rate VARCHAR(29) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    custom_rate VARCHAR(29) CHARACTER SET ascii COLLATE ascii_bin NULL,
    basis ENUM('earning_period', 'received_date') NOT NULL,
    threshold_amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    deduction_amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    PRIMARY KEY (owner_id),
    CONSTRAINT fk_zakat_settings_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE zakat_income_source_assignments (
    owner_id BIGINT UNSIGNED NOT NULL,
    income_record_id BIGINT UNSIGNED NOT NULL,
    source_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (owner_id, income_record_id),
    KEY ix_zakat_assignments_owner_source (owner_id, source_id),
    CONSTRAINT fk_zakat_assignments_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_zakat_assignments_income FOREIGN KEY (owner_id, income_record_id) REFERENCES income_records (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_zakat_assignments_source FOREIGN KEY (owner_id, source_id) REFERENCES income_sources (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE zakat_estimates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    period CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    source_breakdown JSON NOT NULL,
    assumptions JSON NOT NULL,
    formula TEXT NOT NULL,
    result DECIMAL(20, 0) UNSIGNED NOT NULL,
    prior_payments_applied JSON NOT NULL,
    status ENUM('current', 'superseded') NOT NULL,
    current_period CHAR(7) CHARACTER SET ascii COLLATE ascii_bin
        GENERATED ALWAYS AS (CASE WHEN status = 'current' THEN period ELSE NULL END) STORED,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_zakat_estimates_owner_id (owner_id, id),
    UNIQUE KEY uq_zakat_estimates_current (owner_id, current_period),
    KEY ix_zakat_estimates_owner_period (owner_id, period, id),
    CONSTRAINT fk_zakat_estimates_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
