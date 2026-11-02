-- 005_clube_fidelidade.sql
-- Cartao-fidelidade "Clube Cesar": coluna cosmetica de pontos em users. Idempotente (roda a cada start).
-- A flag `freguesia` NAO vive no banco; e injetada no backend (Admin::fidelidade) no campo de pontos.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS loyalty_points INT UNSIGNED NOT NULL DEFAULT 0;
