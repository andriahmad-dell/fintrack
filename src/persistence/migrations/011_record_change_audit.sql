CREATE TABLE record_change_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    record_type ENUM('account', 'budget', 'goal', 'income', 'bill', 'rental_property', 'rental_lease', 'rental_charge', 'rental_deposit', 'rental_cost') NOT NULL,
    record_id BIGINT UNSIGNED NOT NULL,
    action ENUM('corrected', 'archived', 'reactivated', 'retired', 'cancelled', 'voided') NOT NULL,
    before_financial JSON NOT NULL,
    after_financial JSON NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY ix_record_change_audit_owner_record (owner_id, record_type, record_id, id),
    CONSTRAINT fk_record_change_audit_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
