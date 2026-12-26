ALTER TABLE rental_properties
    ADD COLUMN archival_status ENUM('active', 'archived') NOT NULL DEFAULT 'active';

ALTER TABLE rental_costs
    ADD COLUMN record_status ENUM('active', 'cancelled') NOT NULL DEFAULT 'active';
