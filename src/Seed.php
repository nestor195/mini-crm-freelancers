<?php
/**
 * Datos de ejemplo (ficticios). Las fechas son relativas a hoy para que
 * el panel siempre muestre actividad reciente.
 * Usuario demo: demo@demo.local / demo1234 (solo para la demo local).
 */

final class Seed
{
    public static function run(PDO $pdo): void
    {
        $day = fn(int $offset) => date('Y-m-d', strtotime("$offset days"));

        $pdo->prepare('INSERT INTO users (email, name, password_hash) VALUES (?,?,?)')
            ->execute(['demo@demo.local', 'Usuario Demo', password_hash('demo1234', PASSWORD_DEFAULT)]);

        $clients = [
            ['Lucía Fernández', 'Estudio Brújula',  'lucia@estudiobrujula.example', '351 555-0101', 'Rediseño de sitio y mantenimiento mensual.'],
            ['Martín Gómez',    'Ferretería Gómez', 'martin@ferregomez.example',    '351 555-0102', 'Quiere sistema de stock simple.'],
            ['Carla Ruiz',      'Clínica del Sur',  'carla@clinicadelsur.example',  '351 555-0103', 'Turnos online e integración con agenda.'],
            ['Diego Paz',       'Paz Logística',    'diego@pazlogistica.example',   '351 555-0104', ''],
            ['Sofía Luna',      'Luna Cosmética',   'sofia@lunacosmetica.example',  '351 555-0105', 'Tienda online chica.'],
            ['Andrés Vera',     '',                 'andres.vera@example.com',      '351 555-0106', 'Cliente particular.'],
            ['Julieta Moreno',  'Moreno & Asoc.',   'julieta@morenoasoc.example',   '351 555-0107', 'Panel de reportes internos.'],
            ['Pablo Ledesma',   'Ledesma Eventos',  'pablo@ledesmaeventos.example', '351 555-0108', ''],
        ];
        $ic = $pdo->prepare('INSERT INTO clients (name, company, email, phone, notes, created_at) VALUES (?,?,?,?,?,?)');
        foreach ($clients as $i => $c) {
            $ic->execute([...$c, $day(-200 + $i * 9)]);
        }

        // [cliente, título, estado, emisión (días atrás), validez (días desde emisión), decisión (días atrás), ítems]
        $quotes = [
            [1, 'Rediseño sitio institucional',    'aceptado',  -165, 30, -150, [['Diseño y maquetado', 1, 180000], ['Formulario de contacto', 1, 25000]]],
            [1, 'Mantenimiento mensual (3 meses)', 'aceptado',  -140, 30, -128, [['Mantenimiento mensual', 3, 35000]]],
            [2, 'Sistema de stock',                'aceptado',  -125, 30, -110, [['Módulo de productos', 1, 120000], ['Reportes de stock', 1, 60000], ['Capacitación', 2, 15000]]],
            [3, 'Turnos online',                   'aceptado',   -95, 30,  -80, [['API de turnos', 1, 220000], ['Panel de administración', 1, 90000]]],
            [4, 'Seguimiento de envíos',           'rechazado', -100, 30,  -85, [['Desarrollo a medida', 1, 450000]]],
            [5, 'Tienda online',                   'aceptado',   -70, 30,  -55, [['Catálogo y carrito', 1, 260000], ['Integración de pagos', 1, 80000]]],
            [6, 'Landing page',                    'aceptado',   -60, 15,  -52, [['Landing page', 1, 70000]]],
            [7, 'Panel de reportes internos',      'aceptado',   -45, 30,  -33, [['Importación de planillas', 1, 140000], ['Gráficos y exportación', 1, 110000]]],
            [3, 'Integración con agenda',          'aceptado',   -40, 30,  -26, [['Integración calendario', 1, 95000]]],
            [8, 'Sitio de eventos',                'rechazado',  -38, 30,  -20, [['Sitio con galería', 1, 150000]]],
            [2, 'Facturación electrónica',         'enviado',    -25, 30,    0, [['Integración', 1, 210000], ['Pruebas', 1, 40000]]],
            [5, 'Mejoras en tienda',               'enviado',    -50, 20,    0, [['Cupones de descuento', 1, 55000], ['Envíos por zona', 1, 65000]]],
            [7, 'Nuevo tablero de métricas',       'enviado',    -12, 30,    0, [['Tablero', 1, 175000]]],
            [1, 'Blog con panel de edición',       'enviado',     -6, 30,    0, [['Blog', 1, 130000], ['Editor de artículos', 1, 60000]]],
            [4, 'App de repartos (versión chica)', 'borrador',    -3, 30,    0, [['Alta de repartos', 1, 180000]]],
            [6, 'Mantenimiento anual',             'borrador',    -1, 30,    0, [['Mantenimiento mensual', 12, 20000]]],
        ];
        $iq = $pdo->prepare('INSERT INTO quotes (client_id, number, title, status, issued_on, valid_until, decided_on) VALUES (?,?,?,?,?,?,?)');
        $ii = $pdo->prepare('INSERT INTO quote_items (quote_id, description, qty, unit_price) VALUES (?,?,?,?)');
        $counter = [];
        foreach ($quotes as [$cid, $title, $status, $issuedOff, $validDays, $decOff, $items]) {
            $issued = $day($issuedOff);
            $year = substr($issued, 0, 4);
            $counter[$year] = ($counter[$year] ?? 0) + 1;
            $number = sprintf('P-%s-%03d', $year, $counter[$year]);
            $valid = date('Y-m-d', strtotime("$issued +$validDays days"));
            $decided = in_array($status, ['aceptado', 'rechazado'], true) ? $day($decOff) : null;
            $iq->execute([$cid, $number, $title, $status, $issued, $valid, $decided]);
            $qid = (int)$pdo->lastInsertId();
            foreach ($items as [$desc, $qty, $price]) {
                $ii->execute([$qid, $desc, $qty, $price]);
            }
        }
    }
}
