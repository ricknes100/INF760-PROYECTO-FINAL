<?php

/*
 * Resume el registro de la caja negra (BLACKBOX_LOG, una línea JSON por caso) en docs/pruebas/caja-negra.json:
 * todos los casos (entrada, esperado, obtenido, estado) y el resumen por módulo (técnica, total, OK, FAIL, estado).
 *
 *   php docs/pruebas/scripts/blackbox-summary.php <registro.jsonl>
 */
$root = dirname(__DIR__, 3);
$src = $argv[1] ?? getenv('BLACKBOX_LOG');
if (! $src || ! is_file($src)) {
    fwrite(STDERR, "Falta el registro .jsonl\n");
    exit(1);
}

$cases = array_map(fn ($l) => json_decode($l, true), array_filter(file($src, FILE_IGNORE_NEW_LINES)));
usort($cases, fn ($a, $b) => (int) substr($a['id'], 3) <=> (int) substr($b['id'], 3));

$ids = array_column($cases, 'id');
$dupes = array_keys(array_filter(array_count_values($ids), fn ($n) => $n > 1));

$modules = [];
foreach ($cases as $c) {
    $m = &$modules[$c['modulo']];
    $m['modulo'] = $c['modulo'];
    $m['tecnicas'][$c['tecnica']] = true;
    $m['total'] = ($m['total'] ?? 0) + 1;
    $m['ok'] = ($m['ok'] ?? 0) + ($c['estado'] === 'OK' ? 1 : 0);
    $m['fail'] = ($m['fail'] ?? 0) + ($c['estado'] === 'OK' ? 0 : 1);
    $m['fallidos'][] = $c['estado'] === 'OK' ? null : $c['id'];
    unset($m);
}

$summary = array_map(function ($m) {
    $tech = array_keys($m['tecnicas']);
    // Técnica principal = nombre base sin el paréntesis.
    $base = array_values(array_unique(array_map(fn ($t) => trim(preg_replace('/\s*\(.*\)/', '', $t)), $tech)));

    return [
        'modulo' => $m['modulo'], 'tecnica' => implode(' + ', $base), 'total' => $m['total'], 'ok' => $m['ok'], 'fail' => $m['fail'],
        'casos_fallidos' => array_values(array_filter($m['fallidos'])),
        'estado_general' => $m['fail'] === 0 ? 'APROBADO' : 'CON FALLAS',
    ];
}, array_values($modules));

$out = [
    'comando' => 'BLACKBOX_LOG=<archivo.jsonl> php vendor/bin/pest tests/Feature/BlackBox --log-junit=docs/pruebas/junit-blackbox.xml',
    'total' => count($cases), 'ok' => count(array_filter($cases, fn ($c) => $c['estado'] === 'OK')),
    'fail' => count(array_filter($cases, fn ($c) => $c['estado'] !== 'OK')),
    'ids_repetidos' => $dupes,
    'resumen_por_modulo' => $summary,
    'casos' => $cases,
];
file_put_contents($root.'/docs/pruebas/caja-negra.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

printf("%d casos: %d OK, %d FALLA; ids repetidos: %s\n", $out['total'], $out['ok'], $out['fail'], $dupes ? implode(',', $dupes) : 'ninguno');
foreach ($summary as $s) {
    printf("  %-16s %3d  OK %3d  FALLA %2d  %s | %s\n", $s['modulo'], $s['total'], $s['ok'], $s['fail'], $s['estado_general'], $s['tecnica']);
}
