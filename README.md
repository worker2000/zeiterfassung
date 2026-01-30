# Zeiterfassung

Eine moderne, webbasierte Zeiterfassungs-Anwendung für kleine und mittlere Unternehmen.

![PHP](https://img.shields.io/badge/PHP-7.4+-blue.svg)
![MySQL](https://img.shields.io/badge/MySQL-5.7+-orange.svg)
![License](https://img.shields.io/badge/License-Proprietary-red.svg)

## Features

- **Zeiterfassung** - Start/Stop-Timer mit automatischer Pausenberechnung
- **Überstundenverwaltung** - Kumulatives Überstundenkonto mit Trend-Ansicht
- **Urlaubsverwaltung** - Urlaubsanträge mit Feiertags-Berücksichtigung
- **Überstundenabbau** - Überstunden als Freizeit nehmen
- **Homeoffice-Tracking** - Unterscheidung zwischen Büro und Homeoffice
- **Automatische Pausen** - Gesetzeskonforme Pausenberechnung nach deutschem Arbeitsrecht
- **Export** - Daten als CSV exportieren
- **Responsive Design** - Funktioniert auf Desktop und Mobilgeräten

## Systemanforderungen

- PHP 7.4 oder höher
- MySQL 5.7 / MariaDB 10.3 oder höher
- Apache/Nginx Webserver
- PHP Extensions: PDO, PDO_MySQL, JSON

## Installation

### 1. Dateien hochladen

Laden Sie alle Dateien in Ihr Webverzeichnis hoch:

```bash
git clone https://github.com/worker2000/zeiterfassung.git
cd zeiterfassung
```

### 2. Installationsassistent

Öffnen Sie im Browser:

```
https://ihre-domain.de/zeiterfassung/install/
```

Der Installationsassistent führt Sie durch:
1. Systemprüfung
2. Datenbank-Konfiguration
3. Tabellen erstellen
4. Admin-Benutzer anlegen

### 3. Sicherheit

Nach der Installation:

```bash
# Install-Verzeichnis entfernen oder sperren
rm -rf install/
# oder
chmod 000 install/

# Config-Datei schützen
chmod 640 config/database.php
```

## Manuelle Installation

Falls Sie den Installationsassistenten nicht verwenden möchten:

1. Kopieren Sie `config/database.example.php` nach `config/database.php`
2. Passen Sie die Datenbankverbindungsdaten an
3. Importieren Sie `install/schema.sql` in Ihre Datenbank
4. Importieren Sie `install/holidays.sql` für deutsche Feiertage
5. Erstellen Sie einen Benutzer manuell in der `users` Tabelle

## Lizenzierung

### Kostenlose Version
- Bis zu **2 Benutzer** kostenlos
- Alle Kernfunktionen enthalten

### Erweiterte Lizenzen
Für mehr Benutzer können Sie eine Lizenz erwerben:

| Lizenz | Benutzer | Preis |
|--------|----------|-------|
| Team | bis 10 | Auf Anfrage |
| Business | bis 50 | Auf Anfrage |
| Enterprise | Unbegrenzt | Auf Anfrage |

Kontaktieren Sie uns für Lizenzanfragen.

## Konfiguration

### Arbeitszeit anpassen

Jeder Benutzer kann seine Sollarbeitszeit individuell einstellen:
- Standard: 8 Stunden/Tag, 40 Stunden/Woche
- Einstellbar über das Zahnrad-Symbol in der App

### Bundesland für Feiertage

In den Benutzereinstellungen kann das Bundesland hinterlegt werden, um landesspezifische Feiertage zu berücksichtigen.

## API

Die Anwendung bietet eine REST-API für alle Funktionen:

- `/api/auth.php` - Authentifizierung
- `/api/timetrack.php` - Zeiterfassung
- `/api/vacation.php` - Urlaub & Abwesenheiten
- `/api/settings.php` - Einstellungen & Überstunden
- `/api/license.php` - Lizenzverwaltung

## Entwicklung

Dieses Projekt wurde mit Unterstützung von **Claude** (Anthropic AI) entwickelt.

### Technologie-Stack

- **Frontend**: Vanilla JavaScript, CSS3
- **Backend**: PHP 7.4+
- **Datenbank**: MySQL/MariaDB
- **Charts**: Chart.js

## Support

Bei Fragen oder Problemen:
- Erstellen Sie ein [Issue](https://github.com/worker2000/zeiterfassung/issues)
- Kontaktieren Sie den Entwickler

## Changelog

### Version 1.0.0
- Initiale Veröffentlichung
- Zeiterfassung mit Start/Stop
- Überstundenverwaltung
- Urlaubsverwaltung
- Überstundenabbau
- Automatische Pausenberechnung
- Lizenz-System

---

Entwickelt mit ❤️ und [Claude](https://claude.ai)
