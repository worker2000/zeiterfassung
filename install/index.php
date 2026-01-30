<?php
/**
 * Zeiterfassung - Installationsassistent
 *
 * Dieses Tool wurde mit Hilfe von Claude (Anthropic) entwickelt.
 * Bei Fragen oder Problemen wenden Sie sich bitte an den Entwickler.
 */

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Prüfen ob bereits installiert
$configFile = __DIR__ . '/../config/database.php';
$lockFile = __DIR__ . '/installed.lock';

if (file_exists($lockFile)) {
    die('<div style="font-family: Arial; max-width: 600px; margin: 100px auto; padding: 20px; background: #fee; border: 1px solid #c00; border-radius: 8px;">
        <h2 style="color: #c00;">Installation bereits abgeschlossen</h2>
        <p>Die Zeiterfassung wurde bereits installiert. Aus Sicherheitsgründen ist der Installationsassistent deaktiviert.</p>
        <p>Falls Sie die Installation erneut durchführen möchten, löschen Sie die Datei <code>install/installed.lock</code></p>
        <p><a href="../">Zur Anwendung</a></p>
    </div>');
}

$step = isset($_GET['step']) ? intval($_GET['step']) : 1;
$error = '';
$success = '';

// POST-Verarbeitung
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Schritt 2: Systemanforderungen bestätigt
    if (isset($_POST['check_requirements'])) {
        header('Location: ?step=3');
        exit;
    }

    // Schritt 3: Datenbankverbindung testen und speichern
    if (isset($_POST['test_database'])) {
        $dbHost = trim($_POST['db_host']);
        $dbName = trim($_POST['db_name']);
        $dbUser = trim($_POST['db_user']);
        $dbPass = $_POST['db_pass'];

        try {
            $dsn = "mysql:host={$dbHost};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);

            // Datenbank erstellen falls nicht vorhanden
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `{$dbName}`");

            // Verbindungsdaten in Session speichern
            $_SESSION['db_config'] = [
                'host' => $dbHost,
                'name' => $dbName,
                'user' => $dbUser,
                'pass' => $dbPass
            ];

            header('Location: ?step=4');
            exit;

        } catch (PDOException $e) {
            $error = 'Datenbankverbindung fehlgeschlagen: ' . $e->getMessage();
        }
    }

    // Schritt 4: Tabellen erstellen
    if (isset($_POST['create_tables'])) {
        if (!isset($_SESSION['db_config'])) {
            header('Location: ?step=3');
            exit;
        }

        $cfg = $_SESSION['db_config'];

        try {
            $dsn = "mysql:host={$cfg['host']};dbname={$cfg['name']};charset=utf8mb4";
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);

            // Tabellen erstellen
            $sql = file_get_contents(__DIR__ . '/schema.sql');
            $pdo->exec($sql);

            // Feiertage importieren
            $holidaysSql = file_get_contents(__DIR__ . '/holidays.sql');
            if ($holidaysSql) {
                $pdo->exec($holidaysSql);
            }

            header('Location: ?step=5');
            exit;

        } catch (PDOException $e) {
            $error = 'Fehler beim Erstellen der Tabellen: ' . $e->getMessage();
        }
    }

    // Schritt 5: Admin-Benutzer erstellen
    if (isset($_POST['create_admin'])) {
        if (!isset($_SESSION['db_config'])) {
            header('Location: ?step=3');
            exit;
        }

        $cfg = $_SESSION['db_config'];
        $adminUser = trim($_POST['admin_user']);
        $adminEmail = trim($_POST['admin_email']);
        $adminPass = $_POST['admin_pass'];
        $adminPassConfirm = $_POST['admin_pass_confirm'];
        $adminName = trim($_POST['admin_name']);

        if (strlen($adminPass) < 8) {
            $error = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif ($adminPass !== $adminPassConfirm) {
            $error = 'Die Passwörter stimmen nicht überein.';
        } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            $error = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
        } else {
            try {
                $dsn = "mysql:host={$cfg['host']};dbname={$cfg['name']};charset=utf8mb4";
                $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);

                $passwordHash = password_hash($adminPass, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, full_name)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([$adminUser, $adminEmail, $passwordHash, $adminName]);

                // Config-Datei erstellen
                $configContent = '<?php
/**
 * Datenbank Konfiguration
 * Generiert durch den Installationsassistenten
 */

define(\'DB_HOST\', getenv(\'DB_HOST\') ?: \'' . addslashes($cfg['host']) . '\');
define(\'DB_NAME\', getenv(\'DB_NAME\') ?: \'' . addslashes($cfg['name']) . '\');
define(\'DB_USER\', getenv(\'DB_USER\') ?: \'' . addslashes($cfg['user']) . '\');
define(\'DB_PASS\', getenv(\'DB_PASS\') ?: \'' . addslashes($cfg['pass']) . '\');
define(\'DB_CHARSET\', \'utf8mb4\');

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
                \'success\' => false,
                \'error\' => \'Datenbankverbindung fehlgeschlagen: \' . $e->getMessage()
            ]));
        }
    }

    return $pdo;
}
';

                file_put_contents($configFile, $configContent);

                // Lock-Datei erstellen
                file_put_contents($lockFile, date('Y-m-d H:i:s') . ' - Installation abgeschlossen');

                // Session löschen
                unset($_SESSION['db_config']);

                header('Location: ?step=6');
                exit;

            } catch (PDOException $e) {
                $error = 'Fehler beim Erstellen des Admin-Benutzers: ' . $e->getMessage();
            }
        }
    }
}

// Systemanforderungen prüfen
function checkRequirements() {
    $requirements = [];

    $requirements['php_version'] = [
        'name' => 'PHP Version >= 7.4',
        'status' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'current' => PHP_VERSION
    ];

    $requirements['pdo'] = [
        'name' => 'PDO Extension',
        'status' => extension_loaded('pdo'),
        'current' => extension_loaded('pdo') ? 'Installiert' : 'Nicht installiert'
    ];

    $requirements['pdo_mysql'] = [
        'name' => 'PDO MySQL Extension',
        'status' => extension_loaded('pdo_mysql'),
        'current' => extension_loaded('pdo_mysql') ? 'Installiert' : 'Nicht installiert'
    ];

    $requirements['json'] = [
        'name' => 'JSON Extension',
        'status' => extension_loaded('json'),
        'current' => extension_loaded('json') ? 'Installiert' : 'Nicht installiert'
    ];

    $configDir = __DIR__ . '/../config';
    $requirements['config_writable'] = [
        'name' => 'Config-Verzeichnis beschreibbar',
        'status' => is_writable($configDir),
        'current' => is_writable($configDir) ? 'Beschreibbar' : 'Nicht beschreibbar'
    ];

    $requirements['install_writable'] = [
        'name' => 'Install-Verzeichnis beschreibbar',
        'status' => is_writable(__DIR__),
        'current' => is_writable(__DIR__) ? 'Beschreibbar' : 'Nicht beschreibbar'
    ];

    return $requirements;
}

$allRequirementsMet = true;
if ($step === 2) {
    $requirements = checkRequirements();
    foreach ($requirements as $req) {
        if (!$req['status']) {
            $allRequirementsMet = false;
            break;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zeiterfassung - Installation</title>
    <link rel="stylesheet" href="install.css">
</head>
<body>
    <div class="installer">
        <div class="header">
            <div class="logo">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/>
                    <polyline points="12 6 12 12 16 14"/>
                </svg>
            </div>
            <h1>Zeiterfassung</h1>
            <p class="subtitle">Installationsassistent</p>
        </div>

        <div class="steps">
            <div class="step <?php echo $step >= 1 ? 'active' : ''; ?> <?php echo $step > 1 ? 'completed' : ''; ?>">
                <span class="step-number">1</span>
                <span class="step-label">Willkommen</span>
            </div>
            <div class="step <?php echo $step >= 2 ? 'active' : ''; ?> <?php echo $step > 2 ? 'completed' : ''; ?>">
                <span class="step-number">2</span>
                <span class="step-label">System</span>
            </div>
            <div class="step <?php echo $step >= 3 ? 'active' : ''; ?> <?php echo $step > 3 ? 'completed' : ''; ?>">
                <span class="step-number">3</span>
                <span class="step-label">Datenbank</span>
            </div>
            <div class="step <?php echo $step >= 4 ? 'active' : ''; ?> <?php echo $step > 4 ? 'completed' : ''; ?>">
                <span class="step-number">4</span>
                <span class="step-label">Tabellen</span>
            </div>
            <div class="step <?php echo $step >= 5 ? 'active' : ''; ?> <?php echo $step > 5 ? 'completed' : ''; ?>">
                <span class="step-number">5</span>
                <span class="step-label">Admin</span>
            </div>
            <div class="step <?php echo $step >= 6 ? 'active' : ''; ?>">
                <span class="step-number">6</span>
                <span class="step-label">Fertig</span>
            </div>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-error">
            <?php echo htmlspecialchars($error); ?>
        </div>
        <?php endif; ?>

        <div class="content">
            <?php if ($step === 1): ?>
            <!-- Schritt 1: Willkommen -->
            <div class="welcome">
                <h2>Willkommen zur Zeiterfassung!</h2>

                <div class="info-box">
                    <h3>Über dieses Projekt</h3>
                    <p>
                        Diese Zeiterfassungs-Anwendung wurde mit Hilfe von <strong>Claude</strong> (Anthropic AI) entwickelt.
                        Sie bietet eine einfache und intuitive Möglichkeit, Arbeitszeiten zu erfassen,
                        Überstunden zu verwalten und Urlaub zu planen.
                    </p>
                </div>

                <div class="features">
                    <h3>Funktionen</h3>
                    <ul>
                        <li>Zeiterfassung mit Start/Stop-Timer</li>
                        <li>Automatische Pausenberechnung nach deutschem Arbeitsrecht</li>
                        <li>Überstundenverwaltung mit Trend-Ansicht</li>
                        <li>Urlaubsverwaltung mit Feiertags-Berücksichtigung</li>
                        <li>Überstundenabbau-Funktion</li>
                        <li>Homeoffice/Büro-Tracking</li>
                        <li>Export-Funktionen</li>
                    </ul>
                </div>

                <div class="contact-box">
                    <h3>Support & Kontakt</h3>
                    <p>
                        Bei Fragen, Problemen oder Verbesserungsvorschlägen wenden Sie sich bitte an den Entwickler
                        oder erstellen Sie ein Issue im GitHub-Repository.
                    </p>
                </div>

                <div class="actions">
                    <a href="?step=2" class="btn btn-primary">Installation starten</a>
                </div>
            </div>

            <?php elseif ($step === 2): ?>
            <!-- Schritt 2: Systemanforderungen -->
            <h2>Systemanforderungen</h2>
            <p>Bitte stellen Sie sicher, dass Ihr Server die folgenden Anforderungen erfüllt:</p>

            <table class="requirements-table">
                <thead>
                    <tr>
                        <th>Anforderung</th>
                        <th>Status</th>
                        <th>Aktuell</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requirements as $req): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($req['name']); ?></td>
                        <td>
                            <?php if ($req['status']): ?>
                            <span class="status-ok">✓</span>
                            <?php else: ?>
                            <span class="status-error">✗</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($req['current']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <form method="post" class="actions">
                <?php if ($allRequirementsMet): ?>
                <button type="submit" name="check_requirements" class="btn btn-primary">Weiter</button>
                <?php else: ?>
                <p class="warning">Bitte beheben Sie die oben genannten Probleme, bevor Sie fortfahren.</p>
                <a href="?step=2" class="btn btn-secondary">Erneut prüfen</a>
                <?php endif; ?>
            </form>

            <?php elseif ($step === 3): ?>
            <!-- Schritt 3: Datenbankverbindung -->
            <h2>Datenbank-Konfiguration</h2>
            <p>Bitte geben Sie Ihre MySQL/MariaDB-Zugangsdaten ein:</p>

            <form method="post" class="form">
                <div class="form-group">
                    <label for="db_host">Datenbank-Host</label>
                    <input type="text" id="db_host" name="db_host" value="localhost" required>
                    <small>Meist "localhost" oder "127.0.0.1"</small>
                </div>

                <div class="form-group">
                    <label for="db_name">Datenbank-Name</label>
                    <input type="text" id="db_name" name="db_name" value="zeiterfassung" required>
                    <small>Die Datenbank wird automatisch erstellt, falls sie nicht existiert</small>
                </div>

                <div class="form-group">
                    <label for="db_user">Datenbank-Benutzer</label>
                    <input type="text" id="db_user" name="db_user" required>
                </div>

                <div class="form-group">
                    <label for="db_pass">Datenbank-Passwort</label>
                    <input type="password" id="db_pass" name="db_pass">
                </div>

                <div class="actions">
                    <a href="?step=2" class="btn btn-secondary">Zurück</a>
                    <button type="submit" name="test_database" class="btn btn-primary">Verbindung testen & Weiter</button>
                </div>
            </form>

            <?php elseif ($step === 4): ?>
            <!-- Schritt 4: Tabellen erstellen -->
            <h2>Datenbank-Tabellen erstellen</h2>
            <p>Die folgenden Tabellen werden in Ihrer Datenbank erstellt:</p>

            <ul class="table-list">
                <li><strong>users</strong> - Benutzerkonten</li>
                <li><strong>sessions</strong> - Login-Sessions</li>
                <li><strong>time_entries</strong> - Zeiteinträge</li>
                <li><strong>breaks</strong> - Pausen</li>
                <li><strong>absences</strong> - Abwesenheiten (Urlaub, Krankheit, etc.)</li>
                <li><strong>vacation_entitlement</strong> - Urlaubsansprüche</li>
                <li><strong>overtime_balance</strong> - Überstundenguthaben</li>
                <li><strong>holidays</strong> - Feiertage</li>
            </ul>

            <div class="warning-box">
                <strong>Hinweis:</strong> Falls Tabellen bereits existieren, werden sie nicht überschrieben.
            </div>

            <form method="post" class="actions">
                <a href="?step=3" class="btn btn-secondary">Zurück</a>
                <button type="submit" name="create_tables" class="btn btn-primary">Tabellen erstellen</button>
            </form>

            <?php elseif ($step === 5): ?>
            <!-- Schritt 5: Admin-Benutzer -->
            <h2>Administrator-Konto erstellen</h2>
            <p>Erstellen Sie das erste Benutzerkonto mit Administrator-Rechten:</p>

            <form method="post" class="form">
                <div class="form-group">
                    <label for="admin_name">Vollständiger Name</label>
                    <input type="text" id="admin_name" name="admin_name" required>
                </div>

                <div class="form-group">
                    <label for="admin_user">Benutzername</label>
                    <input type="text" id="admin_user" name="admin_user" required pattern="[a-zA-Z0-9_]+" title="Nur Buchstaben, Zahlen und Unterstriche">
                </div>

                <div class="form-group">
                    <label for="admin_email">E-Mail-Adresse</label>
                    <input type="email" id="admin_email" name="admin_email" required>
                </div>

                <div class="form-group">
                    <label for="admin_pass">Passwort</label>
                    <input type="password" id="admin_pass" name="admin_pass" required minlength="8">
                    <small>Mindestens 8 Zeichen</small>
                </div>

                <div class="form-group">
                    <label for="admin_pass_confirm">Passwort bestätigen</label>
                    <input type="password" id="admin_pass_confirm" name="admin_pass_confirm" required>
                </div>

                <div class="actions">
                    <a href="?step=4" class="btn btn-secondary">Zurück</a>
                    <button type="submit" name="create_admin" class="btn btn-primary">Administrator erstellen & Abschließen</button>
                </div>
            </form>

            <?php elseif ($step === 6): ?>
            <!-- Schritt 6: Abschluss -->
            <div class="success-page">
                <div class="success-icon">✓</div>
                <h2>Installation erfolgreich!</h2>
                <p>Die Zeiterfassung wurde erfolgreich installiert und ist einsatzbereit.</p>

                <div class="security-warning">
                    <h3>⚠️ Wichtige Sicherheitshinweise</h3>
                    <p>Bitte führen Sie folgende Schritte aus, um Ihre Installation abzusichern:</p>

                    <div class="code-box">
                        <p><strong>1. Install-Verzeichnis schützen oder löschen:</strong></p>
                        <code>rm -rf <?php echo __DIR__; ?></code>
                        <p>oder</p>
                        <code>chmod 000 <?php echo __DIR__; ?></code>
                    </div>

                    <div class="code-box">
                        <p><strong>2. Config-Datei schützen:</strong></p>
                        <code>chmod 640 <?php echo dirname(__DIR__); ?>/config/database.php</code>
                    </div>

                    <div class="code-box">
                        <p><strong>3. .htaccess prüfen (Apache):</strong></p>
                        <p>Stellen Sie sicher, dass sensible Verzeichnisse geschützt sind.</p>
                    </div>
                </div>

                <div class="actions">
                    <a href="../" class="btn btn-primary btn-large">Zur Anwendung</a>
                </div>

                <div class="footer-note">
                    <p>
                        Entwickelt mit ❤️ und <strong>Claude</strong> (Anthropic AI)<br>
                        <small>Bei Fragen oder Problemen wenden Sie sich an den Entwickler.</small>
                    </p>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
