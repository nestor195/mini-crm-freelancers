<?php
/** Respuestas JSON, lectura del body, sesión y validaciones. */

const STATUSES = ['borrador', 'enviado', 'aceptado', 'rechazado'];

// Transiciones permitidas de estado de un presupuesto
const TRANSITIONS = [
    'borrador'  => ['enviado'],
    'enviado'   => ['aceptado', 'rechazado', 'borrador'],
    'aceptado'  => [],
    'rechazado' => ['borrador'],
];

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $msg, int $code = 400, array $extra = []): void
{
    json_out(['error' => $msg] + $extra, $code);
}

function body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('El cuerpo debe ser JSON válido.');
    }
    return $data;
}

function start_session(): void
{
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_name('crm_sid');
    session_start();
}

function require_auth(): array
{
    if (empty($_SESSION['user'])) {
        json_error('Iniciá sesión para continuar.', 401);
    }
    return $_SESSION['user'];
}

/** Las escrituras exigen el token CSRF que devuelve /api/me y /api/login. */
function require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $real = $_SESSION['csrf'] ?? '';
    if ($real === '' || !hash_equals($real, $sent)) {
        json_error('Token CSRF inválido. Recargá la página.', 403);
    }
}

function str_field(array $d, string $key, int $max, bool $required = false): string
{
    $v = trim((string)($d[$key] ?? ''));
    if ($required && $v === '') {
        json_error("El campo '$key' es obligatorio.", 422);
    }
    if (mb_strlen($v) > $max) {
        json_error("El campo '$key' supera $max caracteres.", 422);
    }
    return $v;
}

function date_field(array $d, string $key): string
{
    $v = (string)($d[$key] ?? '');
    $dt = DateTime::createFromFormat('Y-m-d', $v);
    if (!$dt || $dt->format('Y-m-d') !== $v) {
        json_error("El campo '$key' debe tener formato AAAA-MM-DD.", 422);
    }
    return $v;
}

/** Valida y normaliza los ítems de un presupuesto. */
function items_field(array $d): array
{
    $items = $d['items'] ?? null;
    if (!is_array($items) || count($items) === 0 || count($items) > 50) {
        json_error('El presupuesto necesita entre 1 y 50 ítems.', 422);
    }
    $out = [];
    foreach ($items as $it) {
        $desc  = trim((string)($it['description'] ?? ''));
        $qty   = $it['qty'] ?? null;
        $price = $it['unit_price'] ?? null;
        if ($desc === '' || mb_strlen($desc) > 255) {
            json_error('Cada ítem necesita una descripción (máx. 255).', 422);
        }
        if (!is_numeric($qty) || $qty <= 0 || $qty > 100000) {
            json_error('La cantidad de cada ítem debe ser mayor a 0.', 422);
        }
        if (!is_numeric($price) || $price < 0 || $price > 100000000) {
            json_error('El precio de cada ítem debe ser 0 o más.', 422);
        }
        $out[] = ['description' => $desc, 'qty' => (float)$qty, 'unit_price' => (float)$price];
    }
    return $out;
}
