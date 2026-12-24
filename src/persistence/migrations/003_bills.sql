CREATE TABLE bill_series (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(100) NOT NULL,
    recurrence ENUM('monthly', 'quarterly', 'yearly') NOT NULL,
    status ENUM('active', 'paused', 'inactive') NOT NULL DEFAULT 'active',
    anchor_due_date DATE NOT NULL,
    anchor_day TINYINT UNSIGNED NOT NULL,
    next_due_date DATE NOT NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bill_series_owner_id (owner_id, id),
    KEY ix_bill_series_owner_status_next_due (owner_id, status, next_due_date),
    CONSTRAINT ck_bill_series_anchor_day
        CHECK (anchor_day BETWEEN 1 AND 31),
    CONSTRAINT fk_bill_series_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bills (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    series_id BIGINT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(100) NOT NULL,
    recurrence ENUM('one_time', 'monthly', 'quarterly', 'yearly') NOT NULL,
    status ENUM('scheduled', 'unpaid', 'paid') NOT NULL DEFAULT 'unpaid',
    due_date DATE NOT NULL,
    paid_date DATE NULL,
    actual_amount DECIMAL(20, 0) UNSIGNED NULL,
    payment_account_id BIGINT UNSIGNED NULL,
    payment_method VARCHAR(120) NULL,
    transaction_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bills_owner_id (owner_id, id),
    UNIQUE KEY uq_bills_owner_transaction (owner_id, transaction_id),
    UNIQUE KEY uq_bills_series_due (owner_id, series_id, due_date),
    KEY ix_bills_owner_due_status (owner_id, due_date, status),
    KEY ix_bills_owner_paid_date (owner_id, paid_date),
    KEY ix_bills_owner_payment_account (owner_id, payment_account_id),
    CONSTRAINT ck_bills_recurrence_series
        CHECK (
            (series_id IS NULL AND recurrence = 'one_time')
            OR (series_id IS NOT NULL AND recurrence <> 'one_time')
        ),
    CONSTRAINT ck_bills_settlement_fields
        CHECK (
            (
                status = 'paid'
                AND paid_date IS NOT NULL
                AND actual_amount IS NOT NULL
                AND actual_amount > 0
                AND transaction_id IS NOT NULL
            )
            OR (
                status IN ('scheduled', 'unpaid')
                AND paid_date IS NULL
                AND actual_amount IS NULL
                AND payment_account_id IS NULL
                AND payment_method IS NULL
                AND transaction_id IS NULL
            )
        ),
    CONSTRAINT fk_bills_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_bills_series
        FOREIGN KEY (owner_id, series_id)
        REFERENCES bill_series (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_bills_payment_account
        FOREIGN KEY (owner_id, payment_account_id)
        REFERENCES accounts (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_bills_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
