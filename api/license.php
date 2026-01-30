<?php
/**
 * Lizenz-API
 * Verwaltet Benutzer-Limits und Freischaltcodes
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/config.php';

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_status':
        handleGetStatus();
        break;
    case 'activate':
        handleActivate();
        break;
    case 'get_limits':
        handleGetLimits();
        break;
    default:
        sendError('Ungültige Aktion');
}

/**
 * Holt den aktuellen Lizenz-Status
 */
function handleGetStatus() {
    $pdo = getDBConnection();

    // Aktuelle Benutzeranzahl
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
    $userCount = intval($stmt->fetch()['count']);

    // Maximale Benutzeranzahl ermitteln
    $maxUsers = getMaxUsers($pdo);

    // Aktive Lizenz prüfen
    $stmt = $pdo->query("SELECT * FROM licenses WHERE is_active = 1 AND (expires_at IS NULL OR expires_at >= CURDATE()) ORDER BY max_users DESC LIMIT 1");
    $license = $stmt->fetch();

    sendSuccess([
        'current_users' => $userCount,
        'max_users' => $maxUsers,
        'can_add_users' => $userCount < $maxUsers,
        'remaining_slots' => max(0, $maxUsers - $userCount),
        'license' => $license ? [
            'type' => $license['license_type'],
            'expires_at' => $license['expires_at'],
            'activated_at' => $license['activated_at']
        ] : null,
        'is_free_version' => $license === false
    ]);
}

/**
 * Aktiviert einen Lizenzcode
 */
function handleActivate() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendError('Nur POST Methode erlaubt', 405);
    }

    $session = validateSession();
    $data = getRequestBody();
    $pdo = getDBConnection();

    $licenseKey = trim($data['license_key'] ?? '');

    if (empty($licenseKey)) {
        sendError('Bitte geben Sie einen Lizenzcode ein');
    }

    // Prüfen ob Lizenz-Validierung aktiviert ist
    $stmt = $pdo->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'license_check_enabled'");
    $stmt->execute();
    $checkEnabled = $stmt->fetch();

    if ($checkEnabled && $checkEnabled['setting_value'] === 'true') {
        // Online-Validierung (für zukünftiges Update)
        // Hier wird später die externe API aufgerufen
        $validationResult = validateLicenseOnline($licenseKey);

        if (!$validationResult['valid']) {
            sendError($validationResult['message'] ?? 'Ungültiger Lizenzcode');
        }

        $licenseType = $validationResult['type'] ?? 'team';
        $maxUsers = $validationResult['max_users'] ?? 10;
        $expiresAt = $validationResult['expires_at'] ?? null;
    } else {
        // Offline-Modus: Lokale Lizenzprüfung (Platzhalter)
        // In der Zukunft wird hier die echte Validierung implementiert

        // Vorerst: Lizenz in lokaler Tabelle suchen
        $stmt = $pdo->prepare("SELECT * FROM licenses WHERE license_key = ? AND is_active = 1");
        $stmt->execute([$licenseKey]);
        $existingLicense = $stmt->fetch();

        if ($existingLicense) {
            sendSuccess([
                'activated' => true,
                'license_type' => $existingLicense['license_type'],
                'max_users' => $existingLicense['max_users']
            ], 'Lizenz ist bereits aktiviert');
            return;
        }

        // Für Demo/Entwicklung: Spezielle Test-Codes akzeptieren
        // Diese werden in der Produktionsversion entfernt
        $testCodes = [
            'TEAM-TEST-2024' => ['type' => 'team', 'max_users' => 10],
            'BUSINESS-TEST-2024' => ['type' => 'business', 'max_users' => 50],
            'ENTERPRISE-TEST-2024' => ['type' => 'enterprise', 'max_users' => 999],
        ];

        if (!isset($testCodes[$licenseKey])) {
            sendError('Ungültiger Lizenzcode. Bitte prüfen Sie Ihre Eingabe.');
        }

        $licenseType = $testCodes[$licenseKey]['type'];
        $maxUsers = $testCodes[$licenseKey]['max_users'];
        $expiresAt = null; // Test-Lizenzen laufen nicht ab
    }

    // Lizenz speichern
    $stmt = $pdo->prepare("
        INSERT INTO licenses (license_key, license_type, max_users, activated_at, expires_at)
        VALUES (?, ?, ?, NOW(), ?)
        ON DUPLICATE KEY UPDATE
            license_type = VALUES(license_type),
            max_users = VALUES(max_users),
            activated_at = NOW(),
            expires_at = VALUES(expires_at),
            is_active = 1
    ");
    $stmt->execute([$licenseKey, $licenseType, $maxUsers, $expiresAt]);

    sendSuccess([
        'activated' => true,
        'license_type' => $licenseType,
        'max_users' => $maxUsers,
        'expires_at' => $expiresAt
    ], 'Lizenz erfolgreich aktiviert! Sie können jetzt bis zu ' . $maxUsers . ' Benutzer anlegen.');
}

/**
 * Gibt die aktuellen Limits zurück (für interne Verwendung)
 */
function handleGetLimits() {
    $pdo = getDBConnection();

    $maxUsers = getMaxUsers($pdo);
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
    $currentUsers = intval($stmt->fetch()['count']);

    sendSuccess([
        'max_users' => $maxUsers,
        'current_users' => $currentUsers,
        'can_add_users' => $currentUsers < $maxUsers
    ]);
}

/**
 * Ermittelt die maximale Benutzeranzahl basierend auf Lizenzen
 */
function getMaxUsers($pdo) {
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
}

/**
 * Online-Lizenzvalidierung (Platzhalter für zukünftiges Update)
 */
function validateLicenseOnline($licenseKey) {
    // TODO: Implementierung der externen API-Validierung
    // Diese Funktion wird in einem zukünftigen Update implementiert
    // und ruft einen externen Server zur Lizenzprüfung auf

    return [
        'valid' => false,
        'message' => 'Online-Validierung noch nicht verfügbar'
    ];
}

/**
 * Prüft ob neue Benutzer erstellt werden können
 * Wird von auth.php aufgerufen
 */
function canCreateUser() {
    $pdo = getDBConnection();

    $maxUsers = getMaxUsers($pdo);
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
    $currentUsers = intval($stmt->fetch()['count']);

    return $currentUsers < $maxUsers;
}

/**
 * Gibt die Anzahl freier Benutzer-Slots zurück
 */
function getRemainingUserSlots() {
    $pdo = getDBConnection();

    $maxUsers = getMaxUsers($pdo);
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE is_active = 1");
    $currentUsers = intval($stmt->fetch()['count']);

    return max(0, $maxUsers - $currentUsers);
}
