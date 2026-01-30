# Pausenautomatik und manuelle Zeitbearbeitung

## Übersicht
Die Zeiterfassung wurde um folgende Features erweitert:

### 1. Automatische Pausenbuchung
Beim Stoppen eines Timers werden automatisch Pausen gebucht, basierend auf der Gesamtarbeitszeit:

- **Nach 6 Stunden 10 Minuten (370 Min)**: 30 Minuten Pause
- **Nach 9 Stunden 10 Minuten (550 Min)**: 45 Minuten Pause

Die Pausen werden automatisch in der Datenbank gespeichert und können:
- **Angezeigt werden** in der Übersicht der Zeiteinträge
- **Gelöscht werden** wenn sie nicht genommen wurden

### 2. Manuelle Zeitbearbeitung
Gespeicherte Zeiteinträge können nachträglich bearbeitet werden:

- **Startzeit und -datum** anpassen
- **Endzeit und -datum** anpassen
- **Notizen** ändern

Bei der Bearbeitung werden automatische Pausen neu berechnet, basierend auf der neuen Gesamtdauer.

## Installation

### Datenbank-Update
Führen Sie das folgende SQL-Script aus, um die `breaks` Tabelle zu erstellen:

```bash
mysql -u [username] -p zeiterfassung < database/update_breaks.sql
```

Oder verwenden Sie phpMyAdmin und führen Sie den Inhalt von `database/update_breaks.sql` aus.

## Verwendung

### Pausen anzeigen
- Nach dem Stoppen eines Timers werden automatische Pausen gebucht
- Die Pausen werden unter jedem Zeiteintrag in der Übersicht angezeigt
- Badge-Farbe zeigt den Typ:
  - **Grün**: Automatische 30 Min Pause
  - **Orange**: Automatische 45 Min Pause
  - **Blau**: Manuelle Pause

### Pausen löschen
- Klicken Sie auf das **× Symbol** neben einer Pause
- Bestätigen Sie die Löschung
- Die Pause wird aus der Datenbank entfernt

### Zeiteinträge bearbeiten
1. Klicken Sie auf **✏️ Bearbeiten** bei einem Zeiteintrag
2. Ändern Sie Startzeit, Endzeit oder Notizen
3. Klicken Sie auf **Speichern**
4. Die Änderungen werden gespeichert und automatische Pausen neu berechnet

## Technische Details

### Datenbank
Neue Tabelle `breaks`:
```sql
CREATE TABLE IF NOT EXISTS breaks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    time_entry_id INT NOT NULL,
    user_id INT NOT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME NOT NULL,
    duration_minutes INT NOT NULL,
    break_type ENUM('auto_30min', 'auto_45min', 'manual') NOT NULL DEFAULT 'manual',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (time_entry_id) REFERENCES time_entries(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
```

### API Endpoints
- `GET /api/timetrack.php?action=get_breaks&entry_id=X` - Pausen abrufen
- `POST /api/timetrack.php?action=delete_break` - Pause löschen
- `POST /api/timetrack.php?action=update` - Zeiteintrag bearbeiten

### Dateien geändert
- `database/schema.sql` - breaks Tabelle hinzugefügt
- `database/update_breaks.sql` - Update-Script erstellt
- `api/timetrack.php` - Pausenlogik angepasst (6h 10min / 9h 10min), Update-Endpunkt hinzugefügt
- `index.html` - Edit-Modal hinzugefügt
- `assets/js/app.js` - Edit-Funktionalität implementiert

## Hinweise
- Laufende Timer können nicht bearbeitet werden (zuerst stoppen)
- Beim Bearbeiten werden nur automatische Pausen neu berechnet
- Manuelle Pausen bleiben erhalten
- Automatische Pausen können jederzeit gelöscht werden
