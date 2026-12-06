<?php

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_REPORTS = 'Informes';

beforeEach(function () {
    cnSetup();
    $this->manager = cnUser('manager');
});

function cnReport(string $query, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->manager)->get('/reports'.$query));
}

dataset('cn_report_ranges', [
    'CN-313 rango normal' => ['CN-313', 'Partición de equivalencia (válida)', 'desde 2026-01-01 hasta 2026-12-31', '?tab=payments&date_from=2026-01-01&date_to=2026-12-31', 'ok'],
    'CN-314 un solo día (desde = hasta)' => ['CN-314', 'Valores límite', 'desde = hasta = 2026-06-15', '?tab=payments&date_from=2026-06-15&date_to=2026-06-15', 'ok'],
    'CN-315 rango invertido por un día' => ['CN-315', 'Valores límite', 'desde 2026-06-16, hasta 2026-06-15', '?tab=payments&date_from=2026-06-16&date_to=2026-06-15', ['date_to']],
    'CN-316 rango invertido' => ['CN-316', 'Partición de equivalencia (inválida)', 'desde 2026-12-31, hasta 2026-01-01', '?tab=payments&date_from=2026-12-31&date_to=2026-01-01', ['date_to']],
    'CN-317 sin filtros (vacío)' => ['CN-317', 'Valores límite (vacío)', 'sin parámetros', '', 'ok'],
    'CN-318 fechas vacías' => ['CN-318', 'Valores límite (vacío)', 'date_from= y date_to= vacíos', '?tab=payments&date_from=&date_to=', 'ok'],
    'CN-319 rango muy amplio' => ['CN-319', 'Valores límite', 'desde 0001-01-01 hasta 9999-12-31', '?tab=payments&date_from=0001-01-01&date_to=9999-12-31', 'ok'],
    'CN-320 solo desde' => ['CN-320', 'Partición de equivalencia (válida)', 'solo date_from', '?tab=payments&date_from=2026-01-01', 'ok'],
    'CN-321 solo hasta' => ['CN-321', 'Partición de equivalencia (válida)', 'solo date_to', '?tab=payments&date_to=2026-01-01', 'ok'],
    'CN-322 fecha con formato inválido' => ['CN-322', 'Partición de equivalencia (inválida)', 'date_from=01/01/2026', '?tab=payments&date_from=01/01/2026', ['date_from']],
    'CN-323 fecha inexistente' => ['CN-323', 'Partición de equivalencia (inválida)', 'date_from=2026-02-30', '?tab=payments&date_from=2026-02-30', ['date_from']],
    'CN-324 asignaciones con rango invertido' => ['CN-324', 'Partición de equivalencia (inválida)', 'asignaciones desde 2026-05-02 hasta 2026-05-01', '?tab=assignments&date_from=2026-05-02&date_to=2026-05-01', ['date_to']],
]);

it('valida los filtros de fecha de los informes', function (string $id, string $technique, string $input, string $query, array|string $expect) {
    cnVerdict(CN_REPORTS, $technique, $id, $input, $expect, cnReport($query));
})->with('cn_report_ranges');

dataset('cn_report_filters', [
    'CN-325 pestaña inexistente' => ['CN-325', 'tab=ventas', ['tab']], 'CN-326 método inválido' => ['CN-326', 'tab=payments&method=tarjeta', ['method']],
    'CN-327 estado de pago inválido' => ['CN-327', 'tab=payments&status=anulado', ['status']], 'CN-328 cobro inexistente' => ['CN-328', 'tab=payments&charge_id=999999', ['charge_id']],
    'CN-329 cobro no numérico' => ['CN-329', 'tab=payments&charge_id=abc', ['charge_id']], 'CN-330 estado de afiliado inválido' => ['CN-330', 'tab=members&member_status=baja', ['member_status']],
    'CN-331 estado de afiliado «todos»' => ['CN-331', 'tab=members&member_status=todos', 'ok'], 'CN-332 línea 0' => ['CN-332', 'tab=assignments&line=0', ['line']],
    'CN-333 línea 1' => ['CN-333', 'tab=assignments&line=1', 'ok'], 'CN-334 método efectivo' => ['CN-334', 'tab=payments&method=efectivo', 'ok'],
]);

it('valida los demás filtros de los informes', function (string $id, string $query, array|string $expect) {
    cnVerdict(CN_REPORTS, 'Partición de equivalencia', $id, "?$query", $expect, cnReport('?'.$query));
})->with('cn_report_filters');

it('CN-335 la exportación respeta la misma validación (rango invertido)', function () {
    $r = $this->actingAs($this->manager)->get('/reports/payments/export?date_from=2026-12-31&date_to=2026-01-01');

    cnCheck(CN_REPORTS, 'Partición de equivalencia (inválida)', 'CN-335', 'exportar pagos con rango invertido', 'no se genera el Excel (redirección con error o 422)', 'HTTP '.$r->getStatusCode().'; '.$r->headers->get('Content-Type'),
        ! str_contains((string) $r->headers->get('Content-Type'), 'spreadsheetml'));
});

it('la exportación válida entrega un .xlsx', function (string $kind, string $id) {
    $r = $this->actingAs($this->manager)->get("/reports/$kind/export");

    cnCheck(CN_REPORTS, 'Partición de equivalencia (válida)', $id, "exportar $kind", 'HTTP 200 application/vnd.openxmlformats...', 'HTTP '.$r->getStatusCode().'; '.$r->headers->get('Content-Type'),
        $r->getStatusCode() === 200 && str_contains((string) $r->headers->get('Content-Type'), 'spreadsheetml'));
})->with([['payments', 'CN-336'], ['members', 'CN-337'], ['assignments', 'CN-338']]);

it('permisos de informes por rol', function (string $role, int $status, string $id) {
    cnVerdict(CN_REPORTS, 'Partición de equivalencia (rol)', $id, "rol $role abre /reports", $status, cnReport('', cnUser($role)));
})->with([['manager', 200, 'CN-339'], ['admin', 403, 'CN-340'], ['secretary', 403, 'CN-341'], ['member', 403, 'CN-342']]);
