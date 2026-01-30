<?php
/**
 * Zeiterfassung API
 * Endpoints: /api/timetrack.php?action=start|stop|current|list|stats|export
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'start':
        handleStart();
        break;
    case 'stop':
        handleStop();
        break;
    case 'current':
        handleGetCurrent();
        break;
    case 'list':
        handleGetList();
        break;
    case 'get_entries':
        handleGetEntries();
        break;
    case 'stats':
        handleGetStats();
        break;
    case 'export':
        handleExport();
        break;
    case 'delete':
        handleDelete();
        break;
    case 'delete_with_password':
        handleDeleteWithPassword();
        break;
    case 'get_breaks':
        handleGetBreaks();
        break;
    case 'delete_break':
        handleDeleteBreak();
        break;
    case 'update':
        handleUpdate();
        break;
    case 'pause':
        handlePause();
        break;
    case 'resume':
        handleResume();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Timer starten
 */
function handleStart() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $locationType = $data['location_type'] ?? 'office';
    $notes = trim($data['notes'] ?? '');

    if (!in_array($locationType, ['office', 'homeoffice'])) {
        sendError('Ungültiger Standort-Typ');
    }

    $pdo = getDBConnection();

    // Prüfen ob bereits ein Timer läuft
    $stmt = $pdo->prepare("
        SELECT * FROM time_entries
        WHERE user_id = ? AND is_running = 1
    ");
    $stmt->execute([$session['user_id']]);
    $runningEntry = $stmt->fetch();

    if ($runningEntry) {
        sendError('Es läuft bereits ein Timer');
    }

    // Neuen Timer starten
    $stmt = $pdo->prepare("
        INSERT INTO time_entries (user_id, start_time, location_type, notes, is_running)
        VALUES (?, NOW(), ?, ?, 1)
    ");
    $stmt->execute([$session['user_id'], $locationType, $notes]);

    $entryId = $pdo->lastInsertId();

    // Gestarteten Eintrag abrufen
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
    $stmt->execute([$entryId]);
    $entry = $stmt->fetch();

    sendSuccess(formatTimeEntry($entry), 'Timer gestartet');
}

/**
 * Timer stoppen
 */
function handleStop() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $pdo = getDBConnection();

    // Laufenden Timer finden
    $stmt = $pdo->prepare("
        SELECT * FROM time_entries
        WHERE user_id = ? AND is_running = 1
    ");
    $stmt->execute([$session['user_id']]);
    $runningEntry = $stmt->fetch();

    if (!$runningEntry) {
        sendError('Kein laufender Timer gefunden');
    }

    // Dauer berechnen
    $start = new DateTime($runningEntry['start_time']);
    $end = new DateTime();
    $interval = $start->diff($end);
    $durationMinutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;

    // Timer stoppen
    $stmt = $pdo->prepare("
        UPDATE time_entries
        SET end_time = NOW(),
            duration_minutes = ?,
            is_running = 0,
            total_pause_minutes = 0
        WHERE id = ?
    ");
    $stmt->execute([$durationMinutes, $runningEntry['id']]);

    // Automatische Pausen buchen (berücksichtigt manuelle Pausen)
    $breaks = calculateAutomaticBreaks($pdo, $runningEntry['id'], $durationMinutes);
    foreach ($breaks as $break) {
        createAutomaticBreak($pdo, $runningEntry['id'], $session['user_id'], $start, $break);
    }

    // Gestoppten Eintrag abrufen
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
    $stmt->execute([$runningEntry['id']]);
    $entry = $stmt->fetch();

    $response = formatTimeEntry($entry);
    $response['breaks'] = $breaks;

    sendSuccess($response, 'Timer gestoppt');
}

/**
 * Berechne automatische Pausen basierend auf Arbeitszeit
 * Berücksichtigt bereits manuell geloggte Pausen
 */
function calculateAutomaticBreaks($pdo, $entryId, $durationMinutes) {
    $breaks = [];

    // Prüfe bereits existierende manuelle Pausen (nicht automatische)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(duration_minutes), 0) as manual_break_minutes
        FROM breaks
        WHERE time_entry_id = ?
        AND break_type NOT IN ('auto_30min', 'auto_45min')
    ");
    $stmt->execute([$entryId]);
    $result = $stmt->fetch();
    $manualBreakMinutes = (int)$result['manual_break_minutes'];

    // Berechne erforderliche Pausenzeit
    $requiredBreakMinutes = 0;

    // Ab 6 Stunden 10 Min (370 Min): 30 Min Pause
    if ($durationMinutes >= 370 && $durationMinutes < 550) {
        $requiredBreakMinutes = 30;
    }

    // Ab 9 Stunden 10 Min (550 Min): 45 Min Pause
    if ($durationMinutes >= 550) {
        $requiredBreakMinutes = 45;
    }

    // Nur automatische Pause hinzufügen wenn manuelle Pausen nicht ausreichen
    if ($requiredBreakMinutes > 0) {
        $remainingBreakMinutes = $requiredBreakMinutes - $manualBreakMinutes;

        if ($remainingBreakMinutes > 0) {
            // Füge nur die fehlende Pausenzeit automatisch hinzu
            $type = $requiredBreakMinutes == 30 ? 'auto_30min' : 'auto_45min';
            $breaks[] = [
                'duration' => $remainingBreakMinutes,
                'type' => $type,
                'description' => 'Gesetzliche Pause (' . $remainingBreakMinutes . ' Min automatisch)'
            ];
        }
        // Wenn manuelle Pausen >= erforderliche Pause: keine automatische Pause hinzufügen
    }

    return $breaks;
}

/**
 * Erstelle automatische Pause
 */
function createAutomaticBreak($pdo, $entryId, $userId, $startTime, $break) {
    // Pause beginnt nach der Hälfte der Arbeitszeit (ungefähr)
    $breakStart = clone $startTime;
    $breakStart->modify('+' . floor($break['duration'] / 2 + 180) . ' minutes');

    $breakEnd = clone $breakStart;
    $breakEnd->modify('+' . $break['duration'] . ' minutes');

    try {
        $stmt = $pdo->prepare("
            INSERT INTO breaks (time_entry_id, user_id, start_time, end_time, duration_minutes, break_type, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $entryId,
            $userId,
            $breakStart->format('Y-m-d H:i:s'),
            $breakEnd->format('Y-m-d H:i:s'),
            $break['duration'],
            $break['type'],
            $break['description']
        ]);

        return true;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Aktuellen laufenden Timer abrufen
 */
function handleGetCurrent() {
    $session = validateSession();
    $pdo = getDBConnection();

    $stmt = $pdo->prepare("
        SELECT * FROM time_entries
        WHERE user_id = ? AND is_running = 1
    ");
    $stmt->execute([$session['user_id']]);
    $entry = $stmt->fetch();

    if ($entry) {
        sendSuccess(formatTimeEntry($entry));
    } else {
        sendSuccess(['running' => false]);
    }
}

/**
 * Liste der Zeiteinträge abrufen
 */
function handleGetList() {
    $session = validateSession();
    $pdo = getDBConnection();

    $startDate = $_GET['start_date'] ?? null;
    $endDate = $_GET['end_date'] ?? null;
    $limit = intval($_GET['limit'] ?? 100);
    $offset = intval($_GET['offset'] ?? 0);

    $query = "SELECT * FROM time_entries WHERE user_id = ?";
    $params = [$session['user_id']];

    if ($startDate) {
        $query .= " AND start_time >= ?";
        $params[] = $startDate . ' 00:00:00';
    }

    if ($endDate) {
        $query .= " AND start_time <= ?";
        $params[] = $endDate . ' 23:59:59';
    }

    $query .= " ORDER BY start_time DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $entries = $stmt->fetchAll();

    // Alle Pausen für die abgerufenen Einträge in einer Abfrage laden
    $entryIds = array_column($entries, 'id');
    $allBreaks = [];

    if (!empty($entryIds)) {
        $placeholders = implode(',', array_fill(0, count($entryIds), '?'));
        $stmtBreaks = $pdo->prepare("
            SELECT time_entry_id, id, start_time, end_time, duration_minutes, break_type, notes
            FROM breaks
            WHERE time_entry_id IN ($placeholders)
            ORDER BY time_entry_id, start_time
        ");
        $stmtBreaks->execute($entryIds);
        while ($break = $stmtBreaks->fetch()) {
            $allBreaks[$break['time_entry_id']][] = $break;
        }
    }

    $formattedEntries = array_map(function($entry) use ($allBreaks) {
        return formatTimeEntry($entry, $allBreaks);
    }, $entries);

    sendSuccess(['entries' => $formattedEntries, 'count' => count($formattedEntries)]);
}

/**
 * Einträge für Charts abrufen (gruppiert nach Datum)
 */
function handleGetEntries() {
    $session = validateSession();
    $pdo = getDBConnection();

    $startDate = $_GET['start_date'] ?? null;
    $endDate = $_GET['end_date'] ?? null;

    if (!$startDate || !$endDate) {
        sendError('Start- und Enddatum erforderlich');
    }

    // Einträge nach Tag gruppiert mit Pausenzeit
    $stmt = $pdo->prepare("
        SELECT
            DATE(te.start_time) as date,
            COALESCE(SUM(te.duration_minutes), 0) as total_minutes,
            COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM time_entries te
        LEFT JOIN breaks b ON te.id = b.time_entry_id
        WHERE te.user_id = ?
        AND DATE(te.start_time) BETWEEN ? AND ?
        AND te.is_running = 0
        GROUP BY DATE(te.start_time)
        ORDER BY date ASC
    ");
    $stmt->execute([$session['user_id'], $startDate, $endDate]);
    $entries = $stmt->fetchAll();

    // Formatiere für Chart (Arbeitszeit in Stunden)
    $formattedEntries = array_map(function($entry) {
        $workMinutes = intval($entry['total_minutes']) - intval($entry['pause_minutes']);
        return [
            'date' => $entry['date'],
            'duration' => round($workMinutes / 60, 2)
        ];
    }, $entries);

    sendSuccess($formattedEntries);
}

/**
 * Statistiken abrufen (Woche, Monat, Jahr)
 */
function handleGetStats() {
    try {
        $session = validateSession();
        $pdo = getDBConnection();
        $period = $_GET['period'] ?? 'week'; // week, month, year

        $dateCondition = '';
        $dateConditionWithAlias = '';
        switch ($period) {
            case 'week':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                $dateConditionWithAlias = "AND te.start_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
                $dateConditionWithAlias = "AND te.start_time >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
                break;
            case 'year':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
                $dateConditionWithAlias = "AND te.start_time >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
                break;
            default:
                sendError('Ungültiger Zeitraum: ' . $period, 400, [
                    'allowed_periods' => ['week', 'month', 'year'],
                    'received' => $period
                ]);
        }

        // Gesamtstatistiken mit Pausenzeit
        $stmt = $pdo->prepare("
            SELECT
                COUNT(*) as total_entries,
                SUM(duration_minutes) as total_minutes,
                SUM(CASE WHEN location_type = 'office' THEN duration_minutes ELSE 0 END) as office_minutes,
                SUM(CASE WHEN location_type = 'homeoffice' THEN duration_minutes ELSE 0 END) as homeoffice_minutes
            FROM time_entries
            WHERE user_id = ? AND is_running = 0 $dateCondition
        ");
        $stmt->execute([$session['user_id']]);
        $stats = $stmt->fetch();
        // Pausenzeit gesamt
        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(b.duration_minutes), 0) as total_pause_minutes
            FROM breaks b
            INNER JOIN time_entries te ON b.time_entry_id = te.id
            WHERE te.user_id = ? AND te.is_running = 0 $dateConditionWithAlias
        ");
        $stmt->execute([$session['user_id']]);
        $pauseStats = $stmt->fetch();
        $totalPauseMinutes = intval($pauseStats['total_pause_minutes'] ?? 0);

        // Einträge nach Tag gruppiert, inklusive Pausen
        $stmt = $pdo->prepare("
            SELECT
                DATE(te.start_time) as date,
                COUNT(DISTINCT te.id) as entries,
                SUM(te.duration_minutes) as total_minutes,
                SUM(CASE WHEN te.location_type = 'office' THEN te.duration_minutes ELSE 0 END) as office_minutes,
                SUM(CASE WHEN te.location_type = 'homeoffice' THEN te.duration_minutes ELSE 0 END) as homeoffice_minutes,
                COALESCE(SUM(b.duration_minutes), 0) as total_daily_pause_minutes
            FROM time_entries te
            LEFT JOIN breaks b ON te.id = b.time_entry_id
            WHERE te.user_id = ? AND te.is_running = 0 $dateConditionWithAlias
            GROUP BY DATE(te.start_time)
            ORDER BY date DESC
        ");
        $stmt->execute([$session['user_id']]);
        $dailyStats = $stmt->fetchAll();
        
        // Pausenzeit pro Tag ist jetzt direkt in $dailyStats enthalten
        // Die $dailyPauses-Array-Initialisierung und die Schleife zum Füllen sind nicht mehr nötig.

        // Formatierung
        $totalMinutes = intval($stats['total_minutes'] ?? 0);
        $totalWorkMinutes = $totalMinutes - $totalPauseMinutes;

        sendSuccess([
            'period' => $period,
            'summary' => [
                'total_entries' => intval($stats['total_entries']),
                'total_hours' => floor($totalWorkMinutes / 60) . 'h ' . ($totalWorkMinutes % 60) . 'm',
                'total_decimal_hours' => round($totalWorkMinutes / 60, 2),
                'office_hours' => floor(intval($stats['office_minutes']) / 60) . 'h ' . (intval($stats['office_minutes']) % 60) . 'm',
                'homeoffice_hours' => floor(intval($stats['homeoffice_minutes']) / 60) . 'h ' . (intval($stats['homeoffice_minutes']) % 60) . 'm'
            ],
            'daily' => array_map(function($day) {
                $minutes = intval($day['total_minutes']);
                $pauseMinutes = intval($day['total_daily_pause_minutes']);
                $workMinutes = $minutes - $pauseMinutes;
                return [
                    'date' => $day['date'],
                    'entries' => intval($day['entries']),
                    'total_hours' => floor($workMinutes / 60) . 'h ' . ($workMinutes % 60) . 'm',
                    'total_decimal_hours' => round($workMinutes / 60, 2),
                    'office_minutes' => intval($day['office_minutes']),
                    'homeoffice_minutes' => intval($day['homeoffice_minutes'])
                ];
            }, $dailyStats)
        ]);
    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Laden der Statistiken', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode(),
            'period' => $period,
            'sql_state' => $e->errorInfo[0] ?? null
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Laden der Statistiken', 500, [
            'error_message' => $e->getMessage(),
            'error_type' => get_class($e),
            'period' => $period
        ]);
    }
}

/**
 * Daten exportieren (CSV oder HTML)
 */
function handleExport() {
    try {
        $session = validateSession();
        $format = $_GET['format'] ?? 'csv';
        $period = $_GET['period'] ?? 'month';

        if (!in_array($format, ['csv', 'pdf'])) {
            sendError('Ungültiges Export-Format', 400, [
                'allowed_formats' => ['csv', 'pdf'],
                'received' => $format
            ]);
        }

        if (!in_array($period, ['week', 'month', 'year'])) {
            sendError('Ungültiger Zeitraum', 400, [
                'allowed_periods' => ['week', 'month', 'year'],
                'received' => $period
            ]);
        }

        $pdo = getDBConnection();

        $dateCondition = '';
        switch ($period) {
            case 'week':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
                break;
            case 'month':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 1 MONTH)";
                break;
            case 'year':
                $dateCondition = "AND start_time >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
                break;
        }

        $stmt = $pdo->prepare("
            SELECT * FROM time_entries
            WHERE user_id = ? AND is_running = 0 $dateCondition
            ORDER BY start_time DESC
        ");
        $stmt->execute([$session['user_id']]);
        $entries = $stmt->fetchAll();

        // Alle Pausen für die abgerufenen Einträge in einer Abfrage laden
        $entryIds = array_column($entries, 'id');
        $allBreaks = [];

        if (!empty($entryIds)) {
            $placeholders = implode(',', array_fill(0, count($entryIds), '?'));
            $stmtBreaks = $pdo->prepare("
                SELECT time_entry_id, id, start_time, end_time, duration_minutes, break_type, notes
                FROM breaks
                WHERE time_entry_id IN ($placeholders)
                ORDER BY time_entry_id, start_time
            ");
            $stmtBreaks->execute($entryIds);
            while ($break = $stmtBreaks->fetch()) {
                $allBreaks[$break['time_entry_id']][] = $break;
            }
        }

        if (empty($entries)) {
            sendError('Keine Daten zum Exportieren gefunden', 404, [
                'period' => $period,
                'user_id' => $session['user_id']
            ]);
        }

        if ($format === 'csv') {
            exportCSV($entries, $allBreaks);
        } else if ($format === 'pdf') {
            exportPDF($entries, $session, $period, $allBreaks);
        }
    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Export', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode(),
            'format' => $format ?? 'unknown',
            'period' => $period ?? 'unknown',
            'sql_state' => $e->errorInfo[0] ?? null
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Export', 500, [
            'error_message' => $e->getMessage(),
            'error_type' => get_class($e),
            'format' => $format ?? 'unknown',
            'period' => $period ?? 'unknown'
        ]);
    }
}

/**
 * Zeiteintrag löschen (ALT - ohne Passwort, deprecated)
 */
function handleDelete() {
    if ($_SERVER['REQUEST_METHOD'] !== 'DELETE' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur DELETE oder POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $entryId = $_GET['id'] ?? null;

    if (!$entryId) {
        sendError('Keine Eintrags-ID angegeben');
    }

    $pdo = getDBConnection();

    // Prüfen ob Eintrag dem Benutzer gehört
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
    $stmt->execute([$entryId, $session['user_id']]);
    $entry = $stmt->fetch();

    if (!$entry) {
        sendError('Eintrag nicht gefunden', 404);
    }

    // Eintrag löschen
    $stmt = $pdo->prepare("DELETE FROM time_entries WHERE id = ?");
    $stmt->execute([$entryId]);

    sendSuccess([], 'Eintrag gelöscht');
}

/**
 * Zeiteintrag löschen mit Passwort-Bestätigung
 */
function handleDeleteWithPassword() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $entryId = $data['entry_id'] ?? null;
    $password = $data['password'] ?? '';

    if (!$entryId) {
        sendError('Keine Eintrags-ID angegeben');
    }

    if (empty($password)) {
        sendError('Passwort ist erforderlich');
    }

    $pdo = getDBConnection();

    // Passwort des Benutzers prüfen
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$session['user_id']]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        sendError('Falsches Passwort', 403);
    }

    // Prüfen ob Eintrag dem Benutzer gehört
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
    $stmt->execute([$entryId, $session['user_id']]);
    $entry = $stmt->fetch();

    if (!$entry) {
        sendError('Eintrag nicht gefunden', 404);
    }

    // Eintrag löschen (Pausen werden durch CASCADE auch gelöscht)
    $stmt = $pdo->prepare("DELETE FROM time_entries WHERE id = ?");
    $stmt->execute([$entryId]);

    sendSuccess([], 'Eintrag erfolgreich gelöscht');
}
/**
 * Pause löschen
 */
function handleDeleteBreak() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $breakId = $data['break_id'] ?? null;

    if (!$breakId) {
        sendError('Keine Pausen-ID angegeben');
    }

    $pdo = getDBConnection();

    // Prüfen ob Pause dem Benutzer gehört
    $stmt = $pdo->prepare("SELECT * FROM breaks WHERE id = ? AND user_id = ?");
    $stmt->execute([$breakId, $session['user_id']]);
    $break = $stmt->fetch();

    if (!$break) {
        sendError('Pause nicht gefunden', 404);
    }

    // Pause löschen
    $stmt = $pdo->prepare("DELETE FROM breaks WHERE id = ?");
    $stmt->execute([$breakId]);

    sendSuccess([], 'Pause gelöscht');
}

/**
 * Pausen für einen Zeiteintrag abrufen
 */
function handleGetBreaks() {
    $session = validateSession();
    $entryId = $_GET['entry_id'] ?? null;

    if (!$entryId) {
        sendError('Keine Eintrags-ID angegeben');
    }

    $pdo = getDBConnection();

    // Prüfen ob Eintrag dem Benutzer gehört
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
    $stmt->execute([$entryId, $session['user_id']]);
    $entry = $stmt->fetch();

    if (!$entry) {
        sendError('Eintrag nicht gefunden', 404);
    }

    // Pausen abrufen
    $stmt = $pdo->prepare("
        SELECT id, start_time, end_time, duration_minutes, break_type, notes
        FROM breaks
        WHERE time_entry_id = ?
        ORDER BY start_time ASC
    ");
    $stmt->execute([$entryId]);
    $breaks = $stmt->fetchAll();

    sendSuccess(['breaks' => $breaks]);
}

/**
 * Zeiteintrag formatieren
 */
function formatTimeEntry($entry, $allBreaks = []) {
    if (!$entry) return null;

    $breaksMinutes = 0;
    if (!empty($allBreaks) && isset($allBreaks[$entry['id']])) {
        // Pausenzeit aus vorgeladenen Daten verwenden
        foreach ($allBreaks[$entry['id']] as $break) {
            $breaksMinutes += intval($break['duration_minutes']);
        }
    } else {
        // Gesamte Pausenzeit aus breaks-Tabelle laden (Fallback)
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(duration_minutes), 0) as total_break_minutes
            FROM breaks
            WHERE time_entry_id = ?
        ");
        $stmt->execute([$entry['id']]);
        $breakData = $stmt->fetch();
        $breaksMinutes = intval($breakData['total_break_minutes'] ?? 0);
    }

    // Manuelle Pausen aus time_entries (z.B. laufende Pause)
    $manualPauseMinutes = intval($entry['total_pause_minutes'] ?? 0);

    $formatted = [
        'id' => $entry['id'],
        'start_time' => $entry['start_time'],
        'end_time' => $entry['end_time'],
        'location_type' => $entry['location_type'],
        'notes' => $entry['notes'],
        'is_running' => (bool)$entry['is_running'],
        'is_paused' => (bool)($entry['is_paused'] ?? false),
        'total_pause_minutes' => $manualPauseMinutes
    ];

    if ($entry['is_running']) {
        // Aktuelle Dauer berechnen
        $start = new DateTime($entry['start_time']);
        $now = new DateTime();
        $interval = $start->diff($now);
        $minutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;

        // Pausenzeit: Manuelle Pausen + Breaks aus DB
        $pauseMinutes = $manualPauseMinutes + $breaksMinutes;

        // Wenn aktuell pausiert, aktuelle Pausendauer addieren
        if ($entry['is_paused'] && $entry['pause_start_time']) {
            $pauseStart = new DateTime($entry['pause_start_time']);
            $pauseNow = new DateTime();
            $pauseInterval = $pauseStart->diff($pauseNow);
            $currentPause = ($pauseInterval->days * 24 * 60) + ($pauseInterval->h * 60) + $pauseInterval->i;
            $pauseMinutes += $currentPause;
            $formatted['current_pause_minutes'] = $currentPause;
        }

        $formatted['pause_minutes'] = $pauseMinutes;
        // Netto-Arbeitszeit = Gesamt - Pausen
        $workMinutes = $minutes - $pauseMinutes;
    } else {
        $minutes = intval($entry['duration_minutes'] ?? 0);
        // Gesamte Pausenzeit = Manuelle Pausen + Breaks aus DB
        $pauseMinutes = $manualPauseMinutes + $breaksMinutes;
        $workMinutes = $minutes - $pauseMinutes;
        $formatted['pause_minutes'] = $pauseMinutes;
    }

    $formatted['duration_minutes'] = $minutes;
    $formatted['work_minutes'] = $workMinutes;
    $formatted['duration_display'] = floor($minutes / 60) . 'h ' . ($minutes % 60) . 'm';
    $formatted['work_display'] = floor($workMinutes / 60) . 'h ' . ($workMinutes % 60) . 'm';
    $formatted['duration_decimal'] = round($minutes / 60, 2);
    $formatted['work_decimal'] = round($workMinutes / 60, 2);

    return $formatted;
}

/**
 * CSV Export
 */
function exportCSV($entries, $allBreaks) {
    try {
        // Headers setzen
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="zeiterfassung_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: max-age=0');
        header('Pragma: public');

        $output = fopen('php://output', 'w');

        if ($output === false) {
            error_log('CSV Export: Konnte php://output nicht öffnen');
            sendError('CSV Export fehlgeschlagen: Konnte Ausgabe-Stream nicht öffnen', 500, [
                'error_type' => 'stream_error'
            ]);
        }

        // BOM für Excel UTF-8
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

        // Header
        fputcsv($output, ['Datum', 'Start', 'Ende', 'Dauer (Std:Min)', 'Pause (Min)', 'Arbeit (Std:Min)', 'Arbeit (Dezimal)', 'Standort', 'Notizen'], ';');

        // Daten
        foreach ($entries as $entry) {
            try {
                $formatted = formatTimeEntry($entry, $allBreaks);
                fputcsv($output, [
                    date('d.m.Y', strtotime($entry['start_time'])),
                    date('H:i', strtotime($entry['start_time'])),
                    $entry['end_time'] ? date('H:i', strtotime($entry['end_time'])) : '-',
                    $formatted['duration_display'],
                    $formatted['pause_minutes'] . ' Min',
                    $formatted['work_display'],
                    $formatted['work_decimal'] . 'h',
                    $entry['location_type'] === 'office' ? 'Büro' : 'Homeoffice',
                    $entry['notes']
                ], ';');
            } catch (Exception $e) {
                error_log('CSV Export: Fehler beim Formatieren von Eintrag ID ' . $entry['id'] . ': ' . $e->getMessage());
                // Fahre mit nächstem Eintrag fort
                continue;
            }
        }

        fclose($output);
        exit();
    } catch (Exception $e) {
        error_log('CSV Export: Allgemeiner Fehler: ' . $e->getMessage());
        sendError('CSV Export fehlgeschlagen', 500, [
            'error_message' => $e->getMessage(),
            'error_type' => get_class($e)
        ]);
    }
}

/**
 * Zeiteintrag manuell bearbeiten
 */
function handleUpdate() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $entryId = $data['entry_id'] ?? null;
    $startTime = $data['start_time'] ?? null;
    $endTime = $data['end_time'] ?? null;
    $notes = trim($data['notes'] ?? '');

    if (!$entryId) {
        sendError('Keine Eintrags-ID angegeben');
    }

    if (!$startTime || !$endTime) {
        sendError('Start- und Endzeit sind erforderlich');
    }

    $pdo = getDBConnection();

    // Prüfen ob Eintrag dem Benutzer gehört
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ? AND user_id = ?");
    $stmt->execute([$entryId, $session['user_id']]);
    $entry = $stmt->fetch();

    if (!$entry) {
        sendError('Eintrag nicht gefunden', 404);
    }

    // Prüfen ob Eintrag läuft
    if ($entry['is_running']) {
        sendError('Laufende Einträge können nicht bearbeitet werden. Bitte zuerst stoppen.', 400);
    }

    // Zeiten validieren
    try {
        $start = new DateTime($startTime);
        $end = new DateTime($endTime);

        if ($end <= $start) {
            sendError('Endzeit muss nach Startzeit liegen');
        }

        // Dauer neu berechnen
        $interval = $start->diff($end);
        $durationMinutes = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;

        // Eintrag aktualisieren
        $stmt = $pdo->prepare("
            UPDATE time_entries
            SET start_time = ?,
                end_time = ?,
                duration_minutes = ?,
                notes = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $start->format('Y-m-d H:i:s'),
            $end->format('Y-m-d H:i:s'),
            $durationMinutes,
            $notes,
            $entryId
        ]);

        // Pausen aktualisieren (falls im Request enthalten)
        if (isset($data['breaks']) && is_array($data['breaks'])) {
            // Alle manuellen Pausen löschen
            $stmt = $pdo->prepare("DELETE FROM breaks WHERE time_entry_id = ? AND break_type = 'manual'");
            $stmt->execute([$entryId]);

            // Neue manuelle Pausen einfügen
            foreach ($data['breaks'] as $breakData) {
                if (isset($breakData['isNew']) && $breakData['isNew']) {
                    // Neue Pause
                    $breakStart = new DateTime($breakData['start_time']);
                    $breakEnd = new DateTime($breakData['end_time']);

                    $stmt = $pdo->prepare("
                        INSERT INTO breaks (time_entry_id, user_id, start_time, end_time, duration_minutes, break_type, notes)
                        VALUES (?, ?, ?, ?, ?, 'manual', ?)
                    ");
                    $stmt->execute([
                        $entryId,
                        $session['user_id'],
                        $breakStart->format('Y-m-d H:i:s'),
                        $breakEnd->format('Y-m-d H:i:s'),
                        $breakData['duration_minutes'],
                        $breakData['notes']
                    ]);
                }
            }
        }

        // Aktualisierte Pausen: Alte automatische Pausen löschen und neu berechnen
        $stmt = $pdo->prepare("DELETE FROM breaks WHERE time_entry_id = ? AND break_type IN ('auto_30min', 'auto_45min')");
        $stmt->execute([$entryId]);

        // Neue automatische Pausen erstellen (berücksichtigt manuelle Pausen)
        $breaks = calculateAutomaticBreaks($pdo, $entryId, $durationMinutes);
        foreach ($breaks as $break) {
            createAutomaticBreak($pdo, $entryId, $session['user_id'], $start, $break);
        }

        // Aktualisierten Eintrag abrufen
        $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
        $stmt->execute([$entryId]);
        $updatedEntry = $stmt->fetch();

        sendSuccess(formatTimeEntry($updatedEntry), 'Eintrag erfolgreich aktualisiert');

    } catch (Exception $e) {
        sendError('Ungültiges Zeitformat: ' . $e->getMessage());
    }
}

/**
 * Timer pausieren
 */
function handlePause() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $pdo = getDBConnection();

    // Laufenden Timer finden
    $stmt = $pdo->prepare("
        SELECT * FROM time_entries
        WHERE user_id = ? AND is_running = 1
    ");
    $stmt->execute([$session['user_id']]);
    $runningEntry = $stmt->fetch();

    if (!$runningEntry) {
        sendError('Kein laufender Timer gefunden');
    }

    if ($runningEntry['is_paused']) {
        sendError('Timer ist bereits pausiert');
    }

    // Timer pausieren
    $stmt = $pdo->prepare("
        UPDATE time_entries
        SET is_paused = 1,
            pause_start_time = NOW()
        WHERE id = ?
    ");
    $stmt->execute([$runningEntry['id']]);

    // Aktualisierten Eintrag abrufen
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
    $stmt->execute([$runningEntry['id']]);
    $entry = $stmt->fetch();

    sendSuccess(formatTimeEntry($entry), 'Timer pausiert');
}

/**
 * Timer fortsetzen (Resume)
 */
function handleResume() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $pdo = getDBConnection();

    // Laufenden Timer finden
    $stmt = $pdo->prepare("
        SELECT * FROM time_entries
        WHERE user_id = ? AND is_running = 1
    ");
    $stmt->execute([$session['user_id']]);
    $runningEntry = $stmt->fetch();

    if (!$runningEntry) {
        sendError('Kein laufender Timer gefunden');
    }

    if (!$runningEntry['is_paused']) {
        sendError('Timer ist nicht pausiert');
    }

    // Pausendauer berechnen
    $pauseStart = new DateTime($runningEntry['pause_start_time']);
    $pauseEnd = new DateTime();
    $pauseInterval = $pauseStart->diff($pauseEnd);
    $pauseMinutes = ($pauseInterval->days * 24 * 60) + ($pauseInterval->h * 60) + ($pauseInterval->i);

    // Manuelle Pause in breaks-Tabelle speichern
    try {
        $stmt = $pdo->prepare("
            INSERT INTO breaks (time_entry_id, user_id, start_time, end_time, duration_minutes, break_type, notes)
            VALUES (?, ?, ?, ?, ?, 'manual', 'Manuelle Pause')
        ");
        $stmt->execute([
            $runningEntry['id'],
            $session['user_id'],
            $pauseStart->format('Y-m-d H:i:s'),
            $pauseEnd->format('Y-m-d H:i:s'),
            $pauseMinutes
        ]);
    } catch (PDOException $e) {
        // Fehler beim Speichern der Pause, aber trotzdem fortfahren
        error_log('Fehler beim Speichern der manuellen Pause: ' . $e->getMessage());
    }

    // Timer fortsetzen und Pausenzeit addieren
    $stmt = $pdo->prepare("
        UPDATE time_entries
        SET is_paused = 0,
            pause_start_time = NULL,
            total_pause_minutes = total_pause_minutes + ?
        WHERE id = ?
    ");
    $stmt->execute([$pauseMinutes, $runningEntry['id']]);

    // Aktualisierten Eintrag abrufen
    $stmt = $pdo->prepare("SELECT * FROM time_entries WHERE id = ?");
    $stmt->execute([$runningEntry['id']]);
    $entry = $stmt->fetch();

    $response = formatTimeEntry($entry);
    $response['pause_duration'] = $pauseMinutes;

    sendSuccess($response, 'Timer fortgesetzt');
}

/**
 * PDF Export mit FPDF
 */
function exportPDF($entries, $session, $period, $allBreaks) {
    try {
        // Prüfe ob FPDF-Bibliothek vorhanden ist
        $fpdfPath = __DIR__ . '/../lib/fpdf186/fpdf.php';
        if (!file_exists($fpdfPath)) {
            error_log('PDF Export: FPDF-Bibliothek nicht gefunden unter: ' . $fpdfPath);
            sendError('PDF Export fehlgeschlagen: FPDF-Bibliothek nicht gefunden', 500, [
                'error_type' => 'library_missing',
                'expected_path' => $fpdfPath
            ]);
        }

        require_once $fpdfPath;

        // Zeitraum-Beschreibung
        $periodText = '';
        switch ($period) {
            case 'week':
                $periodText = 'Letzte 7 Tage';
                break;
            case 'month':
                $periodText = 'Letzter Monat';
                break;
            case 'year':
                $periodText = 'Letztes Jahr';
                break;
            default:
                $periodText = 'Alle Einträge';
        }

        // Gesamtzeiten berechnen
        $totalMinutes = 0;
        $totalWorkMinutes = 0;
        $totalPauseMinutes = 0;
        foreach ($entries as $entry) {
            try {
                $formatted = formatTimeEntry($entry, $allBreaks);
                $totalMinutes += intval($formatted['duration_minutes'] ?? 0);
                $totalWorkMinutes += intval($formatted['work_minutes'] ?? 0);
                $totalPauseMinutes += intval($formatted['pause_minutes'] ?? 0);
            } catch (Exception $e) {
                error_log('PDF Export: Fehler beim Formatieren von Eintrag ID ' . $entry['id'] . ': ' . $e->getMessage());
                // Fahre mit nächstem Eintrag fort
                continue;
            }
        }

        $pdf = new FPDF();
        $pdf->AddPage();
        $pdf->SetFont('Arial', 'B', 16);

        // Kopfzeile
        $pdf->Cell(0, 10, utf8_decode('Zeiterfassung - Export'), 0, 1, 'L');
        $pdf->SetFont('Arial', '', 11);
        $pdf->Cell(0, 6, utf8_decode('Mitarbeiter: ' . $session['full_name']), 0, 1);
        $pdf->Cell(0, 6, utf8_decode('Zeitraum: ' . $periodText), 0, 1);
        $pdf->Cell(0, 6, 'Exportiert am: ' . date('d.m.Y H:i') . ' Uhr', 0, 1);
        $pdf->Ln(5);

        // Zusammenfassung
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, 'Zusammenfassung', 0, 1);
        $pdf->SetFont('Arial', '', 10);
        $pdf->Cell(0, 5, utf8_decode('Anzahl Einträge: ' . count($entries)), 0, 1);
        $pdf->Cell(0, 5, 'Gesamtzeit: ' . floor($totalMinutes / 60) . 'h ' . ($totalMinutes % 60) . 'm (' . round($totalMinutes / 60, 2) . 'h)', 0, 1);
        $pdf->Cell(0, 5, 'Pausenzeit: ' . floor($totalPauseMinutes / 60) . 'h ' . ($totalPauseMinutes % 60) . 'm (' . round($totalPauseMinutes / 60, 2) . 'h)', 0, 1);
        $pdf->Cell(0, 5, 'Arbeitszeit: ' . floor($totalWorkMinutes / 60) . 'h ' . ($totalWorkMinutes % 60) . 'm (' . round($totalWorkMinutes / 60, 2) . 'h)', 0, 1);
        $pdf->Ln(8);

        // Detailliste
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 8, 'Detailliste', 0, 1);
        $pdf->Ln(2);

        // Spaltenbreiten
        $w = [42, 22, 22, 45, 25, 35];

        // Tabellenkopf
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell($w[0], 7, 'Datum', 1, 0, 'L', true);
        $pdf->Cell($w[1], 7, 'Start', 1, 0, 'C', true);
        $pdf->Cell($w[2], 7, 'Ende', 1, 0, 'C', true);
        $pdf->Cell($w[3], 7, 'Arbeitszeit', 1, 0, 'L', true);
        $pdf->Cell($w[4], 7, 'Dezimal', 1, 0, 'C', true);
        $pdf->Cell($w[5], 7, 'Ort', 1, 1, 'L', true);

        // Tabelleninhalt
        $pdf->SetFont('Arial', '', 9);
        foreach ($entries as $entry) {
            try {
                $formatted = formatTimeEntry($entry, $allBreaks);
                $pauseText = $formatted['pause_minutes'] > 0 ? ' (-' . $formatted['pause_minutes'] . 'min)' : '';

                $pdf->Cell($w[0], 6, date('d.m.Y', strtotime($entry['start_time'])), 1, 0, 'L');
                $pdf->Cell($w[1], 6, date('H:i', strtotime($entry['start_time'])), 1, 0, 'C');
                $pdf->Cell($w[2], 6, ($entry['end_time'] ? date('H:i', strtotime($entry['end_time'])) : '-'), 1, 0, 'C');
                $pdf->Cell($w[3], 6, $formatted['work_display'] . $pauseText, 1, 0, 'L');
                $pdf->Cell($w[4], 6, $formatted['work_decimal'] . 'h', 1, 0, 'C');
                $pdf->Cell($w[5], 6, utf8_decode($entry['location_type'] === 'office' ? 'Büro' : 'Homeoffice'), 1, 1, 'L');
            } catch (Exception $e) {
                error_log('PDF Export: Fehler beim Rendern von Eintrag ID ' . $entry['id'] . ': ' . $e->getMessage());
                // Fahre mit nächstem Eintrag fort
                continue;
            }
        }

        $pdf->Output('D', 'zeiterfassung_' . date('Y-m-d') . '.pdf');
        exit();
    } catch (Exception $e) {
        error_log('PDF Export: Rendering-Fehler: ' . $e->getMessage());
        sendError('PDF Export fehlgeschlagen beim Rendern', 500, [
            'error_message' => $e->getMessage(),
            'error_type' => get_class($e),
            'stack_trace' => $e->getTraceAsString()
        ]);
    }
}
