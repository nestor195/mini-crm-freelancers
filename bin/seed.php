<?php
/**
 * Carga datos de ejemplo en una base ya creada (útil con MySQL):
 *   php bin/seed.php
 */
$config = file_exists(__DIR__ . '/../config.php')
    ? require __DIR__ . '/../config.php'
    : require __DIR__ . '/../config.example.php';
date_default_timezone_set($config['timezone']);
require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/Seed.php';
$pdo = Database::pdo($config);
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    fwrite(STDERR, "La base ya tiene datos. No se cargó nada.\n");
    exit(1);
}
Seed::run($pdo);
echo "Datos de ejemplo cargados.\n";
