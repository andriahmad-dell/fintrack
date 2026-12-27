CREATE TABLE consumption_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    category ENUM('electricity', 'water', 'phone_mobile', 'internet', 'household', 'vehicle_fuel_maintenance') NOT NULL,
    `date` DATE NOT NULL,
    period CHAR(7) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    quantity DECIMAL(20, 8) UNSIGNED NULL,
    unit VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    transaction_id BIGINT UNSIGNED NULL,
    bill_id BIGINT UNSIGNED NULL,
    source_name VARCHAR(200) NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_consumption_owner_id (owner_id, id),
    UNIQUE KEY uq_consumption_owner_transaction (owner_id, transaction_id),
    UNIQUE KEY uq_consumption_owner_bill (owner_id, bill_id),
    KEY ix_consumption_owner_period_category (owner_id, period, category),
    KEY ix_consumption_owner_date (owner_id, `date`),
    CONSTRAINT ck_consumption_amount CHECK (amount > 0),
    CONSTRAINT ck_consumption_quantity_unit CHECK (
        (quantity IS NULL AND unit IS NULL)
        OR (quantity IS NOT NULL AND quantity > 0 AND unit IS NOT NULL)
    ),
    CONSTRAINT ck_consumption_single_link CHECK (
        (transaction_id IS NULL AND bill_id IS NULL)
        OR (transaction_id IS NOT NULL AND bill_id IS NULL)
        OR (transaction_id IS NULL AND bill_id IS NOT NULL)
    ),
    CONSTRAINT ck_consumption_period CHECK (period REGEXP '^[0-9]{4}-[0-9]{2}$'),
    CONSTRAINT fk_consumption_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_consumption_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_consumption_bill
        FOREIGN KEY (owner_id, bill_id)
        REFERENCES bills (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
