// Reduce docs/pruebas/newman.json (el reporte original pesa cientos de MB por los cuerpos de respuesta:
// PDF, xlsx y HTML) quitando SOLO response.stream, y calcula docs/pruebas/newman-resumen.json con el
// resultado por escenario: método, código esperado, código obtenido, tiempo (ms), esquema y estado.
//
//   node --max-old-space-size=8192 tests/api/summarize-newman.mjs [reporte.json]
import { readFileSync, writeFileSync, statSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve(import.meta.dirname, '../..');
const file = resolve(root, process.argv[2] ?? 'docs/pruebas/newman.json');
const originalMb = statSync(file).size / 1024 / 1024;
const report = JSON.parse(readFileSync(file, 'utf8'));
const executions = report.run.executions;

// 1) Reporte reducido (se conserva todo lo demás: peticiones, cabeceras, aserciones, tiempos).
let trimmed = 0;
for (const e of executions) {
    if (e.response?.stream) {
        e.response.stream = { type: 'omitted', bytes: e.response.stream.data?.length ?? 0 };
        trimmed += 1;
    }
}
const trimmedPath = file;
writeFileSync(trimmedPath, JSON.stringify(report, null, 1));

// 2) Resumen por escenario (agrupa las iteraciones).
const byId = new Map();
for (const e of executions) {
    let meta;
    try { meta = JSON.parse(e.item.description?.content ?? e.item.description ?? '{}'); } catch { meta = {}; }
    const id = meta.id ?? e.item.name;
    const asserts = e.assertions ?? [];
    const row = byId.get(id) ?? {
        id, escenario: meta.titulo ?? e.item.name, metodo: e.request.method, ruta: meta.ruta ?? '',
        carpeta: e.item.name.split(' — ')[0].match(/^\[(\w[\w-]*)\]/)?.[1] ?? '',
        codigo_esperado: meta.esperado, codigos_obtenidos: [], tiempos_ms: [],
        esquema: [], aserciones_total: 0, aserciones_falladas: [], iteraciones: 0, iteraciones_ok: 0,
    };
    row.iteraciones += 1;
    row.codigos_obtenidos.push(e.response?.code ?? null);
    row.tiempos_ms.push(e.response?.responseTime ?? null);
    row.aserciones_total += asserts.length;
    const failed = asserts.filter((a) => a.error).map((a) => `${a.assertion}: ${a.error.message}`);
    row.aserciones_falladas.push(...failed);
    for (const a of asserts.filter((x) => x.assertion.startsWith('Esquema:'))) {
        row.esquema.push(a.error ? 'FALLA' : 'OK');
    }
    if (failed.length === 0) row.iteraciones_ok += 1;
    byId.set(id, row);
}

const avg = (a) => Math.round(a.reduce((s, x) => s + x, 0) / a.length);
const rows = [...byId.values()].map((r) => {
    const t = r.tiempos_ms.filter((x) => x !== null);
    const distinct = [...new Set(r.codigos_obtenidos)];
    return {
        id: r.id, metodo: r.metodo, ruta: r.ruta, rol: r.carpeta, escenario: r.escenario,
        codigo_esperado: r.codigo_esperado,
        codigo_obtenido: distinct.length === 1 ? distinct[0] : distinct,
        tiempo_ms: { min: Math.min(...t), promedio: avg(t), max: Math.max(...t) },
        validacion_esquema: r.esquema.length === 0 ? 'no aplica' : (r.esquema.every((x) => x === 'OK') ? 'OK' : 'FALLA'),
        iteraciones: r.iteraciones, iteraciones_ok: r.iteraciones_ok,
        estado: r.iteraciones_ok === r.iteraciones ? 'OK' : 'FALLA',
        aserciones_falladas: [...new Set(r.aserciones_falladas)],
    };
});

const stats = report.run.stats;
const summary = {
    comando: 'newman run tests/api/SIGS_Backend.postman_collection.json -e tests/api/SIGS_env.json -n 3 --reporters cli,json --reporter-json-export docs/pruebas/newman.json',
    reporte_original_mb: Math.round(originalMb),
    nota_reporte: 'docs/pruebas/newman.json es el reporte original de Newman SIN response.stream (cuerpos de respuesta) por tamaño.',
    iteraciones: stats.iterations.total,
    peticiones: stats.requests.total, aserciones: stats.assertions.total, aserciones_falladas: stats.assertions.failed,
    escenarios: rows.length, escenarios_ok: rows.filter((r) => r.estado === 'OK').length,
    escenarios_falla: rows.filter((r) => r.estado === 'FALLA').length,
    duracion_ms: report.run.timings.completed - report.run.timings.started,
    escenarios_detalle: rows,
};
writeFileSync(resolve(root, 'docs/pruebas/newman-resumen.json'), JSON.stringify(summary, null, 2));
console.log(`Reporte reducido (${trimmed} cuerpos quitados). ${summary.escenarios_ok}/${summary.escenarios} escenarios OK; ${summary.escenarios_falla} con falla.`);
