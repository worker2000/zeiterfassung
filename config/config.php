<?php

if (!function_exists('loadEnv')) {
    function loadEnv($path) {
        if (!file_exists($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos($line, '#') === 0) {
                continue;
            }

            list($name, $value) = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                putenv(sprintf('%s=%s', $name, $value));
                $_ENV[$name] = $value;
                $_SERVER[$name] = $value;
            }
        }
    }
}

loadEnv(__DIR__ . '/../.env');

/**
 * Allgemeine Konfiguration
 */

// Timezone setzen
date_default_timezone_set('Europe/Berlin');

// Session Konfiguration
define('SESSION_LIFETIME', 86400); // 24 Stunden in Sekunden

// OPTIONS Request für CORS Pre-flight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    // CORS Headers für API nur für OPTIONS Request senden
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    http_response_code(200);
    exit();
}

// CORS Headers für API (für alle anderen Anfragen)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Error Reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);

/**
 * JSON Response senden
 */
function sendResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

/**
 * Fehler Response senden
 */
function sendError($message, $statusCode = 400, $details = []) {
    $response = [
        'success' => false,
        'error' => $message,
        'error_code' => $statusCode
    ];

    // Füge zusätzliche Details hinzu wenn vorhanden
    if (!empty($details)) {
        $response['details'] = $details;
    }

    // Debug-Informationen hinzufügen (nur wenn nicht in Production)
    if (ini_get('display_errors') == 1 || defined('DEBUG_MODE')) {
        $response['debug'] = [
            'timestamp' => date('Y-m-d H:i:s'),
            'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            'request_method' => $_SERVER['REQUEST_METHOD'] ?? ''
        ];
    }

    sendResponse($response, $statusCode);
}

/**
 * Erfolg Response senden
 */
function sendSuccess($data = [], $message = null) {
    $response = ['success' => true];
    if ($message) {
        $response['message'] = $message;
    }
    if (!empty($data)) {
        $response['data'] = $data;
    }
    sendResponse($response);
}

/**
 * Request Body parsen
 */
function getRequestBody() {
    $input = file_get_contents('php://input');
    return json_decode($input, true) ?? [];
}

/**
 * Session Token validieren
 */
function validateSession() {
    // Debug: Alle Headers loggen
    $headers = function_exists('getallheaders') ? getallheaders() : [];

    // Fallback für Server ohne getallheaders()
    if (empty($headers)) {
        foreach ($_SERVER as $name => $value) {
            if (substr($name, 0, 5) == 'HTTP_') {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))))] = $value;
            }
        }
    }

    error_log('[Session] Alle Headers: ' . json_encode($headers));

    // Versuche Token zu finden - case-insensitive
    $token = null;
    foreach ($headers as $key => $value) {
        if (strtolower($key) === 'authorization') {
            $token = $value;
            break;
        }
    }

    // Fallback auf GET-Parameter
    if (!$token) {
        $token = $_GET['token'] ?? null;
    }

    error_log('[Session] Token aus Header/GET: ' . ($token ? substr($token, 0, 20) . '...' : 'KEINER'));

    if (!$token) {
        error_log('[Session] FEHLER: Kein Token gefunden');
        sendError('Keine Authentifizierung vorhanden', 401);
    }

    // "Bearer " prefix entfernen falls vorhanden
    $cleanToken = str_replace('Bearer ', '', $token);
    error_log('[Session] Token nach Bearer-Entfernung: ' . substr($cleanToken, 0, 20) . '...');

    $pdo = getDBConnection();
    $stmt = $pdo->prepare("
        SELECT s.*, u.id as user_id, u.username, u.full_name, u.email, u.is_active, u.state
        FROM sessions s
        JOIN users u ON s.user_id = u.id
        WHERE s.session_token = ? AND s.expires_at > NOW()
    ");
    $stmt->execute([$cleanToken]);
    $session = $stmt->fetch();

    error_log('[Session] Session in DB gefunden: ' . ($session ? 'JA' : 'NEIN'));

    if (!$session) {
        // Zusätzliche Debug-Info: Prüfe ob Token existiert (ggf. abgelaufen)
        $stmt = $pdo->prepare("SELECT expires_at FROM sessions WHERE session_token = ?");
        $stmt->execute([$cleanToken]);
        $expiredSession = $stmt->fetch();

        if ($expiredSession) {
            error_log('[Session] Token existiert aber abgelaufen: ' . $expiredSession['expires_at']);
            sendError('Session abgelaufen am ' . $expiredSession['expires_at'], 401);
        } else {
            error_log('[Session] Token existiert nicht in DB');
            sendError('Ungültige Session - Token nicht gefunden', 401);
        }
    }

    if (!$session['is_active']) {
        error_log('[Session] Benutzer ist deaktiviert');
        sendError('Benutzer ist deaktiviert', 403);
    }

    error_log('[Session] Validierung erfolgreich für User: ' . $session['username']);
    return $session;
}
