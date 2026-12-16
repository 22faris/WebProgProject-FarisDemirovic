-- Add-only upgrade for an existing SpendWise database. Run once.
-- Adding this NOT NULL column with a default assigns every existing user
-- the regular 'user' role while preserving all rows and relationships.
ALTER TABLE users
    ADD COLUMN role ENUM('admin', 'user') NOT NULL DEFAULT 'user' AFTER password_hash;
