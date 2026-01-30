<?php
/**
 * Feiertage API
 * Endpoints: /api/holidays.php?action=list|add|update|delete
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'list':
        handleList();
        break;
    case 'add':
        handleAdd();
        break;
    case 'update':
        handleUpdate();
        break;
    case 'delete':
        handleDelete();
        break;
    case 'get_for_year':
        handleGetForYear();
        break;
    case 'check_date':
        handleCheckDate();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Liste aller Feiertage abrufen
 */
function handleList() {
    try {
        $session = validateSession();
        $pdo = getDBConnection();

        $year = $_GET['year'] ?? date('Y');
        $state = $_GET['state'] ?? null;

        $query = "
            SELECT * FROM holidays
            WHERE YEAR(holiday_date) = ?
        ";
        $params = [$year];

        if ($state) {
            $query .= " AND (state = ? OR state IS NULL)";
            $params[] = $state;
        } else {
            $query .= " AND state IS NULL";
        }

        $query .= " ORDER BY holiday_date ASC";

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $holidays = $stmt->fetchAll();

        sendSuccess(['holidays' => $holidays]);

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Laden der Feiertage', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Laden der Feiertage', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Feiertag hinzufügen
 */
function handleAdd() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    try {
        $session = validateSession();
        $data = getRequestBody();

        $name = trim($data['name'] ?? '');
        $holidayDate = $data['holiday_date'] ?? '';
        $isRecurring = (bool)($data['is_recurring'] ?? false);
        $state = $data['state'] ?? null;

        if (empty($name)) {
            sendError('Name ist erforderlich', 400);
        }

        if (empty($holidayDate)) {
            sendError('Datum ist erforderlich', 400);
        }

        $pdo = getDBConnection();

        // Wenn wiederkehrend, extrahiere Monat und Tag
        $recurringMonth = null;
        $recurringDay = null;
        if ($isRecurring) {
            $date = new DateTime($holidayDate);
            $recurringMonth = (int)$date->format('m');
            $recurringDay = (int)$date->format('d');
        }

        $stmt = $pdo->prepare("
            INSERT INTO holidays (name, holiday_date, is_recurring, recurring_month, recurring_day, state)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $name,
            $holidayDate,
            $isRecurring ? 1 : 0,
            $recurringMonth,
            $recurringDay,
            $state
        ]);

        $holidayId = $pdo->lastInsertId();

        sendSuccess(['id' => $holidayId], 'Feiertag erfolgreich hinzugefügt');

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Hinzufügen des Feiertags', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Hinzufügen des Feiertags', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Feiertag aktualisieren
 */
function handleUpdate() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    try {
        $session = validateSession();
        $data = getRequestBody();

        $id = $data['id'] ?? null;
        $name = trim($data['name'] ?? '');
        $holidayDate = $data['holiday_date'] ?? '';
        $isRecurring = (bool)($data['is_recurring'] ?? false);
        $state = $data['state'] ?? null;

        if (!$id) {
            sendError('Feiertag-ID ist erforderlich', 400);
        }

        if (empty($name)) {
            sendError('Name ist erforderlich', 400);
        }

        if (empty($holidayDate)) {
            sendError('Datum ist erforderlich', 400);
        }

        $pdo = getDBConnection();

        // Wenn wiederkehrend, extrahiere Monat und Tag
        $recurringMonth = null;
        $recurringDay = null;
        if ($isRecurring) {
            $date = new DateTime($holidayDate);
            $recurringMonth = (int)$date->format('m');
            $recurringDay = (int)$date->format('d');
        }

        $stmt = $pdo->prepare("
            UPDATE holidays
            SET name = ?,
                holiday_date = ?,
                is_recurring = ?,
                recurring_month = ?,
                recurring_day = ?,
                state = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $name,
            $holidayDate,
            $isRecurring ? 1 : 0,
            $recurringMonth,
            $recurringDay,
            $state,
            $id
        ]);

        sendSuccess([], 'Feiertag erfolgreich aktualisiert');

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Aktualisieren des Feiertags', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Aktualisieren des Feiertags', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Feiertag löschen
 */
function handleDelete() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    try {
        $session = validateSession();
        $data = getRequestBody();

        $id = $data['id'] ?? null;

        if (!$id) {
            sendError('Feiertag-ID ist erforderlich', 400);
        }

        $pdo = getDBConnection();

        $stmt = $pdo->prepare("DELETE FROM holidays WHERE id = ?");
        $stmt->execute([$id]);

        sendSuccess([], 'Feiertag erfolgreich gelöscht');

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Löschen des Feiertags', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Löschen des Feiertags', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Feiertage für ein bestimmtes Jahr abrufen
 */
function handleGetForYear() {
    try {
        $session = validateSession();
        $pdo = getDBConnection();

        $year = $_GET['year'] ?? date('Y');
        $state = $_GET['state'] ?? null;

        $query = "
            SELECT * FROM holidays
            WHERE YEAR(holiday_date) = ?
        ";
        $params = [$year];

        if ($state) {
            $query .= " AND (state = ? OR state IS NULL)";
            $params[] = $state;
        } else {
            $query .= " AND state IS NULL";
        }

        $query .= " ORDER BY holiday_date ASC";

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $holidays = $stmt->fetchAll();

        sendSuccess(['holidays' => $holidays]);

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Laden der Feiertage', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Laden der Feiertage', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Prüfen ob ein Datum ein Feiertag ist
 */
function handleCheckDate() {
    try {
        $session = validateSession();
        $pdo = getDBConnection();

        $date = $_GET['date'] ?? '';
        $state = $_GET['state'] ?? null;

        if (empty($date)) {
            sendError('Datum ist erforderlich', 400);
        }

        $query = "
            SELECT * FROM holidays
            WHERE holiday_date = ?
        ";
        $params = [$date];

        if ($state) {
            $query .= " AND (state = ? OR state IS NULL)";
            $params[] = $state;
        } else {
            $query .= " AND state IS NULL";
        }

        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        $holiday = $stmt->fetch();

        sendSuccess([
            'is_holiday' => $holiday !== false,
            'holiday' => $holiday ?: null
        ]);

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Prüfen des Datums', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Prüfen des Datums', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}
