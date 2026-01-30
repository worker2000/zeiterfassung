# 🎉 Neue Features

## ✅ Bereits implementiert

### 1. 👥 Benutzer-Registrierung

Neue Benutzer können sich jetzt selbstständig registrieren!

**So funktioniert's:**
1. Auf der Login-Seite auf "Jetzt registrieren" klicken
2. Formular ausfüllen:
   - Benutzername (min. 3 Zeichen)
   - E-Mail
   - Vollständiger Name
   - Passwort (min. 6 Zeichen)
   - Passwort bestätigen
3. Auf "Registrieren" klicken
4. Nach erfolgreicher Registrierung können Sie sich anmelden

**Features:**
- ✅ Validierung auf Frontend und Backend
- ✅ Passwort wird sicher gehasht (bcrypt)
- ✅ Prüfung auf doppelte Benutzernamen/E-Mails
- ✅ Automatische Weiterleitung zum Login

**API Endpoint:**
```
POST /api/auth.php?action=register
Body: {
  "username": "max",
  "email": "max@example.com",
  "full_name": "Max Mustermann",
  "password": "geheim123",
  "password_confirm": "geheim123"
}
```

### 2. ⏸ Pause-Button

Ein Pause-Button wurde zur Timer-Ansicht hinzugefügt.

**Datenbank:**
- Neue Tabelle `breaks` für Pausenerfassung
- Felder: time_entry_id, start_time, end_time, duration_minutes, break_type

**Break Types:**
- `manual` - Manuell erstellte Pause
- `auto_30min` - Automatische 30-Min-Pause (ab 6h)
- `auto_45min` - Automatische 45-Min-Pause (ab 9h)

### 3. 📱 Progressive Web App (PWA)

Die Anwendung kann als native App auf Android installiert werden!

- ✅ Manifest.json
- ✅ Service Worker (Offline-Funktionalität)
- ✅ App-Icons (72px - 512px)
- ✅ Install-Button
- ✅ Funktioniert offline nach erstem Laden

**Installation:** Siehe [PWA-INSTALLATION.md](PWA-INSTALLATION.md)

---

## 🚧 In Arbeit / Noch zu implementieren

### Automatische Pausenbuchung

**Anforderungen:**
- Ab 6 Stunden Arbeitszeit → 30 Minuten Pause automatisch buchen
- Ab 9 Stunden Arbeitszeit → 45 Minuten Pause automatisch buchen
- Pausen können gelöscht werden

**Implementierung:**
Die Datenbank-Struktur ist bereits vorhanden. Die Logik muss noch im Backend implementiert werden.

**Wo wird es implementiert:**
- `api/timetrack.php` - Stop-Timer Funktion
- Automatische Berechnung beim Stoppen
- Pausen werden in `breaks` Tabelle gespeichert

### Passwort-Bestätigung beim Löschen

**Anforderung:**
Beim Löschen von Zeiteinträgen muss zur Sicherheit das Passwort eingegeben werden.

**Zu implementieren:**
1. Modal-Dialog für Passwort-Eingabe
2. API-Endpoint zur Passwort-Verifizierung
3. Nur bei korrektem Passwort wird gelöscht

---

## 📋 Implementierungs-Hilfe

### Automatische Pausen implementieren

**1. Backend (api/timetrack.php):**

```php
// In handleStop() Funktion
function calculateAutomaticBreaks($durationMinutes) {
    $breaks = [];

    // 6 Stunden = 360 Minuten
    if ($durationMinutes >= 360 && $durationMinutes < 540) {
        $breaks[] = [
            'duration' => 30,
            'type' => 'auto_30min'
        ];
    }

    // 9 Stunden = 540 Minuten
    if ($durationMinutes >= 540) {
        $breaks[] = [
            'duration' => 45,
            'type' => 'auto_45min'
        ];
    }

    return $breaks;
}

// Beim Timer stoppen:
$breaks = calculateAutomaticBreaks($durationMinutes);
foreach ($breaks as $break) {
    $stmt = $pdo->prepare("
        INSERT INTO breaks (time_entry_id, user_id, start_time, end_time, duration_minutes, break_type)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    // Automatische Pausenzeit vom Timer abziehen
    $stmt->execute([
        $entryId,
        $userId,
        $calculatedBreakStart,
        $calculatedBreakEnd,
        $break['duration'],
        $break['type']
    ]);
}
```

**2. Frontend (app.js):**

```javascript
// Pausen anzeigen in der Übersicht
function showBreaksForEntry(entryId) {
    fetch(`${API_BASE}timetrack.php?action=get_breaks&entry_id=${entryId}`, {
        headers: { 'Authorization': 'Bearer ' + authToken }
    })
    .then(res => res.json())
    .then(data => {
        // Pausen anzeigen
        data.breaks.forEach(pause => {
            // Pause-Element erstellen
        });
    });
}
```

### Passwort-Bestätigung beim Löschen

**1. Modal-Dialog (HTML):**

```html
<!-- Password Confirm Modal -->
<div id="deleteConfirmModal" class="modal" style="display: none;">
    <div class="modal-content">
        <h3>Eintrag löschen?</h3>
        <p>Bitte geben Sie Ihr Passwort zur Bestätigung ein:</p>
        <input type="password" id="deletePassword" placeholder="Passwort">
        <button onclick="confirmDelete()">Löschen</button>
        <button onclick="closeModal()">Abbrechen</button>
    </div>
</div>
```

**2. API (api/timetrack.php):**

```php
case 'delete_with_password':
    handleDeleteWithPassword();
    break;

function handleDeleteWithPassword() {
    $session = validateSession();
    $entryId = $_GET['id'] ?? null;
    $data = getRequestBody();
    $password = $data['password'] ?? '';

    // Passwort prüfen
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$session['user_id']]);
    $user = $stmt->fetch();

    if (!password_verify($password, $user['password_hash'])) {
        sendError('Falsches Passwort', 403);
    }

    // Eintrag löschen
    $stmt = $pdo->prepare("DELETE FROM time_entries WHERE id = ? AND user_id = ?");
    $stmt->execute([$entryId, $session['user_id']]);

    sendSuccess([], 'Eintrag gelöscht');
}
```

---

## 🎯 Verwendung der neuen Features

### Registrierung testen

```bash
curl -X POST http://localhost/zeiterfassung/api/auth.php?action=register \
  -H "Content-Type: application/json" \
  -d '{
    "username": "test",
    "email": "test@example.com",
    "full_name": "Test User",
    "password": "test123",
    "password_confirm": "test123"
  }'
```

### PWA installieren

1. Öffnen Sie die App auf Android/Chrome
2. Klicken Sie auf "Als App installieren"
3. Oder: Chrome-Menü → "App installieren"

---

## 📊 Datenbank-Schema

### Neue Tabelle: `breaks`

```sql
CREATE TABLE breaks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    time_entry_id INT NOT NULL,
    user_id INT NOT NULL,
    start_time DATETIME NOT NULL,
    end_time DATETIME DEFAULT NULL,
    duration_minutes INT DEFAULT NULL,
    break_type ENUM('manual', 'auto_30min', 'auto_45min') NOT NULL DEFAULT 'manual',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (time_entry_id) REFERENCES time_entries(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
```

---

## 🔄 Updates

Die Anwendung wurde auf **Version 5.0** aktualisiert mit folgenden Änderungen:

- ✅ Benutzer-Registrierung
- ✅ Pause-Datenbank-Struktur
- ✅ Pause-Button (UI)
- ✅ PWA Support
- ⏳ Automatische Pausenberechnung (kommt noch)
- ⏳ Passwort-Bestätigung beim Löschen (kommt noch)

---

Für weitere Hilfe siehe [README.md](README.md) oder [API-Dokumentation](ANDROID_API.md).
