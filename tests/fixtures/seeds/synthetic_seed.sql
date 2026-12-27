-- Synthetic fixture only: no private source files.
INSERT INTO users (email, status, created_at)
VALUES ('seed-owner@example.test', 'active', '2026-01-01 00:00:00');

INSERT INTO users (email, status, created_at)
VALUES ('seed-other@example.test', 'active', '2026-01-01 00:00:00');
