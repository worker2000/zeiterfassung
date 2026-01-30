<?php
/**
 * Datenbank Konfiguration - BEISPIEL
 *
 * Kopieren Sie diese Datei nach "database.php" und passen Sie die Werte an.
 * WICHTIG: Laden Sie database.php niemals in ein öffentliches Repository hoch!
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'zeiterfassung');
define('DB_USER', getenv('DB_USER') ?: 'your_database_user');
define('DB_PASS', getenv('DB_PASS') ?: 'your_database_password');
define('DB_CHARSET', 'utf8mb4');

/**
 * Datenbankverbindung herstellen
 */
function getDBConnection() {
    static $pdo = null;

    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die(json_encode([
                'success' => false,
                'error' => 'Datenbankverbindung fehlgeschlagen: ' . $e->getMessage()
            ]));
        }
    }

    return $pdo;
}
