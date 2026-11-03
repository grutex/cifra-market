ALTER TABLE superadmin_calls
    ADD COLUMN IF NOT EXISTS description TEXT NOT NULL DEFAULT '';
