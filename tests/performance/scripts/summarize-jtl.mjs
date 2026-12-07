// Resume los .jtl de docs/pruebas/carga/<servidor>-<escenario>/ en docs/pruebas/carga.json.
// Por corrida: hilos, peticiones, éxito, promedio, p95, máximo, % error, rendimiento (req/s), SLA y desglose de errores.
// Los servidores (nginx / serve) NO se mezclan. Uso: node tests/performance/scripts/summarize-jtl.mjs
import { readFileSync, readdirSync, writeFileSync, existsSync } from 'node:fs';
import { resolve, join } from 'node:path';

const root = resolve(import.meta.dirname, '../../..');
const dir = join(root, 'docs/pruebas/carga');
const THREADS = { normal: 200, pico: 300, estres: 500 };

function parseCsv(text) {
    const rows = []; let row = [], cell = '', q = false;
    for (let i = 0; i < text.length; i++) {
        const c = text[i];
        if (q) { if (c === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += c; }
        else if (c === '"') q = true;
        else if (c === ',') { row.push(cell); cell = ''; }
        else if (c === '\n') { row.push(cell.replace(/\r$/, '')); rows.push(row); row = []; cell = ''; }
        else cell += c;
    }
    if (cell || row.length) { row.push(cell); rows.push(row); }
    return rows;
}
const pct = (sorted, p) => sorted.length ? sorted[Math.min(sorted.length - 1, Math.ceil(p / 100 * sorted.length) - 1)] : null;
const stats = (ms) => {
    const s = [...ms].sort((a, b) => a - b);
    return { promedio: s.length ? Math.round(s.reduce((a, b) => a + b, 0) / s.length) : null, p95: pct(s, 95), maximo: s.length ? s[s.length - 1] : null };
};

const runs = [];
for (const name of readdirSync(dir).filter((n) => /^(nginx|serve)-(normal|pico|estres|exploratorio-\d+)$/.test(n)).sort()) {
    const file = join(dir, name, 'jmeter.jtl');
    if (!existsSync(file)) continue;
    const [header, ...rows] = parseCsv(readFileSync(file, 'utf8')).filter((r) => r.length > 5);
    const ix = Object.fromEntries(header.map((h, i) => [h, i]));
    const s = rows.map((r) => ({ t: +r[ix.timeStamp], ms: +r[ix.elapsed], label: r[ix.label], code: r[ix.responseCode], ok: r[ix.success] === 'true', msg: r[ix.failureMessage] }));
    const [server, ...rest] = name.split('-');
    const scenario = rest.join('-');
    const threads = THREADS[scenario] ?? +scenario.split('-')[1];
    const oficial = scenario in THREADS;
    const total = s.length, errors = s.filter((x) => !x.ok);
    const start = Math.min(...s.map((x) => x.t)), end = Math.max(...s.map((x) => x.t + x.ms));
    const all = stats(s.map((x) => x.ms)), okOnly = stats(s.filter((x) => x.ok).map((x) => x.ms));
    const errRate = errors.length / total * 100;
    const byCode = {}; for (const e of errors) byCode[e.code || 'sin respuesta'] = (byCode[e.code || 'sin respuesta'] ?? 0) + 1;
    const byLabel = {};
    for (const l of [...new Set(s.map((x) => x.label))]) {
        const sub = s.filter((x) => x.label === l);
        byLabel[l] = { peticiones: sub.length, errores: sub.filter((x) => !x.ok).length, promedio_ms: stats(sub.map((x) => x.ms)).promedio, p95_ms: stats(sub.map((x) => x.ms)).p95 };
    }
    runs.push({
        servidor: server, escenario: scenario, oficial, usuarios_concurrentes: threads, ramp_up_s: 30,
        peticiones_totales: total, peticiones_exitosas: total - errors.length, tasa_exito_pct: +(100 - errRate).toFixed(2),
        promedio_ms: all.promedio, p95_ms: all.p95, maximo_ms: all.maximo, error_pct: +errRate.toFixed(2),
        rendimiento_req_s: +(total / ((end - start) / 1000)).toFixed(1), duracion_s: Math.round((end - start) / 1000),
        solo_exitosas: okOnly,
        sla: all.promedio < 500 && errRate < 1 ? 'CUMPLE' : 'NO CUMPLE',
        errores_por_codigo: byCode, por_peticion: byLabel,
    });
}
writeFileSync(join(root, 'docs/pruebas/carga.json'), JSON.stringify({ sla: 'promedio < 500 ms y error < 1 %', corridas: runs }, null, 2));
for (const r of runs) console.log(`${r.servidor.padEnd(5)} ${r.escenario.padEnd(6)} ${String(r.usuarios_concurrentes).padStart(3)}h  n=${String(r.peticiones_totales).padStart(5)} ok=${r.tasa_exito_pct}% avg=${r.promedio_ms} p95=${r.p95_ms} max=${r.maximo_ms} err=${r.error_pct}% ${r.rendimiento_req_s}/s ${r.sla} ${JSON.stringify(r.errores_por_codigo)}`);
