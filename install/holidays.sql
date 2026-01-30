-- Deutsche Feiertage 2025 und 2026
-- Bundesweite Feiertage (state = NULL) und landesspezifische Feiertage

-- 2025 - Bundesweite Feiertage
INSERT IGNORE INTO holidays (name, holiday_date, state) VALUES
('Neujahr', '2025-01-01', NULL),
('Karfreitag', '2025-04-18', NULL),
('Ostermontag', '2025-04-21', NULL),
('Tag der Arbeit', '2025-05-01', NULL),
('Christi Himmelfahrt', '2025-05-29', NULL),
('Pfingstmontag', '2025-06-09', NULL),
('Tag der Deutschen Einheit', '2025-10-03', NULL),
('1. Weihnachtsfeiertag', '2025-12-25', NULL),
('2. Weihnachtsfeiertag', '2025-12-26', NULL);

-- 2025 - Landesspezifische Feiertage
INSERT IGNORE INTO holidays (name, holiday_date, state) VALUES
-- Heilige Drei Könige (BW, BY, ST)
('Heilige Drei Könige', '2025-01-06', 'BW'),
('Heilige Drei Könige', '2025-01-06', 'BY'),
('Heilige Drei Könige', '2025-01-06', 'ST'),
-- Fronleichnam (BW, BY, HE, NW, RP, SL)
('Fronleichnam', '2025-06-19', 'BW'),
('Fronleichnam', '2025-06-19', 'BY'),
('Fronleichnam', '2025-06-19', 'HE'),
('Fronleichnam', '2025-06-19', 'NW'),
('Fronleichnam', '2025-06-19', 'RP'),
('Fronleichnam', '2025-06-19', 'SL'),
-- Mariä Himmelfahrt (BY, SL)
('Mariä Himmelfahrt', '2025-08-15', 'BY'),
('Mariä Himmelfahrt', '2025-08-15', 'SL'),
-- Reformationstag (BB, HB, HH, MV, NI, SN, ST, SH, TH)
('Reformationstag', '2025-10-31', 'BB'),
('Reformationstag', '2025-10-31', 'HB'),
('Reformationstag', '2025-10-31', 'HH'),
('Reformationstag', '2025-10-31', 'MV'),
('Reformationstag', '2025-10-31', 'NI'),
('Reformationstag', '2025-10-31', 'SN'),
('Reformationstag', '2025-10-31', 'ST'),
('Reformationstag', '2025-10-31', 'SH'),
('Reformationstag', '2025-10-31', 'TH'),
-- Allerheiligen (BW, BY, NW, RP, SL)
('Allerheiligen', '2025-11-01', 'BW'),
('Allerheiligen', '2025-11-01', 'BY'),
('Allerheiligen', '2025-11-01', 'NW'),
('Allerheiligen', '2025-11-01', 'RP'),
('Allerheiligen', '2025-11-01', 'SL'),
-- Buß- und Bettag (SN)
('Buß- und Bettag', '2025-11-19', 'SN');

-- 2026 - Bundesweite Feiertage
INSERT IGNORE INTO holidays (name, holiday_date, state) VALUES
('Neujahr', '2026-01-01', NULL),
('Karfreitag', '2026-04-03', NULL),
('Ostermontag', '2026-04-06', NULL),
('Tag der Arbeit', '2026-05-01', NULL),
('Christi Himmelfahrt', '2026-05-14', NULL),
('Pfingstmontag', '2026-05-25', NULL),
('Tag der Deutschen Einheit', '2026-10-03', NULL),
('1. Weihnachtsfeiertag', '2026-12-25', NULL),
('2. Weihnachtsfeiertag', '2026-12-26', NULL);

-- 2026 - Landesspezifische Feiertage
INSERT IGNORE INTO holidays (name, holiday_date, state) VALUES
-- Heilige Drei Könige (BW, BY, ST)
('Heilige Drei Könige', '2026-01-06', 'BW'),
('Heilige Drei Könige', '2026-01-06', 'BY'),
('Heilige Drei Könige', '2026-01-06', 'ST'),
-- Fronleichnam (BW, BY, HE, NW, RP, SL)
('Fronleichnam', '2026-06-04', 'BW'),
('Fronleichnam', '2026-06-04', 'BY'),
('Fronleichnam', '2026-06-04', 'HE'),
('Fronleichnam', '2026-06-04', 'NW'),
('Fronleichnam', '2026-06-04', 'RP'),
('Fronleichnam', '2026-06-04', 'SL'),
-- Mariä Himmelfahrt (BY, SL)
('Mariä Himmelfahrt', '2026-08-15', 'BY'),
('Mariä Himmelfahrt', '2026-08-15', 'SL'),
-- Reformationstag (BB, HB, HH, MV, NI, SN, ST, SH, TH)
('Reformationstag', '2026-10-31', 'BB'),
('Reformationstag', '2026-10-31', 'HB'),
('Reformationstag', '2026-10-31', 'HH'),
('Reformationstag', '2026-10-31', 'MV'),
('Reformationstag', '2026-10-31', 'NI'),
('Reformationstag', '2026-10-31', 'SN'),
('Reformationstag', '2026-10-31', 'ST'),
('Reformationstag', '2026-10-31', 'SH'),
('Reformationstag', '2026-10-31', 'TH'),
-- Allerheiligen (BW, BY, NW, RP, SL)
('Allerheiligen', '2026-11-01', 'BW'),
('Allerheiligen', '2026-11-01', 'BY'),
('Allerheiligen', '2026-11-01', 'NW'),
('Allerheiligen', '2026-11-01', 'RP'),
('Allerheiligen', '2026-11-01', 'SL'),
-- Buß- und Bettag (SN)
('Buß- und Bettag', '2026-11-18', 'SN');

-- 2027 - Bundesweite Feiertage
INSERT IGNORE INTO holidays (name, holiday_date, state) VALUES
('Neujahr', '2027-01-01', NULL),
('Karfreitag', '2027-03-26', NULL),
('Ostermontag', '2027-03-29', NULL),
('Tag der Arbeit', '2027-05-01', NULL),
('Christi Himmelfahrt', '2027-05-06', NULL),
('Pfingstmontag', '2027-05-17', NULL),
('Tag der Deutschen Einheit', '2027-10-03', NULL),
('1. Weihnachtsfeiertag', '2027-12-25', NULL),
('2. Weihnachtsfeiertag', '2027-12-26', NULL);
