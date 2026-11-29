<?php
/** Handlers de la API. */

// ---------- Sesión ----------

function api_login(PDO $pdo): void
{
    $d = body();
    $email = strtolower(trim((string)($d['email'] ?? '')));
    $pass  = (string)($d['password'] ?? '');
    $st = $pdo->prepare('SELECT id, email, name, password_hash FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if (!$u || !password_verify($pass, $u['password_hash'])) {
        json_error('Email o contraseña incorrectos.', 401);
    }
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id'], 'email' => $u['email'], 'name' => $u['name']];
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    json_out(['user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']]);
}

function api_me(): void
{
    if (empty($_SESSION['user'])) {
        json_error('Sin sesión.', 401);
    }
    json_out(['user' => $_SESSION['user'], 'csrf' => $_SESSION['csrf']]);
}

function api_logout(): void
{
    $_SESSION = [];
    session_destroy();
    json_out(['ok' => true]);
}

// ---------- Clientes ----------

function api_clients_list(PDO $pdo): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    $sql = "SELECT c.id, c.name, c.company, c.email, c.phone, c.notes, c.created_at,
                   (SELECT COUNT(*) FROM quotes q WHERE q.client_id = c.id) AS quotes_count,
                   (SELECT COALESCE(SUM(i.qty * i.unit_price), 0)
                      FROM quotes q JOIN quote_items i ON i.quote_id = q.id
                     WHERE q.client_id = c.id AND q.status = 'aceptado') AS accepted_total
              FROM clients c";
    $args = [];
    if ($q !== '') {
        $sql .= ' WHERE c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ?';
        $args = ["%$q%", "%$q%", "%$q%"];
    }
    $sql .= ' ORDER BY c.name';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['quotes_count'] = (int)$r['quotes_count'];
        $r['accepted_total'] = (float)$r['accepted_total'];
    }
    json_out(['clients' => $rows]);
}

function api_client_save(PDO $pdo, ?int $id): void
{
    $d = body();
    $name    = str_field($d, 'name', 120, true);
    $company = str_field($d, 'company', 120);
    $email   = str_field($d, 'email', 190);
    $phone   = str_field($d, 'phone', 60);
    $notes   = str_field($d, 'notes', 2000);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        json_error('El email no es válido.', 422);
    }
    if ($id === null) {
        $st = $pdo->prepare('INSERT INTO clients (name, company, email, phone, notes, created_at) VALUES (?,?,?,?,?,?)');
        $st->execute([$name, $company, $email, $phone, $notes, date('Y-m-d')]);
        json_out(['id' => (int)$pdo->lastInsertId()], 201);
    }
    $st = $pdo->prepare('UPDATE clients SET name=?, company=?, email=?, phone=?, notes=? WHERE id=?');
    $st->execute([$name, $company, $email, $phone, $notes, $id]);
    if (!client_exists($pdo, $id)) {
        json_error('Cliente no encontrado.', 404);
    }
    json_out(['id' => $id]);
}

function client_exists(PDO $pdo, int $id): bool
{
    $st = $pdo->prepare('SELECT 1 FROM clients WHERE id = ?');
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

function api_client_delete(PDO $pdo, int $id): void
{
    if (!client_exists($pdo, $id)) {
        json_error('Cliente no encontrado.', 404);
    }
    // Los presupuestos del cliente se borran en cascada.
    $pdo->prepare('DELETE FROM clients WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);
}

// ---------- Presupuestos ----------

const QUOTE_SELECT = "SELECT q.id, q.number, q.title, q.status, q.issued_on, q.valid_until, q.decided_on,
        q.client_id, c.name AS client_name, c.company AS client_company,
        (SELECT COALESCE(SUM(i.qty * i.unit_price), 0) FROM quote_items i WHERE i.quote_id = q.id) AS total
    FROM quotes q JOIN clients c ON c.id = q.client_id";

function quote_row(array $r): array
{
    $r['id'] = (int)$r['id'];
    $r['client_id'] = (int)$r['client_id'];
    $r['total'] = (float)$r['total'];
    $r['expired'] = $r['status'] === 'enviado' && $r['valid_until'] < date('Y-m-d');
    return $r;
}

function api_quotes_list(PDO $pdo): void
{
    $where = [];
    $args = [];
    $status = (string)($_GET['status'] ?? '');
    if ($status !== '') {
        if (!in_array($status, STATUSES, true)) {
            json_error('Estado inválido.', 422);
        }
        $where[] = 'q.status = ?';
        $args[] = $status;
    }
    if (isset($_GET['client_id']) && ctype_digit((string)$_GET['client_id'])) {
        $where[] = 'q.client_id = ?';
        $args[] = (int)$_GET['client_id'];
    }
    $sql = QUOTE_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY q.issued_on DESC, q.id DESC';
    $st = $pdo->prepare($sql);
    $st->execute($args);
    json_out(['quotes' => array_map('quote_row', $st->fetchAll())]);
}

function api_quote_get(PDO $pdo, int $id): void
{
    $st = $pdo->prepare(QUOTE_SELECT . ' WHERE q.id = ?');
    $st->execute([$id]);
    $q = $st->fetch();
    if (!$q) {
        json_error('Presupuesto no encontrado.', 404);
    }
    $it = $pdo->prepare('SELECT description, qty, unit_price FROM quote_items WHERE quote_id = ? ORDER BY id');
    $it->execute([$id]);
    $items = $it->fetchAll();
    foreach ($items as &$i) {
        $i['qty'] = (float)$i['qty'];
        $i['unit_price'] = (float)$i['unit_price'];
    }
    json_out(['quote' => quote_row($q) + ['items' => $items]]);
}

function api_quote_save(PDO $pdo, ?int $id): void
{
    $d = body();
    $clientId = (int)($d['client_id'] ?? 0);
    $title    = str_field($d, 'title', 190, true);
    $issued   = date_field($d, 'issued_on');
    $valid    = date_field($d, 'valid_until');
    $items    = items_field($d);
    if (!client_exists($pdo, $clientId)) {
        json_error('El cliente indicado no existe.', 422);
    }
    if ($valid < $issued) {
        json_error('La validez no puede ser anterior a la emisión.', 422);
    }

    $pdo->beginTransaction();
    try {
        if ($id === null) {
            $year = substr($issued, 0, 4);
            $st = $pdo->prepare('SELECT COUNT(*) FROM quotes WHERE number LIKE ?');
            $st->execute(["P-$year-%"]);
            $number = sprintf('P-%s-%03d', $year, (int)$st->fetchColumn() + 1);
            $st = $pdo->prepare('INSERT INTO quotes (client_id, number, title, status, issued_on, valid_until) VALUES (?,?,?,?,?,?)');
            $st->execute([$clientId, $number, $title, 'borrador', $issued, $valid]);
            $id = (int)$pdo->lastInsertId();
            $code = 201;
        } else {
            $st = $pdo->prepare('SELECT status FROM quotes WHERE id = ?');
            $st->execute([$id]);
            $status = $st->fetchColumn();
            if ($status === false) {
                $pdo->rollBack();
                json_error('Presupuesto no encontrado.', 404);
            }
            if ($status !== 'borrador') {
                $pdo->rollBack();
                json_error('Solo se pueden editar presupuestos en borrador.', 409);
            }
            $pdo->prepare('UPDATE quotes SET client_id=?, title=?, issued_on=?, valid_until=? WHERE id=?')
                ->execute([$clientId, $title, $issued, $valid, $id]);
            $pdo->prepare('DELETE FROM quote_items WHERE quote_id = ?')->execute([$id]);
            $code = 200;
        }
        $ins = $pdo->prepare('INSERT INTO quote_items (quote_id, description, qty, unit_price) VALUES (?,?,?,?)');
        foreach ($items as $i) {
            $ins->execute([$id, $i['description'], $i['qty'], $i['unit_price']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    json_out(['id' => $id], $code);
}

function api_quote_status(PDO $pdo, int $id): void
{
    $d = body();
    $new = (string)($d['status'] ?? '');
    if (!in_array($new, STATUSES, true)) {
        json_error('Estado inválido.', 422);
    }
    $st = $pdo->prepare('SELECT status FROM quotes WHERE id = ?');
    $st->execute([$id]);
    $cur = $st->fetchColumn();
    if ($cur === false) {
        json_error('Presupuesto no encontrado.', 404);
    }
    if (!in_array($new, TRANSITIONS[$cur], true)) {
        json_error("No se puede pasar de '$cur' a '$new'.", 409);
    }
    $decided = in_array($new, ['aceptado', 'rechazado'], true) ? date('Y-m-d') : null;
    $pdo->prepare('UPDATE quotes SET status = ?, decided_on = ? WHERE id = ?')->execute([$new, $decided, $id]);
    json_out(['id' => $id, 'status' => $new]);
}

function api_quote_delete(PDO $pdo, int $id): void
{
    $st = $pdo->prepare('DELETE FROM quotes WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        json_error('Presupuesto no encontrado.', 404);
    }
    json_out(['ok' => true]);
}

// ---------- Panel ----------

function api_dashboard(PDO $pdo): void
{
    $by = [];
    foreach (STATUSES as $s) {
        $by[$s] = ['count' => 0, 'total' => 0.0];
    }
    $expired = 0;
    $monthly = [];
    $perClient = [];
    foreach ($pdo->query(QUOTE_SELECT)->fetchAll() as $r) {
        $r = quote_row($r);
        $by[$r['status']]['count']++;
        $by[$r['status']]['total'] += $r['total'];
        if ($r['expired']) {
            $expired++;
        }
        if ($r['status'] === 'aceptado') {
            $m = substr((string)$r['decided_on'], 0, 7);
            $monthly[$m] = ($monthly[$m] ?? 0) + $r['total'];
            $perClient[$r['client_name']] = ($perClient[$r['client_name']] ?? 0) + $r['total'];
        }
    }
    // Últimos 6 meses (incluye meses en cero)
    $months = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = date('Y-m', strtotime("first day of -$i month"));
        $months[] = ['month' => $m, 'total' => round($monthly[$m] ?? 0, 2)];
    }
    arsort($perClient);
    $top = [];
    foreach (array_slice($perClient, 0, 5, true) as $name => $total) {
        $top[] = ['client' => $name, 'total' => round($total, 2)];
    }
    $decided = $by['aceptado']['count'] + $by['rechazado']['count'];
    $clients = (int)$pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn();
    json_out([
        'clients'        => $clients,
        'by_status'      => $by,
        'expired_sent'   => $expired,
        'conversion_pct' => $decided > 0 ? round($by['aceptado']['count'] * 100 / $decided, 1) : null,
        'pipeline_total' => round($by['enviado']['total'], 2),
        'monthly'        => $months,
        'top_clients'    => $top,
    ]);
}
