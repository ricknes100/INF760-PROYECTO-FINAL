// Comprobaciones HTTP REALES de seguridad contra el entorno e2e (base database/e2e.sqlite). Deja la evidencia en
// docs/pruebas/normativa-http.json. Requiere el servidor levantado:
//   powershell -File tests/performance/scripts/server.ps1 start      (http://127.0.0.1:8765)
//   node docs/pruebas/scripts/normativa-http.mjs
import { writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8765';
const PASS = 'E2ePrueba2026';
const out = {};
const rec = (k, v) => { out[k] = v; console.log(k, JSON.stringify(v).slice(0, 220)); };

class Client {
    jar = new Map();
    store(res) {
        for (const c of res.headers.getSetCookie()) {
            const [pair] = c.split(';'); const i = pair.indexOf('=');
            this.jar.set(pair.slice(0, i), pair.slice(i + 1));
        }
    }
    cookie() { return [...this.jar].map(([k, v]) => `${k}=${v}`).join('; '); }
    async req(path, { method = 'GET', form, headers = {} } = {}) {
        const h = { Accept: 'text/html', Cookie: this.cookie(), ...headers };
        let body;
        if (form) { body = new URLSearchParams(form).toString(); h['Content-Type'] = 'application/x-www-form-urlencoded'; }
        const res = await fetch(BASE + path, { method, headers: h, body, redirect: 'manual' });
        this.store(res);
        return res;
    }
    xsrf() { return decodeURIComponent(this.jar.get('XSRF-TOKEN') ?? ''); }
    async login(email, password = PASS) {
        await this.req('/login');
        return this.req('/login', { method: 'POST', form: { email, password }, headers: { 'X-XSRF-TOKEN': this.xsrf() } });
    }
}
const loc = (r) => r.headers.get('location');

// 1. RBAC ------------------------------------------------------------------------------------------
const rbac = [];
for (const [email, path, expected] of [
    ['secretary@e2e.test', '/reports', 403], ['manager@e2e.test', '/members', 403], ['manager@e2e.test', '/lines', 403],
    ['member@e2e.test', '/users', 403], ['admin@e2e.test', '/reports', 403], ['manager@e2e.test', '/reports', 200],
    ['secretary@e2e.test', '/minutes', 403], ['member@e2e.test', '/minutes', 403], ['admin@e2e.test', '/users', 200],
    ['secretary@e2e.test', '/members', 200], ['member@e2e.test', '/my-account', 200],
]) {
    const c = new Client(); await c.login(email);
    const r = await c.req(path);
    rbac.push({ rol: email.split('@')[0], ruta: path, esperado: expected, obtenido: r.status, ok: r.status === expected });
}
const anon = new Client();
for (const p of ['/dashboard', '/members', '/reports']) {
    const r = await anon.req(p); rbac.push({ rol: 'anónimo', ruta: p, esperado: '302 → /login', obtenido: `${r.status} → ${loc(r)}`, ok: r.status === 302 && /\/login$/.test(loc(r) ?? '') });
}
rec('rbac', rbac);

// 2. Registro público deshabilitado ------------------------------------------------------------------
{
    const c = new Client(); await c.req('/login');
    const g = await c.req('/register');
    const p = await c.req('/register', { method: 'POST', form: { name: 'x', email: 'x@x.test', password: 'Abcdefgh12', password_confirmation: 'Abcdefgh12' }, headers: { 'X-XSRF-TOKEN': c.xsrf() } });
    rec('registro', { 'GET /register': g.status, 'POST /register': p.status });
}

// 3. Bloqueo por intentos de login ---------------------------------------------------------------------
{
    const c = new Client(); const codes = [];
    for (let i = 1; i <= 7; i++) { const r = await c.login('load499@load.test', 'mala-' + i); codes.push(r.status); }
    const ok = await c.login('load499@load.test');   // contraseña CORRECTA tras los intentos
    const page = await c.req('/login'); const html = await page.text();
    const t = await (async () => { const cc = new Client(); await cc.req('/login'); const r = await cc.req('/login', { method: 'POST', form: { email: 'load499@load.test', password: PASS }, headers: { 'X-XSRF-TOKEN': cc.xsrf(), Accept: 'application/json' } }); return { status: r.status, body: (await r.text()).slice(0, 160) }; })();
    rec('bloqueo_login', { codigos_7_intentos_fallidos: codes, con_clave_correcta_despues: ok.status, respuesta_json: t });
}

// 4. CSRF -------------------------------------------------------------------------------------------------
{
    const c = new Client(); await c.login('secretary@e2e.test');
    const sin = await c.req('/members', { method: 'POST', form: { ci: '1' } });
    const mal = await c.req('/members', { method: 'POST', form: { ci: '1' }, headers: { 'X-XSRF-TOKEN': 'token-falso' } });
    const anon2 = new Client(); const loginSin = await anon2.req('/login', { method: 'POST', form: { email: 'a@a.test', password: 'x' } });
    rec('csrf', { 'POST /members sin token (sesión válida)': sin.status, 'POST /members con token falso': mal.status, 'POST /login sin token': loginSin.status });
}

// 5. Cierre de sesión y usuario inactivo ------------------------------------------------------------------
{
    const c = new Client(); await c.login('load498@load.test');
    const antes = await c.req('/dashboard');
    const lo = await c.req('/logout', { method: 'POST', headers: { 'X-XSRF-TOKEN': c.xsrf() } });
    const despues = await c.req('/dashboard');
    rec('logout', { 'dashboard con sesión': antes.status, 'POST /logout': `${lo.status} → ${loc(lo)}`, 'dashboard tras salir': `${despues.status} → ${loc(despues)}` });
}

// 5b. Usuario desactivado con la sesión abierta: se desconecta en su siguiente solicitud
{
    const script = resolve(import.meta.dirname, 'toggle-active.php');
    const toggle = (v) => (spawnSync(`php "${script}" load497@load.test ${v}`, { encoding: 'utf8', shell: true }).stdout ?? 'sin salida').trim();
    const c = new Client(); await c.login('load497@load.test');
    const antes = await c.req('/dashboard');
    const desactivar = toggle(0);
    const durante = await c.req('/dashboard');
    const login = await c.login('load497@load.test');
    const loginPage = await (await c.req('/login')).text();
    toggle(1);
    rec('usuario_inactivo', { 'dashboard antes de desactivar': antes.status, 'desactivación': desactivar, 'dashboard con sesión abierta tras desactivar': `${durante.status} → ${loc(durante)}`, 'nuevo login estando inactivo': `${login.status} → ${loc(login)}` });
}

// 6. Inyección SQL en buscadores ------------------------------------------------------------------------
const sqli = [];
const payloads = ["' OR '1'='1", "'; DROP TABLE users;--", '" UNION SELECT password FROM users--', "1' AND SLEEP(5)--", "%' OR 1=1 --", "\\"];
{
    const c = new Client(); await c.login('admin@e2e.test');
    for (const [path, param] of [['/members', 'search'], ['/lines', 'q'], ['/stops', 'q'], ['/segments', 'q'], ['/users', 'q'], ['/minutes', 'q']]) {
        for (const pl of payloads) {
            const t0 = Date.now(); const r = await c.req(`${path}?${param}=${encodeURIComponent(pl)}`); const body = await r.text();
            sqli.push({ ruta: path, parametro: param, payload: pl, estado: r.status, ms: Date.now() - t0, error_sql_visible: /SQLSTATE|syntax error|sqlite|Exception|Stack trace/i.test(body) });
        }
    }
    const u = await c.req('/users'); const usersAfter = (await u.text()).includes('admin@e2e.test');
    rec('sqli', { intentos: sqli.length, con_500: sqli.filter((x) => x.estado >= 500).length, con_error_sql_visible: sqli.filter((x) => x.error_sql_visible).length, mas_lento_ms: Math.max(...sqli.map((x) => x.ms)), tabla_users_intacta: usersAfter, detalle: sqli });
}

// 7. XSS (almacenado y reflejado) -----------------------------------------------------------------------
{
    const c = new Client(); await c.login('admin@e2e.test');
    const marker = '<script>alert("xss-prueba")</script>';
    await c.req('/stops'); const created = await c.req('/stops', { method: 'POST', form: { name: marker.slice(0, 60), latitude: '-19.6', longitude: '-65.8' }, headers: { 'X-XSRF-TOKEN': c.xsrf() } });
    const list = await (await c.req('/stops?q=' + encodeURIComponent('<script>'))).text();
    const reflected = await (await c.req('/lines?q=' + encodeURIComponent('<img src=x onerror=alert(1)>'))).text();
    const raw = (s) => s.includes('<script>alert("xss-prueba")') || s.includes('<img src=x onerror');
    rec('xss', {
        'alta de parada con <script> en el nombre': created.status,
        'HTML de la lista contiene el <script> SIN escapar': raw(list),
        'HTML contiene el nombre escapado (&lt;script&gt; / \\u003c)': /&lt;script|\\u003cscript/.test(list),
        'búsqueda reflejada con <img onerror> sin escapar': raw(reflected),
    });
}

// 8. Depuración, .env y cabeceras --------------------------------------------------------------------------
{
    const c = new Client();
    const sens = {};
    for (const p of ['/.env', '/.git/config', '/storage/logs/laravel.log', '/composer.json', '/artisan', '/database/e2e.sqlite', '/vendor/autoload.php', '/storage/app/private']) sens[p] = (await c.req(p)).status;
    const nf = await (await c.req('/no-existe-xyz')).text();
    const err = await c.req('/members/abc/vehicles/zzz');
    const login = await c.req('/login');
    const h = Object.fromEntries(login.headers.entries());
    rec('rutas_sensibles', sens);
    rec('pagina_404', { contiene_traza: /Stack trace|vendor\/laravel|Whoops/i.test(nf), status_ruta_invalida: err.status });
    const want = ['x-frame-options', 'x-content-type-options', 'content-security-policy', 'strict-transport-security', 'referrer-policy', 'permissions-policy'];
    rec('cabeceras', { presentes: want.filter((k) => h[k]), ausentes: want.filter((k) => !h[k]), server: h.server ?? null, 'x-powered-by': h['x-powered-by'] ?? null, todas: h });
    rec('cookies_sesion', login.headers.getSetCookie().map((s) => s.replace(/=[^;]+/, '=<valor>')));
}

writeFileSync(resolve(import.meta.dirname, '../normativa-http.json'), JSON.stringify(out, null, 2));
