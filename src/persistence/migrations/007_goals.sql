CREATE TABLE goals (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    target_amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    target_date DATE NOT NULL,
    status ENUM('active', 'archived') NOT NULL DEFAULT 'active',
    PRIMARY KEY (id),
    UNIQUE KEY uq_goals_owner_id (owner_id, id),
    KEY ix_goals_owner_status (owner_id, status),
    CONSTRAINT ck_goals_target_positive CHECK (target_amount > 0),
    CONSTRAINT fk_goals_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE goal_progress_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    owner_id BIGINT UNSIGNED NOT NULL,
    goal_id BIGINT UNSIGNED NOT NULL,
    date DATE NOT NULL,
    amount DECIMAL(20, 0) UNSIGNED NOT NULL,
    transaction_id BIGINT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_goal_entries_owner_id (owner_id, id),
    KEY ix_goal_entries_goal_date (owner_id, goal_id, date, id),
    KEY ix_goal_entries_transaction (owner_id, transaction_id),
    CONSTRAINT ck_goal_entries_amount_positive CHECK (amount > 0),
    CONSTRAINT fk_goal_entries_owner FOREIGN KEY (owner_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_goal_entries_goal FOREIGN KEY (owner_id, goal_id) REFERENCES goals (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_goal_entries_transaction FOREIGN KEY (owner_id, transaction_id) REFERENCES transactions (owner_id, id)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
