# Pause-Funktion

## Übersicht
Die Zeiterfassung hat jetzt einen **Pause-Button**, mit dem du während der Arbeitszeit pausieren kannst ohne den Timer komplett zu stoppen.

## Features

### ⏸ Pause-Button
- Erscheint automatisch wenn der Timer läuft
- **Gelb** = Pause
- **Grün** = Fortsetzen

### 🕐 Pause-Tracking
- Pausenzeiten werden automatisch aufgezeichnet
- Mehrere Pausen möglich (werden addiert)
- Pausenzeit wird von der Arbeitszeit abgezogen

### 📊 Anzeige
**Während Timer läuft:**
- Status ändert sich zu "PAUSIERT" (orange)
- Timer läuft weiter (Gesamtzeit)
- Arbeitszeit = Gesamtzeit - Pausenzeit

**In der Übersicht:**
- Gesamtdauer angezeigt
- Netto-Arbeitszeit (ohne Pausen)
- Pausenzeit in orange

## Verwendung

### Pause einlegen
1. Timer läuft
2. Klicke auf **"⏸ Pause"**
3. Status: PAUSIERT
4. Timer stoppt (Arbeitszeit)

### Pause beenden
1. Timer ist pausiert
2. Klicke auf **"▶ Fortsetzen"**
3. Status: Timer läuft
4. Pausenzeit wird gespeichert

### Beispiel-Workflow
```
08:00 - Timer starten
10:30 - Pause (30 Min Kaffeepause)
11:00 - Fortsetzen
12:00 - Pause (60 Min Mittagspause)
13:00 - Fortsetzen
17:00 - Timer stoppen

Ergebnis:
- Gesamtzeit: 9h 0m
- Pausenzeit: 1h 30m
- Arbeitszeit: 7h 30m ✓
```

## Technische Details

### Datenbank
Neue Felder in `time_entries`:
```sql
is_paused BOOLEAN DEFAULT FALSE
pause_start_time DATETIME DEFAULT NULL
total_pause_minutes INT DEFAULT 0
```

### API-Endpunkte
- `POST /api/timetrack.php?action=pause` - Timer pausieren
- `POST /api/timetrack.php?action=resume` - Timer fortsetzen

### Berechnung
```
Arbeitszeit = Gesamtzeit - Pausenzeit

Bei laufendem Timer:
  Gesamt = JETZT - Startzeit
  Pausen = total_pause_minutes + aktuelle_pause
  Arbeit = Gesamt - Pausen
```

## Installation

### Datenbank-Update
```bash
mysql -u [username] -p zeiterfassung < database/update_pause.sql
```

Oder manuell in phpMyAdmin:
```sql
ALTER TABLE time_entries
ADD COLUMN is_paused BOOLEAN DEFAULT FALSE AFTER is_running,
ADD COLUMN pause_start_time DATETIME DEFAULT NULL AFTER is_paused,
ADD COLUMN total_pause_minutes INT DEFAULT 0 AFTER pause_start_time;
```

## Multi-Device Synchronisation
- Pause-Status wird zwischen Geräten synchronisiert
- Nach max. 5 Sekunden siehst du den Status auf allen Geräten
- Pause am PC → sichtbar am Handy

## Zusammenspiel mit anderen Features

### Automatische Pausen
- Werden beim Stoppen des Timers gebucht
- **Nicht** während der Timer läuft
- Können nachträglich gelöscht werden

### Manuelle Pausen (Pause-Button)
- Während der Timer läuft
- Beliebig oft möglich
- Werden in `total_pause_minutes` akkumuliert

### Gesetzliche Pausen vs. Manuelle Pausen
- **Gesetzliche Pausen**: Nach 6h10 / 9h10 (automatisch beim Stoppen)
- **Manuelle Pausen**: Jederzeit während Timer läuft (Pause-Button)
- Beide werden von der Arbeitszeit abgezogen

## Dateien geändert
- `database/schema.sql` - Pause-Felder hinzugefügt
- `database/update_pause.sql` - Update-Script (neu)
- `api/timetrack.php` - Pause/Resume Endpunkte
- `assets/js/app.js` - Pause-Logik Frontend
- `index.html` - Versionen aktualisiert
- `service-worker.js` - Cache v7

## Version
**v10.0** - Pause-Funktion implementiert
