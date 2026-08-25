<?php
/**
 * includes/db.php
 * توابع اتصال به دیتابیس با استفاده از PDO (امن‌تر و دارای prepared statements)
 */

require_once __DIR__ . '/../config.php';

/**
 * اتصال به دیتابیس پنل (radius_panel)
 */
function getPanelDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . PANEL_DB_HOST . ';dbname=' . PANEL_DB_NAME . ';charset=utf8mb4',
                PANEL_DB_USER,
                PANEL_DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('Panel DB connection failed: ' . $e->getMessage());
            die(__('db_panel_error'));
        }
    }
    return $pdo;
}

/**
 * اتصال به دیتابیس RADIUS (radcheck, radacct, ...)
 */
function getRadiusDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . RADIUS_DB_HOST . ';dbname=' . RADIUS_DB_NAME . ';charset=utf8mb4',
                RADIUS_DB_USER,
                RADIUS_DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('Radius DB connection failed: ' . $e->getMessage());
            die(__('db_radius_error'));
        }
    }
    return $pdo;
}
