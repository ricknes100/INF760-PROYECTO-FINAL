<?php

/**
 * Lee un archivo .cov (--coverage-php de PHPUnit/Pest, con --path-coverage) y calcula, por clase de app/Support:
 * % de líneas ejecutables cubiertas y % de ramas (branches) cubiertas. Escribe JSON a stdout.
 *
 * Uso: php docs/pruebas/scripts/coverage-report.php ruta.cov [all|Clase1,Clase2,...] [salida.json]
 */
require __DIR__.'/../../../vendor/autoload.php';

$cov = require $argv[1];
$only = isset($argv[2]) && $argv[2] !== 'all' ? explode(',', $argv[2]) : null;
$data = $cov->getData(true);
$lines = $data->lineCoverage();
$functions = $data->functionCoverage();
$out = [];

foreach ($lines as $file => $fileLines) {
    $norm = str_replace('\\', '/', $file);
    if (! preg_match('#/app/Support/([A-Za-z]+)\.php$#', $norm, $m)) {
        continue;
    }
    $class = $m[1];
    if ($only && ! in_array($class, $only, true)) {
        continue;
    }

    $total = count($fileLines);
    $hit = count(array_filter($fileLines, fn ($tests) => ! empty($tests)));

    $branches = $branchHit = $paths = $pathHit = 0;
    foreach ($functions[$file] ?? [] as $fn) {
        foreach ($fn->branches as $b) {
            $branches++;
            $branchHit += ! empty($b->hit) ? 1 : 0;
        }
        foreach ($fn->paths as $p) {
            $paths++;
            $pathHit += ! empty($p->hit) ? 1 : 0;
        }
    }

    $out[$class] = [
        'lineas_total' => $total, 'lineas_cubiertas' => $hit,
        'lineas_pct' => $total ? round(100 * $hit / $total, 2) : null,
        'ramas_total' => $branches, 'ramas_cubiertas' => $branchHit,
        'ramas_pct' => $branches ? round(100 * $branchHit / $branches, 2) : null,
        'caminos_total' => $paths, 'caminos_cubiertos' => $pathHit,
    ];
}

ksort($out);
$json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n";
isset($argv[3]) ? file_put_contents($argv[3], $json) : print $json;
