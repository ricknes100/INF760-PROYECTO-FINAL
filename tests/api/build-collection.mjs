// Genera tests/api/SIGS_Backend.postman_collection.json y SIGS_env.json.
//   node tests/api/build-collection.mjs
//
// La app usa SESIÓN de Laravel + CSRF (no JWT). El script previo de la colección:
//   1) por cada petición lee su rol del nombre: «[secretary] GET /reports», «[anon] POST /login»;
//   2) si el rol cambió, limpia las cookies, hace GET /login (cookie XSRF-TOKEN) y POST /login con la
//      cabecera X-XSRF-TOKEN = decodeURIComponent(cookie);
//   3) agrega X-XSRF-TOKEN a cada petición (salvo las marcadas «[anon-nocsrf]»).
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const dir = import.meta.dirname;
const PASSWORD = 'E2ePrueba2026';

const environment = {
    id: 'sigs-env', name: 'SIGS_env', _postman_variable_scope: 'environment',
    values: [
        { key: 'url', value: 'http://127.0.0.1:8765', enabled: true },
        { key: 'password', value: PASSWORD, enabled: true },
        { key: 'admin_email', value: 'admin@e2e.test', enabled: true },
        { key: 'manager_email', value: 'manager@e2e.test', enabled: true },
        { key: 'secretary_email', value: 'secretary@e2e.test', enabled: true },
        { key: 'member_email', value: 'member@e2e.test', enabled: true },
        { key: 'inactive_email', value: 'inactive@e2e.test', enabled: true },
        // IDs sembrados por E2eSeeder tras migrate:fresh: paradas 1-3, acta 1, recibo 1 (afiliado) y 2 (otro afiliado).
        { key: 'stop_a', value: '1', enabled: true },
        { key: 'stop_b', value: '2', enabled: true },
        { key: 'minute_id', value: '1', enabled: true },
        { key: 'own_receipt_id', value: '1', enabled: true },
        { key: 'foreign_receipt_id', value: '2', enabled: true },
        { key: 'existing_ci', value: '9000001', enabled: true },
    ],
};

// --- Script previo (nivel colección): sesión + CSRF por rol ---
const prerequest = `
const base = pm.environment.get('url');
const tag = /^\\[([\\w-]+)\\]/.exec(pm.info.requestName);
const role = tag ? tag[1] : 'anon';
const guest = role === 'anon' || role === 'anon-nocsrf';
const current = pm.collectionVariables.get('currentRole') || '';
const json = { 'Accept': 'application/json', 'Content-Type': 'application/json' };

const decode = (res) => {
    const h = res.headers.filter((x) => String(x.key).toLowerCase() === 'set-cookie' && String(x.value).startsWith('XSRF-TOKEN='))[0];
    return h ? decodeURIComponent(String(h.value).split(';')[0].slice('XSRF-TOKEN='.length)) : '';
};
const addHeader = () => {
    if (role !== 'anon-nocsrf') pm.request.headers.upsert({ key: 'X-XSRF-TOKEN', value: pm.collectionVariables.get('xsrf') || '' });
};

if (!guest && current === role) {
    addHeader();
} else pm.cookies.jar().clear(base, () => {
    pm.sendRequest({ url: base + '/login', method: 'GET', header: { Accept: 'text/html' } }, (e1, r1) => {
        pm.collectionVariables.set('xsrf', e1 ? '' : decode(r1));
        pm.collectionVariables.set('currentRole', guest ? 'anon' : '');
        if (guest) { addHeader(); } else pm.sendRequest({
            url: base + '/login', method: 'POST',
            header: Object.assign({ 'X-XSRF-TOKEN': pm.collectionVariables.get('xsrf') }, json),
            body: { mode: 'raw', raw: JSON.stringify({ email: pm.environment.get(role + '_email'), password: pm.environment.get('password') }) },
        }, (e2, r2) => {
            const ok = !e2 && (r2.code === 200 || r2.code === 204 || r2.code === 302);
            pm.collectionVariables.set('currentRole', ok ? role : '');
            const fresh = e2 ? '' : decode(r2);
            if (fresh) pm.collectionVariables.set('xsrf', fresh);
            addHeader();
        });
    });
});
`;

// --- Generación de las peticiones ---
let n = 0;
const items = [];
const folders = [];

function folder(name, description) {
    const f = { name, description, item: [] };
    folders.push(f);
    return f;
}

/**
 * @param f carpeta
 * @param o { role, method, path, title, expect, body, headers, inertia, noFollow, tests }
 */
function req(f, o) {
    n += 1;
    const id = `API-${String(n).padStart(2, '0')}`;
    const header = [{ key: 'Accept', value: o.accept ?? (o.inertia ? 'text/html' : 'application/json') }];
    if (o.body) header.push({ key: 'Content-Type', value: 'application/json' });
    const tests = [
        `pm.test(${JSON.stringify(`Código esperado ${o.expect}`)}, () => pm.response.to.have.status(${o.expect}));`,
        ...(o.tests ?? []),
    ];
    f.item.push({
        name: `[${o.role}] ${o.method} ${o.path.split('?')[0]} — ${o.title} (${id})`,
        description: JSON.stringify({ id, esperado: o.expect, titulo: o.title, metodo: o.method, ruta: o.path }),
        protocolProfileBehavior: o.noFollow ? { followRedirects: false } : undefined,
        request: {
            method: o.method, header,
            url: { raw: `{{url}}${o.path}`, host: ['{{url}}'], path: o.path.split('?')[0].split('/').filter(Boolean), query: o.path.includes('?') ? o.path.split('?')[1].split('&').map((p) => ({ key: p.split('=')[0], value: p.split('=')[1] ?? '' })) : undefined },
            body: o.body ? { mode: 'raw', raw: typeof o.body === 'string' ? o.body : JSON.stringify(o.body), options: { raw: { language: 'json' } } } : undefined,
        },
        event: [{ listen: 'test', script: { type: 'text/javascript', exec: tests.join('\n').split('\n') } }],
    });
}

const schema = (name, obj) => `pm.test(${JSON.stringify(`Esquema: ${name}`)}, () => pm.response.to.have.jsonSchema(${JSON.stringify(obj)}));`;
const isXlsx = [
    "pm.test('Tipo: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', () => pm.expect(pm.response.headers.get('Content-Type') || '').to.include('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'));",
    "pm.test('Descarga con Content-Disposition: attachment y .xlsx', () => pm.expect(pm.response.headers.get('Content-Disposition') || '').to.match(/attachment;.*\\.xlsx/));",
    "pm.test('Cuerpo es un ZIP/XLSX (cabecera PK)', () => pm.expect(pm.response.stream.slice(0, 2).toString()).to.eql('PK'));",
];
const isPdf = [
    "pm.test('Tipo: application/pdf', () => pm.expect(pm.response.headers.get('Content-Type') || '').to.include('application/pdf'));",
    "pm.test('Cuerpo es un PDF (cabecera %PDF)', () => pm.expect(pm.response.stream.slice(0, 4).toString()).to.eql('%PDF'));",
];
const inertiaPage = (component) => [
    `pm.test(${JSON.stringify(`Esquema: página Inertia ${component}`)}, () => {`,
    '    const m = /data-page="([^"]*)"/.exec(pm.response.text());',
    "    pm.expect(m, 'atributo data-page presente').to.not.eql(null);",
    "    const page = JSON.parse(m[1].replace(/&quot;/g, '\"').replace(/&#039;/g, \"'\").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&'));",
    `    const schema = { type: 'object', required: ['component', 'props', 'url'], properties: { component: { enum: [${JSON.stringify(component)}] }, props: { type: 'object' }, url: { type: 'string' } } };`,
    '    pm.expect(tv4.validate(page, schema), JSON.stringify(tv4.error)).to.eql(true);',
    '});',
].join('\n');const validation422 = (...fields) => schema(`422 con errores en ${fields.join(', ')}`, {
    type: 'object', required: ['message', 'errors'],
    properties: { message: { type: 'string' }, errors: { type: 'object', required: fields } },
});

// 1. Autenticación y sesión
let f = folder('1. Autenticación, sesión y CSRF', 'Login válido/ inválido, protección de rutas, registro deshabilitado y CSRF.');
req(f, { role: 'anon', method: 'POST', path: '/login', title: 'credenciales válidas', expect: 302, noFollow: true,
    body: { email: '{{secretary_email}}', password: '{{password}}' },
    tests: ["pm.test('Redirige a /dashboard', () => pm.expect(pm.response.headers.get('Location') || '').to.match(/\\/dashboard$/));",
        "pm.test('Cookie de sesión HttpOnly y SameSite=Lax', () => { const s = pm.response.headers.filter((h) => h.key.toLowerCase() === 'set-cookie' && /session/i.test(h.value))[0]; pm.expect(s && s.value, 'cookie de sesión').to.match(/HttpOnly/i); pm.expect(s.value).to.match(/samesite=lax/i); });"] });
req(f, { role: 'anon', method: 'POST', path: '/login', title: 'contraseña inválida', expect: 422,
    body: { email: '{{secretary_email}}', password: 'ClaveIncorrecta123' }, tests: [validation422('email')] });
req(f, { role: 'anon', method: 'POST', path: '/login', title: 'usuario inactivo (contraseña correcta)', expect: 422,
    body: { email: '{{inactive_email}}', password: '{{password}}' }, tests: [validation422('email')] });
req(f, { role: 'anon-nocsrf', method: 'POST', path: '/login', title: 'sin token CSRF', expect: 419,
    body: { email: '{{secretary_email}}', password: '{{password}}' } });
req(f, { role: 'anon', method: 'GET', path: '/dashboard', title: 'sin sesión redirige al login', expect: 302, noFollow: true, accept: 'text/html',
    tests: ["pm.test('Location termina en /login', () => pm.expect(pm.response.headers.get('Location') || '').to.match(/\\/login$/));"] });
req(f, { role: 'anon', method: 'GET', path: '/register', title: 'registro público deshabilitado', expect: 404 });

// 2. RBAC
f = folder('2. Control de acceso por rol (RBAC)', 'Cada rol solo accede a lo que su permiso permite.');
req(f, { role: 'secretary', method: 'GET', path: '/reports', title: 'secretaria sin reports.view', expect: 403 });
req(f, { role: 'manager', method: 'GET', path: '/members', title: 'gerente sin members.view', expect: 403 });
req(f, { role: 'member', method: 'GET', path: '/users', title: 'afiliado sin users.view', expect: 403 });
req(f, { role: 'admin', method: 'GET', path: '/reports', title: 'admin NO tiene reports.view', expect: 403 });
req(f, { role: 'manager', method: 'GET', path: '/reports', title: 'gerente con reports.view', expect: 200, inertia: true, tests: [inertiaPage('Reports/Index')] });
req(f, { role: 'secretary', method: 'GET', path: '/members', title: 'secretaria con members.view', expect: 200, inertia: true, tests: [inertiaPage('Members/Index')] });
req(f, { role: 'secretary', method: 'GET', path: '/users', title: 'secretaria sin users.view', expect: 403 });
req(f, { role: 'member', method: 'GET', path: '/my-account', title: 'afiliado con account.view', expect: 200, inertia: true, tests: [inertiaPage('Portal/Account')] });
req(f, { role: 'admin', method: 'GET', path: '/my-account', title: 'admin NO tiene account.view', expect: 403 });
req(f, { role: 'admin', method: 'GET', path: '/users', title: 'admin con users.view', expect: 200, inertia: true, tests: [inertiaPage('Users/Index')] });

// 3. Exportaciones
f = folder('3. Exportaciones a Excel', 'Solo con reports.view; archivo .xlsx real.');
for (const t of ['payments', 'members', 'assignments']) {
    req(f, { role: 'manager', method: 'GET', path: `/reports/${t}/export`, title: `exportar ${t}`, expect: 200, accept: '*/*', tests: isXlsx });
}
req(f, { role: 'secretary', method: 'GET', path: '/reports/payments/export', title: 'secretaria no puede exportar', expect: 403 });
req(f, { role: 'admin', method: 'GET', path: '/reports/members/export', title: 'admin no puede exportar', expect: 403 });

// 4. Tramos
f = folder('4. Tramos (GET /segments/lookup)', 'Consulta del editor de líneas: esquema JSON y validación.');
req(f, { role: 'secretary', method: 'GET', path: '/segments/lookup?from={{stop_a}}&to={{stop_b}}', title: 'origen y destino válidos', expect: 200,
    tests: [schema('arreglo de tramos', { type: 'array', items: { type: 'object', required: ['id', 'name', 'is_default', 'reversed', 'distance_km', 'points'],
        properties: { id: { type: 'integer' }, name: { type: 'string' }, is_default: { type: 'boolean' }, reversed: { type: 'boolean' }, distance_km: { type: 'number' },
            points: { type: 'array', minItems: 2, items: { type: 'object', required: ['lat', 'lng'], properties: { lat: { type: 'number' }, lng: { type: 'number' } } } } } } }),
        "pm.test('Al menos un tramo', () => pm.expect(pm.response.json().length).to.be.above(0));"] });
req(f, { role: 'secretary', method: 'GET', path: '/segments/lookup?from=&to=', title: 'from y to vacíos', expect: 422, tests: [validation422('from', 'to')] });
req(f, { role: 'secretary', method: 'GET', path: '/segments/lookup?from={{stop_a}}&to={{stop_a}}', title: 'origen = destino', expect: 422, tests: [validation422('to')] });
req(f, { role: 'secretary', method: 'GET', path: '/segments/lookup?from=99999&to={{stop_b}}', title: 'parada inexistente', expect: 422, tests: [validation422('from')] });
req(f, { role: 'manager', method: 'GET', path: '/segments/lookup?from={{stop_a}}&to={{stop_b}}', title: 'gerente sin permiso', expect: 403 });
req(f, { role: 'anon', method: 'GET', path: '/segments/lookup?from={{stop_a}}&to={{stop_b}}', title: 'sin sesión', expect: 302, noFollow: true, accept: 'text/html' });

// 5. Afiliados (POST /members)
f = folder('5. Alta de afiliados (POST /members)', 'Validación del servidor: campos faltantes y duplicados.');
req(f, { role: 'secretary', method: 'POST', path: '/members', title: 'campos faltantes', expect: 422, body: {},
    tests: [validation422('ci', 'name', 'first_surname', 'second_surname', 'phone', 'email', 'birth_date', 'affiliation_date', 'status')] });
const valid = { name: 'Api', first_surname: 'Prueba', second_surname: 'Newman', phone: '70011223', birth_date: '1990-01-01', affiliation_date: '2026-01-01', status: 'inactivo' };
req(f, { role: 'secretary', method: 'POST', path: '/members', title: 'CI duplicado', expect: 422,
    body: { ...valid, ci: '{{existing_ci}}', email: 'api.duplicado.ci@e2e.test' }, tests: [validation422('ci')] });
req(f, { role: 'secretary', method: 'POST', path: '/members', title: 'correo duplicado', expect: 422,
    body: { ...valid, ci: '7000001', email: '{{member_email}}' }, tests: [validation422('email')] });
req(f, { role: 'secretary', method: 'POST', path: '/members', title: 'CI de 21 caracteres', expect: 422,
    body: { ...valid, ci: '1'.repeat(21), email: 'api.ci21@e2e.test' }, tests: [validation422('ci')] });
req(f, { role: 'manager', method: 'POST', path: '/members', title: 'gerente sin members.create', expect: 403, body: { ...valid, ci: '7000002', email: 'api.manager@e2e.test' } });
req(f, { role: 'member', method: 'POST', path: '/members', title: 'afiliado sin members.create', expect: 403, body: { ...valid, ci: '7000003', email: 'api.member@e2e.test' } });

// 6. Actas
f = folder('6. Actas (privadas)', 'Solo la Directiva (y el admin); archivos en disco privado.');
req(f, { role: 'secretary', method: 'GET', path: '/minutes', title: 'secretaria sin minutes.view', expect: 403 });
req(f, { role: 'secretary', method: 'GET', path: '/minutes/{{minute_id}}/download', title: 'secretaria no descarga actas', expect: 403 });
req(f, { role: 'member', method: 'GET', path: '/minutes/{{minute_id}}/download', title: 'afiliado no descarga actas', expect: 403 });
req(f, { role: 'manager', method: 'GET', path: '/minutes/{{minute_id}}/download', title: 'gerente descarga el acta', expect: 200, accept: '*/*', tests: isPdf });
req(f, { role: 'manager', method: 'GET', path: '/minutes/99999/download', title: 'acta inexistente', expect: 404 });
req(f, { role: 'anon', method: 'GET', path: '/minutes/{{minute_id}}/download', title: 'sin sesión', expect: 302, noFollow: true, accept: 'text/html' });
req(f, { role: 'anon', method: 'GET', path: '/storage/minutes/e2e-acta-base.pdf', title: 'el archivo NO está en /storage público', expect: 404 });

// 7. Recibos
f = folder('7. Recibos', 'Un afiliado solo ve sus propios recibos.');
req(f, { role: 'member', method: 'GET', path: '/payment-transactions/{{own_receipt_id}}/receipt', title: 'afiliado ve su recibo', expect: 200, accept: '*/*', tests: isPdf });
req(f, { role: 'member', method: 'GET', path: '/payment-transactions/{{foreign_receipt_id}}/receipt', title: 'afiliado NO ve el recibo de otro', expect: 403 });
req(f, { role: 'secretary', method: 'GET', path: '/payment-transactions/{{foreign_receipt_id}}/receipt', title: 'secretaria ve cualquier recibo', expect: 200, accept: '*/*', tests: isPdf });
req(f, { role: 'anon', method: 'GET', path: '/payment-transactions/{{own_receipt_id}}/receipt', title: 'sin sesión', expect: 302, noFollow: true, accept: 'text/html' });
req(f, { role: 'member', method: 'GET', path: '/payment-transactions/99999/receipt', title: 'recibo inexistente', expect: 404 });

// 8. Cabeceras de respuesta (medición del despliegue)
f = folder('8. Cabeceras y tamaño de respuesta', 'Mediciones de despliegue: tamaño de cabeceras (buffer FastCGI de 4 KB por defecto) y cabeceras de seguridad.');
for (const p of ['/members', '/lines', '/stops']) {
    req(f, { role: 'secretary', method: 'GET', path: p, title: 'las cabeceras de respuesta caben en 4 KB', expect: 200, accept: 'text/html',
        tests: ["const total = pm.response.headers.toJSON().reduce((s, h) => s + h.key.length + String(h.value).length + 4, 0);",
            "pm.test('Cabeceras de respuesta < 4096 bytes (buffer FastCGI por defecto); obtenido: ' + total, () => pm.expect(total).to.be.below(4096));"] });
}
req(f, { role: 'secretary', method: 'GET', path: '/dashboard', title: 'cabeceras de seguridad HTTP', expect: 200, accept: 'text/html',
    tests: ["['X-Frame-Options', 'X-Content-Type-Options', 'Content-Security-Policy', 'Strict-Transport-Security', 'Referrer-Policy'].forEach((h) => pm.test('Cabecera ' + h + ' presente', () => pm.expect(pm.response.headers.has(h)).to.eql(true)));"] });

const collection = {
    info: {
        name: 'SIGS Backend', _postman_id: 'sigs-backend-e2e',
        description: 'Pruebas E2E de backend del SIGS (sesión de Laravel + CSRF). Ejecutar con: newman run tests/api/SIGS_Backend.postman_collection.json -e tests/api/SIGS_env.json -n 3',
        schema: 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
    },
    event: [{ listen: 'prerequest', script: { type: 'text/javascript', exec: prerequest.trim().split('\n') } }],
    item: folders,
};

writeFileSync(resolve(dir, 'SIGS_Backend.postman_collection.json'), JSON.stringify(collection, null, 2));
writeFileSync(resolve(dir, 'SIGS_env.json'), JSON.stringify(environment, null, 2));
console.log(`Colección generada: ${n} peticiones en ${folders.length} carpetas`);
