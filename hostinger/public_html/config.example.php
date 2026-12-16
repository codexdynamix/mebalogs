<?php
/**
 * Hostinger MySQL Configuration Template
 *
 * 1. Copy this file to config.php in the same directory.
 * 2. Fill in the MySQL database details from Hostinger hPanel -> Databases -> MySQL Databases.
 * 3. Keep config.php private (direct HTTP access is blocked by .htaccess).
 */

return [
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => '',
    'DB_USER' => '',
    'DB_PASS' => '',
    'DB_CHARSET' => 'utf8mb4',
    'WORKSPACE_ID' => 'meba-default',
    'UPLOAD_DIR' => __DIR__ . '/storage/uploads',
];
