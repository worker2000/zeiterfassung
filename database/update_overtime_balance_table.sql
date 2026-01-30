-- Update Script: Modify overtime_balance table to be cumulative (Safe Version)

USE zeiterfassung;

-- 1. Drop the foreign key constraint
ALTER TABLE overtime_balance DROP FOREIGN KEY overtime_balance_ibfk_1;

-- 2. Drop the old unique key
ALTER TABLE overtime_balance DROP INDEX user_id;

-- 3. Drop the year column
ALTER TABLE overtime_balance DROP COLUMN year;

-- 4. Add a new unique key just for user_id
ALTER TABLE overtime_balance ADD UNIQUE KEY (user_id);

-- 5. Re-add the foreign key constraint
ALTER TABLE overtime_balance ADD CONSTRAINT fk_overtime_balance_user_id FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

-- Erfolgsmeldung
SELECT 'overtime_balance table successfully modified for cumulative balance!' as Status;
