-- Recreate Script: Drop and create overtime_balance table for cumulative balance

USE zeiterfassung;

-- Drop the existing table to avoid conflicts
DROP TABLE IF EXISTS overtime_balance;

-- Create the new table with a cumulative structure
CREATE TABLE overtime_balance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    balance_minutes INT NOT NULL DEFAULT 0,
    last_updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (user_id),
    CONSTRAINT fk_overtime_balance_user_id FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Erfolgsmeldung
SELECT 'overtime_balance table successfully recreated for cumulative balance!' as Status;
