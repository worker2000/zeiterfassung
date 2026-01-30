-- Lizenz-System für Zeiterfassung
-- Ermöglicht Freischaltung zusätzlicher Benutzer

CREATE TABLE IF NOT EXISTS licenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    license_key VARCHAR(64) NOT NULL,
    license_type ENUM('starter', 'team', 'business', 'enterprise') DEFAULT 'starter',
    max_users INT NOT NULL DEFAULT 2,
    activated_at TIMESTAMP NULL DEFAULT NULL,
    expires_at DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT DEFAULT NULL,
    UNIQUE KEY unique_license_key (license_key),
    KEY idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einstellungen-Tabelle für globale Konfiguration
CREATE TABLE IF NOT EXISTS app_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Einstellungen
INSERT INTO app_settings (setting_key, setting_value) VALUES
('max_users_free', '2'),
('app_version', '1.0.0'),
('license_check_enabled', 'false')
ON DUPLICATE KEY UPDATE setting_key = setting_key;
