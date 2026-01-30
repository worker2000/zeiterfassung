<?php
/**
 * Authentifizierungs API
 * Endpoints: /api/auth.php?action=login|logout|check
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'login':
        handleLogin();
        break;
    case 'logout':
        handleLogout();
        break;
    case 'check':
        handleCheckSession();
        break;
    case 'register':
        handleRegister();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Login Handler
 */
function handleLogin() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $data = getRequestBody();
    $username = trim($data['username'] ?? '');
    $password = $data['password'] ?? '';

    if (empty($username) || empty($password)) {
        sendError('Benutzername und Passwort sind erforderlich');
    }

    $pdo = getDBConnection();

    // Benutzer suchen
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        sendError('Ungültige Anmeldedaten', 401);
    }

    if (!$user['is_active']) {
        sendError('Benutzer ist deaktiviert', 403);
    }

    // Session Token erstellen
    $sessionToken = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', time() + SESSION_LIFETIME);
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? null;
    $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

    // Session in Datenbank speichern
    $stmt = $pdo->prepare("
        INSERT INTO sessions (user_id, session_token, ip_address, user_agent, expires_at)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$user['id'], $sessionToken, $ipAddress, $userAgent, $expiresAt]);

    sendSuccess([
        'token' => $sessionToken,
        'expires_at' => $expiresAt,
        'user' => [
            'id' => $user['id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'full_name' => $user['full_name']
        ]
    ], 'Login erfolgreich');
}

/**
 * Logout Handler
 */
function handleLogout() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $pdo = getDBConnection();

    // Session löschen
    $stmt = $pdo->prepare("DELETE FROM sessions WHERE id = ?");
    $stmt->execute([$session['id']]);

    sendSuccess([], 'Logout erfolgreich');
}

/**
 * Session Check Handler
 */
function handleCheckSession() {
    $session = validateSession();

    sendSuccess([
        'user' => [
            'id' => $session['user_id'],
            'username' => $session['username'],
            'email' => $session['email'],
            'full_name' => $session['full_name']
        ]
    ], 'Session gültig');
}

/**
 * Registrierungs Handler
 */
function handleRegister() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $data = getRequestBody();
    $username = trim($data['username'] ?? '');
    $email = trim($data['email'] ?? '');
    $fullName = trim($data['full_name'] ?? '');
    $password = $data['password'] ?? '';
    $passwordConfirm = $data['password_confirm'] ?? '';

    $pdo = getDBConnection();

    // Benutzerlimit prüfen
    $maxUsers = getMaxUsersLimit($pdo);
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
    $currentUsers = intval($stmt->fetch()['count']);

    if ($currentUsers >= $maxUsers) {
        sendError('Maximale Benutzeranzahl erreicht (' . $maxUsers . '). Bitte aktivieren Sie eine Lizenz für weitere Benutzer.', 403);
    }

    // Validierung
    if (empty($username) || empty($email) || empty($fullName) || empty($password)) {
        sendError('Alle Felder sind erforderlich');
    }

    if (strlen($username) < 3) {
        sendError('Benutzername muss mindestens 3 Zeichen lang sein');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendError('Ungültige E-Mail-Adresse');
    }

    if (strlen($password) < 6) {
        sendError('Passwort muss mindestens 6 Zeichen lang sein');
    }

    if ($password !== $passwordConfirm) {
        sendError('Passwörter stimmen nicht überein');
    }

    // Prüfen ob Benutzername bereits existiert
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        sendError('Benutzername ist bereits vergeben');
    }

    // Prüfen ob E-Mail bereits existiert
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        sendError('E-Mail-Adresse ist bereits registriert');
    }

    // Passwort hashen
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Benutzer erstellen
    try {
        $stmt = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, full_name, is_active)
            VALUES (?, ?, ?, ?, 1)
        ");
        $stmt->execute([$username, $email, $passwordHash, $fullName]);

        sendSuccess([
            'user_id' => $pdo->lastInsertId(),
            'username' => $username
        ], 'Registrierung erfolgreich! Sie können sich jetzt anmelden.');

    } catch (PDOException $e) {
        sendError('Fehler bei der Registrierung: ' . $e->getMessage(), 500);
    }
}

/**
 * Ermittelt die maximale Benutzeranzahl basierend auf Lizenzen
 */
function getMaxUsersLimit($pdo) {
    // Prüfen ob Tabellen existieren (für Kompatibilität)
    try {
        // Standard Free-Limit aus Einstellungen
        $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'max_users_free'");
        $stmt->execute();
        $freeSetting = $stmt->fetch();
        $freeLimit = $freeSetting ? intval($freeSetting['setting_value']) : 2;

        // Höchste aktive Lizenz prüfen
        $stmt = $pdo->query("
            SELECT MAX(max_users) as max_users
            FROM licenses
            WHERE is_active = 1
            AND (expires_at IS NULL OR expires_at >= CURDATE())
        ");
        $license = $stmt->fetch();

        if ($license && $license['max_users']) {
            return intval($license['max_users']);
        }

        return $freeLimit;
    } catch (PDOException $e) {
        // Falls Tabellen nicht existieren, Standard-Limit zurückgeben
        return 2;
    }
}
