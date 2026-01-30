-- Update Script: Pause-Funktionalität hinzufügen
-- Fügt Pause-Felder zur time_entries Tabelle hinzu

USE zeiterfassung;

-- Füge Pause-Felder hinzu
ALTER TABLE time_entries
ADD COLUMN is_paused BOOLEAN DEFAULT FALSE AFTER is_running,
ADD COLUMN pause_start_time DATETIME DEFAULT NULL AFTER is_paused,
ADD COLUMN total_pause_minutes INT DEFAULT 0 AFTER pause_start_time;

-- Erfolgsmeldung
SELECT 'Pause-Felder erfolgreich hinzugefügt!' as Status;
