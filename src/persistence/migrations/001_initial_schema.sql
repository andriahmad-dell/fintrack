CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL,
    status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE accounts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    provider VARCHAR(120) NULL,
    account_type ENUM('bank', 'cash', 'card', 'digital_wallet') NOT NULL,
    identifier_masked VARCHAR(64) NULL,
    opening_balance DECIMAL(20, 0) NOT NULL,
    opening_date DATE NOT NULL,
    status ENUM('active', 'archived') NOT NULL DEFAULT 'active',
    seed_account_key VARCHAR(100) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_accounts_owner_id (owner_id, id),
    UNIQUE KEY uq_accounts_owner_seed_key (owner_id, seed_account_key),
    KEY ix_accounts_owner_status (owner_id, status),
    CONSTRAINT fk_accounts_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE monthly_budgets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    `year_month` CHAR(7) NOT NULL,
    status ENUM('draft', 'active', 'archived') NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_budgets_owner_id (owner_id, id),
    UNIQUE KEY uq_budgets_owner_month (owner_id, `year_month`),
    CONSTRAINT fk_budgets_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE budget_line_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    budget_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(80) NOT NULL,
    planned_amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    seed_source_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
    seed_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_budget_items_owner_id (owner_id, id),
    UNIQUE KEY uq_budget_items_owner_seed_key (owner_id, seed_source_key),
    KEY ix_budget_items_owner_budget (owner_id, budget_id),
    CONSTRAINT fk_budget_items_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_budget_items_budget
        FOREIGN KEY (owner_id, budget_id)
        REFERENCES monthly_budgets (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE income_sources (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_income_sources_owner_id (owner_id, id),
    UNIQUE KEY uq_income_sources_owner_name (owner_id, name),
    CONSTRAINT fk_income_sources_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    transaction_type ENUM('income', 'expense', 'transfer', 'card_payment')
        NOT NULL,
    status ENUM('posted', 'void') NOT NULL DEFAULT 'posted',
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    date DATE NOT NULL,
    category VARCHAR(100) NOT NULL,
    account_id BIGINT UNSIGNED NULL,
    counter_account_id BIGINT UNSIGNED NULL,
    budget_line_item_id BIGINT UNSIGNED NULL,
    source_name VARCHAR(200) NULL,
    notes TEXT NULL,
    seed_source_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
    seed_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transactions_owner_id (owner_id, id),
    UNIQUE KEY uq_transactions_owner_seed_key (owner_id, seed_source_key),
    KEY ix_transactions_owner_date_status (owner_id, date, status),
    KEY ix_transactions_owner_account_date (owner_id, account_id, date),
    KEY ix_transactions_owner_counter_date
        (owner_id, counter_account_id, date),
    KEY ix_transactions_owner_budget_item (owner_id, budget_line_item_id),
    CONSTRAINT fk_transactions_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_transactions_account
        FOREIGN KEY (owner_id, account_id)
        REFERENCES accounts (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_transactions_counter_account
        FOREIGN KEY (owner_id, counter_account_id)
        REFERENCES accounts (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_transactions_budget_item
        FOREIGN KEY (owner_id, budget_line_item_id)
        REFERENCES budget_line_items (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE income_records (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    income_type ENUM('salary', 'other') NOT NULL,
    source_id BIGINT UNSIGNED NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    earning_period CHAR(7) NOT NULL,
    received_date DATE NULL,
    source_name VARCHAR(200) NULL,
    notes TEXT NULL,
    fiscal_year SMALLINT UNSIGNED NULL,
    fiscal_quarter TINYINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NULL,
    seed_source_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
    seed_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_income_records_owner_id (owner_id, id),
    UNIQUE KEY uq_income_records_owner_transaction (owner_id, transaction_id),
    UNIQUE KEY uq_income_records_owner_seed_key (owner_id, seed_source_key),
    KEY ix_income_records_owner_period (owner_id, earning_period),
    CONSTRAINT fk_income_records_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_income_records_source
        FOREIGN KEY (owner_id, source_id)
        REFERENCES income_sources (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_income_records_transaction
        FOREIGN KEY (owner_id, transaction_id)
        REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE salary_components (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    income_record_id BIGINT UNSIGNED NOT NULL,
    component_type VARCHAR(60) NOT NULL,
    amount DECIMAL(20, 0) NOT NULL,
    notes TEXT NULL,
    seed_source_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
    seed_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salary_components_owner_id (owner_id, id),
    UNIQUE KEY uq_salary_components_owner_seed_key (owner_id, seed_source_key),
    KEY ix_salary_components_owner_income (owner_id, income_record_id),
    CONSTRAINT fk_salary_components_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_salary_components_income
        FOREIGN KEY (owner_id, income_record_id)
        REFERENCES income_records (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE balance_snapshots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    snapshot_date DATE NOT NULL,
    reported_balance DECIMAL(20, 0) NOT NULL,
    calculated_balance DECIMAL(20, 0) NULL,
    difference DECIMAL(20, 0) NULL,
    review_status VARCHAR(32) NOT NULL DEFAULT 'unreviewed',
    seed_source_key VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
    seed_payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_balance_snapshots_owner_id (owner_id, id),
    UNIQUE KEY uq_balance_snapshots_owner_account_date
        (owner_id, account_id, snapshot_date),
    UNIQUE KEY uq_balance_snapshots_owner_seed_key (owner_id, seed_source_key),
    CONSTRAINT fk_balance_snapshots_owner
        FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_balance_snapshots_account
        FOREIGN KEY (owner_id, account_id)
        REFERENCES accounts (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
