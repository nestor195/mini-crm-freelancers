# Mini CRM para freelancers

Proyecto personal de demostración: un CRM chico hecho con **PHP + MySQL** y
**JavaScript vanilla** (sin frameworks) para llevar **clientes**, **presupuestos**
y sus **estados**, con **login** y un **panel** con métricas.

> Proyecto demo construido como pieza de portfolio. No es un producto en
> producción, no contiene código de terceros ni datos reales: todos los clientes,
> mails y montos de ejemplo son ficticios.

**Demo online:** [mini-crm.great-site.net](https://mini-crm.great-site.net) —
PHP + MySQL corriendo en un hosting gratuito. Entrá con `demo@demo.local` /
`demo1234`. Los datos que cargues quedan guardados, así que no uses datos reales.

## Capturas

| Panel | Presupuestos |
|---|---|
| ![Panel](screenshots/panel.png) | ![Presupuestos](screenshots/presupuestos.png) |

| Clientes | Nuevo presupuesto |
|---|---|
| ![Clientes](screenshots/clientes.png) | ![Nuevo presupuesto](screenshots/nuevo-presupuesto.png) |

## Qué hace

- **Login** con sesión de PHP (contraseñas con `password_hash`, cookie `HttpOnly`, token CSRF en cada escritura).
- **Clientes**: alta, edición, borrado y búsqueda por nombre, empresa o email.
- **Presupuestos** con ítems (descripción, cantidad, precio), total calculado y fecha de validez.
- **Estados** con flujo controlado: `borrador → enviado → aceptado / rechazado`.
  Solo se edita un borrador; un presupuesto aceptado queda cerrado. Un presupuesto
  enviado cuya validez pasó se marca como **vencido**.
- **Panel**: clientes, total aceptado, monto en negociación, tasa de conversión,
  aceptados por mes (últimos 6 meses) y mejores clientes.

## Stack

- **PHP 8+** sin framework, PDO con consultas preparadas
- **MySQL 8** / MariaDB (modo demo con **SQLite**, sin instalar nada)
- **JavaScript vanilla** + HTML/CSS (gráficos hechos con CSS, sin librerías)
- Servidor embebido de PHP para correrlo local

## Estructura

```
mini-crm-freelancers/
├── public/              # Única carpeta pública
│   ├── index.php        # Router de la API y servidor de estáticos
│   ├── index.html       # Login + panel + clientes + presupuestos
│   ├── app.js
│   └── styles.css
├── src/
│   ├── Database.php     # Conexión PDO (MySQL o SQLite)
│   ├── api.php          # Handlers de la API
│   ├── helpers.php      # JSON, sesión, CSRF y validaciones
│   └── Seed.php         # Datos de ejemplo (ficticios)
├── sql/
│   ├── schema.mysql.sql
│   └── schema.sqlite.sql
├── bin/seed.php         # Carga los datos de ejemplo (para MySQL)
├── tests/smoke.sh       # Prueba de humo de la API
├── config.example.php   # Copiar a config.php
└── data/                # Se crea solo en modo SQLite
```

## Cómo correrlo

### Opción A: demo rápida con SQLite (cero instalación)

```bash
php -S localhost:8000 -t public public/index.php
```

Abrí http://localhost:8000. La base se crea sola con datos de ejemplo.
Usuario de la demo: `demo@demo.local` / `demo1234` (ficticio, solo para uso local).

### Opción B: con MySQL

```bash
mysql -u root -p < sql/schema.mysql.sql
cp config.example.php config.php
# editar config.php: db_driver => 'mysql' y credenciales
php bin/seed.php
php -S localhost:8000 -t public public/index.php
```

## API

Todas las rutas responden JSON. Salvo `login` y `me`, requieren sesión; las que
escriben requieren el header `X-CSRF-Token` que devuelve `login`.

| Método | Ruta | Descripción |
|---|---|---|
| POST | `/api/login` | Inicia sesión (`email`, `password`) |
| GET | `/api/me` | Usuario actual y token CSRF |
| POST | `/api/logout` | Cierra sesión |
| GET | `/api/dashboard` | Métricas del panel |
| GET / POST | `/api/clients` | Listar (`?q=`) / crear |
| PUT / DELETE | `/api/clients/{id}` | Editar / borrar (borra sus presupuestos) |
| GET / POST | `/api/quotes` | Listar (`?status=`, `?client_id=`) / crear |
| GET / PUT / DELETE | `/api/quotes/{id}` | Detalle / editar borrador / borrar |
| POST | `/api/quotes/{id}/status` | Cambiar estado (`{"status": "enviado"}`) |

## Qué se probó (y qué no)

- `bash tests/smoke.sh` corre 30 chequeos contra la API en SQLite: sesión, CSRF,
  validaciones, alta/edición/borrado, transiciones de estado, cascada y panel.
  Resultado de la última corrida: **30 de 30 OK** (PHP 8.5).
- El front se revisó a mano en Chrome (las capturas de arriba son de esa corrida).
- **El esquema de MySQL no fue probado corriendo contra un servidor MySQL**;
  el flujo completo se verificó solo en SQLite. Si lo corrés con MySQL y algo
  falla, es un bug de este proyecto.

## Limitaciones conocidas

- Un solo usuario de demo, sin alta de usuarios ni recuperación de contraseña.
- Sin límite de intentos de login.
- Sin paginación en los listados (pensado para pocos cientos de registros).
- Sin exportación a PDF de los presupuestos.

## Licencia

MIT. Ver [LICENSE](LICENSE).
