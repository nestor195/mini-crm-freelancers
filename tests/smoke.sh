#!/usr/bin/env bash
# Prueba de humo de la API (requiere php y curl). Usa una base SQLite temporal.
#   bash tests/smoke.sh
set -u
cd "$(dirname "$0")/.."
PHP=${PHP:-php}
PORT=${PORT:-8111}
DB=$(mktemp -u /tmp/crm-smoke-XXXXXX.sqlite)
export CRM_SQLITE_PATH=$DB
$PHP -S localhost:$PORT -t public public/index.php >/dev/null 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -f "$DB" /tmp/crm-smoke-cj' EXIT
sleep 1
B=http://localhost:$PORT/api
CJ=/tmp/crm-smoke-cj; rm -f $CJ
pass=0; fail=0
jget() { python3 -c "import sys,json; d=json.load(sys.stdin); print(eval(sys.argv[1]))" "$1"; }
check() { # nombre esperado obtenido
  if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "ok   - $1"; else fail=$((fail+1)); echo "FAIL - $1 (esperado '$2', obtenido '$3')"; fi
}
code() { curl -s -o /tmp/crm-smoke-out -w '%{http_code}' -b $CJ -c $CJ "$@"; }
req() { local m=$1 p=$2 d=${3:-}; if [ -n "$d" ]; then code -X $m -H "X-CSRF-Token: $T" -H 'Content-Type: application/json' -d "$d" $B$p; else code -X $m -H "X-CSRF-Token: $T" $B$p; fi; }
out() { cat /tmp/crm-smoke-out; }
val() { code "$1" >/dev/null; out | jget "$2"; } # GET y extrae un valor del JSON
T=""

check "sin sesión => 401" 401 "$(code $B/clients)"
check "login incorrecto => 401" 401 "$(code -X POST -d '{"email":"demo@demo.local","password":"x"}' $B/login)"
check "login correcto => 200" 200 "$(code -X POST -d '{"email":"demo@demo.local","password":"demo1234"}' $B/login)"
T=$(out | jget "d['csrf']")
check "escritura sin CSRF => 403" 403 "$(code -X POST -d '{"name":"A"}' $B/clients)"
check "clientes de ejemplo = 8" 8 "$(val $B/clients "len(d['clients'])")"
check "crear cliente => 201" 201 "$(req POST /clients '{"name":"Cliente Prueba","email":"prueba@example.com"}')"
CID=$(out | jget "d['id']")
check "cliente sin nombre => 422" 422 "$(req POST /clients '{"name":""}')"
check "cliente con email inválido => 422" 422 "$(req POST /clients '{"name":"Z","email":"nope"}')"
check "editar cliente => 200" 200 "$(req PUT /clients/$CID '{"name":"Cliente Prueba 2"}')"
check "editar cliente inexistente => 404" 404 "$(req PUT /clients/99999 '{"name":"X"}')"
check "búsqueda de clientes" 1 "$(val "$B/clients?q=Prueba%202" "len(d['clients'])")"

Q='{"client_id":'$CID',"title":"Demo","issued_on":"2026-01-10","valid_until":"2026-02-10","items":[{"description":"A","qty":2,"unit_price":1000},{"description":"B","qty":1,"unit_price":500.5}]}'
check "crear presupuesto => 201" 201 "$(req POST /quotes "$Q")"
QID=$(out | jget "d['id']")
check "total calculado" 2500.5 "$(val $B/quotes/$QID "d['quote']['total']")"
check "presupuesto sin ítems => 422" 422 "$(req POST /quotes '{"client_id":'$CID',"title":"X","issued_on":"2026-01-10","valid_until":"2026-02-10","items":[]}')"
check "validez anterior a emisión => 422" 422 "$(req POST /quotes '{"client_id":'$CID',"title":"X","issued_on":"2026-03-10","valid_until":"2026-02-10","items":[{"description":"A","qty":1,"unit_price":1}]}')"
check "cliente inexistente => 422" 422 "$(req POST /quotes '{"client_id":99999,"title":"X","issued_on":"2026-01-10","valid_until":"2026-02-10","items":[{"description":"A","qty":1,"unit_price":1}]}')"
check "editar borrador => 200" 200 "$(req PUT /quotes/$QID "${Q/Demo/Demo editado}")"
check "borrador -> aceptado no permitido => 409" 409 "$(req POST /quotes/$QID/status '{"status":"aceptado"}')"
check "borrador -> enviado => 200" 200 "$(req POST /quotes/$QID/status '{"status":"enviado"}')"
check "editar enviado => 409" 409 "$(req PUT /quotes/$QID "$Q")"
check "enviado -> aceptado => 200" 200 "$(req POST /quotes/$QID/status '{"status":"aceptado"}')"
check "aceptado es final => 409" 409 "$(req POST /quotes/$QID/status '{"status":"borrador"}')"
check "estado inválido => 422" 422 "$(req POST /quotes/$QID/status '{"status":"xyz"}')"
check "filtro por estado" 1 "$(val "$B/quotes?client_id=$CID&status=aceptado" "len(d['quotes'])")"
check "dashboard 200" 200 "$(code $B/dashboard)"
check "dashboard suma el aceptado nuevo" True "$(out | jget "d['by_status']['aceptado']['total'] > 1585000")"
check "borrar cliente => 200" 200 "$(req DELETE /clients/$CID)"
check "presupuesto borrado en cascada => 404" 404 "$(code $B/quotes/$QID)"
check "logout => 200" 200 "$(req POST /logout '{}')"
check "tras logout => 401" 401 "$(code $B/clients)"

echo; echo "$pass pasaron, $fail fallaron"
[ $fail -eq 0 ]
