<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
/**
 * Urlaubsverwaltungs-API
 * Endpoints: /api/vacation.php?action=get_entitlement|request_absence|list_absences|update_absence|delete_absence|get_holidays
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_entitlement':
        handleGetEntitlement();
        break;
    case 'request_absence':
        handleRequestAbsence();
        break;
    case 'list_absences':
        handleListAbsences();
        break;
    case 'update_absence':
        handleUpdateAbsence();
        break;
    case 'delete_absence':
        handleDeleteAbsence();
        break;
    case 'get_holidays':
        handleGetHolidays();
        break;
    case 'update_entitlement':
        handleUpdateEntitlement();
        break;
    case 'get_overtime_balance':
        handleGetOvertimeBalance();
        break;
    case 'set_overtime_balance':
        handleSetOvertimeBalance();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Überstundenguthaben abrufen oder initialisieren (kumulativ)
 */
function getOvertimeBalance($pdo, $userId) {
    $stmt = $pdo->prepare("
        SELECT id, balance_minutes
        FROM overtime_balance
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $balance = $stmt->fetch();

    if (!$balance) {
        // Falls noch kein Eintrag existiert, erstelle einen.
        // Dieser wird beim ersten Lauf vom Migrationsskript befüllt.
        $stmt = $pdo->prepare("
            INSERT INTO overtime_balance (user_id, balance_minutes)
            VALUES (?, 0)
        ");
        $stmt->execute([$userId]);

        // Erneut abrufen
        $stmt = $pdo->prepare("
            SELECT id, balance_minutes
            FROM overtime_balance
            WHERE user_id = ?
        ");
        $stmt->execute([$userId]);
        $balance = $stmt->fetch();
    }
    return $balance;
}

/**
 * Überstundenguthaben abrufen (API Handler)
 */
function handleGetOvertimeBalance() {
    $session = validateSession();
    $pdo = getDBConnection();
    $balance = getOvertimeBalance($pdo, $session['user_id']);
    sendSuccess($balance);
}

/**
 * Berechnet die dynamischen Überstunden (ohne Offset) für einen Benutzer
 */
function calculateDynamicOvertime($pdo, $userId) {
    // Benutzereinstellungen laden
    $stmt = $pdo->prepare("SELECT target_hours_per_day FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $settings = $stmt->fetch();
    $targetHoursPerDay = floatval($settings['target_hours_per_day'] ?? 8.0);
    $targetMinutesPerDay = $targetHoursPerDay * 60;

    // Gesamt-Arbeitsminuten und Wochentage berechnen
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(te.duration_minutes), 0) as total_minutes,
            COUNT(DISTINCT CASE WHEN DAYOFWEEK(te.start_time) BETWEEN 2 AND 6 THEN DATE(te.start_time) END) as weekdays
        FROM time_entries te
        WHERE te.user_id = ? AND te.is_running = 0
    ");
    $stmt->execute([$userId]);
    $totals = $stmt->fetch();

    // Gesamt-Pausenminuten berechnen
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ?
    ");
    $stmt->execute([$userId]);
    $totalPauseMinutes = intval($stmt->fetchColumn());

    // Genehmigte Überstundenabbau-Tage berechnen
    $stmt = $pdo->prepare("
        SELECT start_date, end_date
        FROM absences
        WHERE user_id = ? AND type = 'overtime_reduction' AND status = 'approved'
    ");
    $stmt->execute([$userId]);
    $reductions = $stmt->fetchAll();

    $overtimeReductionDays = 0;
    foreach ($reductions as $reduction) {
        $current = new DateTime($reduction['start_date']);
        $end = new DateTime($reduction['end_date']);
        while ($current <= $end) {
            $dayOfWeek = $current->format('N');
            if ($dayOfWeek <= 5) {
                $overtimeReductionDays++;
            }
            $current->modify('+1 day');
        }
    }
    $overtimeReductionMinutes = $overtimeReductionDays * $targetMinutesPerDay;

    $totalWorkMinutes = intval($totals['total_minutes']) - $totalPauseMinutes;
    $totalTargetMinutes = intval($totals['weekdays']) * $targetMinutesPerDay;
    $dynamicOvertimeMinutes = $totalWorkMinutes - $totalTargetMinutes - $overtimeReductionMinutes;

    return $dynamicOvertimeMinutes;
}

/**
 * Überstundenguthaben manuell setzen (API Handler)
 */
function handleSetOvertimeBalance() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();

    $hours = floatval($data['hours'] ?? 0);
    $minutes = intval($data['minutes'] ?? 0);

    // Berechne Gesamtminuten (mit Vorzeichen)
    $totalMinutes = ($hours * 60) + ($hours >= 0 ? $minutes : -$minutes);

    // Validierung: nicht unter -20h
    if ($totalMinutes < -1200) {
        sendError('Überstundenguthaben darf nicht unter -20h liegen');
    }

    // Stelle sicher, dass ein Balance-Eintrag existiert
    getOvertimeBalance($pdo, $session['user_id']);

    // Berechne den Offset (Differenz zwischen manuellem Wert und dynamischer Berechnung)
    $dynamicOvertime = calculateDynamicOvertime($pdo, $session['user_id']);
    $offset = $totalMinutes - $dynamicOvertime;

    // Aktualisiere den Wert und den Offset
    $stmt = $pdo->prepare("
        UPDATE overtime_balance
        SET balance_minutes = ?, initial_offset_minutes = ?
        WHERE user_id = ?
    ");
    $stmt->execute([$totalMinutes, $offset, $session['user_id']]);

    $formattedHours = floor(abs($totalMinutes) / 60);
    $formattedMins = abs($totalMinutes) % 60;
    $sign = $totalMinutes < 0 ? '-' : '';

    sendSuccess(
        ['balance_minutes' => $totalMinutes, 'offset_minutes' => $offset],
        'Überstundenguthaben auf ' . $sign . $formattedHours . 'h ' . $formattedMins . 'm gesetzt'
    );
}

/**
 * Urlaubsanspruch abrufen
 */
function handleGetEntitlement() {
    $session = validateSession();
    $pdo = getDBConnection();

    $year = intval($_GET['year'] ?? date('Y'));

    $stmt = $pdo->prepare("
        SELECT id, year, total_days, used_days, remaining_days, created_at, updated_at
        FROM vacation_entitlement
        WHERE user_id = ? AND year = ?
    ");
    $stmt->execute([$session['user_id'], $year]);
    $entitlement = $stmt->fetch();

    if (!$entitlement) {
        $insertStmt = $pdo->prepare("
            INSERT INTO vacation_entitlement (user_id, year, total_days, used_days)
            VALUES (?, ?, 30.0, 0.0)
        ");
        $insertStmt->execute([$session['user_id'], $year]);

        // Re-fetch the newly created record
        $stmt->execute([$session['user_id'], $year]);
        $entitlement = $stmt->fetch();
    }

    sendSuccess($entitlement);
}

/**
 * Urlaubsanspruch aktualisieren
 */
function handleUpdateEntitlement() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();

    $year = intval($data['year'] ?? date('Y'));
    $totalDays = floatval($data['total_days'] ?? 30.0);

    if ($totalDays < 0 || $totalDays > 365) {
        sendError('Ungültige Urlaubstage (0-365)');
    }

    $stmt = $pdo->prepare("
        UPDATE vacation_entitlement
        SET total_days = ?
        WHERE user_id = ? AND year = ?
    ");
    $stmt->execute([$totalDays, $session['user_id'], $year]);

    sendSuccess(['total_days' => $totalDays, 'year' => $year], 'Urlaubsanspruch aktualisiert');
}

/**
 * Abwesenheitsantrag erstellen
 */
function handleRequestAbsence() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();

    $type = $data['type'] ?? 'vacation';
    $startDate = $data['start_date'] ?? '';
    $endDate = $data['end_date'] ?? '';
    $reason = $data['reason'] ?? '';
    $notes = $data['notes'] ?? '';

    if (!in_array($type, ['vacation', 'sick', 'other', 'overtime_reduction'])) {
        sendError('Ungültiger Abwesenheitstyp');
    }

    if (empty($startDate) || empty($endDate)) {
        sendError('Start- und Enddatum erforderlich');
    }

    $start = new DateTime($startDate);
    $end = new DateTime($endDate);

    if ($start > $end) {
        sendError('Startdatum muss vor Enddatum liegen');
    }

    $userState = $session['state'] ?? null;
    $days = calculateWorkdays($start, $end, $userState);
    $absenceStatus = 'approved';

    if ($type === 'vacation') {
        $year = intval($start->format('Y'));
        $stmt = $pdo->prepare("SELECT remaining_days FROM vacation_entitlement WHERE user_id = ? AND year = ?");
        $stmt->execute([$session['user_id'], $year]);
        $entitlement = $stmt->fetch();

        if (!$entitlement) {
            sendError('Kein Urlaubsanspruch für dieses Jahr gefunden');
        }
        if ($entitlement['remaining_days'] < $days) {
            sendError('Nicht genug Resturlaub verfügbar (' . $entitlement['remaining_days'] . ' Tage übrig)');
        }
        $absenceStatus = 'pending'; 
    } elseif ($type === 'overtime_reduction') {
        $overtimeBalance = getOvertimeBalance($pdo, $session['user_id']);
        $requestedMinutes = $days * 480;
        $minAllowedMinutes = -1200; // -20 Stunden Minimum

        $newBalance = $overtimeBalance['balance_minutes'] - $requestedMinutes;
        if ($newBalance < $minAllowedMinutes) {
            $currentHours = floor($overtimeBalance['balance_minutes'] / 60);
            $currentMins = abs($overtimeBalance['balance_minutes'] % 60);
            $sign = $overtimeBalance['balance_minutes'] < 0 ? '-' : '';
            sendError('Überstundenguthaben darf nicht unter -20h fallen (aktuell: ' . $sign . abs($currentHours) . 'h ' . $currentMins . 'm)');
        }
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM absences WHERE user_id = ? AND status != 'rejected' AND ((start_date <= ? AND end_date >= ?) OR (start_date <= ? AND end_date >= ?) OR (start_date >= ? AND end_date <= ?))");
    $stmt->execute([$session['user_id'], $startDate, $startDate, $endDate, $endDate, $startDate, $endDate]);
    if ($stmt->fetchColumn() > 0) {
        sendError('Überschneidung mit einem bestehenden Antrag');
    }

    $stmt = $pdo->prepare("INSERT INTO absences (user_id, type, start_date, end_date, days, status, reason, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$session['user_id'], $type, $startDate, $endDate, $days, $absenceStatus, $reason, $notes]);
    $absenceId = $pdo->lastInsertId();

    if ($type === 'vacation' && $absenceStatus === 'approved') {
        $year = intval($start->format('Y'));
        $stmt = $pdo->prepare("UPDATE vacation_entitlement SET used_days = used_days + ? WHERE user_id = ? AND year = ?");
        $stmt->execute([$days, $session['user_id'], $year]);
    } elseif ($type === 'overtime_reduction' && $absenceStatus === 'approved') {
        $requestedMinutes = $days * 480;
        $stmt = $pdo->prepare("UPDATE overtime_balance SET balance_minutes = balance_minutes - ? WHERE user_id = ?");
        $stmt->execute([$requestedMinutes, $session['user_id']]);
    }

    sendSuccess(['id' => $absenceId, 'days' => $days, 'status' => $absenceStatus], 'Antrag erfolgreich erstellt');
}

/**
 * Abwesenheit aktualisieren (Status ändern)
 */
function handleUpdateAbsence() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Nur POST Methode erlaubt', 405);

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();
    $absenceId = intval($data['id'] ?? 0);
    $status = $data['status'] ?? '';

    if (!in_array($status, ['pending', 'approved', 'rejected'])) sendError('Ungültiger Status');

    $stmt = $pdo->prepare("SELECT user_id, type, days, status as old_status, YEAR(start_date) as year FROM absences WHERE id = ?");
    $stmt->execute([$absenceId]);
    $absence = $stmt->fetch();

    if (!$absence) sendError('Abwesenheit nicht gefunden');
    if ($absence['user_id'] != $session['user_id']) sendError('Keine Berechtigung');

    $stmt = $pdo->prepare("UPDATE absences SET status = ?, approved_by = ?, approved_at = NOW() WHERE id = ?");
    $stmt->execute([$status, $session['user_id'], $absenceId]);

    $oldStatus = $absence['old_status'];
    $minutes = $absence['days'] * 480;

    if ($oldStatus === 'approved' && $status === 'rejected') {
        if ($absence['type'] === 'vacation') {
            $stmt = $pdo->prepare("UPDATE vacation_entitlement SET used_days = used_days - ? WHERE user_id = ? AND year = ?");
            $stmt->execute([$absence['days'], $session['user_id'], $absence['year']]);
        } elseif ($absence['type'] === 'overtime_reduction') {
            $stmt = $pdo->prepare("UPDATE overtime_balance SET balance_minutes = balance_minutes + ? WHERE user_id = ?");
            $stmt->execute([$minutes, $session['user_id']]);
        }
    }

    if ($oldStatus !== 'approved' && $status === 'approved') {
        if ($absence['type'] === 'vacation') {
            $stmt = $pdo->prepare("UPDATE vacation_entitlement SET used_days = used_days + ? WHERE user_id = ? AND year = ?");
            $stmt->execute([$absence['days'], $session['user_id'], $absence['year']]);
        } elseif ($absence['type'] === 'overtime_reduction') {
            $stmt = $pdo->prepare("UPDATE overtime_balance SET balance_minutes = balance_minutes - ? WHERE user_id = ?");
            $stmt->execute([$minutes, $session['user_id']]);
        }
    }

    sendSuccess(['status' => $status], 'Status aktualisiert');
}

/**
 * Abwesenheit löschen
 */
function handleDeleteAbsence() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Nur POST Methode erlaubt', 405);
    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();
    $absenceId = intval($data['id'] ?? 0);

    $stmt = $pdo->prepare("SELECT user_id, type, days, status, YEAR(start_date) as year FROM absences WHERE id = ?");
    $stmt->execute([$absenceId]);
    $absence = $stmt->fetch();

    if (!$absence) sendError('Abwesenheit nicht gefunden');
    if ($absence['user_id'] != $session['user_id']) sendError('Keine Berechtigung');

    if ($absence['status'] === 'approved') {
        if ($absence['type'] === 'vacation') {
            $stmt = $pdo->prepare("UPDATE vacation_entitlement SET used_days = used_days - ? WHERE user_id = ? AND year = ?");
            $stmt->execute([$absence['days'], $session['user_id'], $absence['year']]);
        } elseif ($absence['type'] === 'overtime_reduction') {
            $minutes = $absence['days'] * 480;
            $stmt = $pdo->prepare("UPDATE overtime_balance SET balance_minutes = balance_minutes + ? WHERE user_id = ?");
            $stmt->execute([$minutes, $session['user_id']]);
        }
    }

    $stmt = $pdo->prepare("DELETE FROM absences WHERE id = ?");
    $stmt->execute([$absenceId]);

    sendSuccess(null, 'Abwesenheit gelöscht');
}

/**
 * Feiertage abrufen
 */
function handleGetHolidays() {
    $pdo = getDBConnection();

    $year = intval($_GET['year'] ?? date('Y'));

    $stmt = $pdo->prepare("
        SELECT id, date, name, country_code, region
        FROM public_holidays
        WHERE YEAR(date) = ?
        ORDER BY date ASC
    ");
    $stmt->execute([$year]);
    $holidays = $stmt->fetchAll();

    sendSuccess($holidays);
}

/**
 * Arbeitstage zwischen zwei Daten berechnen (ohne Wochenenden)
 */
function calculateWorkdays($start, $end, $state = null) {
    $days = 0;
    $current = clone $start;

    // Lade Feiertage für den Zeitraum
    $pdo = getDBConnection();
    $holidays = getHolidaysForPeriod($pdo, $start, $end, $state);

    // Erstelle ein Set mit Feiertags-Daten für schnellen Lookup
    $holidayDates = [];
    foreach ($holidays as $holiday) {
        $holidayDates[$holiday['holiday_date']] = true;
    }

    while ($current <= $end) {
        $dayOfWeek = $current->format('N'); // 1 (Montag) bis 7 (Sonntag)
        $dateString = $current->format('Y-m-d');

        // Zähle nur wenn:
        // - Es ein Werktag ist (Mo-Fr)
        // - UND es kein Feiertag ist
        if ($dayOfWeek < 6 && !isset($holidayDates[$dateString])) {
            $days++;
        }
        $current->modify('+1 day');
    }

    return $days;
}

/**
 * Abwesenheiten auflisten
 */
function handleListAbsences() {
    $session = validateSession();
    $pdo = getDBConnection();

    $year = intval($_GET['year'] ?? date('Y'));

    $stmt = $pdo->prepare("
        SELECT id, type, start_date, end_date, days, status, reason, notes, created_at
        FROM absences
        WHERE user_id = ? AND YEAR(start_date) = ?
        ORDER BY start_date DESC
    ");
    $stmt->execute([$session['user_id'], $year]);
    $absences = $stmt->fetchAll();

    sendSuccess($absences);
}

/**
 * Feiertage für einen Zeitraum abrufen
 */
function getHolidaysForPeriod($pdo, $start, $end, $state = null) {
    $query = "
        SELECT holiday_date, name
        FROM holidays
        WHERE holiday_date BETWEEN ? AND ?
    ";
    $params = [$start->format('Y-m-d'), $end->format('Y-m-d')];

    if ($state) {
        $query .= " AND (state = ? OR state IS NULL)";
        $params[] = $state;
    } else {
        $query .= " AND state IS NULL";
    }

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);

    return $stmt->fetchAll();
}
