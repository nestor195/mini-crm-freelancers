<?php
/**
 * Configuración de la app.
 * Copiá este archivo a config.php y ajustá los valores.
 */

return [
    'timezone' => 'America/Argentina/Cordoba',

    // 'sqlite' = modo demo (cero instalación, se crea solo en data/crm.sqlite)
    // 'mysql'  = usa el esquema de sql/schema.mysql.sql
    'db_driver' => 'sqlite',

    'mysql' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'dbname'  => 'minicrm',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'sqlite_path' => getenv('CRM_SQLITE_PATH') ?: __DIR__ . '/data/crm.sqlite',
];
