/**
 * Zeiterfassung App - Main JavaScript
 */

// Konfiguration
const API_BASE = 'api/';
let currentUser = null;
let authToken = localStorage.getItem('authToken'); // Token beim Start laden
let timerInterval = null;
let currentRunningEntry = null;
let deferredPrompt = null;
let deleteEntryId = null;
let editEntryId = null;
let editEntryData = null;
let syncInterval = null;

// Initialize App
document.addEventListener('DOMContentLoaded', function() {
    console.log('App initialized');

    try {
        setupEventListeners();
        setupPWA();
    } catch (error) {
        console.error('Error setting up event listeners:', error);
    }

    // Kurze Verzögerung für bessere UX, dann Session prüfen
    setTimeout(() => {
        try {
            checkSession();
        } catch (error) {
            console.error('Error checking session:', error);
            // Fallback: Zeige Login-Screen
            showLogin();
        }
    }, 500);
});

/**
 * PWA Installation Setup
 */
function setupPWA() {
    // beforeinstallprompt Event abfangen
    window.addEventListener('beforeinstallprompt', (e) => {
        console.log('PWA: Install prompt available');
        e.preventDefault();
        deferredPrompt = e;

        // Install Button anzeigen
        const installBtn = document.getElementById('installBtn');
        if (installBtn) {
            installBtn.style.display = 'block';
        }
    });

    // Install Button Click Handler
    const installBtn = document.getElementById('installBtn');
    if (installBtn) {
        installBtn.addEventListener('click', async () => {
            if (!deferredPrompt) {
                return;
            }

            // Installation Prompt anzeigen
            deferredPrompt.prompt();

            // Warten auf Benutzerantwort
            const { outcome } = await deferredPrompt.userChoice;
            console.log(`PWA: User response: ${outcome}`);

            if (outcome === 'accepted') {
                showToast('App wird installiert...', 'success');
            }

            // Prompt zurücksetzen
            deferredPrompt = null;
            installBtn.style.display = 'none';
        });
    }

    // App installed Event
    window.addEventListener('appinstalled', () => {
        console.log('PWA: App installed');
        showToast('App erfolgreich installiert! 🎉', 'success');
        deferredPrompt = null;
        const installBtn = document.getElementById('installBtn');
        if (installBtn) {
            installBtn.style.display = 'none';
        }
    });
}

/**
 * Event Listeners einrichten
 */
function setupEventListeners() {
    // Login Form
    document.getElementById('loginForm').addEventListener('submit', handleLogin);

    // Register Form
    document.getElementById('registerForm').addEventListener('submit', handleRegister);

    // Register/Login Links
    document.getElementById('showRegisterLink').addEventListener('click', function(e) {
        e.preventDefault();
        showRegister();
    });

    document.getElementById('showLoginLink').addEventListener('click', function(e) {
        e.preventDefault();
        showLogin();
    });

    // Logout Button
    document.getElementById('logoutBtn').addEventListener('click', handleLogout);

    // Timer Buttons
    document.getElementById('startBtn').addEventListener('click', handleStartTimer);
    document.getElementById('stopBtn').addEventListener('click', handleStopTimer);
    document.getElementById('pauseBtn').addEventListener('click', handlePauseTimer);

    // Tab Navigation
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            switchTab(this.dataset.tab);
        });
    });
}

/**
 * Session prüfen
 */
async function checkSession() {
    console.log('[Session] Prüfe gespeicherte Session...');

    const savedToken = localStorage.getItem('authToken');
    console.log('[Session] Token gefunden:', savedToken ? 'JA' : 'NEIN');

    if (savedToken) {
        try {
            console.log('[Session] Validiere Token beim Server...');
            const response = await fetch(API_BASE + 'auth.php?action=check', {
                headers: {
                    'Authorization': 'Bearer ' + savedToken
                }
            });

            console.log('[Session] Server Response Status:', response.status);
            const data = await response.json();
            console.log('[Session] Server Response:', data);

            if (data.success) {
                console.log('[Session] Session gültig! Zeige App...');
                authToken = savedToken;
                currentUser = data.data.user;
                showApp();
                return;
            } else {
                console.log('[Session] Session ungültig:', data.error);
                localStorage.removeItem('authToken');
            }
        } catch (error) {
            console.error('[Session] Fehler beim Session-Check:', error);
            // Token NICHT entfernen bei Netzwerkfehlern - könnte offline sein
            // localStorage.removeItem('authToken');

            // Bei Netzwerkfehler: Zeige trotzdem Login
            showLogin();
            showToast('Verbindungsfehler - bitte einloggen', 'error');
            return;
        }
    }

    // Immer Login anzeigen wenn kein gültiger Token
    console.log('[Session] Kein Token oder ungültig - zeige Login');
    showLogin();
}

/**
 * Login anzeigen
 */
function showLogin() {
    const loadingScreen = document.getElementById('loadingScreen');
    const loginScreen = document.getElementById('loginScreen');
    const registerScreen = document.getElementById('registerScreen');
    const appScreen = document.getElementById('appScreen');

    loadingScreen.style.display = 'none';
    loadingScreen.classList.remove('active');

    loginScreen.style.display = 'block';
    loginScreen.classList.add('active');

    registerScreen.style.display = 'none';
    registerScreen.classList.remove('active');

    appScreen.style.display = 'none';
    appScreen.classList.remove('active');
}

/**
 * Registrierung anzeigen
 */
function showRegister() {
    const loadingScreen = document.getElementById('loadingScreen');
    const loginScreen = document.getElementById('loginScreen');
    const registerScreen = document.getElementById('registerScreen');
    const appScreen = document.getElementById('appScreen');

    loadingScreen.style.display = 'none';
    loadingScreen.classList.remove('active');

    loginScreen.style.display = 'none';
    loginScreen.classList.remove('active');

    registerScreen.style.display = 'block';
    registerScreen.classList.add('active');

    appScreen.style.display = 'none';
    appScreen.classList.remove('active');
}

/**
 * App anzeigen
 */
function showApp() {
    const loadingScreen = document.getElementById('loadingScreen');
    const loginScreen = document.getElementById('loginScreen');
    const appScreen = document.getElementById('appScreen');

    loadingScreen.style.display = 'none';
    loadingScreen.classList.remove('active');

    loginScreen.style.display = 'none';
    loginScreen.classList.remove('active');

    appScreen.style.display = 'block';
    appScreen.classList.add('active');
    document.getElementById('userFullName').textContent = currentUser.full_name;

    // Daten laden
    loadCurrentTimer();
    loadRecentEntries();
    loadStats('week');
    loadOvertimeStats(); // Lade Überstunden-Statistiken für die Übersicht
    loadOvertimeBalance(); // Lade Überstundenguthaben für die Übersicht

    // Timer-Synchronisation starten (alle 5 Sekunden)
    startTimerSync();
}

/**
 * Login Handler
 */
async function handleLogin(e) {
    e.preventDefault();

    const username = document.getElementById('username').value;
    const password = document.getElementById('password').value;
    const errorDiv = document.getElementById('loginError');

    console.log('[Login] Login-Versuch für:', username);
    errorDiv.style.display = 'none';

    try {
        console.log('[Login] Sende Login-Request...');
        const response = await fetch(API_BASE + 'auth.php?action=login', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ username, password })
        });

        console.log('[Login] Response Status:', response.status);
        const data = await response.json();
        console.log('[Login] Response Data:', data);

        if (data.success) {
            console.log('[Login] Login erfolgreich!');
            authToken = data.data.token;
            currentUser = data.data.user;

            console.log('[Login] Speichere Token in LocalStorage...');
            console.log('[Login] Token Länge:', authToken.length);

            try {
                localStorage.setItem('authToken', authToken);
                const saved = localStorage.getItem('authToken');
                console.log('[Login] Token gespeichert?', saved ? 'JA' : 'NEIN');
                console.log('[Login] Gespeicherter Token Länge:', saved ? saved.length : 0);

                if (!saved) {
                    console.error('[Login] WARNUNG: Token konnte nicht gespeichert werden!');
                    alert('WARNUNG: LocalStorage funktioniert nicht! Session geht verloren beim Refresh.\n\nMögliche Ursachen:\n- Privater/Inkognito Modus\n- Browser-Einstellungen blockieren LocalStorage\n- iOS in Privat-Modus');
                }
            } catch (storageError) {
                console.error('[Login] LocalStorage Fehler:', storageError);
                alert('FEHLER: LocalStorage nicht verfügbar!\n\n' + storageError.message + '\n\nSession wird beim Refresh verloren gehen.');
            }

            showApp();
            showToast('Willkommen zurück, ' + currentUser.full_name + '!', 'success');
        } else {
            console.log('[Login] Login fehlgeschlagen:', data.error);
            errorDiv.textContent = data.error || 'Login fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('[Login] Verbindungsfehler:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Register Handler
 */
async function handleRegister(e) {
    e.preventDefault();

    const username = document.getElementById('reg_username').value;
    const email = document.getElementById('reg_email').value;
    const fullName = document.getElementById('reg_fullname').value;
    const password = document.getElementById('reg_password').value;
    const passwordConfirm = document.getElementById('reg_password_confirm').value;
    const errorDiv = document.getElementById('registerError');
    const successDiv = document.getElementById('registerSuccess');

    errorDiv.style.display = 'none';
    successDiv.style.display = 'none';

    // Frontend Validierung
    if (password !== passwordConfirm) {
        errorDiv.textContent = 'Passwörter stimmen nicht überein';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const response = await fetch(API_BASE + 'auth.php?action=register', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                username,
                email,
                full_name: fullName,
                password,
                password_confirm: passwordConfirm
            })
        });

        const data = await response.json();

        if (data.success) {
            successDiv.textContent = data.message || 'Registrierung erfolgreich!';
            successDiv.style.display = 'block';

            // Form zurücksetzen
            document.getElementById('registerForm').reset();

            // Nach 2 Sekunden zum Login
            setTimeout(() => {
                showLogin();
                showToast('Sie können sich jetzt anmelden!', 'success');
            }, 2000);
        } else {
            errorDiv.textContent = data.error || 'Registrierung fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Logout Handler
 */
async function handleLogout() {
    try {
        await fetch(API_BASE + 'auth.php?action=logout', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });
    } catch (error) {
        console.error('Logout error:', error);
    }

    localStorage.removeItem('authToken');
    authToken = null;
    currentUser = null;
    stopTimerUpdate();
    stopTimerSync();
    showLogin();
    showToast('Erfolgreich abgemeldet', 'info');
}

/**
 * Aktuellen Timer laden
 */
async function loadCurrentTimer() {
    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=current', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success && data.data.is_running) {
            currentRunningEntry = data.data;
            showActiveTimer(currentRunningEntry);
        } else {
            showInactiveTimer();
        }
    } catch (error) {
        console.error('Error loading timer:', error);
        showInactiveTimer();
    }
}

/**
 * Timer starten
 */
async function handleStartTimer() {
    const locationType = document.querySelector('input[name="location"]:checked').value;
    const notes = document.getElementById('startNotes').value;

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=start', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                location_type: locationType,
                notes: notes
            })
        });

        const data = await response.json();

        if (data.success) {
            currentRunningEntry = data.data;
            showActiveTimer(currentRunningEntry);
            showToast('Timer gestartet', 'success');
            document.getElementById('startNotes').value = '';
        } else {
            showToast(data.error || 'Fehler beim Starten', 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

/**
 * Timer stoppen
 */
async function handleStopTimer() {
    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=stop', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            showToast('Timer gestoppt. Dauer: ' + data.data.duration_display, 'success');
            showInactiveTimer();
            loadRecentEntries();
            loadStats('week');
        } else {
            showToast(data.error || 'Fehler beim Stoppen', 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

/**
 * Timer pausieren/fortsetzen
 */
async function handlePauseTimer() {
    if (!currentRunningEntry) {
        showToast('Kein Timer läuft', 'error');
        return;
    }

    const isPaused = currentRunningEntry.is_paused;
    const action = isPaused ? 'resume' : 'pause';

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=' + action, {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            currentRunningEntry = data.data;
            showActiveTimer(currentRunningEntry);
            showToast(isPaused ? 'Timer fortgesetzt' : 'Timer pausiert', 'success');
        } else {
            showToast(data.error || 'Fehler beim ' + (isPaused ? 'Fortsetzen' : 'Pausieren'), 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

/**
 * Inaktiven Timer anzeigen
 */
function showInactiveTimer() {
    document.getElementById('timerInactive').style.display = 'block';
    document.getElementById('timerActive').style.display = 'none';
    currentRunningEntry = null;
    stopTimerUpdate();
}

/**
 * Aktiven Timer anzeigen
 */
function showActiveTimer(entry) {
    document.getElementById('timerInactive').style.display = 'none';
    document.getElementById('timerActive').style.display = 'block';

    // Startzeit anzeigen
    const startDate = new Date(entry.start_time);
    document.getElementById('startedAt').textContent = formatDateTime(startDate);

    // Standort anzeigen
    const locationText = entry.location_type === 'office' ? '🏢 Office' : '🏠 Homeoffice';
    document.getElementById('runningLocation').textContent = locationText;

    // Pause-Button anzeigen und Text anpassen
    const pauseBtn = document.getElementById('pauseBtn');
    pauseBtn.style.display = 'inline-block';

    if (entry.is_paused) {
        pauseBtn.textContent = '▶ Fortsetzen';
        pauseBtn.className = 'btn btn-success btn-large';
    } else {
        pauseBtn.textContent = '⏸ Pause';
        pauseBtn.className = 'btn btn-warning btn-large';
    }

    // Timer Update starten
    startTimerUpdate(startDate, entry);
}

// Pausenstart-Zeit tracken
let pauseStartTime = null;

/**
 * Timer Update starten
 */
function startTimerUpdate(startDate, entry) {
    stopTimerUpdate();

    // Pausenstart-Zeit setzen wenn pausiert
    if (entry.is_paused) {
        if (!pauseStartTime) {
            pauseStartTime = new Date();
        }
    } else {
        pauseStartTime = null;
    }

    function updateTimer() {
        const now = new Date();
        const diff = now - startDate;

        const hours = Math.floor(diff / (1000 * 60 * 60));
        const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
        const seconds = Math.floor((diff % (1000 * 60)) / 1000);

        // Zeit anzeigen
        const timeStr = String(hours).padStart(2, '0') + ':' +
                       String(minutes).padStart(2, '0') + ':' +
                       String(seconds).padStart(2, '0');

        document.getElementById('runningTime').textContent = timeStr;

        // Gesamtzeit in Minuten
        const totalMinutes = Math.floor(diff / (1000 * 60));

        // Pause-Zeit berechnen und anzeigen
        let pauseMinutes = entry.total_pause_minutes || 0;
        const pauseDurationDiv = document.getElementById('pauseDuration');

        if (entry.is_paused) {
            // Pausiert - zeige aktuelle Pause an
            const timerStatus = document.querySelector('.timer-status');
            timerStatus.innerHTML = '<span class="pulse-dot" style="background: orange;"></span> PAUSIERT';

            // Berechne aktuelle Pausenzeit
            if (pauseStartTime) {
                const pauseDiff = now - pauseStartTime;
                const pauseHours = Math.floor(pauseDiff / (1000 * 60 * 60));
                const pauseMins = Math.floor((pauseDiff % (1000 * 60 * 60)) / (1000 * 60));
                const pauseSecs = Math.floor((pauseDiff % (1000 * 60)) / 1000);

                const pauseTimeStr = String(pauseHours).padStart(2, '0') + ':' +
                                   String(pauseMins).padStart(2, '0') + ':' +
                                   String(pauseSecs).padStart(2, '0');

                document.getElementById('pauseTime').textContent = pauseTimeStr;
                pauseDurationDiv.style.display = 'flex';
            }

            pauseMinutes = entry.current_pause_minutes || 0;
        } else {
            const timerStatus = document.querySelector('.timer-status');
            timerStatus.innerHTML = '<span class="pulse-dot"></span> Timer läuft';
            pauseDurationDiv.style.display = 'none';
        }

        // Netto-Arbeitszeit = Gesamt - Pausen
        const workMinutes = totalMinutes - pauseMinutes;

        // Dauer (Normal) - Netto-Arbeitszeit
        const durHours = Math.floor(workMinutes / 60);
        const durMinutes = workMinutes % 60;
        document.getElementById('durationNormal').textContent = durHours + 'h ' + durMinutes + 'm';

        // Dauer (Dezimal) - Netto-Arbeitszeit
        const decimalHours = (workMinutes / 60).toFixed(2);
        document.getElementById('durationDecimal').textContent = decimalHours + 'h';
    }

    updateTimer();
    timerInterval = setInterval(updateTimer, 1000);
}

/**
 * Timer Update stoppen
 */
function stopTimerUpdate() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

/**
 * Timer-Synchronisation zwischen Geräten starten
 */
function startTimerSync() {
    stopTimerSync(); // Verhindere mehrere Intervalle

    // Sofort einmal synchronisieren
    syncTimerState();

    // Dann alle 5 Sekunden
    syncInterval = setInterval(syncTimerState, 5000);
}

/**
 * Timer-Synchronisation stoppen
 */
function stopTimerSync() {
    if (syncInterval) {
        clearInterval(syncInterval);
        syncInterval = null;
    }
}

/**
 * Timer-Status vom Server abrufen und mit lokalem Status vergleichen
 */
async function syncTimerState() {
    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=current', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (!data.success) {
            return; // Fehler ignorieren, um nicht zu stören
        }

        const serverRunning = data.data.is_running || false;
        const localRunning = currentRunningEntry !== null;

        // Fall 1: Server hat laufenden Timer, lokal nicht
        if (serverRunning && !localRunning) {
            console.log('Timer auf anderem Gerät gestartet - synchronisiere...');
            currentRunningEntry = data.data;
            showActiveTimer(currentRunningEntry);
            showToast('Timer auf anderem Gerät gestartet', 'info');
        }

        // Fall 2: Server hat keinen laufenden Timer, lokal läuft einer
        else if (!serverRunning && localRunning) {
            console.log('Timer auf anderem Gerät gestoppt - synchronisiere...');
            showInactiveTimer();
            showToast('Timer auf anderem Gerät gestoppt', 'info');
            // Daten neu laden
            loadRecentEntries();
            loadStats('week');
        }

        // Fall 3: Beide laufen - prüfen ob es der gleiche Timer ist
        else if (serverRunning && localRunning) {
            if (data.data.id !== currentRunningEntry.id) {
                // Anderer Timer wurde gestartet
                console.log('Anderer Timer auf anderem Gerät gestartet');
                currentRunningEntry = data.data;
                showActiveTimer(currentRunningEntry);
                showToast('Neuer Timer auf anderem Gerät gestartet', 'info');
            }
            // Pause-Status synchronisieren
            else if (data.data.is_paused !== currentRunningEntry.is_paused) {
                console.log('Pause-Status geändert auf anderem Gerät');
                currentRunningEntry = data.data;
                showActiveTimer(currentRunningEntry);
                showToast(data.data.is_paused ? 'Timer auf anderem Gerät pausiert' : 'Timer auf anderem Gerät fortgesetzt', 'info');
            }
        }

    } catch (error) {
        // Fehler stillschweigend ignorieren, um Benutzer nicht zu stören
        console.error('Timer-Sync Fehler:', error);
    }
}

/**
 * Letzte Einträge laden
 */
async function loadRecentEntries() {
    const container = document.getElementById('recentEntries');
    container.innerHTML = '<div class="loading">Lädt...</div>';

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=list&limit=10', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success && data.data.entries.length > 0) {
            container.innerHTML = '';
            data.data.entries.forEach(entry => {
                container.appendChild(createEntryElement(entry));
            });
        } else if (data.success) {
            container.innerHTML = '<p style="text-align: center; color: #999; padding: 20px;">Noch keine Einträge vorhanden</p>';
        } else {
            // Detaillierte Fehleranzeige
            let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
            errorHtml += '<h4>Fehler beim Laden der Daten</h4>';
            errorHtml += '<p><strong>Fehlermeldung:</strong> ' + (data.error || 'Unbekannter Fehler') + '</p>';

            if (data.error_code) {
                errorHtml += '<p><strong>Fehlercode:</strong> ' + data.error_code + '</p>';
            }

            if (data.details) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #fff3cd; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Details:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.details, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            if (data.debug) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #e7f3ff; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Debug-Info:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.debug, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            errorHtml += '</div>';
            container.innerHTML = errorHtml;
        }
    } catch (error) {
        let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
        errorHtml += '<h4>Verbindungsfehler</h4>';
        errorHtml += '<p><strong>Fehlermeldung:</strong> ' + error.message + '</p>';
        errorHtml += '<p><strong>Fehlertyp:</strong> ' + error.name + '</p>';

        if (error.stack) {
            errorHtml += '<div style="margin-top: 10px; text-align: left; background: #f8d7da; padding: 10px; border-radius: 4px;">';
            errorHtml += '<strong>Stack Trace:</strong><br>';
            errorHtml += '<pre style="font-size: 11px; overflow-x: auto;">' + error.stack + '</pre>';
            errorHtml += '</div>';
        }

        errorHtml += '</div>';
        container.innerHTML = errorHtml;
    }
}

/**
 * Eintrag Element erstellen
 */
function createEntryElement(entry) {
    const div = document.createElement('div');
    div.className = 'entry-item';
    div.dataset.entryId = entry.id;

    const startDate = new Date(entry.start_time);
    const locationClass = entry.location_type;
    const locationText = entry.location_type === 'office' ? 'Office' : 'Homeoffice';

    let notesHtml = '';
    if (entry.notes && entry.notes.trim()) {
        notesHtml = `<div class="entry-notes">${escapeHtml(entry.notes)}</div>`;
    }

    div.innerHTML = `
        <div class="entry-header">
            <div class="entry-date">${formatDate(startDate)}</div>
            <div class="entry-location ${locationClass}">${locationText}</div>
        </div>
        <div class="entry-details">
            <div class="entry-detail">
                <strong>Start:</strong>
                ${formatTime(startDate)}
            </div>
            <div class="entry-detail">
                <strong>Ende:</strong>
                ${entry.end_time ? formatTime(new Date(entry.end_time)) : 'Läuft...'}
            </div>
            <div class="entry-detail">
                <strong>Dauer:</strong>
                ${entry.duration_display}
            </div>
            <div class="entry-detail">
                <strong>Arbeit:</strong>
                ${entry.work_display || entry.duration_display}
            </div>
            ${entry.pause_minutes > 0 ? `<div class="entry-detail" style="color: orange;">
                <strong>Pause:</strong>
                ${Math.floor(entry.pause_minutes / 60)}h ${entry.pause_minutes % 60}m
            </div>` : ''}
            <div class="entry-detail">
                <strong>Dezimal:</strong>
                ${entry.work_decimal || entry.duration_decimal}h
            </div>
        </div>
        ${notesHtml}
        <div class="entry-breaks" id="breaks-${entry.id}" style="display: none;">
            <div class="loading-breaks">Lade Pausen...</div>
        </div>
        <div class="entry-actions">
            <button class="btn btn-small" onclick="openEditModal(${entry.id})">
                ✏️ Bearbeiten
            </button>
            <button class="btn btn-small btn-danger" onclick="openDeleteModal(${entry.id})">
                🗑 Löschen
            </button>
        </div>
    `;

    // Pausen asynchron laden
    if (entry.end_time) {
        loadBreaksForEntry(entry.id).then(breaks => {
            const breaksDiv = document.getElementById('breaks-' + entry.id);
            if (breaks && breaks.length > 0) {
                breaksDiv.style.display = 'block';
                breaksDiv.innerHTML = `
                    <div class="breaks-header">
                        <strong>⏸ Pausen (${breaks.length}):</strong>
                    </div>
                    <div class="breaks-list">
                        ${breaks.map(brk => {
                            const isAuto = brk.break_type !== 'manual';
                            const typeLabel = brk.break_type === 'auto_30min' ? 'Auto 30 Min' :
                                            brk.break_type === 'auto_45min' ? 'Auto 45 Min' : 'Manuell';
                            const badgeClass = isAuto ? 'auto' : 'manual';

                            return `
                                <div class="break-item">
                                    <span class="break-badge ${badgeClass}">${typeLabel}</span>
                                    <span class="break-duration">${brk.duration_minutes} Min</span>
                                    <button class="btn btn-tiny btn-danger" onclick="deleteBreak(${brk.id}, ${entry.id})">×</button>
                                </div>
                            `;
                        }).join('')}
                    </div>
                `;
            }
        });
    }

    return div;
}

/**
 * Statistiken laden
 */
async function loadStats(period) {
    const containerId = period + 'Stats';
    const container = document.getElementById(containerId);
    container.innerHTML = '<div class="loading">Lädt...</div>';

    try {
        const token = localStorage.getItem('authToken');
        if (!token) {
            container.innerHTML = '<p style="text-align: center; color: red;">Keine Authentifizierung</p>';
            return;
        }

        const response = await fetch(API_BASE + 'timetrack.php?action=stats&period=' + period, {
            headers: {
                'Authorization': 'Bearer ' + token
            }
        });

        const data = await response.json();

        if (data.success) {
            container.innerHTML = '';

            // Summary
            const summary = data.data.summary;
            const summaryDiv = document.createElement('div');
            summaryDiv.className = 'stats-summary';
            summaryDiv.innerHTML = `
                <div class="stat-box">
                    <div class="stat-label">Gesamtstunden</div>
                    <div class="stat-value">${summary.total_hours}</div>
                    <div class="stat-sub">${summary.total_decimal_hours}h dezimal</div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Einträge</div>
                    <div class="stat-value">${summary.total_entries}</div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Office</div>
                    <div class="stat-value">${summary.office_hours}</div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Homeoffice</div>
                    <div class="stat-value">${summary.homeoffice_hours}</div>
                </div>
            `;
            container.appendChild(summaryDiv);

            // Daily Stats Table
            if (data.data.daily && data.data.daily.length > 0) {
                const tableDiv = document.createElement('div');
                tableDiv.innerHTML = `
                    <h3 style="margin-top: 30px; margin-bottom: 15px;">Tagesübersicht</h3>
                    <table class="daily-stats-table">
                        <thead>
                            <tr>
                                <th>Datum</th>
                                <th>Einträge</th>
                                <th>Dauer</th>
                                <th>Dezimal</th>
                                <th>Office</th>
                                <th>Homeoffice</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${data.data.daily.map(day => `
                                <tr>
                                    <td>${formatDate(new Date(day.date))}</td>
                                    <td>${day.entries}</td>
                                    <td>${day.total_hours}</td>
                                    <td>${day.total_decimal_hours}h</td>
                                    <td>${Math.floor(day.office_minutes / 60)}h ${day.office_minutes % 60}m</td>
                                    <td>${Math.floor(day.homeoffice_minutes / 60)}h ${day.homeoffice_minutes % 60}m</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
                container.appendChild(tableDiv);

                // Chart rendern
                const chartEntries = data.data.daily.map(day => ({
                    date: day.date,
                    duration: day.total_decimal_hours
                }));

                if (period === 'week') {
                    renderWeekChart(chartEntries);
                } else if (period === 'month') {
                    renderMonthChart(chartEntries);
                } else if (period === 'year') {
                    renderYearChart(chartEntries);
                }
            }
        } else {
            // Detaillierte Fehleranzeige
            let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
            errorHtml += '<h4>Fehler beim Laden der Statistiken</h4>';
            errorHtml += '<p><strong>Fehlermeldung:</strong> ' + (data.error || 'Unbekannter Fehler') + '</p>';

            if (data.error_code) {
                errorHtml += '<p><strong>Fehlercode:</strong> ' + data.error_code + '</p>';
            }

            if (data.details) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #fff3cd; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Details:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.details, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            if (data.debug) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #e7f3ff; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Debug-Info:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.debug, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            errorHtml += '</div>';
            container.innerHTML = errorHtml;
        }
    } catch (error) {
        let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
        errorHtml += '<h4>Verbindungsfehler</h4>';
        errorHtml += '<p><strong>Fehlermeldung:</strong> ' + error.message + '</p>';
        errorHtml += '<p><strong>Fehlertyp:</strong> ' + error.name + '</p>';

        if (error.stack) {
            errorHtml += '<div style="margin-top: 10px; text-align: left; background: #f8d7da; padding: 10px; border-radius: 4px;">';
            errorHtml += '<strong>Stack Trace:</strong><br>';
            errorHtml += '<pre style="font-size: 11px; overflow-x: auto;">' + error.stack + '</pre>';
            errorHtml += '</div>';
        }

        errorHtml += '</div>';
        container.innerHTML = errorHtml;
    }
}

/**
 * Tab wechseln
 */
function switchTab(tabName) {
    // Tab Buttons
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    document.querySelector(`.tab-btn[data-tab="${tabName}"]`).classList.add('active');

    // Tab Contents
    document.querySelectorAll('.tab-content').forEach(content => {
        content.classList.remove('active');
    });

    const targetTab = tabName + 'Tab';
    document.getElementById(targetTab).classList.add('active');

    // Daten laden wenn nötig
    if (tabName === 'overview') {
        loadRecentEntries();
    } else if (['week', 'month', 'year'].includes(tabName)) {
        loadStats(tabName);
    } else if (tabName === 'vacation') {
        loadVacationEntitlement();
        loadAbsences();
        loadOvertimeBalance(); // Lade Überstundenguthaben für den Urlaub-Tab
    } else if (tabName === 'holidays') {
        // Prüfe ob loadHolidays Funktion existiert
        if (typeof loadHolidays === 'function') {
            loadHolidays();
        } else {
            console.error('loadHolidays function not found');
        }
    }
}

/**
 * Daten exportieren
 */
async function exportData(period, format) {
    try {
        showToast('Export wird vorbereitet...', 'info');

        const response = await fetch(API_BASE + 'timetrack.php?action=export&period=' + period + '&format=' + format, {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        // Prüfe Content-Type
        const contentType = response.headers.get('content-type');

        // Wenn JSON zurückkommt, ist es ein Fehler
        if (contentType && contentType.includes('application/json')) {
            const data = await response.json();

            if (data.success === false) {
                // Detaillierte Fehleranzeige als Toast
                let errorMsg = 'Export fehlgeschlagen: ' + (data.error || 'Unbekannter Fehler');

                if (data.error_code) {
                    errorMsg += ' (Code: ' + data.error_code + ')';
                }

                // Zeige detaillierte Fehler in der Konsole
                console.error('Export-Fehler:', data);

                if (data.details) {
                    console.error('Details:', data.details);
                }

                if (data.debug) {
                    console.error('Debug-Info:', data.debug);
                }

                showToast(errorMsg, 'error');
                return;
            }
        }

        // Wenn es kein JSON ist, dann ist es der tatsächliche Export (CSV oder PDF)
        const blob = await response.blob();

        // Download-Link erstellen
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.style.display = 'none';
        a.href = url;

        // Dateiname aus Content-Disposition Header oder Standard-Name
        const disposition = response.headers.get('content-disposition');
        let filename = 'zeiterfassung_' + period + '.' + format;
        if (disposition) {
            const filenameMatch = disposition.match(/filename="?([^"]+)"?/);
            if (filenameMatch) {
                filename = filenameMatch[1];
            }
        }

        a.download = filename;
        document.body.appendChild(a);
        a.click();

        // Aufräumen
        window.URL.revokeObjectURL(url);
        document.body.removeChild(a);

        showToast('Export erfolgreich heruntergeladen!', 'success');

    } catch (error) {
        console.error('Export-Fehler:', error);
        let errorMsg = 'Export fehlgeschlagen: ' + error.message;
        showToast(errorMsg, 'error');
    }
}

/**
 * Delete Modal öffnen
 */
function openDeleteModal(entryId) {
    deleteEntryId = entryId;
    const modal = document.getElementById('deleteModal');
    const passwordInput = document.getElementById('deletePassword');
    const errorDiv = document.getElementById('deleteModalError');

    modal.style.display = 'flex';
    passwordInput.value = '';
    errorDiv.style.display = 'none';

    // Focus auf Passwort-Feld
    setTimeout(() => passwordInput.focus(), 100);
}

/**
 * Delete Modal schließen
 */
function closeDeleteModal() {
    const modal = document.getElementById('deleteModal');
    modal.style.display = 'none';
    deleteEntryId = null;
}

/**
 * Löschen bestätigen
 */
async function confirmDelete() {
    const password = document.getElementById('deletePassword').value;
    const errorDiv = document.getElementById('deleteModalError');

    if (!password) {
        errorDiv.textContent = 'Bitte Passwort eingeben';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=delete_with_password', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                entry_id: deleteEntryId,
                password: password
            })
        });

        const data = await response.json();

        if (data.success) {
            closeDeleteModal();
            showToast('Eintrag erfolgreich gelöscht', 'success');
            loadRecentEntries();
            loadStats('week');
        } else {
            errorDiv.textContent = data.error || 'Löschen fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Pausen für einen Eintrag laden
 */
async function loadBreaksForEntry(entryId) {
    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=get_breaks&entry_id=' + entryId, {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success && data.data.breaks && data.data.breaks.length > 0) {
            return data.data.breaks;
        }
        return [];
    } catch (error) {
        console.error('Error loading breaks:', error);
        return [];
    }
}

/**
 * Pause löschen
 */
async function deleteBreak(breakId, entryId) {
    if (!confirm('Möchten Sie diese Pause wirklich löschen?')) {
        return;
    }

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=delete_break', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + authToken
            },
            body: JSON.stringify({
                break_id: breakId
            })
        });

        const data = await response.json();

        if (data.success) {
            showToast('Pause gelöscht', 'success');
            loadRecentEntries();
            loadStats('week');
        } else {
            showToast(data.error || 'Fehler beim Löschen', 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

/**
 * Toast Notification anzeigen
 */
function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = 'toast ' + type;
    toast.textContent = message;

    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        setTimeout(() => {
            container.removeChild(toast);
        }, 300);
    }, 3000);
}

/**
 * Datum formatieren
 */
function formatDate(date) {
    // Konvertiere String zu Date-Objekt falls nötig
    if (typeof date === 'string') {
        date = new Date(date);
    }

    // Prüfe ob date ein gültiges Date-Objekt ist
    if (!(date instanceof Date) || isNaN(date)) {
        console.error('formatDate: Ungültiges Datum:', date);
        return 'Ungültiges Datum';
    }

    const options = { weekday: 'short', year: 'numeric', month: '2-digit', day: '2-digit' };
    return date.toLocaleDateString('de-DE', options);
}

/**
 * Zeit formatieren
 */
function formatTime(date) {
    // Konvertiere String zu Date-Objekt falls nötig
    if (typeof date === 'string') {
        date = new Date(date);
    }

    // Prüfe ob date ein gültiges Date-Objekt ist
    if (!(date instanceof Date) || isNaN(date)) {
        console.error('formatTime: Ungültiges Datum:', date);
        return 'Ungültige Zeit';
    }

    return date.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
}

/**
 * Datum und Zeit formatieren
 */
function formatDateTime(date) {
    // Konvertiere String zu Date-Objekt falls nötig
    if (typeof date === 'string') {
        date = new Date(date);
    }

    // Prüfe ob date ein gültiges Date-Objekt ist
    if (!(date instanceof Date) || isNaN(date)) {
        console.error('formatDateTime: Ungültiges Datum:', date);
        return 'Ungültiges Datum/Zeit';
    }

    return formatDate(date) + ' ' + formatTime(date);
}

/**
 * HTML escapen
 */
function escapeHtml(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
}

/**
 * Edit Modal öffnen
 */
async function openEditModal(entryId) {
    editEntryId = entryId;
    const modal = document.getElementById('editModal');
    const errorDiv = document.getElementById('editModalError');

    errorDiv.style.display = 'none';

    // Eintragsdaten laden
    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=list&limit=100', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            const entry = data.data.entries.find(e => e.id === entryId);
            if (!entry) {
                showToast('Eintrag nicht gefunden', 'error');
                return;
            }

            editEntryData = entry;

            // Formularfelder befüllen
            const startDate = new Date(entry.start_time);
            const endDate = new Date(entry.end_time);

            document.getElementById('editStartDate').value = formatDateForInput(startDate);
            document.getElementById('editStartTime').value = formatTimeForInput(startDate);
            document.getElementById('editEndDate').value = formatDateForInput(endDate);
            document.getElementById('editEndTime').value = formatTimeForInput(endDate);
            document.getElementById('editNotes').value = entry.notes || '';

            // Pausen laden
            loadEditBreaks(entryId);

            modal.style.display = 'flex';
        } else {
            showToast('Fehler beim Laden des Eintrags', 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

/**
 * Edit Modal schließen
 */
function closeEditModal() {
    const modal = document.getElementById('editModal');
    modal.style.display = 'none';
    editEntryId = null;
    editEntryData = null;
}

/**
 * Bearbeitung bestätigen
 */
async function confirmEdit() {
    const startDate = document.getElementById('editStartDate').value;
    const startTime = document.getElementById('editStartTime').value;
    const endDate = document.getElementById('editEndDate').value;
    const endTime = document.getElementById('editEndTime').value;
    const notes = document.getElementById('editNotes').value;
    const errorDiv = document.getElementById('editModalError');

    if (!startDate || !startTime || !endDate || !endTime) {
        errorDiv.textContent = 'Bitte alle Pflichtfelder ausfüllen';
        errorDiv.style.display = 'block';
        return;
    }

    // Zeitstempel zusammenbauen
    const startDateTime = startDate + ' ' + startTime + ':00';
    const endDateTime = endDate + ' ' + endTime + ':00';

    try {
        const response = await fetch(API_BASE + 'timetrack.php?action=update', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                entry_id: editEntryId,
                start_time: startDateTime,
                end_time: endDateTime,
                notes: notes,
                breaks: editBreaks
            })
        });

        const data = await response.json();

        if (data.success) {
            closeEditModal();
            showToast('Eintrag erfolgreich aktualisiert', 'success');
            loadRecentEntries();
            loadStats('week');
        } else {
            errorDiv.textContent = data.error || 'Aktualisierung fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Datum für Input formatieren (YYYY-MM-DD)
 */
function formatDateForInput(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return year + '-' + month + '-' + day;
}

/**
 * Zeit für Input formatieren (HH:MM)
 */
function formatTimeForInput(date) {
    const hours = String(date.getHours()).padStart(2, '0');
    const minutes = String(date.getMinutes()).padStart(2, '0');
    return hours + ':' + minutes;
}

/**
 * Dark Mode Funktionalität
 */
function initDarkMode() {
    const darkModeToggle = document.getElementById('darkModeToggle');
    if (!darkModeToggle) return;

    // Gespeicherte Präferenz laden oder System-Präferenz verwenden
    const savedTheme = localStorage.getItem('theme');
    const systemPrefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    const initialTheme = savedTheme || (systemPrefersDark ? 'dark' : 'light');

    // Theme anwenden
    applyTheme(initialTheme);

    // Toggle Button Event
    darkModeToggle.addEventListener('click', () => {
        const currentTheme = document.documentElement.getAttribute('data-theme');
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        applyTheme(newTheme);
        localStorage.setItem('theme', newTheme);
    });

    // System-Präferenz Änderungen beobachten
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', (e) => {
        if (!localStorage.getItem('theme')) {
            applyTheme(e.matches ? 'dark' : 'light');
        }
    });
}

function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    const darkModeToggle = document.getElementById('darkModeToggle');
    if (darkModeToggle) {
        darkModeToggle.textContent = theme === 'dark' ? '☀️' : '🌙';
        darkModeToggle.title = theme === 'dark' ? 'Light Mode aktivieren' : 'Dark Mode aktivieren';
    }
}

// Dark Mode beim App-Start initialisieren
document.addEventListener('DOMContentLoaded', () => {
    // Kurze Verzögerung, damit der Login-Screen zuerst geladen wird
    setTimeout(initDarkMode, 100);
});

/**
 * Überstunden-Funktionalität
 */
async function loadOvertimeStats() {
    const container = document.getElementById('overtimeStats');
    if (!container) return;

    container.innerHTML = '<div class="loading">Lädt...</div>';

    try {
        const response = await fetch(API_BASE + 'settings.php?action=overtime_stats', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            const stats = data.data;

            container.innerHTML = `
                <div class="overtime-box">
                    <h4>Heute</h4>
                    <div class="overtime-value ${getOvertimeClass(stats.today.overtime_hours)}">
                        ${stats.today.overtime_display}
                    </div>
                    <div class="overtime-sub">${stats.today.work_hours}h / ${stats.today.target_hours}h</div>
                </div>
                <div class="overtime-box">
                    <h4>Diese Woche</h4>
                    <div class="overtime-value ${getOvertimeClass(stats.week.overtime_hours)}">
                        ${stats.week.overtime_display}
                    </div>
                    <div class="overtime-sub">${stats.week.work_hours}h / ${stats.week.target_hours}h</div>
                </div>
                <div class="overtime-box">
                    <h4>Dieser Monat</h4>
                    <div class="overtime-value ${getOvertimeClass(stats.month.overtime_hours)}">
                        ${stats.month.overtime_display}
                    </div>
                    <div class="overtime-sub">${stats.month.work_hours}h / ${stats.month.target_hours}h</div>
                </div>
                <div class="overtime-box">
                    <h4>Überstundenkonto</h4>
                    <div class="overtime-value ${getOvertimeClass(stats.total.overtime_hours)}">
                        ${stats.total.overtime_display}
                    </div>
                    <div class="overtime-sub">Kumuliert</div>
                </div>
            `;
        } else {
            container.innerHTML = '<p style="text-align: center; color: red;">Fehler beim Laden</p>';
        }
    } catch (error) {
        container.innerHTML = '<p style="text-align: center; color: red;">Verbindungsfehler</p>';
    }
}

function getOvertimeClass(hours) {
    if (hours > 0) return 'positive';
    if (hours < 0) return 'negative';
    return 'neutral';
}

/**
 * Einstellungs-Modal öffnen
 */
async function openSettingsModal() {
    const modal = document.getElementById('settingsModal');
    const errorDiv = document.getElementById('settingsModalError');
    errorDiv.style.display = 'none';

    try {
        const response = await fetch(API_BASE + 'settings.php?action=get_settings', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            document.getElementById('targetHoursPerDay').value = data.data.target_hours_per_day;
            document.getElementById('targetHoursPerWeek').value = data.data.target_hours_per_week;
            modal.style.display = 'flex';
        } else {
            showToast('Fehler beim Laden der Einstellungen', 'error');
        }
    } catch (error) {
        showToast('Verbindungsfehler: ' + error.message, 'error');
    }
}

function closeSettingsModal() {
    const modal = document.getElementById('settingsModal');
    modal.style.display = 'none';
}

async function saveSettings() {
    const targetHoursPerDay = parseFloat(document.getElementById('targetHoursPerDay').value);
    const targetHoursPerWeek = parseFloat(document.getElementById('targetHoursPerWeek').value);
    const errorDiv = document.getElementById('settingsModalError');

    errorDiv.style.display = 'none';

    if (targetHoursPerDay <= 0 || targetHoursPerDay > 24) {
        errorDiv.textContent = 'Ungültige Sollarbeitszeit pro Tag (0-24h)';
        errorDiv.style.display = 'block';
        return;
    }

    if (targetHoursPerWeek <= 0 || targetHoursPerWeek > 168) {
        errorDiv.textContent = 'Ungültige Sollarbeitszeit pro Woche (0-168h)';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const response = await fetch(API_BASE + 'settings.php?action=update_settings', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                target_hours_per_day: targetHoursPerDay,
                target_hours_per_week: targetHoursPerWeek
            })
        });

        const data = await response.json();

        if (data.success) {
            closeSettingsModal();
            showToast('Einstellungen gespeichert', 'success');
            loadOvertimeStats(); // Aktualisiere Überstunden-Anzeige
        } else {
            errorDiv.textContent = data.error || 'Speichern fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * App aktualisieren - Cache leeren und neu laden
 */
async function forceUpdateApp() {
    if (!confirm('Die App wird neu geladen und der Cache geleert. Fortfahren?')) {
        return;
    }

    try {
        // Service Worker Cache löschen
        if ('caches' in window) {
            const cacheNames = await caches.keys();
            await Promise.all(
                cacheNames.map(cacheName => caches.delete(cacheName))
            );
            console.log('Cache gelöscht:', cacheNames);
        }

        // Service Worker neu registrieren
        if ('serviceWorker' in navigator) {
            const registrations = await navigator.serviceWorker.getRegistrations();
            for (let registration of registrations) {
                await registration.unregister();
            }
            console.log('Service Worker deregistriert');
        }

        // Seite neu laden
        showToast('App wird aktualisiert...', 'success');
        setTimeout(() => {
            window.location.reload(true);
        }, 500);
    } catch (error) {
        console.error('Fehler beim Aktualisieren:', error);
        showToast('Fehler beim Aktualisieren. Bitte manuell neu laden.', 'error');
    }
}

// Überstunden beim App-Start laden (nur einmal)
let overtimeStatsLoaded = false;
const originalShowApp = showApp;
showApp = function() {
    originalShowApp();
    if (!overtimeStatsLoaded) {
        loadOvertimeStats();
        renderOvertimeChart();
        overtimeStatsLoaded = true;
    }
};

/* ========================================
   Urlaubsverwaltung (Vacation Management)
   ======================================== */

let currentVacationYear = new Date().getFullYear();
let deleteAbsenceId = null;

// Vacation Entitlement laden
async function loadVacationEntitlement() {
    try {
        const response = await fetch(`api/vacation.php?action=get_entitlement&year=${currentVacationYear}`, {
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken')
            }
        });

        const data = await response.json();

        if (data.success) {
            displayVacationEntitlement(data.data);
        } else {
            document.getElementById('vacationEntitlement').innerHTML =
                `<div class="error-message">${data.error || 'Fehler beim Laden'}</div>`;
        }
    } catch (error) {
        document.getElementById('vacationEntitlement').innerHTML =
            `<div class="error-message">Verbindungsfehler</div>`;
    }
}

// Vacation Entitlement anzeigen
function displayVacationEntitlement(entitlement) {
    const container = document.getElementById('vacationEntitlement');

    const html = `
        <div class="vacation-box remaining">
            <div class="vacation-label">Resturlaub</div>
            <div class="vacation-value">${entitlement.remaining_days}</div>
            <div class="vacation-sub">Tage verfügbar</div>
        </div>
        <div class="vacation-box">
            <div class="vacation-label">Gesamtanspruch</div>
            <div class="vacation-value">${entitlement.total_days}</div>
            <div class="vacation-sub">Tage pro Jahr</div>
        </div>
        <div class="vacation-box used">
            <div class="vacation-label">Genommen</div>
            <div class="vacation-value">${entitlement.used_days}</div>
            <div class="vacation-sub">Tage verbraucht</div>
        </div>
    `;

    container.innerHTML = html;
    document.getElementById('vacationYear').textContent = entitlement.year;
}

// Überstundenguthaben laden
async function loadOvertimeBalance() {
    try {
        const response = await fetch(`api/vacation.php?action=get_overtime_balance`, {
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken')
            }
        });

        const data = await response.json();

        if (data.success) {
            displayOvertimeBalance(data.data);
        } else {
            document.getElementById('overtimeBalance').innerHTML =
                `<div class="error-message">${data.error || 'Fehler beim Laden'}</div>`;
        }
    } catch (error) {
        document.getElementById('overtimeBalance').innerHTML =
            `<div class="error-message">Verbindungsfehler</div>`;
    }
}

// Überstundenguthaben anzeigen
function displayOvertimeBalance(balance) {
    const container = document.getElementById('overtimeBalance');
    const totalMinutes = balance.balance_minutes;
    const hours = Math.floor(Math.abs(totalMinutes) / 60);
    const minutes = Math.abs(totalMinutes) % 60;
    const sign = totalMinutes < 0 ? '-' : '';

    const formattedBalance = `${sign}${hours}h ${minutes}m`;
    const decimalHours = (totalMinutes / 60).toFixed(2);

    const html = `
        <div class="overtime-box ${totalMinutes >= 0 ? 'positive' : 'negative'}">
            <div class="overtime-label">Aktuelles Guthaben</div>
            <div class="overtime-value">${formattedBalance}</div>
            <div class="overtime-sub">${decimalHours} Stunden</div>
            <button class="btn btn-small btn-secondary" onclick="openOvertimeEditModal(${totalMinutes})" style="margin-top: 10px;">
                Anpassen
            </button>
        </div>
    `;

    container.innerHTML = html;
}

// Überstunden-Bearbeitung Modal öffnen
function openOvertimeEditModal(currentMinutes) {
    const hours = Math.floor(Math.abs(currentMinutes) / 60);
    const minutes = Math.abs(currentMinutes) % 60;
    const isNegative = currentMinutes < 0;

    const modalHtml = `
        <div id="overtimeEditModal" class="modal" style="display: flex;">
            <div class="modal-content" style="max-width: 400px;">
                <div class="modal-header">
                    <h3>Überstundenguthaben anpassen</h3>
                    <button class="close-btn" onclick="closeOvertimeEditModal()">&times;</button>
                </div>
                <div class="modal-body">
                    <p style="margin-bottom: 15px; color: #666;">Gib hier deinen aktuellen Überstundenstand ein:</p>
                    <div class="form-group">
                        <label>Vorzeichen</label>
                        <select id="overtimeSign" class="form-control">
                            <option value="+" ${!isNegative ? 'selected' : ''}>+ (Guthaben)</option>
                            <option value="-" ${isNegative ? 'selected' : ''}>- (Schulden)</option>
                        </select>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <div class="form-group" style="flex: 1;">
                            <label>Stunden</label>
                            <input type="number" id="overtimeHours" class="form-control" value="${hours}" min="0" max="999">
                        </div>
                        <div class="form-group" style="flex: 1;">
                            <label>Minuten</label>
                            <input type="number" id="overtimeMinutes" class="form-control" value="${minutes}" min="0" max="59">
                        </div>
                    </div>
                    <div id="overtimeEditError" class="error-message" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" onclick="closeOvertimeEditModal()">Abbrechen</button>
                    <button class="btn btn-primary" onclick="saveOvertimeBalance()">Speichern</button>
                </div>
            </div>
        </div>
    `;

    document.body.insertAdjacentHTML('beforeend', modalHtml);
}

// Überstunden-Modal schließen
function closeOvertimeEditModal() {
    const modal = document.getElementById('overtimeEditModal');
    if (modal) modal.remove();
}

// Überstundenguthaben speichern
async function saveOvertimeBalance() {
    const sign = document.getElementById('overtimeSign').value;
    const hours = parseInt(document.getElementById('overtimeHours').value) || 0;
    const minutes = parseInt(document.getElementById('overtimeMinutes').value) || 0;
    const errorDiv = document.getElementById('overtimeEditError');

    const totalHours = sign === '-' ? -hours : hours;

    try {
        const response = await fetch('api/vacation.php?action=set_overtime_balance', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + localStorage.getItem('authToken')
            },
            body: JSON.stringify({ hours: totalHours, minutes: minutes })
        });

        const data = await response.json();

        if (data.success) {
            closeOvertimeEditModal();
            loadOvertimeBalance();
            showToast(data.message || 'Überstunden aktualisiert', 'success');
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Speichern';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

// Absences laden
async function loadAbsences() {
    try {
        const response = await fetch(`api/vacation.php?action=list_absences&year=${currentVacationYear}`, {
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken')
            }
        });

        const data = await response.json();

        if (data.success) {
            displayAbsences(data.data);
        } else {
            document.getElementById('absencesList').innerHTML =
                `<div class="error-message">${data.error || 'Fehler beim Laden'}</div>`;
        }
    } catch (error) {
        document.getElementById('absencesList').innerHTML =
            `<div class="error-message">Verbindungsfehler</div>`;
    }
}

// Absences anzeigen
function displayAbsences(absences) {
    const container = document.getElementById('absencesList');

    if (absences.length === 0) {
        container.innerHTML = '<div class="no-absences">Keine Abwesenheiten vorhanden</div>';
        return;
    }

    const html = absences.map(absence => {
        const typeLabel = {
            'vacation': 'Urlaub',
            'sick': 'Krankheit',
            'other': 'Sonstiges',
            'overtime_reduction': 'Überstundenabbau'
        }[absence.type] || absence.type;

        const statusLabel = {
            'approved': 'Genehmigt',
            'pending': 'Ausstehend',
            'rejected': 'Abgelehnt'
        }[absence.status] || absence.status;

        return `
            <div class="absence-item">
                <div class="absence-header">
                    <span class="absence-type ${absence.type}">${typeLabel}</span>
                    <span class="absence-status ${absence.status}">${statusLabel}</span>
                </div>
                <div class="absence-dates">
                    <span>${formatDate(absence.start_date)}</span>
                    <span>→</span>
                    <span>${formatDate(absence.end_date)}</span>
                    <span class="absence-days">${absence.days} Tage</span>
                </div>
                ${absence.reason ? `<div class="absence-details"><strong>Grund:</strong> ${absence.reason}</div>` : ''}
                ${absence.notes ? `<div class="absence-details"><strong>Notizen:</strong> ${absence.notes}</div>` : ''}
                <div class="absence-actions">
                    <button class="btn btn-danger btn-small" onclick="openDeleteAbsenceModal(${absence.id})">Löschen</button>
                </div>
            </div>
        `;
    }).join('');

    container.innerHTML = html;
    document.getElementById('absencesYear').textContent = currentVacationYear;
}

// Vacation Request Form Handler
document.getElementById('vacationRequestForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const errorDiv = document.getElementById('vacationRequestError');
    errorDiv.style.display = 'none';

    const formData = {
        type: document.getElementById('absenceType').value,
        start_date: document.getElementById('absenceStartDate').value,
        end_date: document.getElementById('absenceEndDate').value,
        reason: document.getElementById('absenceReason').value,
        notes: document.getElementById('absenceNotes').value
    };

    try {
        const response = await fetch('api/vacation.php?action=request_absence', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken'),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(formData)
        });

        const data = await response.json();

        if (data.success) {
            showToast(data.message || 'Antrag erfolgreich erstellt', 'success');
            document.getElementById('vacationRequestForm').reset();
            loadVacationEntitlement();
            loadAbsences();
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Erstellen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
});

// Vacation Entitlement Modal
function openVacationEntitlementModal() {
    document.getElementById('vacationEntitlementYear').value = currentVacationYear;

    // Aktuellen Wert laden
    fetch(`api/vacation.php?action=get_entitlement&year=${currentVacationYear}`, {
        headers: {
            'Authorization': 'Bearer ' + localStorage.getItem('authToken')
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            document.getElementById('vacationTotalDays').value = data.data.total_days;
        }
    });

    document.getElementById('vacationEntitlementModal').style.display = 'flex';
    document.getElementById('vacationEntitlementModalError').style.display = 'none';
}

function closeVacationEntitlementModal() {
    document.getElementById('vacationEntitlementModal').style.display = 'none';
}

async function saveVacationEntitlement() {
    const errorDiv = document.getElementById('vacationEntitlementModalError');
    errorDiv.style.display = 'none';

    const year = parseInt(document.getElementById('vacationEntitlementYear').value);
    const totalDays = parseFloat(document.getElementById('vacationTotalDays').value);

    try {
        const response = await fetch('api/vacation.php?action=update_entitlement', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken'),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                year: year,
                total_days: totalDays
            })
        });

        const data = await response.json();

        if (data.success) {
            closeVacationEntitlementModal();
            showToast('Urlaubsanspruch aktualisiert', 'success');
            loadVacationEntitlement();
        } else {
            errorDiv.textContent = data.error || 'Speichern fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

// Delete Absence Modal
function openDeleteAbsenceModal(absenceId) {
    deleteAbsenceId = absenceId;
    document.getElementById('deleteAbsenceModal').style.display = 'flex';
    document.getElementById('deleteAbsenceModalError').style.display = 'none';
}

function closeDeleteAbsenceModal() {
    deleteAbsenceId = null;
    document.getElementById('deleteAbsenceModal').style.display = 'none';
}

async function confirmDeleteAbsence() {
    if (!deleteAbsenceId) return;

    const errorDiv = document.getElementById('deleteAbsenceModalError');
    errorDiv.style.display = 'none';

    try {
        const response = await fetch('api/vacation.php?action=delete_absence', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem('authToken'),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                id: deleteAbsenceId
            })
        });

        const data = await response.json();

        if (data.success) {
            closeDeleteAbsenceModal();
            showToast('Abwesenheit gelöscht', 'success');
            loadVacationEntitlement();
            loadAbsences();
        } else {
            errorDiv.textContent = data.error || 'Löschen fehlgeschlagen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

// Tab-Wechsel Event-Listener aktualisieren, um Urlaubsdaten zu laden
const originalTabBtns = document.querySelectorAll('.tab-btn');
originalTabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        const tab = this.getAttribute('data-tab');
        if (tab === 'vacation') {
            loadVacationEntitlement();
            loadAbsences();
        }
    });
});

/* ========================================
   Charts (Diagramme)
   ======================================== */

// Chart-Instanzen speichern
let weekChartInstance = null;
let monthChartInstance = null;
let yearChartInstance = null;
let overtimeChartInstance = null;

// Chart-Farben (kompatibel mit Dark Mode)
const chartColors = {
    primary: 'rgba(102, 126, 234, 0.8)',
    secondary: 'rgba(118, 75, 162, 0.8)',
    success: 'rgba(34, 197, 94, 0.8)',
    danger: 'rgba(239, 68, 68, 0.8)',
    info: 'rgba(59, 130, 246, 0.8)',
    warning: 'rgba(245, 158, 11, 0.8)',
    border: {
        primary: 'rgba(102, 126, 234, 1)',
        secondary: 'rgba(118, 75, 162, 1)',
        success: 'rgba(34, 197, 94, 1)',
        danger: 'rgba(239, 68, 68, 1)',
        info: 'rgba(59, 130, 246, 1)',
        warning: 'rgba(245, 158, 11, 1)'
    }
};

// Wochenchart rendern
function renderWeekChart(entries) {
    const ctx = document.getElementById('weekChart');
    if (!ctx) return;

    // Gruppiere Einträge nach Tag
    const dayMap = {};
    const dayLabels = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];

    entries.forEach(entry => {
        const date = new Date(entry.date);
        const dayName = dayLabels[date.getDay() === 0 ? 6 : date.getDay() - 1];
        const dateStr = formatDate(entry.date);
        const key = `${dayName} ${dateStr}`;

        if (!dayMap[key]) {
            dayMap[key] = 0;
        }
        dayMap[key] += parseFloat(entry.duration || 0);
    });

    const labels = Object.keys(dayMap);
    const data = Object.values(dayMap);

    // Altes Chart zerstören
    if (weekChartInstance) {
        weekChartInstance.destroy();
    }

    // Neues Chart erstellen
    weekChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Arbeitsstunden',
                data: data,
                backgroundColor: chartColors.primary,
                borderColor: chartColors.border.primary,
                borderWidth: 2,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y.toFixed(2) + ' Stunden';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value + 'h';
                        }
                    }
                }
            }
        }
    });
}

// Monatschart rendern
function renderMonthChart(entries) {
    const ctx = document.getElementById('monthChart');
    if (!ctx) return;

    // Gruppiere Einträge nach Woche
    const weekMap = {};

    entries.forEach(entry => {
        const date = new Date(entry.date);
        const weekNum = getWeekNumber(date);
        const key = `KW ${weekNum}`;

        if (!weekMap[key]) {
            weekMap[key] = 0;
        }
        weekMap[key] += parseFloat(entry.duration || 0);
    });

    const labels = Object.keys(weekMap);
    const data = Object.values(weekMap);

    // Altes Chart zerstören
    if (monthChartInstance) {
        monthChartInstance.destroy();
    }

    // Neues Chart erstellen
    monthChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Arbeitsstunden',
                data: data,
                backgroundColor: 'rgba(102, 126, 234, 0.1)',
                borderColor: chartColors.border.primary,
                borderWidth: 3,
                fill: true,
                tension: 0.3,
                pointBackgroundColor: chartColors.primary,
                pointBorderColor: chartColors.border.primary,
                pointBorderWidth: 2,
                pointRadius: 5,
                pointHoverRadius: 7
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y.toFixed(2) + ' Stunden';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value + 'h';
                        }
                    }
                }
            }
        }
    });
}

// Jahreschart rendern
function renderYearChart(entries) {
    const ctx = document.getElementById('yearChart');
    if (!ctx) return;

    // Gruppiere Einträge nach Monat
    const monthMap = {};
    const monthNames = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];

    entries.forEach(entry => {
        const date = new Date(entry.date);
        const monthName = monthNames[date.getMonth()];

        if (!monthMap[monthName]) {
            monthMap[monthName] = 0;
        }
        monthMap[monthName] += parseFloat(entry.duration || 0);
    });

    const labels = Object.keys(monthMap);
    const data = Object.values(monthMap);

    // Altes Chart zerstören
    if (yearChartInstance) {
        yearChartInstance.destroy();
    }

    // Neues Chart erstellen
    yearChartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Arbeitsstunden',
                data: data,
                backgroundColor: chartColors.info,
                borderColor: chartColors.border.info,
                borderWidth: 2,
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y.toFixed(2) + ' Stunden';
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value + 'h';
                        }
                    }
                }
            }
        }
    });
}

// Überstunden-Trend-Chart rendern
async function renderOvertimeChart() {
    const ctx = document.getElementById('overtimeChart');
    if (!ctx) return;

    const token = localStorage.getItem('authToken');
    if (!token) return;

    try {
        // 1. Datum vor 30 Tagen ermitteln
        const endDate = new Date();
        const startDate = new Date();
        startDate.setDate(startDate.getDate() - 30);

        // 2. Startguthaben abrufen
        const balanceResponse = await fetch(`api/settings.php?action=get_overtime_balance_at_date&date=${formatDateISO(startDate)}`, {
            headers: { 'Authorization': 'Bearer ' + token }
        });
        const balanceResult = await balanceResponse.json();
        let cumulativeOvertimeMinutes = balanceResult.success ? balanceResult.data.overtime_minutes : 0;

        // 2b. Überstundenabbau-Tage im Zeitraum laden
        const reductionsResponse = await fetch(`api/settings.php?action=get_overtime_reductions&start_date=${formatDateISO(startDate)}&end_date=${formatDateISO(endDate)}`, {
            headers: { 'Authorization': 'Bearer ' + token }
        });
        const reductionsResult = await reductionsResponse.json();
        const overtimeReductions = reductionsResult.success ? reductionsResult.data.reductions : {};

        // 3. Einträge der letzten 30 Tage laden
        const entriesResponse = await fetch(`api/timetrack.php?action=get_entries&start_date=${formatDateISO(startDate)}&end_date=${formatDateISO(endDate)}`, {
            headers: { 'Authorization': 'Bearer ' + token }
        });
        const entriesResult = await entriesResponse.json();
        if (!entriesResult.success) return;

        // 4. Daten für Chart vorbereiten
        const dayMap = {};
        for (let i = 0; i <= 30; i++) {
            const date = new Date(startDate);
            date.setDate(date.getDate() + i);
            dayMap[formatDateISO(date)] = 0;
        }

        entriesResult.data.forEach(entry => {
            if (dayMap.hasOwnProperty(entry.date)) {
                dayMap[entry.date] += parseFloat(entry.duration || 0) * 60; // In Minuten
            }
        });

        // 5. Kumulierte Überstunden berechnen
        const labels = [];
        const data = [];
        const settingsResponse = await fetch(API_BASE + 'settings.php?action=get_settings', { headers: { 'Authorization': 'Bearer ' + authToken }});
        const settingsData = await settingsResponse.json();
        const targetHoursPerDay = settingsData.success ? settingsData.data.target_hours_per_day : 8;
        const targetMinutesPerDay = targetHoursPerDay * 60;

        Object.keys(dayMap).sort().forEach(dateStr => {
            const date = new Date(dateStr);
            const dayOfWeek = date.getDay(); // 0=So, 6=Sa
            const workedMinutes = dayMap[dateStr];

            let dailyTargetMinutes = (dayOfWeek === 0 || dayOfWeek === 6) ? 0 : targetMinutesPerDay;
            if (workedMinutes > 0) {
                 cumulativeOvertimeMinutes += (workedMinutes - dailyTargetMinutes);
            }

            // Überstundenabbau an diesem Tag abziehen
            if (overtimeReductions[dateStr]) {
                cumulativeOvertimeMinutes -= overtimeReductions[dateStr];
            }

            labels.push(formatDate(date));
            data.push(cumulativeOvertimeMinutes / 60); // In Stunden für den Chart
        });

        // 6. Chart rendern
        if (overtimeChartInstance) {
            overtimeChartInstance.destroy();
        }

        // Farben für jeden Datenpunkt berechnen (grün für +, rot für -)
        const greenColor = 'rgba(34, 197, 94, 1)';
        const redColor = 'rgba(239, 68, 68, 1)';
        const greenBg = 'rgba(34, 197, 94, 0.1)';
        const redBg = 'rgba(239, 68, 68, 0.1)';

        const pointColors = data.map(value => value >= 0 ? greenColor : redColor);
        const lastValue = data.length > 0 ? data[data.length - 1] : 0;

        overtimeChartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Kumulierte Überstunden',
                    data: data,
                    backgroundColor: lastValue >= 0 ? greenBg : redBg,
                    borderWidth: 3,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: pointColors,
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 3,
                    pointHoverRadius: 6,
                    segment: {
                        borderColor: function(ctx) {
                            const value = ctx.p1.parsed.y;
                            return value >= 0 ? greenColor : redColor;
                        }
                    }
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const value = context.parsed.y;
                                const hours = Math.floor(Math.abs(value));
                                const minutes = Math.round((Math.abs(value) * 60) % 60);
                                return (value >= 0 ? '+' : '-') + `${hours}h ${minutes}m`;
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        ticks: {
                            callback: function(value) {
                                return (value >= 0 ? '+' : '') + value + 'h';
                            }
                        }
                    },
                    x: {
                        ticks: {
                            maxTicksLimit: 10
                        }
                    }
                }
            }
        });
    } catch (error) {
        console.error('Fehler beim Laden des Überstunden-Charts:', error);
    }
}

// Hilfsfunktion: Wochennummer berechnen
function getWeekNumber(date) {
    const d = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
    const dayNum = d.getUTCDay() || 7;
    d.setUTCDate(d.getUTCDate() + 4 - dayNum);
    const yearStart = new Date(Date.UTC(d.getUTCFullYear(), 0, 1));
    return Math.ceil((((d - yearStart) / 86400000) + 1) / 7);
}

// Hilfsfunktion: Datum als ISO-String formatieren
function formatDateISO(date) {
    // Konvertiere String zu Date-Objekt falls nötig
    if (typeof date === 'string') {
        date = new Date(date);
    }

    // Prüfe ob date ein gültiges Date-Objekt ist
    if (!(date instanceof Date) || isNaN(date)) {
        console.error('formatDateISO: Ungültiges Datum:', date);
        return null;
    }

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

/* ========================================
   Pausen-Verwaltung im Edit-Modal
   ======================================== */

// Temporäres Array für Pausen im Edit-Modal
let editBreaks = [];

// Event-Listener für Pausen-Zeitfelder (automatische Dauer-Berechnung)
document.getElementById('editBreakStart').addEventListener('change', calculateEditBreakDuration);
document.getElementById('editBreakEnd').addEventListener('change', calculateEditBreakDuration);

function calculateEditBreakDuration() {
    const startTime = document.getElementById('editBreakStart').value;
    const endTime = document.getElementById('editBreakEnd').value;

    if (startTime && endTime) {
        const start = new Date('2000-01-01 ' + startTime);
        const end = new Date('2000-01-01 ' + endTime);

        if (end > start) {
            const diffMs = end - start;
            const minutes = Math.floor(diffMs / (1000 * 60));
            document.getElementById('editBreakDuration').value = minutes + ' Min';
        } else {
            document.getElementById('editBreakDuration').value = '0 Min';
        }
    } else {
        document.getElementById('editBreakDuration').value = '0 Min';
    }
}

function loadEditBreaks(entryId) {
    // Lade Pausen für diesen Eintrag
    fetch(API_BASE + 'timetrack.php?action=get_breaks&entry_id=' + entryId, {
        headers: {
            'Authorization': 'Bearer ' + authToken
        }
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            editBreaks = data.data || [];
            displayEditBreaks();
        }
    })
    .catch(error => {
        console.error('Fehler beim Laden der Pausen:', error);
        editBreaks = [];
        displayEditBreaks();
    });
}

function displayEditBreaks() {
    const container = document.getElementById('editBreaksList');

    if (editBreaks.length === 0) {
        container.innerHTML = '<div class="no-breaks">Keine Pausen vorhanden</div>';
        return;
    }

    const html = editBreaks.map((breakItem, index) => {
        const isAuto = breakItem.break_type && (breakItem.break_type === 'auto_30min' || breakItem.break_type === 'auto_45min');
        const typeLabel = isAuto ? 'Automatisch' : 'Manuell';
        const typeClass = isAuto ? 'auto' : 'manual';

        const startTime = breakItem.start_time ? new Date(breakItem.start_time).toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'}) : '';
        const endTime = breakItem.end_time ? new Date(breakItem.end_time).toLocaleTimeString('de-DE', {hour: '2-digit', minute: '2-digit'}) : '';

        const deleteButton = isAuto ? '' : '<button class="edit-break-delete" onclick="deleteEditBreak(' + index + ')">✕</button>';

        return `
            <div class="edit-break-item ${typeClass}">
                <div class="edit-break-info">
                    <span class="edit-break-time">${startTime} - ${endTime}</span>
                    <span class="edit-break-duration">${breakItem.duration_minutes} Min</span>
                    <span class="edit-break-type ${typeClass}">${typeLabel}</span>
                </div>
                ${deleteButton}
            </div>
        `;
    }).join('');

    container.innerHTML = html;
}

function addBreakToEdit() {
    const startTime = document.getElementById('editBreakStart').value;
    const endTime = document.getElementById('editBreakEnd').value;

    if (!startTime || !endTime) {
        showToast('Bitte Start- und Endzeit der Pause eingeben', 'error');
        return;
    }

    const start = new Date('2000-01-01 ' + startTime);
    const end = new Date('2000-01-01 ' + endTime);

    if (end <= start) {
        showToast('Endzeit muss nach Startzeit liegen', 'error');
        return;
    }

    const diffMs = end - start;
    const minutes = Math.floor(diffMs / (1000 * 60));

    // Füge die Pause zum Array hinzu
    const editDate = document.getElementById('editStartDate').value;
    editBreaks.push({
        id: null,
        start_time: editDate + ' ' + startTime + ':00',
        end_time: editDate + ' ' + endTime + ':00',
        duration_minutes: minutes,
        break_type: 'manual',
        notes: null,
        isNew: true
    });

    // Felder zurücksetzen
    document.getElementById('editBreakStart').value = '';
    document.getElementById('editBreakEnd').value = '';
    document.getElementById('editBreakDuration').value = '0 Min';

    displayEditBreaks();
    showToast('Pause hinzugefügt', 'success');
}

function deleteEditBreak(index) {
    editBreaks.splice(index, 1);
    displayEditBreaks();
    showToast('Pause entfernt', 'success');
}
/* ========================================
   Feiertage-Verwaltung
   ======================================== */

let currentHolidayYear = new Date().getFullYear();
let editingHolidayId = null;

/**
 * Feiertage laden
 */
async function loadHolidays() {
    const container = document.getElementById('holidaysList');

    if (!container) {
        console.error('holidaysList container not found');
        return;
    }

    const yearSelect = document.getElementById('holidayYearSelect');
    const stateSelect = document.getElementById('holidayStateSelect');

    if (!yearSelect || !stateSelect) {
        console.error('Year or state select not found');
        container.innerHTML = '<p style="text-align: center; color: red; padding: 20px;">Fehler: Formularelemente nicht gefunden</p>';
        return;
    }

    const year = yearSelect.value;
    const state = stateSelect.value;

    container.innerHTML = '<div class="loading">Lädt...</div>';

    try {
        // Prüfe ob authToken vorhanden ist
        if (typeof authToken === 'undefined' || !authToken) {
            container.innerHTML = '<p style="text-align: center; color: red; padding: 20px;">Fehler: Nicht authentifiziert</p>';
            return;
        }

        let url = API_BASE + 'holidays.php?action=list&year=' + year;
        if (state) {
            url += '&state=' + state;
        }

        console.log('Loading holidays from:', url);

        const response = await fetch(url, {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        console.log('Response status:', response.status);

        const data = await response.json();
        console.log('Response data:', data);

        if (data.success) {
            const holidays = data.data.holidays;

            if (holidays.length === 0) {
                container.innerHTML = '<p style="text-align: center; color: #999; padding: 20px;">Keine Feiertage gefunden</p>';
                return;
            }

            container.innerHTML = '';

            // Erstelle Tabelle
            const table = document.createElement('table');
            table.className = 'holidays-table';
            table.innerHTML = `
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Name</th>
                        <th>Bundesland</th>
                        <th>Wiederkehrend</th>
                        <th>Aktionen</th>
                    </tr>
                </thead>
                <tbody>
                </tbody>
            `;

            const tbody = table.querySelector('tbody');

            holidays.forEach(holiday => {
                const row = document.createElement('tr');
                const date = new Date(holiday.holiday_date + 'T00:00:00');
                const formattedDate = date.toLocaleDateString('de-DE', {
                    weekday: 'short',
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit'
                });

                const stateName = holiday.state || 'Bundesweit';
                const recurringText = holiday.is_recurring ? '✅ Ja' : '❌ Nein';

                row.innerHTML = `
                    <td>${formattedDate}</td>
                    <td>${escapeHtml(holiday.name)}</td>
                    <td>${stateName}</td>
                    <td>${recurringText}</td>
                    <td>
                        <button class="btn btn-small btn-danger" onclick="openDeleteHolidayModal(${holiday.id})">🗑️ Löschen</button>
                    </td>
                `;

                tbody.appendChild(row);
            });

            container.appendChild(table);

        } else {
            // Detaillierte Fehleranzeige
            let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
            errorHtml += '<h4>Fehler beim Laden der Feiertage</h4>';
            errorHtml += '<p><strong>Fehlermeldung:</strong> ' + (data.error || 'Unbekannter Fehler') + '</p>';

            if (data.error_code) {
                errorHtml += '<p><strong>Fehlercode:</strong> ' + data.error_code + '</p>';
            }

            if (data.details) {
                errorHtml += '<div style="margin-top: 10px; text-align: left; background: #fff3cd; padding: 10px; border-radius: 4px;">';
                errorHtml += '<strong>Details:</strong><br>';
                errorHtml += '<pre style="font-size: 12px; overflow-x: auto;">' + JSON.stringify(data.details, null, 2) + '</pre>';
                errorHtml += '</div>';
            }

            errorHtml += '</div>';
            container.innerHTML = errorHtml;
        }
    } catch (error) {
        console.error('Fehler beim Laden der Feiertage:', error);
        console.error('Error stack:', error.stack);

        let errorHtml = '<div style="text-align: center; color: red; padding: 20px;">';
        errorHtml += '<h4>Verbindungsfehler</h4>';
        errorHtml += '<p><strong>Fehlermeldung:</strong> ' + error.message + '</p>';
        errorHtml += '<p><strong>Fehlertyp:</strong> ' + error.name + '</p>';

        if (error.stack) {
            errorHtml += '<div style="margin-top: 10px; text-align: left; background: #f8d7da; padding: 10px; border-radius: 4px;">';
            errorHtml += '<strong>Stack Trace:</strong><br>';
            errorHtml += '<pre style="font-size: 11px; overflow-x: auto;">' + error.stack + '</pre>';
            errorHtml += '</div>';
        }

        errorHtml += '</div>';
        container.innerHTML = errorHtml;
    }
}

/**
 * Jahr wechseln
 */
function changeHolidayYear(year) {
    currentHolidayYear = parseInt(year);
    document.getElementById('holidaysYear').textContent = year;
    loadHolidays();
}

/**
 * Add Holiday Modal öffnen
 */
function openAddHolidayModal() {
    editingHolidayId = null;
    document.getElementById('holidayModalTitle').textContent = 'Feiertag hinzufügen';
    document.getElementById('holidayName').value = '';
    document.getElementById('holidayDate').value = '';
    document.getElementById('holidayState').value = '';
    document.getElementById('holidayRecurring').checked = false;
    document.getElementById('holidayModalError').style.display = 'none';
    document.getElementById('holidayModal').style.display = 'flex';

    setTimeout(() => document.getElementById('holidayName').focus(), 100);
}

/**
 * Holiday Modal schließen
 */
function closeHolidayModal() {
    document.getElementById('holidayModal').style.display = 'none';
    editingHolidayId = null;
}

/**
 * Feiertag speichern
 */
async function saveHoliday() {
    const name = document.getElementById('holidayName').value.trim();
    const date = document.getElementById('holidayDate').value;
    const state = document.getElementById('holidayState').value;
    const isRecurring = document.getElementById('holidayRecurring').checked;
    const errorDiv = document.getElementById('holidayModalError');

    errorDiv.style.display = 'none';

    if (!name) {
        errorDiv.textContent = 'Bitte Name eingeben';
        errorDiv.style.display = 'block';
        return;
    }

    if (!date) {
        errorDiv.textContent = 'Bitte Datum auswählen';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const action = editingHolidayId ? 'update' : 'add';
        const payload = {
            name: name,
            holiday_date: date,
            is_recurring: isRecurring,
            state: state || null
        };

        if (editingHolidayId) {
            payload.id = editingHolidayId;
        }

        const response = await fetch(API_BASE + 'holidays.php?action=' + action, {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });

        const data = await response.json();

        if (data.success) {
            closeHolidayModal();
            showToast(editingHolidayId ? 'Feiertag aktualisiert' : 'Feiertag hinzugefügt', 'success');
            loadHolidays();
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Speichern';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('Fehler beim Speichern:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/**
 * Delete Holiday Modal öffnen
 */
function openDeleteHolidayModal(id) {
    editingHolidayId = id;
    document.getElementById('deleteHolidayModalError').style.display = 'none';
    document.getElementById('deleteHolidayModal').style.display = 'flex';
}

/**
 * Delete Holiday Modal schließen
 */
function closeDeleteHolidayModal() {
    document.getElementById('deleteHolidayModal').style.display = 'none';
    editingHolidayId = null;
}

/**
 * Feiertag löschen bestätigen
 */
async function confirmDeleteHoliday() {
    const errorDiv = document.getElementById('deleteHolidayModalError');
    errorDiv.style.display = 'none';

    try {
        const response = await fetch(API_BASE + 'holidays.php?action=delete', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ id: editingHolidayId })
        });

        const data = await response.json();

        if (data.success) {
            closeDeleteHolidayModal();
            showToast('Feiertag gelöscht', 'success');
            loadHolidays();
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Löschen';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('Fehler beim Löschen:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}

/* ========================================
   Profil-Verwaltung
   ======================================== */

/**
 * Profil Modal öffnen
 */
async function openProfileModal() {
    try {
        const response = await fetch(API_BASE + 'profile.php?action=get', {
            headers: {
                'Authorization': 'Bearer ' + authToken
            }
        });

        const data = await response.json();

        if (data.success) {
            const user = data.data.user;
            document.getElementById('profileFullName').value = user.full_name || '';
            document.getElementById('profileEmail').value = user.email || '';
            document.getElementById('profileState').value = user.state || '';
            document.getElementById('profileCurrentPassword').value = '';
            document.getElementById('profileNewPassword').value = '';
            document.getElementById('profileModalError').style.display = 'none';
            document.getElementById('profileModal').style.display = 'flex';

            setTimeout(() => document.getElementById('profileFullName').focus(), 100);
        } else {
            showToast('Fehler beim Laden des Profils: ' + (data.error || 'Unbekannter Fehler'), 'error');
        }
    } catch (error) {
        console.error('Fehler beim Laden des Profils:', error);
        showToast('Verbindungsfehler beim Laden des Profils', 'error');
    }
}

/**
 * Profil Modal schließen
 */
function closeProfileModal() {
    document.getElementById('profileModal').style.display = 'none';
}

/**
 * Profil speichern
 */
async function saveProfile() {
    const fullName = document.getElementById('profileFullName').value.trim();
    const email = document.getElementById('profileEmail').value.trim();
    const state = document.getElementById('profileState').value;
    const currentPassword = document.getElementById('profileCurrentPassword').value;
    const newPassword = document.getElementById('profileNewPassword').value;
    const errorDiv = document.getElementById('profileModalError');

    errorDiv.style.display = 'none';

    // Validierung
    if (!fullName) {
        errorDiv.textContent = 'Bitte Name eingeben';
        errorDiv.style.display = 'block';
        return;
    }

    if (!email) {
        errorDiv.textContent = 'Bitte E-Mail eingeben';
        errorDiv.style.display = 'block';
        return;
    }

    // Wenn neues Passwort gesetzt ist, muss auch aktuelles Passwort angegeben werden
    if (newPassword && !currentPassword) {
        errorDiv.textContent = 'Bitte aktuelles Passwort eingeben, um das Passwort zu ändern';
        errorDiv.style.display = 'block';
        return;
    }

    try {
        const payload = {
            full_name: fullName,
            email: email,
            state: state || null
        };

        if (currentPassword && newPassword) {
            payload.current_password = currentPassword;
            payload.new_password = newPassword;
        }

        const response = await fetch(API_BASE + 'profile.php?action=update', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + authToken,
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });

        const data = await response.json();

        if (data.success) {
            closeProfileModal();
            showToast('Profil erfolgreich aktualisiert', 'success');

            // Aktualisiere den angezeigten Namen im Header
            document.getElementById('userFullName').textContent = fullName;
        } else {
            errorDiv.textContent = data.error || 'Fehler beim Speichern';
            errorDiv.style.display = 'block';
        }
    } catch (error) {
        console.error('Fehler beim Speichern:', error);
        errorDiv.textContent = 'Verbindungsfehler: ' + error.message;
        errorDiv.style.display = 'block';
    }
}
