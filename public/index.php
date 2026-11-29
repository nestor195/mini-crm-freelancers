<?php
/**
 * Front controller: API REST + estáticos.
 * Correr con: php -S localhost:8000 -t public public/index.php
 */

declare(strict_types=1);

$config = file_exists(__DIR__ . '/../config.php')
    ? require __DIR__ . '/../config.php'
    : require __DIR__ . '/../config.example.php';

date_default_timezone_set($config['timezone']);

require __DIR__ . '/../src/Database.php';
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/api.php';

$path   = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

if (!str_starts_with($path, '/api') && $path !== '/' && file_exists(__DIR__ . $path)) {
    return false;
}
if ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/index.html');
    exit;
}

try {
    start_session();
    $pdo = Database::pdo($config);
    route($pdo, $method, $path);
} catch (PDOException $e) {
    json_error('Error de base de datos.', 500);
}

function route(PDO $pdo, string $method, string $path): void
{
    if (!str_starts_with($path, '/api/')) {
        json_error('Endpoint no encontrado.', 404);
    }
    $seg = explode('/', trim(substr($path, 5), '/'));
    $res = $seg[0];
    $id  = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : null;
    $sub = $seg[2] ?? null;

    if ($res === 'login' && $method === 'POST') { api_login($pdo); }
    if ($res === 'me' && $method === 'GET')     { api_me(); }

    require_auth();
    if ($method !== 'GET') { require_csrf(); }

    switch (true) {
        case $res === 'logout' && $method === 'POST':
            api_logout();
        case $res === 'dashboard' && $method === 'GET':
            api_dashboard($pdo);
        case $res === 'clients' && $id === null && $method === 'GET':
            api_clients_list($pdo);
        case $res === 'clients' && $id === null && $method === 'POST':
            api_client_save($pdo, null);
        case $res === 'clients' && $id !== null && $method === 'PUT':
            api_client_save($pdo, $id);
        case $res === 'clients' && $id !== null && $method === 'DELETE':
            api_client_delete($pdo, $id);
        case $res === 'quotes' && $id === null && $method === 'GET':
            api_quotes_list($pdo);
        case $res === 'quotes' && $id !== null && $sub === null && $method === 'GET':
            api_quote_get($pdo, $id);
        case $res === 'quotes' && $id === null && $method === 'POST':
            api_quote_save($pdo, null);
        case $res === 'quotes' && $id !== null && $sub === null && $method === 'PUT':
            api_quote_save($pdo, $id);
        case $res === 'quotes' && $id !== null && $sub === 'status' && $method === 'POST':
            api_quote_status($pdo, $id);
        case $res === 'quotes' && $id !== null && $sub === null && $method === 'DELETE':
            api_quote_delete($pdo, $id);
    }
    json_error('Endpoint no encontrado.', 404);
}
