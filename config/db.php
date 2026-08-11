<?php
/**
 * Aarya IMS: Smile Hospitality
 * Database configuration — edit credentials to match your environment.
 * All database access goes through db() (PDO with prepared statements).
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'aarya_ims');
define('DB_USER', 'root');
define('DB_PASS', '');

/**
 * PDO singleton — utf8mb4, exceptions, real prepared statements.
 * NEVER interpolate user input into SQL; always use placeholders.
 */
function db(): PDO
{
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
