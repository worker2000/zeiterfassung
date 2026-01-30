# Timer-Synchronisation zwischen Geräten

## Übersicht
Die Zeiterfassung synchronisiert jetzt automatisch den Timer-Status zwischen allen Geräten, auf denen du mit demselben Account eingeloggt bist.

## Funktionsweise

### Automatische Synchronisation
- **Polling-Intervall**: Alle 5 Sekunden
- **Geräte-übergreifend**: PC, Tablet, Smartphone
- **Echtzeit-Updates**: Timer-Status wird automatisch aktualisiert

### Szenarien

#### 1. Timer auf anderem Gerät starten
- **Was passiert**: Du startest den Timer am PC
- **Auf Handy**: Nach max. 5 Sekunden wird der laufende Timer automatisch angezeigt
- **Notification**: "Timer auf anderem Gerät gestartet"

#### 2. Timer auf anderem Gerät stoppen
- **Was passiert**: Du stoppst den Timer am Handy
- **Auf PC**: Nach max. 5 Sekunden wird der Timer gestoppt und die Übersicht aktualisiert
- **Notification**: "Timer auf anderem Gerät gestoppt"

#### 3. Neuer Timer während ein anderer läuft
- **Was passiert**: Du startest einen neuen Timer (alter wird automatisch gestoppt)
- **Auf anderen Geräten**: Der neue Timer wird angezeigt
- **Notification**: "Neuer Timer auf anderem Gerät gestartet"

## Technische Details

### Implementierung
```javascript
// Synchronisation alle 5 Sekunden
syncInterval = setInterval(syncTimerState, 5000);

// Status vom Server abrufen
GET /api/timetrack.php?action=current

// Vergleich: Server-Status vs. Lokaler Status
if (serverRunning && !localRunning) {
    // Timer wurde auf anderem Gerät gestartet
    showActiveTimer(serverData);
}
```

### API-Aufrufe
- **Endpoint**: `GET /api/timetrack.php?action=current`
- **Frequenz**: Alle 5 Sekunden (nur wenn eingeloggt)
- **Bandbreite**: Minimal (~100 Bytes pro Request)

### Lifecycle
- **Start**: Beim Login / App-Start
- **Aktiv**: Während die App geöffnet ist
- **Stop**: Beim Logout / App-Schließen

## Vorteile

✅ **Multi-Device Workflow**: Starte am PC, stoppe am Handy
✅ **Keine Doppel-Timer**: Nur ein Timer kann gleichzeitig laufen
✅ **Automatische Aktualisierung**: Keine manuelle Seiten-Aktualisierung nötig
✅ **Benachrichtigungen**: Du siehst sofort, wenn sich was ändert

## Performance

- **Netzwerk**: Sehr geringe Last (1 Request alle 5 Sek)
- **Server**: Minimale CPU-Nutzung (einfache DB-Abfrage)
- **Client**: Keine Performance-Einbußen
- **Battery**: Vernachlässigbarer Akku-Verbrauch

## Fehlerbehandlung

- **Netzwerkfehler**: Werden stillschweigend ignoriert
- **Session abgelaufen**: Automatischer Redirect zum Login
- **Keine Störung**: Fehler werden nur in der Konsole geloggt

## Changelog

### Version 7.0 (aktuell)
- ✅ Timer-Synchronisation zwischen Geräten
- ✅ Automatisches Polling alle 5 Sekunden
- ✅ Toast-Benachrichtigungen bei Status-Änderungen
- ✅ Automatische Daten-Aktualisierung nach Timer-Stop

### Frühere Versionen
- Version 6.0: Pausenautomatik + manuelle Zeitbearbeitung
- Version 5.0: Basis-Zeiterfassung

## Dateien geändert
- `assets/js/app.js` - Sync-Logik hinzugefügt
- `service-worker.js` - Cache v3
- `index.html` - Asset-Versionen aktualisiert
