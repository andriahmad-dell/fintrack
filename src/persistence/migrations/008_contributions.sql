CREATE TABLE contributions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    category ENUM('zakat', 'infaq', 'sadaqah', 'waqf', 'other') NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    date DATE NOT NULL,
    account_id BIGINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NOT NULL,
    movement_origin ENUM('created', 'linked') NOT NULL,
    payment_method VARCHAR(120) NULL,
    recipient VARCHAR(200) NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contributions_owner_id (owner_id, id),
    UNIQUE KEY uq_contributions_transaction (owner_id, transaction_id),
    KEY ix_contributions_owner_date (owner_id, date, id),
    KEY ix_contributions_account (owner_id, account_id),
    CONSTRAINT ck_contributions_amount_positive CHECK (amount > 0),
    CONSTRAINT fk_contributions_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_contributions_account FOREIGN KEY (owner_id, account_id) REFERENCES accounts (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_contributions_transaction FOREIGN KEY (owner_id, transaction_id) REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contribution_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    contribution_id BIGINT UNSIGNED NOT NULL,
    action ENUM('corrected', 'deleted') NOT NULL,
    before_financial JSON NOT NULL,
    after_financial JSON NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_contribution_audit_owner_record (owner_id, contribution_id, id),
    CONSTRAINT fk_contribution_audit_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
