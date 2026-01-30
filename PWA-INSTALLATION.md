# 📱 Zeiterfassung als Android-App installieren

Ihre Zeiterfassung ist jetzt eine **Progressive Web App (PWA)** und kann wie eine native Android-App installiert werden!

## ✨ Vorteile

- ✅ Funktioniert wie eine native App
- ✅ Eigenes App-Icon auf dem Homescreen
- ✅ Vollbild-Modus (kein Browser-UI)
- ✅ Offline-Funktionalität
- ✅ Schneller Start
- ✅ Push-Benachrichtigungen möglich
- ✅ Keine Installation über Play Store nötig

## 📲 Installation auf Android

### Methode 1: Automatischer Install-Button (Chrome/Edge)

1. **Öffnen Sie die Website** auf Ihrem Android-Gerät
2. **Melden Sie sich an** mit: `admin` / `admin123`
3. **Suchen Sie den Button** "📱 Als App installieren" in der Navigation
4. **Klicken Sie darauf** und bestätigen Sie die Installation
5. **Fertig!** Das App-Icon erscheint auf Ihrem Homescreen

### Methode 2: Manuell über Chrome

1. **Öffnen Sie die Website** in Chrome auf Android
   ```
   http://IhreServerIP/zeiterfassung/
   ```

2. **Melden Sie sich an**

3. **Tippen Sie auf die drei Punkte** (⋮) oben rechts

4. **Wählen Sie**: "Zum Startbildschirm hinzufügen" oder "App installieren"

5. **Bestätigen Sie** die Installation

6. **Die App** erscheint jetzt auf Ihrem Homescreen!

### Methode 3: Firefox

1. **Öffnen Sie die Website** in Firefox auf Android

2. **Melden Sie sich an**

3. **Tippen Sie auf die drei Punkte** (⋮) oben rechts

4. **Wählen Sie**: "Seite" → "Zum Startbildschirm hinzufügen"

5. **Fertig!**

## 🎯 Nach der Installation

Die App verhält sich jetzt wie eine native Android-App:

- **App-Icon** auf dem Homescreen
- **Kein Browser-UI** (Vollbild)
- **Schneller Start** direkt zur App
- **In der App-Liste** sichtbar
- **Funktioniert offline** (wenn einmal geladen)

## 🔄 Updates

Die App aktualisiert sich automatisch, wenn Sie online sind. Bei größeren Updates werden Sie benachrichtigt.

## 🗑️ Deinstallation

### Android:

1. **Halten Sie das App-Icon** lange gedrückt
2. **Ziehen Sie es** auf "Deinstallieren"
3. Oder: Einstellungen → Apps → Zeiterfassung → Deinstallieren

## 🌐 Funktionen

Alle Funktionen der Web-Version sind verfügbar:

- ✅ Timer Start/Stop
- ✅ Office/Homeoffice Tracking
- ✅ Zeitanzeige (Normal + Dezimal)
- ✅ Übersichten (Woche, Monat, Jahr)
- ✅ CSV/HTML Export
- ✅ Offline-Modus (Cache)

## 📱 System-Anforderungen

- **Android**: 5.0+ (Lollipop oder neuer)
- **Browser**: Chrome 80+, Firefox 90+, Edge 80+
- **Internet**: Für erste Installation und Updates

## 🔧 Troubleshooting

### "Als App installieren" Button erscheint nicht?

- Stellen Sie sicher, dass Sie **Chrome** oder **Edge** verwenden
- Die Seite muss über **HTTPS** oder **localhost** geladen werden
- Manche Browser unterstützen PWA nur über HTTPS

### App startet nicht?

- Löschen Sie den Browser-Cache
- Deinstallieren und neu installieren

### Offline-Modus funktioniert nicht?

- Öffnen Sie die App einmal mit Internet
- Die App lädt dann alle Dateien herunter
- Danach funktioniert sie auch offline

## 💡 Tipp: HTTPS für externe Zugriffe

Für den Zugriff von außen (nicht localhost) benötigen Sie HTTPS:

```bash
# Let's Encrypt SSL-Zertifikat
sudo apt install certbot python3-certbot-apache
sudo certbot --apache -d ihre-domain.de
```

## 🎉 Fertig!

Ihre Zeiterfassung ist jetzt eine vollwertige Android-App!

Bei Fragen schauen Sie in die [README.md](/zeiterfassung/README.md) oder öffnen Sie ein Issue.
