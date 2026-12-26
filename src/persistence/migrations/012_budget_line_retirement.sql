ALTER TABLE budget_line_items
    ADD COLUMN status ENUM('active', 'retired') NOT NULL DEFAULT 'active' AFTER planned_amount;
