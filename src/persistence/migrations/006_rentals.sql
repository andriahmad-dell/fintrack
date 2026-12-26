ALTER TABLE transactions
    MODIFY COLUMN transaction_type ENUM(
        'income', 'expense', 'transfer', 'card_payment',
        'rental_deposit_receipt', 'rental_deposit_refund'
    ) NOT NULL;

ALTER TABLE income_records
    ADD UNIQUE KEY uq_income_owner_id_transaction (owner_id, id, transaction_id);

ALTER TABLE bills
    ADD UNIQUE KEY uq_bills_owner_id_transaction (owner_id, id, transaction_id);

CREATE TABLE rental_properties (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_type ENUM('house', 'apartment') NOT NULL,
    name VARCHAR(120) NOT NULL,
    occupancy_status VARCHAR(32) NOT NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_properties_owner_id (owner_id, id),
    UNIQUE KEY uq_rental_properties_owner_type (owner_id, property_type),
    CONSTRAINT fk_rental_properties_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_tenants (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    alias VARCHAR(120) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_tenants_owner_id (owner_id, id),
    CONSTRAINT fk_rental_tenants_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_leases (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    tenant_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    rent_amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    payment_frequency VARCHAR(32) NOT NULL,
    status VARCHAR(32) NOT NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_leases_scope (owner_id, property_id, id),
    KEY ix_rental_leases_owner_tenant (owner_id, tenant_id),
    CONSTRAINT ck_rental_lease_dates CHECK (end_date IS NULL OR end_date >= start_date),
    CONSTRAINT ck_rental_lease_amount CHECK (rent_amount > 0),
    CONSTRAINT fk_rental_leases_property
        FOREIGN KEY (owner_id, property_id)
        REFERENCES rental_properties (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_leases_tenant
        FOREIGN KEY (owner_id, tenant_id)
        REFERENCES rental_tenants (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_vacancies (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_vacancies_scope (owner_id, property_id, id),
    KEY ix_rental_vacancies_dates (owner_id, property_id, start_date, end_date),
    CONSTRAINT ck_rental_vacancy_dates CHECK (end_date IS NULL OR end_date >= start_date),
    CONSTRAINT fk_rental_vacancies_property
        FOREIGN KEY (owner_id, property_id)
        REFERENCES rental_properties (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_charges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    lease_id BIGINT UNSIGNED NOT NULL,
    due_date DATE NOT NULL,
    amount_due DECIMAL(20, 0) UNSIGNED NOT NULL,
    paid_amount DECIMAL(20, 0) UNSIGNED NOT NULL DEFAULT 0,
    paid_date DATE NULL,
    status VARCHAR(32) NOT NULL,
    income_record_id BIGINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_charges_scope (owner_id, property_id, id),
    KEY ix_rental_charges_due (owner_id, property_id, due_date),
    CONSTRAINT ck_rental_charge_amount CHECK (amount_due > 0 AND paid_amount <= amount_due),
    CONSTRAINT fk_rental_charges_lease
        FOREIGN KEY (owner_id, property_id, lease_id)
        REFERENCES rental_leases (owner_id, property_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_charges_income
        FOREIGN KEY (owner_id, income_record_id)
        REFERENCES income_records (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_charges_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_deposits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    lease_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    received_date DATE NULL,
    refunded_amount DECIMAL(20, 0) UNSIGNED NOT NULL DEFAULT 0,
    refunded_date DATE NULL,
    status VARCHAR(32) NOT NULL,
    transaction_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_deposits_scope (owner_id, property_id, id),
    CONSTRAINT ck_rental_deposit_amount CHECK (amount > 0 AND refunded_amount <= amount),
    CONSTRAINT fk_rental_deposits_lease
        FOREIGN KEY (owner_id, property_id, lease_id)
        REFERENCES rental_leases (owner_id, property_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_deposits_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    movement_date DATE NOT NULL,
    income_record_id BIGINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_movements_scope (owner_id, property_id, id),
    UNIQUE KEY uq_rental_movements_scope_kind (owner_id, property_id, id, kind),
    UNIQUE KEY uq_rental_movements_scope_transaction (owner_id, property_id, id, transaction_id),
    UNIQUE KEY uq_rental_movements_transaction (owner_id, transaction_id),
    UNIQUE KEY uq_rental_movements_income (owner_id, income_record_id),
    KEY ix_rental_movements_period (owner_id, property_id, movement_date),
    CONSTRAINT ck_rental_movement_amount CHECK (amount > 0),
    CONSTRAINT ck_rental_movement_kind CHECK (kind IN ('rent', 'deposit_receipt', 'deposit_refund', 'cost')),
    CONSTRAINT ck_rental_movement_income CHECK (
        (kind = 'rent' AND income_record_id IS NOT NULL)
        OR (kind <> 'rent' AND income_record_id IS NULL)
    ),
    CONSTRAINT fk_rental_movements_property
        FOREIGN KEY (owner_id, property_id)
        REFERENCES rental_properties (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_movements_income
        FOREIGN KEY (owner_id, income_record_id, transaction_id)
        REFERENCES income_records (owner_id, id, transaction_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_movements_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_rent_payments (
    movement_id BIGINT UNSIGNED NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    charge_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'rent',
    PRIMARY KEY (movement_id),
    KEY ix_rental_payments_charge (owner_id, property_id, charge_id),
    CONSTRAINT ck_rental_payment_kind CHECK (kind = 'rent'),
    CONSTRAINT fk_rental_payments_movement
        FOREIGN KEY (owner_id, property_id, movement_id, kind)
        REFERENCES rental_movements (owner_id, property_id, id, kind)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_payments_charge
        FOREIGN KEY (owner_id, property_id, charge_id)
        REFERENCES rental_charges (owner_id, property_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_deposit_movements (
    movement_id BIGINT UNSIGNED NOT NULL,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    deposit_id BIGINT UNSIGNED NOT NULL,
    kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (movement_id),
    KEY ix_rental_deposit_movements_deposit (owner_id, property_id, deposit_id),
    CONSTRAINT ck_rental_deposit_movement_kind CHECK (kind IN ('deposit_receipt', 'deposit_refund')),
    CONSTRAINT fk_rental_deposit_movements_movement
        FOREIGN KEY (owner_id, property_id, movement_id, kind)
        REFERENCES rental_movements (owner_id, property_id, id, kind)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_deposit_movements_deposit
        FOREIGN KEY (owner_id, property_id, deposit_id)
        REFERENCES rental_deposits (owner_id, property_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_costs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    category VARCHAR(100) NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    incurred_date DATE NOT NULL,
    paid_date DATE NULL,
    movement_id BIGINT UNSIGNED NULL,
    movement_kind VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'cost',
    transaction_id BIGINT UNSIGNED NULL,
    bill_id BIGINT UNSIGNED NULL,
    notes TEXT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_costs_scope (owner_id, property_id, id),
    UNIQUE KEY uq_rental_costs_owner_id (owner_id, id),
    UNIQUE KEY uq_rental_costs_movement (owner_id, movement_id),
    UNIQUE KEY uq_rental_costs_transaction (owner_id, transaction_id),
    UNIQUE KEY uq_rental_costs_bill (owner_id, bill_id),
    CONSTRAINT ck_rental_cost_amount CHECK (amount > 0),
    CONSTRAINT ck_rental_cost_kind CHECK (movement_kind = 'cost'),
    CONSTRAINT ck_rental_cost_paid CHECK (
        (paid_date IS NULL AND movement_id IS NULL AND transaction_id IS NULL)
        OR (paid_date IS NOT NULL AND movement_id IS NOT NULL AND transaction_id IS NOT NULL)
    ),
    CONSTRAINT fk_rental_costs_property
        FOREIGN KEY (owner_id, property_id)
        REFERENCES rental_properties (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_costs_movement
        FOREIGN KEY (owner_id, property_id, movement_id, movement_kind)
        REFERENCES rental_movements (owner_id, property_id, id, kind)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_costs_movement_transaction
        FOREIGN KEY (owner_id, property_id, movement_id, transaction_id)
        REFERENCES rental_movements (owner_id, property_id, id, transaction_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_costs_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_costs_bill
        FOREIGN KEY (owner_id, bill_id)
        REFERENCES bills (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_costs_paid_bill
        FOREIGN KEY (owner_id, bill_id, transaction_id)
        REFERENCES bills (owner_id, id, transaction_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rental_cost_allocations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    cost_id BIGINT UNSIGNED NOT NULL,
    property_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rental_cost_allocation_property (owner_id, cost_id, property_id),
    CONSTRAINT ck_rental_cost_allocation_amount CHECK (amount > 0),
    CONSTRAINT fk_rental_cost_allocations_cost
        FOREIGN KEY (owner_id, cost_id)
        REFERENCES rental_costs (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_rental_cost_allocations_property
        FOREIGN KEY (owner_id, property_id)
        REFERENCES rental_properties (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
