-- Füge initial_offset_minutes Spalte zur overtime_balance Tabelle hinzu
-- Dieser Wert gleicht die Differenz zwischen manuell gesetztem Guthaben und
-- dynamisch berechneten Überstunden aus

USE zeiterfassung;

ALTER TABLE overtime_balance
ADD COLUMN IF NOT EXISTS initial_offset_minutes INT NOT NULL DEFAULT 0
COMMENT 'Offset für alte Überstunden, die nicht im System erfasst sind';

SELECT 'initial_offset_minutes Spalte erfolgreich hinzugefügt!' as Status;
