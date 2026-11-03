ALTER TABLE superadmin_calls
    MODIFY COLUMN status ENUM('open','blocked','approved') NOT NULL DEFAULT 'open';
