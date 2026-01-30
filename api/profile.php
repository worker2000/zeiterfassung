<?php
/**
 * Profil API
 * Endpoints: /api/profile.php?action=get|update
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get':
        handleGet();
        break;
    case 'update':
        handleUpdate();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Profil abrufen
 */
function handleGet() {
    try {
        $session = validateSession();
        $pdo = getDBConnection();

        $stmt = $pdo->prepare("
            SELECT id, username, full_name, email, state, created_at
            FROM users
            WHERE id = ?
        ");
        $stmt->execute([$session['user_id']]);
        $user = $stmt->fetch();

        if (!$user) {
            sendError('Benutzer nicht gefunden', 404);
        }

        sendSuccess(['user' => $user]);

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Laden des Profils', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Laden des Profils', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}

/**
 * Profil aktualisieren
 */
function handleUpdate() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    try {
        $session = validateSession();
        $data = getRequestBody();
        $pdo = getDBConnection();

        $fullName = trim($data['full_name'] ?? '');
        $email = trim($data['email'] ?? '');
        $state = $data['state'] ?? null;
        $currentPassword = $data['current_password'] ?? '';
        $newPassword = $data['new_password'] ?? '';

        // Validierung
        if (empty($fullName)) {
            sendError('Name ist erforderlich', 400);
        }

        if (empty($email)) {
            sendError('E-Mail ist erforderlich', 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            sendError('Ungültige E-Mail-Adresse', 400);
        }

        // Bundesland validieren
        $validStates = ['BW', 'BY', 'BE', 'BB', 'HB', 'HH', 'HE', 'MV', 'NI', 'NW', 'RP', 'SL', 'SN', 'ST', 'SH', 'TH'];
        if ($state && !in_array($state, $validStates)) {
            sendError('Ungültiges Bundesland', 400);
        }

        // Wenn Passwort geändert werden soll
        if (!empty($newPassword)) {
            if (empty($currentPassword)) {
                sendError('Aktuelles Passwort erforderlich', 400);
            }

            // Aktuelles Passwort prüfen
            $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
            $stmt->execute([$session['user_id']]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
                sendError('Falsches aktuelles Passwort', 403);
            }

            // Neues Passwort hashen
            $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);

            // Profil mit neuem Passwort aktualisieren
            $stmt = $pdo->prepare("
                UPDATE users
                SET full_name = ?,
                    email = ?,
                    state = ?,
                    password_hash = ?
                WHERE id = ?
            ");
            $stmt->execute([$fullName, $email, $state, $newPasswordHash, $session['user_id']]);
        } else {
            // Profil ohne Passwort-Änderung aktualisieren
            $stmt = $pdo->prepare("
                UPDATE users
                SET full_name = ?,
                    email = ?,
                    state = ?
                WHERE id = ?
            ");
            $stmt->execute([$fullName, $email, $state, $session['user_id']]);
        }

        sendSuccess([], 'Profil erfolgreich aktualisiert');

    } catch (PDOException $e) {
        sendError('Datenbankfehler beim Aktualisieren des Profils', 500, [
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
    } catch (Exception $e) {
        sendError('Fehler beim Aktualisieren des Profils', 500, [
            'error_message' => $e->getMessage()
        ]);
    }
}
