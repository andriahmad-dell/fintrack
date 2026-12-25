CREATE TABLE report_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    period_type ENUM('monthly', 'range', 'annual') NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    date_basis ENUM('source_specific') NOT NULL DEFAULT 'source_specific',
    income_basis ENUM('earning_period', 'received_date') NOT NULL DEFAULT 'earning_period',
    bill_basis ENUM('due_date', 'payment_date') NOT NULL DEFAULT 'due_date',
    PRIMARY KEY (id),
    UNIQUE KEY uq_report_periods_owner_id (owner_id, id),
    UNIQUE KEY uq_report_periods_owner_selection (
        owner_id,
        period_type,
        start_date,
        end_date,
        income_basis,
        bill_basis
    ),
    KEY ix_report_periods_owner_dates (owner_id, start_date, end_date),
    CONSTRAINT ck_report_periods_date_order
        CHECK (start_date <= end_date),
    CONSTRAINT fk_report_periods_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
