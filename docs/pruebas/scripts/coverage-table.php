<?php

// Uso: php docs/pruebas/scripts/coverage-table.php cobertura.json  → tabla de texto por clase
$rows = json_decode(file_get_contents($argv[1]), true);
printf("%-22s %8s %8s  %s\n", 'Clase', 'Líneas%', 'Ramas%', 'ramas (cub/total)');
foreach ($rows as $class => $r) {
    printf("%-22s %8s %8s  %d/%d\n", $class, $r['lineas_pct'], $r['ramas_pct'] ?? '-', $r['ramas_cubiertas'], $r['ramas_total']);
}
