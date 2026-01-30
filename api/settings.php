<?php
/**
 * Settings & Überstunden API
 * Endpoints: /api/settings.php?action=get_settings|update_settings|overtime_stats
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_settings':
        handleGetSettings();
        break;
    case 'update_settings':
        handleUpdateSettings();
        break;
    case 'overtime_stats':
        handleOvertimeStats();
        break;
    case 'get_overtime_balance_at_date':
        handleGetOvertimeBalanceAtDate();
        break;
    case 'get_overtime_reductions':
        handleGetOvertimeReductions();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Berechnet das kumulative Überstundenguthaben zu einem bestimmten Datum.
 */
function handleGetOvertimeBalanceAtDate() {
    $session = validateSession();
    $pdo = getDBConnection();

    $date = $_GET['date'] ?? null;
    if (!$date) {
        sendError('Datumsparameter erforderlich');
    }
    
    // Benutzereinstellungen laden
    $stmt = $pdo->prepare("SELECT target_hours_per_day FROM users WHERE id = ?");
    $stmt->execute([$session['user_id']]);
    $settings = $stmt->fetch();
    $targetHoursPerDay = floatval($settings['target_hours_per_day'] ?? 8.0);
    $targetMinutesPerDay = $targetHoursPerDay * 60;

    // Gesamt-Arbeitsminuten und Wochentage bis zum Datum berechnen
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(te.duration_minutes), 0) as total_minutes,
            COUNT(DISTINCT CASE WHEN DAYOFWEEK(te.start_time) BETWEEN 2 AND 6 THEN DATE(te.start_time) END) as weekdays
        FROM time_entries te
        WHERE te.user_id = ? AND te.is_running = 0 AND DATE(te.start_time) < ?
    ");
    $stmt->execute([$session['user_id'], $date]);
    $totals = $stmt->fetch();

    // Gesamt-Pausenminuten bis zum Datum berechnen
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ? AND DATE(te.start_time) < ?
    ");
    $stmt->execute([$session['user_id'], $date]);
    $totalPauseMinutes = intval($stmt->fetchColumn());

    // Genehmigte Überstundenabbau-Tage bis zum Datum berechnen (tageweise)
    $stmt = $pdo->prepare("
        SELECT start_date, end_date
        FROM absences
        WHERE user_id = ? AND type = 'overtime_reduction' AND status = 'approved'
        AND start_date < ?
    ");
    $stmt->execute([$session['user_id'], $date]);
    $reductions = $stmt->fetchAll();

    $overtimeReductionDays = 0;
    foreach ($reductions as $reduction) {
        $current = new DateTime($reduction['start_date']);
        $end = new DateTime($reduction['end_date']);
        $targetDate = new DateTime($date);
        while ($current <= $end && $current < $targetDate) {
            // Nur Werktage zählen (Mo-Fr)
            $dayOfWeek = $current->format('N');
            if ($dayOfWeek <= 5) {
                $overtimeReductionDays++;
            }
            $current->modify('+1 day');
        }
    }
    $overtimeReductionMinutes = $overtimeReductionDays * $targetMinutesPerDay;

    // Offset aus der overtime_balance Tabelle laden (für alte Überstunden vor Systemnutzung)
    $stmt = $pdo->prepare("SELECT COALESCE(initial_offset_minutes, 0) as offset_value FROM overtime_balance WHERE user_id = ?");
    $stmt->execute([$session['user_id']]);
    $offsetResult = $stmt->fetch();
    $offsetMinutes = $offsetResult ? intval($offsetResult['offset_value']) : 0;

    $totalWorkMinutes = intval($totals['total_minutes']) - $totalPauseMinutes;
    $totalTargetMinutes = intval($totals['weekdays']) * $targetMinutesPerDay;
    $overtimeMinutes = $totalWorkMinutes - $totalTargetMinutes - $overtimeReductionMinutes + $offsetMinutes;

    sendSuccess([
        'date' => $date,
        'overtime_minutes' => $overtimeMinutes
    ]);
}

/**
 * Genehmigte Überstundenabbau-Tage für einen Zeitraum abrufen
 */
function handleGetOvertimeReductions() {
    $session = validateSession();
    $pdo = getDBConnection();

    $startDate = $_GET['start_date'] ?? null;
    $endDate = $_GET['end_date'] ?? null;

    if (!$startDate || !$endDate) {
        sendError('Start- und Enddatum erforderlich');
    }

    // Benutzereinstellungen laden
    $stmt = $pdo->prepare("SELECT target_hours_per_day FROM users WHERE id = ?");
    $stmt->execute([$session['user_id']]);
    $settings = $stmt->fetch();
    $targetHoursPerDay = floatval($settings['target_hours_per_day'] ?? 8.0);
    $targetMinutesPerDay = $targetHoursPerDay * 60;

    // Genehmigte Überstundenabbau-Einträge im Zeitraum abrufen
    $stmt = $pdo->prepare("
        SELECT start_date, end_date, days
        FROM absences
        WHERE user_id = ? AND type = 'overtime_reduction' AND status = 'approved'
        AND start_date <= ? AND end_date >= ?
    ");
    $stmt->execute([$session['user_id'], $endDate, $startDate]);
    $reductions = $stmt->fetchAll();

    // Tage auf einzelne Daten aufteilen
    $reductionDates = [];
    foreach ($reductions as $reduction) {
        $current = new DateTime($reduction['start_date']);
        $end = new DateTime($reduction['end_date']);
        while ($current <= $end) {
            $dateStr = $current->format('Y-m-d');
            // Nur wenn das Datum im angefragten Zeitraum liegt
            if ($dateStr >= $startDate && $dateStr <= $endDate) {
                // Nur Werktage zählen (Mo-Fr)
                $dayOfWeek = $current->format('N');
                if ($dayOfWeek <= 5) {
                    $reductionDates[$dateStr] = $targetMinutesPerDay;
                }
            }
            $current->modify('+1 day');
        }
    }

    sendSuccess([
        'reductions' => $reductionDates,
        'minutes_per_day' => $targetMinutesPerDay
    ]);
}

/**
 * Benutzereinstellungen abrufen
 */
function handleGetSettings() {
    $session = validateSession();
    $pdo = getDBConnection();

    $stmt = $pdo->prepare("
        SELECT target_hours_per_day, target_hours_per_week
        FROM users
        WHERE id = ?
    ");
    $stmt->execute([$session['user_id']]);
    $settings = $stmt->fetch();

    sendSuccess($settings);
}

/**
 * Benutzereinstellungen aktualisieren
 */
function handleUpdateSettings() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();

    $targetHoursPerDay = floatval($data['target_hours_per_day'] ?? 8.0);
    $targetHoursPerWeek = floatval($data['target_hours_per_week'] ?? 40.0);

    // Validierung
    if ($targetHoursPerDay < 0 || $targetHoursPerDay > 24) {
        sendError('Ungültige Sollarbeitszeit pro Tag (0-24h)');
    }
    if ($targetHoursPerWeek < 0 || $targetHoursPerWeek > 168) {
        sendError('Ungültige Sollarbeitszeit pro Woche (0-168h)');
    }

    $stmt = $pdo->prepare("
        UPDATE users
        SET target_hours_per_day = ?,
            target_hours_per_week = ?
        WHERE id = ?
    ");
    $stmt->execute([$targetHoursPerDay, $targetHoursPerWeek, $session['user_id']]);

    sendSuccess([
        'target_hours_per_day' => $targetHoursPerDay,
        'target_hours_per_week' => $targetHoursPerWeek
    ], 'Einstellungen gespeichert');
}

/**
 * Überstunden-Statistiken
 */
function handleOvertimeStats() {
    $session = validateSession();
    $pdo = getDBConnection();

    // Benutzereinstellungen laden
    $stmt = $pdo->prepare("
        SELECT target_hours_per_day, target_hours_per_week
        FROM users
        WHERE id = ?
    ");
    $stmt->execute([$session['user_id']]);
    $settings = $stmt->fetch();

    $targetHoursPerDay = floatval($settings['target_hours_per_day'] ?? 8.0);
    $targetHoursPerWeek = floatval($settings['target_hours_per_week'] ?? 40.0);

    // Statistiken für verschiedene Zeiträume
    $stats = [];

    // Heute
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(duration_minutes), 0) as total_minutes
        FROM time_entries
        WHERE user_id = ?
        AND DATE(start_time) = CURDATE()
        AND is_running = 0
    ");
    $stmt->execute([$session['user_id']]);
    $today = $stmt->fetch();

    // Pause heute
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ? AND DATE(te.start_time) = CURDATE()
    ");
    $stmt->execute([$session['user_id']]);
    $todayPause = $stmt->fetch();

    $todayWorkMinutes = $today['total_minutes'] - $todayPause['pause_minutes'];
    $todayWorkHours = $todayWorkMinutes / 60;

    // Am Wochenende (Sa/So) ist die gesamte Arbeitszeit Überstunden
    $todayDayOfWeek = date('N'); // 1=Mo, 7=So
    $todayTargetHours = ($todayDayOfWeek >= 6) ? 0 : $targetHoursPerDay;
    $todayOvertimeHours = $todayWorkHours - $todayTargetHours;

    // Diese Woche
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(duration_minutes), 0) as total_minutes,
            COUNT(DISTINCT CASE WHEN DAYOFWEEK(start_time) BETWEEN 2 AND 6 THEN DATE(start_time) END) as weekdays
        FROM time_entries
        WHERE user_id = ?
        AND YEARWEEK(start_time, 1) = YEARWEEK(CURDATE(), 1)
        AND is_running = 0
    ");
    $stmt->execute([$session['user_id']]);
    $week = $stmt->fetch();

    // Pause diese Woche
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ? AND YEARWEEK(te.start_time, 1) = YEARWEEK(CURDATE(), 1)
    ");
    $stmt->execute([$session['user_id']]);
    $weekPause = $stmt->fetch();

    // Genehmigte Überstundenabbau-Tage dieser Woche (vereinfacht: Startdatum in dieser Woche)
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(days), 0) as overtime_reduction_days
        FROM absences
        WHERE user_id = ? AND type = 'overtime_reduction' AND status = 'approved'
        AND YEARWEEK(start_date, 1) = YEARWEEK(CURDATE(), 1)
    ");
    $stmt->execute([$session['user_id']]);
    $weekOvertimeReduction = $stmt->fetch();
    $weekOvertimeReductionMinutes = floatval($weekOvertimeReduction['overtime_reduction_days']) * $targetHoursPerDay * 60;

    $weekWorkMinutes = $week['total_minutes'] - $weekPause['pause_minutes'];
    $weekWorkHours = $weekWorkMinutes / 60;
    // Nur Werktage (Mo-Fr) für Target zählen
    $weekWeekdays = intval($week['weekdays']);
    $weekTargetHours = $weekWeekdays * $targetHoursPerDay;
    $weekOvertimeHours = $weekWorkHours - $weekTargetHours - ($weekOvertimeReductionMinutes / 60);

    // Dieser Monat
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(duration_minutes), 0) as total_minutes,
            COUNT(DISTINCT DATE(start_time)) as work_days,
            COUNT(DISTINCT CASE WHEN DAYOFWEEK(start_time) BETWEEN 2 AND 6 THEN DATE(start_time) END) as weekdays
        FROM time_entries
        WHERE user_id = ?
        AND YEAR(start_time) = YEAR(CURDATE())
        AND MONTH(start_time) = MONTH(CURDATE())
        AND is_running = 0
    ");
    $stmt->execute([$session['user_id']]);
    $month = $stmt->fetch();

    // Pause dieser Monat
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ?
        AND YEAR(te.start_time) = YEAR(CURDATE())
        AND MONTH(te.start_time) = MONTH(CURDATE())
    ");
    $stmt->execute([$session['user_id']]);
    $monthPause = $stmt->fetch();

    // Genehmigte Überstundenabbau-Tage diesen Monat
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(days), 0) as overtime_reduction_days
        FROM absences
        WHERE user_id = ? AND type = 'overtime_reduction' AND status = 'approved'
        AND YEAR(start_date) = YEAR(CURDATE()) AND MONTH(start_date) = MONTH(CURDATE())
    ");
    $stmt->execute([$session['user_id']]);
    $monthOvertimeReduction = $stmt->fetch();
    $monthOvertimeReductionMinutes = floatval($monthOvertimeReduction['overtime_reduction_days']) * $targetHoursPerDay * 60;

    $monthWorkMinutes = $month['total_minutes'] - $monthPause['pause_minutes'];
    $monthWorkHours = $monthWorkMinutes / 60;
    $monthWorkDays = intval($month['work_days']);
    // Nur Werktage (Mo-Fr) für Target zählen
    $monthWeekdays = intval($month['weekdays']);
    $monthTargetHours = $monthWeekdays * $targetHoursPerDay;
    $monthOvertimeHours = $monthWorkHours - $monthTargetHours - ($monthOvertimeReductionMinutes / 60);

    // Gesamt
    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(duration_minutes), 0) as total_minutes,
            COUNT(DISTINCT DATE(start_time)) as work_days,
            COUNT(DISTINCT CASE WHEN DAYOFWEEK(start_time) BETWEEN 2 AND 6 THEN DATE(start_time) END) as weekdays
        FROM time_entries
        WHERE user_id = ? AND is_running = 0
    ");
    $stmt->execute([$session['user_id']]);
    $total = $stmt->fetch();

    // Pause gesamt
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(b.duration_minutes), 0) as pause_minutes
        FROM breaks b
        INNER JOIN time_entries te ON b.time_entry_id = te.id
        WHERE te.user_id = ?
    ");
    $stmt->execute([$session['user_id']]);
    $totalPause = $stmt->fetch();

    $totalWorkMinutes = $total['total_minutes'] - $totalPause['pause_minutes'];
    $totalWorkHours = $totalWorkMinutes / 60;
    $totalWorkDays = intval($total['work_days']);
    // Nur Werktage (Mo-Fr) für Target zählen
    $totalWeekdays = intval($total['weekdays']);
    $totalTargetHours = $totalWeekdays * $targetHoursPerDay;

    // Überstundenguthaben aus der overtime_balance Tabelle abrufen (das offizielle Konto)
    $stmt = $pdo->prepare("
        SELECT balance_minutes FROM overtime_balance WHERE user_id = ?
    ");
    $stmt->execute([$session['user_id']]);
    $overtimeBalance = $stmt->fetch();
    // Falls kein Eintrag existiert, Standardwert 0
    $totalOvertimeMinutes = $overtimeBalance ? intval($overtimeBalance['balance_minutes']) : 0;
    $totalOvertimeHours = $totalOvertimeMinutes / 60;

    sendSuccess([
        'settings' => [
            'target_hours_per_day' => $targetHoursPerDay,
            'target_hours_per_week' => $targetHoursPerWeek
        ],
        'today' => [
            'work_hours' => round($todayWorkHours, 2),
            'target_hours' => $todayTargetHours,
            'overtime_hours' => round($todayOvertimeHours, 2),
            'overtime_display' => formatOvertimeDisplay($todayOvertimeHours)
        ],
        'week' => [
            'work_hours' => round($weekWorkHours, 2),
            'target_hours' => round($weekTargetHours, 2),
            'overtime_hours' => round($weekOvertimeHours, 2),
            'overtime_display' => formatOvertimeDisplay($weekOvertimeHours)
        ],
        'month' => [
            'work_hours' => round($monthWorkHours, 2),
            'work_days' => $monthWorkDays,
            'target_hours' => round($monthTargetHours, 2),
            'overtime_hours' => round($monthOvertimeHours, 2),
            'overtime_display' => formatOvertimeDisplay($monthOvertimeHours)
        ],
        'total' => [
            'work_hours' => round($totalWorkHours, 2),
            'work_days' => $totalWorkDays,
            'target_hours' => round($totalTargetHours, 2),
            'overtime_hours' => round($totalOvertimeHours, 2),
            'overtime_display' => formatOvertimeDisplay($totalOvertimeHours)
        ]
    ]);
}

/**
 * Überstunden-Anzeige formatieren
 */
function formatOvertimeDisplay($hours) {
    $absHours = abs($hours);
    $h = floor($absHours);
    $m = round(($absHours - $h) * 60);

    $sign = $hours >= 0 ? '+' : '-';
    return $sign . $h . 'h ' . $m . 'm';
}
