<?php
// Salin file ini sebagai config/database.php dan sesuaikan kredensial
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'mte_portal');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'Portal Tesis v2 - Magister Teknik Elektro Unsoed');
define('UPLOAD_BASE_DIR', realpath(__DIR__ . '/../uploads') ?: (__DIR__ . '/../uploads'));

function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
