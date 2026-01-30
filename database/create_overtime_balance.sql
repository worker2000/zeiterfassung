-- Create Script: overtime_balance Tabelle hinzufügen

USE zeiterfassung;

CREATE TABLE IF NOT EXISTS overtime_balance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    year INT NOT NULL,
    balance_minutes INT NOT NULL DEFAULT 0, -- Überstunden in Minuten
    last_updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (user_id, year),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Erfolgsmeldung
SELECT 'overtime_balance Tabelle erfolgreich erstellt!' as Status;
