-- Update Script: Add 'overtime_reduction' to absences.type ENUM

USE zeiterfassung;

ALTER TABLE absences MODIFY COLUMN type ENUM('vacation','sick','other','overtime_reduction') DEFAULT 'vacation';

-- Erfolgsmeldung
SELECT 'absences.type ENUM successfully updated!' as Status;
