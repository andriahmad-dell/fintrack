ALTER TABLE bills
    ADD COLUMN original_due_date DATE NULL AFTER due_date;

UPDATE bills SET original_due_date = due_date WHERE series_id IS NOT NULL;

ALTER TABLE bills
    ADD UNIQUE KEY uq_bills_series_original_due (owner_id, series_id, original_due_date),
    DROP CHECK ck_bills_settlement_fields,
    MODIFY COLUMN status ENUM('scheduled', 'unpaid', 'paid', 'cancelled') NOT NULL DEFAULT 'unpaid',
    ADD CONSTRAINT ck_bills_settlement_fields CHECK (
        (
            status = 'paid'
            AND paid_date IS NOT NULL
            AND actual_amount IS NOT NULL
            AND actual_amount > 0
            AND transaction_id IS NOT NULL
        )
        OR (
            status IN ('scheduled', 'unpaid', 'cancelled')
            AND paid_date IS NULL
            AND actual_amount IS NULL
            AND payment_account_id IS NULL
            AND payment_method IS NULL
            AND transaction_id IS NULL
        )
    );
