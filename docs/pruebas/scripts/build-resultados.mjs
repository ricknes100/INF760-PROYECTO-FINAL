// Arma docs/pruebas/resultados.json a partir de los reportes originales (junit, clover/cobertura, cypress, newman,
// jmeter, caja negra, normativa). Las cifras salen de los archivos; aquí solo se agregan etiquetas y observaciones
// que ya están verificadas en incidencias.md.   node docs/pruebas/scripts/build-resultados.mjs
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { resolve, join } from 'node:path';

const root = resolve(import.meta.dirname, '../../..');
const p = (f) => join(root, 'docs/pruebas', f);
const json = (f) => JSON.parse(readFileSync(p(f), 'utf8'));
const pct = (a, b) => (b ? +(a / b * 100).toFixed(2) : null);

// ---------------------------------------------------------------- entorno
const entorno = {
    so: 'Microsoft Windows 11 Home Single Language 10.0.26300',
    cpu: 'AMD Ryzen 7 3700U with Radeon Vega Mobile Gfx, 4 núcleos / 8 hilos', ram_gb: 13.9,
    php: '8.5.13 (Herd; CLI y php-cgi con OPcache)', laravel: '13.14.0', pest: '4.7.2', xdebug: '3.5.3 (cargado con -d zend_extension, solo para cobertura)',
    base_de_datos: 'SQLite (database/e2e.sqlite para E2E, API y carga; Pest usa SQLite en memoria; NUNCA database.sqlite)',
    servidor_web: {
        e2e_api_y_normativa: 'nginx 1.31.10 + 8 procesos php-cgi (FastCGI, least_conn) en 127.0.0.1:8765',
        carga: 'dos servidores, sin mezclar resultados: (1) nginx 1.31.10 + 8 php-cgi (más cercano a producción); (2) php artisan serve (servidor integrado de PHP: MONOHILO en Windows)',
        nota: 'JMeter y el servidor corren en la MISMA máquina (4 núcleos), por lo que compiten por CPU; Laragon/Apache no se usaron.',
    },
    node: 'v24.18.0', cypress: '16.5.0 (Electron 43.8.4, headless)', newman: '6.2.3', jmeter: '5.6.3 (JDK OpenJDK 21.0.13.1, modo no gráfico)',
    aislamiento: 'APP_ENV=e2e con .env.e2e, storage-e2e/ y database/e2e.sqlite; los seeders E2eSeeder/LoadTestSeeder se niegan a correr fuera de esa base.',
};

// ---------------------------------------------------------------- unitarias
const cov = json('cobertura-unit.json');
const junit = readFileSync(p('junit-unit.xml'), 'utf8');
const unitRoot = junit.match(/<testsuite name="CLI Arguments" tests="(\d+)" assertions="(\d+)" errors="(\d+)" failures="(\d+)"/);
const failingByClass = {};
for (const m of junit.matchAll(/<testsuite name="Tests\\Unit\\Support\\(\w+)Test"[^>]*failures="(\d+)"/g)) failingByClass[m[1]] = +m[2];
const unitObs = {
    AmountInWords: 'Falla 1 prueba: monto negativo con centavos imprime «-25/100» (INC-01). Líneas y ramas igual superan la meta.',
    StopRules: 'Falla 1 prueba: la unicidad del nombre no ignora la Ñ en SQLite (INC-02).',
    AssignmentSchedule: 'No está en la lista de clases críticas. Ramas 80,00 % NO supera el umbral > 80 %, por eso queda FALLA.',
    LineIdentifier: 'Líneas sin cubrir: 2 (ramas defensivas).',
    ColorContrast: 'Caminos (path coverage) 8 de 131: la lógica es aritmética y las ramas sí superan la meta.',
};
const criticas = ['AssignmentGenerator', 'RouteCoverage', 'PaymentBalances', 'AccountStatement', 'ReceiptNumber', 'AmountInWords', 'LineIdentifier', 'LinePairing', 'MemberRules', 'StopRules', 'ExcelSafe', 'Geo', 'ColorContrast', 'SegmentCandidates'];
const clases = Object.entries(cov).map(([c, v]) => {
    const fallidas = failingByClass[c] ?? 0;
    const cumple = v.lineas_pct > 85 && v.ramas_pct > 80;
    return {
        clase: c, en_lista_de_criticas: criticas.includes(c), lineas_pct: v.lineas_pct, ramas_pct: v.ramas_pct,
        caminos: `${v.caminos_cubiertos}/${v.caminos_total}`, fallidas,
        estado: cumple && fallidas === 0 ? 'OK' : 'FALLA',
        observaciones: unitObs[c] ?? (cumple ? 'Cumple la meta (líneas > 85 %, ramas > 80 %).' : 'No cumple la meta.'),
    };
});
const all = readFileSync(p('junit-all.xml'), 'utf8').match(/<testsuite name="[^"]*phpunit\.xml" tests="(\d+)" assertions="(\d+)" errors="(\d+)" failures="(\d+)"/);
const unitarias = {
    herramienta: 'Pest 4 + Xdebug 3.5.3 (cobertura de líneas y ramas con --path-coverage)',
    alcance_cobertura: 'tests/Unit (la meta se mide SOLO con pruebas unitarias; es más estricto que incluir Feature). clover-unit.xml es el clover de ese alcance; no se midió la cobertura de la suite completa.',
    comando: 'ver docs/pruebas/README.md (sección 1)',
    clases,
    totales_unitarias: { pruebas: +unitRoot[1], aserciones: +unitRoot[2], fallidas: +unitRoot[4] + +unitRoot[3], aprobadas: +unitRoot[1] - +unitRoot[4] - +unitRoot[3] },
    suite_completa: { pruebas: +all[1], aserciones: +all[2], fallidas: +all[4] + +all[3], aprobadas: +all[1] - +all[4] - +all[3],
        detalle_fallidas: '2 unitarias (INC-01, INC-02) + 6 de caja negra (CN-39, CN-169, CN-170, CN-175, CN-176, CN-177); ninguna prueba previa falla.' },
    clases_que_cumplen_meta: clases.filter((c) => c.en_lista_de_criticas && c.estado === 'OK').length + '/' + criticas.length,
};

// ---------------------------------------------------------------- e2e frontend (Cypress)
const tareas = {
    'secretaria_afiliado.cy.js': 'Secretaria → login → registrar afiliado con documentos → cobro → recibo',
    'gerente_informes.cy.js': 'Gerente → login → informe de pagos con filtros → exportar Excel (cy.readFile) → ver actas',
    'gerente_acceso_denegado.cy.js': 'Gerente intenta abrir /members y /lines → 403',
    'afiliado_portal.cy.js': 'Afiliado → «Mi estado de cuenta» y «Mi línea de hoy»',
    'admin_usuarios.cy.js': 'Administrador → crear usuario → la contraseña temporal obliga a cambiarla al ingresar',
    'login_errores.cy.js': 'Credenciales inválidas y usuario inactivo',
};
const e2eFront = readdirSync(p('cypress/specs')).filter((f) => f.endsWith('.json')).sort().map((f) => {
    const s = json(`cypress/specs/${f}`);
    const ok = s.failures === 0 && s.passes === s.tests;
    return {
        spec: s.spec, tarea_principal: tareas[s.spec], ui_renderiza_correctamente: ok ? 'Sí' : 'No', tiempo_s: +(s.durationMs / 1000).toFixed(1),
        captura: s.screenshots.length > 0 && ok ? 'PASS' : 'FAIL', capturas: s.screenshots.length, video: 'docs/pruebas/cypress/videos/' + s.spec + '.mp4',
        pruebas: s.tests, aprobadas: s.passes, estado: ok ? 'OK' : 'FALLA',
        observaciones: `${s.passes}/${s.tests} pruebas aprobadas en Electron headless; sin flujos que dependan del mapa (falta token de Mapbox).`,
    };
});

// ---------------------------------------------------------------- e2e backend (Newman)
const nw = json('newman-resumen.json');
const incNw = { 'API-46': 'INC-07', 'API-47': 'INC-07', 'API-48': 'INC-07', 'API-49': 'INC-05' };
const e2eBack = {
    herramienta: 'Postman + Newman 6.2.3, 3 iteraciones; sesión de Laravel + CSRF (XSRF-TOKEN → X-XSRF-TOKEN), no JWT',
    iteraciones: nw.iteraciones, peticiones: nw.peticiones, aserciones: nw.aserciones, aserciones_falladas: nw.aserciones_falladas,
    escenarios_total: nw.escenarios, escenarios_ok: nw.escenarios_ok, escenarios_falla: nw.escenarios_falla,
    escenarios: nw.escenarios_detalle.map((e) => ({
        id: e.id, escenario: e.escenario, rol: e.rol, metodo: e.metodo, ruta: e.ruta, codigo_esperado: e.codigo_esperado, codigo_obtenido: e.codigo_obtenido,
        tiempo_ms: e.tiempo_ms, validacion_esquema: e.validacion_esquema, estado: e.estado,
        observaciones: e.estado === 'OK' ? '' : `${incNw[e.id] ?? ''}: ${e.aserciones_falladas.map((a) => a.split(':')[0]).join('; ')}`,
    })),
};

// ---------------------------------------------------------------- caja negra
const cn = json('caja-negra.json');
const cajaNegra = {
    herramienta: 'Pest 4 con datasets (tests/Feature/BlackBox); junit-blackbox.xml; IDs CN-xx en el nombre del caso',
    total: cn.total, ok: cn.ok, fail: cn.fail, ids_repetidos: cn.ids_repetidos,
    resumen_por_modulo: cn.resumen_por_modulo, casos: cn.casos,
    nota: 'CN-78 y CN-80 documentan el comportamiento real donde NO existe regla (edad mínima, licencia vigente): ver OBS-01/OBS-02; no cuentan como falla.',
};

// ---------------------------------------------------------------- carga
const cg = json('carga.json');
const obsCarga = (r) => {
    const o = [];
    if (r.error_pct >= 1) o.push(`errores: ${JSON.stringify(r.errores_por_codigo).replace(/org\.apache\.http\.conn\.|java\.net\./g, '')}`);
    if (r.promedio_ms >= 500) o.push(`promedio ${r.promedio_ms} ms ≥ 500 ms`);
    if (!o.length) o.push('cumple el SLA');
    return o.join('; ');
};
const fila = (r) => ({
    escenario: r.escenario, oficial: r.oficial, usuarios_concurrentes: r.usuarios_concurrentes, ramp_up_s: r.ramp_up_s, peticiones_totales: r.peticiones_totales,
    tasa_exito_pct: r.tasa_exito_pct, promedio_ms: r.promedio_ms, p95_ms: r.p95_ms, maximo_ms: r.maximo_ms, error_pct: r.error_pct,
    rendimiento_req_s: r.rendimiento_req_s, estado_sla: r.sla, observaciones: obsCarga(r), informe_html: `docs/pruebas/carga/${r.servidor}-${r.escenario}/report/index.html`,
});
const order = (a, b) => a.usuarios_concurrentes - b.usuarios_concurrentes;
const carga = {
    herramienta: 'Apache JMeter 5.6.3 (no gráfico): login por hilo (CSRF con extractor regex) y luego GET /dashboard, /my-line, /my-account ×5 con pausa de 1 s',
    sla: 'promedio < 500 ms y error < 1 %', ramp_up_s: 30,
    advertencias: [
        'Los dos servidores NO se mezclan: nginx_php_cgi y artisan_serve son bloques separados.',
        'artisan serve es MONOHILO en Windows: no representa producción.',
        'JMeter y el servidor comparten CPU (4 núcleos): las cifras son conservadoras frente a un servidor dedicado.',
        'Se mide el HTML de cada página (sin descargar los assets de Vite).',
        'Las corridas exploratorias (25/50/100 hilos) NO son escenarios de la guía; sirven solo para ubicar dónde empieza la degradación.',
    ],
    nginx_php_cgi: { servidor: 'nginx 1.31.10 + 8 php-cgi', escenarios: cg.corridas.filter((r) => r.servidor === 'nginx').map(fila).sort(order) },
    artisan_serve: { servidor: 'php artisan serve (monohilo)', escenarios: cg.corridas.filter((r) => r.servidor === 'serve').map(fila).sort(order) },
    degradacion: {
        nginx_php_cgi: 'Cumple el SLA con 25 hilos (promedio 290 ms). Con 50 hilos el promedio ya es 1 598 ms (no cumple) y con 100 es 1 578 ms; el rendimiento se estanca en ~35 req/s desde 100 hilos (saturación de CPU; cada página cuesta ~230–300 ms con poca carga). Sin errores hasta 300 hilos; a 500 hilos empiezan a rechazarse conexiones (SocketException, 10,45 %).',
        artisan_serve: 'Colapsa desde el escenario normal (200 hilos): 82,7 % de errores (conexiones rechazadas por la cola llena y timeouts de 30 s). Es un servidor de desarrollo.',
    },
};

// ---------------------------------------------------------------- normativa
const nh = json('normativa-http.json');
const nd = json('normativa-db.json');
const cnOk = (ids) => ids.filter((i) => cn.casos.find((c) => c.id === i)?.estado === 'OK').length;
const rng = (a, b) => Array.from({ length: b - a + 1 }, (_, i) => `CN-${a + i}`);
const rbacOk = nh.rbac.filter((r) => r.ok).length;
const upload = [...rng(82, 98), ...rng(284, 294), ...rng(132, 137)];
const ctl = (control, norma, procedimiento, evidencia, resultado, incidencia = '') => ({ control, referencia: norma, procedimiento, evidencia, resultado, incidencia });
const normativa = [
    ctl('Control de acceso por roles (RBAC)', 'ISO 27001 A.5.15 / A.8.3; OWASP A01', 'Login por rol y petición a rutas permitidas/prohibidas; anónimo a rutas protegidas', `${rbacOk}/${nh.rbac.length} comprobaciones coinciden (secretaria→/reports 403, gerente→/members 403, afiliado→/users 403, admin→/reports 403, gerente→/reports 200, anónimo→302 /login); además Newman API (RBAC) y CN-xx de roles`, rbacOk === nh.rbac.length ? 'Sí' : 'Parcial'),
    ctl('Registro público deshabilitado', 'OWASP A01/A07', 'GET y POST /register', `GET /register = ${nh.registro['GET /register']}; POST /register = ${nh.registro['POST /register']}; rutas «register» registradas: ${nd.configuracion.rutas_register}`, 'Sí'),
    ctl('Contraseñas cifradas', 'ISO 27001 A.8.24; OWASP A02', 'Lectura de users.password en la base e2e', `${nd.passwords.usuarios} usuarios: ${nd.passwords['con_bcrypt_$2y$']} con bcrypt ($2y$, ${nd.passwords.bcrypt_rounds} rondas), ${nd.passwords.en_texto_plano} en texto plano`, 'Sí'),
    ctl('Política de contraseña', 'ISO 27001 A.5.17; OWASP A07', 'Casos CN-12…CN-17 y CN-32…CN-39 (mínimo 10, letras y números, distinta de la temporal)', 'La alta/temporal exige 10 + letras + números + distinta (CN-12…CN-38 OK). El cambio VOLUNTARIO acepta «abcdefgh» (8 letras, sin números): CN-39 FALLA (Password::defaults() = mínimo 8)', 'Parcial', 'INC-04'),
    ctl('Bloqueo por intentos de login', 'ISO 27001 A.8.5; OWASP A07', '7 intentos fallidos seguidos y luego la contraseña correcta', `Respuesta JSON: 422 «${nh.bloqueo_login.respuesta_json.body.match(/Too many[^"]+?\./)?.[0] ?? 'Too many login attempts'}»; CN-09/CN-10/CN-11 (4 intentos no bloquean, 5 y 6 sí)`, 'Sí'),
    ctl('Protección CSRF', 'OWASP A01/A05', 'POST sin token y con token falso, con sesión válida y sin sesión', `POST /members sin token = ${nh.csrf['POST /members sin token (sesión válida)']}; con token falso = ${nh.csrf['POST /members con token falso']}; POST /login sin token = ${nh.csrf['POST /login sin token']}`, 'Sí'),
    ctl('Cierre de sesión', 'ISO 27001 A.8.5', 'POST /logout y luego /dashboard con la misma cookie', `dashboard con sesión = ${nh.logout['dashboard con sesión']}; tras salir = ${nh.logout['dashboard tras salir']}`, 'Sí'),
    ctl('Usuario inactivo se desconecta', 'ISO 27001 A.5.18', 'Desactivar en la base a un usuario con sesión abierta y pedir /dashboard; luego intentar un nuevo login', `${nh.usuario_inactivo['dashboard con sesión abierta tras desactivar']} (sesión cerrada); nuevo login inactivo = ${nh.usuario_inactivo['nuevo login estando inactivo']}; CN-07 OK`, 'Sí'),
    ctl('Expiración de sesión', 'ISO 27001 A.8.5', 'Revisión de configuración y de la cookie emitida', `SESSION_LIFETIME = ${nd.configuracion.e2e.SESSION_LIFETIME_min} min (cookie Max-Age=7200 s). No se esperó 120 min para comprobar la expiración efectiva`, 'Parcial', 'INC-13'),
    ctl('Cookies de sesión seguras', 'OWASP A05', 'Cabeceras Set-Cookie de /login', `${nh.cookies_sesion.join(' | ')}. session.secure = ${nd.configuracion.e2e.secure ?? nd.configuracion.e2e['session.secure']}; sin HTTPS en la prueba; session.encrypt = ${nd.configuracion.e2e['session.encrypt']}`, 'Parcial', 'INC-13'),
    ctl('Archivos privados (actas)', 'ISO 27001 A.8.3; OWASP A01', 'Rutas /storage y archivos del disco local; permisos de descarga por rol', `Disco local privado (${nd.configuracion.disco_local_visibility}), enlace public/storage = ${nd.configuracion.storage_link_public}; GET /storage/<acta> = 404 (CN-312 OK); descarga: manager/admin 200, secretario/afiliado 403 (CN-308…CN-311 OK); /storage/app/private = ${nh.rutas_sensibles['/storage/app/private']}`, 'Sí'),
    ctl('Carga de archivos validada (tipo y tamaño)', 'OWASP A04/A08', 'Foto 2 MB, documentos 5 MB, actas 10 MB, formatos y contenido real (texto/HTML/.exe renombrados), padrón .xlsx', `${cnOk(upload)}/${upload.length} casos CN OK (CN-82…98, CN-132…137, CN-284…294): límites exactos 2 MB / 5 MB / 10 MB (+1 byte rechazado) y firma real del archivo`, cnOk(upload) === upload.length ? 'Sí' : 'Parcial'),
    ctl('Inyección de fórmulas en Excel', 'OWASP A03 (CSV/Excel injection)', 'ExcelSafe: pruebas unitarias y exportación real', 'UT-ExcelSafe (=, +, -, @, tab, retorno → comilla inicial; texto normal/vacío/nulo intactos) y ReportsTest «neutraliza las celdas de texto que empiezan con = + - @»; ninguna celda de tipo fórmula', 'Sí'),
    ctl('Inyección SQL en buscadores', 'OWASP A03', 'Payloads comunes (OR 1=1, DROP TABLE, UNION SELECT, SLEEP, comodín, barra) en 6 buscadores autenticados como admin', `${nh.sqli.intentos} intentos; HTTP 500: ${nh.sqli.con_500}; errores SQL visibles: ${nh.sqli.con_error_sql_visible}; más lento ${nh.sqli.mas_lento_ms} ms (sin retardo inducido); tabla users intacta: ${nh.sqli.tabla_users_intacta}`, nh.sqli.con_500 === 0 && nh.sqli.con_error_sql_visible === 0 ? 'Sí' : 'No'),
    ctl('XSS (almacenado y reflejado)', 'OWASP A03', 'Alta de parada con <script> y búsqueda con <img onerror>; revisión de v-html', `Script SIN escapar en el HTML: ${nh.xss['HTML de la lista contiene el <script> SIN escapar']}; escapado: ${nh.xss['HTML contiene el nombre escapado (&lt;script&gt; / \\u003c)']}; reflejado sin escapar: ${nh.xss['búsqueda reflejada con <img onerror> sin escapar']}. v-html solo en etiquetas del paginador (servidor) y el pin SVG por rol (enum)`, 'Sí'),
    ctl('APP_DEBUG=false y páginas de error', 'OWASP A05', 'Configuración e2e, página 404 y ruta inválida', `e2e APP_DEBUG = ${nd.configuracion.e2e.APP_DEBUG}; 404 sin traza (${nh.pagina_404.contiene_traza ? 'CON traza' : 'sin traza'}). .env.example trae APP_DEBUG=${nd['configuracion']['.env.example'].APP_DEBUG}. El entorno de despliegue real no estuvo disponible para verificarlo`, 'Parcial', 'INC-14'),
    ctl('.env y archivos sensibles no accesibles por HTTP', 'OWASP A05', 'GET a /.env, /.git/config, logs, composer.json, artisan, la base y /vendor', `Respuestas: ${Object.entries(nh.rutas_sensibles).map(([k, v]) => `${k}=${v}`).join(', ')}. El bloqueo de /.env (403) lo da la configuración de nginx de la prueba; la del servidor de despliegue no se pudo comprobar`, 'Parcial', 'INC-14'),
    ctl('Cabeceras de seguridad', 'OWASP A05; ISO 27001 A.8.9', 'Cabeceras de GET /login', `Ausentes: ${nh.cabeceras.ausentes.join(', ')}. Presentes: ${nh.cabeceras.presentes.join(', ') || 'ninguna'}. Expone Server: ${nh.cabeceras.server} y X-Powered-By: ${nh.cabeceras['x-powered-by']}. Solo las descargas de archivos llevan X-Content-Type-Options`, 'No', 'INC-05, INC-06'),
    ctl('Pista de auditoría (quién modificó qué)', 'ISO 27001 A.8.15', 'Revisión de paquetes, tablas, columnas de autoría y Log:: en el código', `Sin paquete ni tabla de auditoría. Hay autoría solo en payment_transactions.registered_by, assignment_generations.user_id y minutes.user_id; ${nd.auditoria.llamadas_Log_en_app} llamadas a Log en toda la app (solo ${Object.keys(nd.auditoria.controladores_que_registran).join(', ')}) de ${nd.auditoria.controladores_total} controladores. No se registra quién creó/editó/eliminó afiliados, líneas, paradas, tramos ni cobros`, 'Parcial', 'INC-10'),
    ctl('Integridad de datos (únicos y llaves foráneas)', 'ISO 27001 A.8.28', 'PRAGMA foreign_keys/index_list y 6 violaciones reales (revertidas)', `foreign_keys=${nd.integridad.foreign_keys_activadas}; ${nd.integridad.fk_total} FK en ${nd.integridad.tablas_con_fk} tablas; ${nd.integridad.unicos_total} únicos. CI/placa/correo duplicados y FK inválidas: RECHAZADOS (5/5). Pero casi todas las FK son ON DELETE CASCADE: borrar a nivel de base una persona/afiliado/cobro arrastra pagos y recibos (la app lo bloquea con una regla propia)`, 'Parcial', 'INC-11'),
    ctl('Respaldo de la base de datos', 'ISO 27001 A.8.13', 'Búsqueda de procedimiento: database/backups, composer, routes/console.php, README', `Existe 1 copia manual (${nd.respaldo.archivos_en_database_backups.join(', ')}), ignorada por git. Sin paquete de respaldo, sin tarea programada, sin comando artisan y sin procedimiento documentado en el README`, 'No', 'INC-12'),
];

// ---------------------------------------------------------------- resumen
const nCaso = (a) => ({ total: a.length, aprobadas: a.filter((x) => x.estado === 'OK').length, reprobadas: a.filter((x) => x.estado !== 'OK').length });
const row = (bloque, herramienta, total, ok, decision) => ({ bloque, herramienta, total, aprobadas: ok, reprobadas: total - ok, exito_pct: pct(ok, total), decision });
const slaOk = [...carga.nginx_php_cgi.escenarios, ...carga.artisan_serve.escenarios].filter((e) => e.oficial);
const normaSi = normativa.filter((n) => n.resultado === 'Sí').length;
const resumen = [
    row('1. Unitarias (tests/Unit)', 'Pest + Xdebug', unitarias.totales_unitarias.pruebas, unitarias.totales_unitarias.aprobadas, `Aprobado con 2 defectos (INC-01, INC-02): ${clases.filter((c) => c.en_lista_de_criticas && c.lineas_pct > 85 && c.ramas_pct > 80).length}/${criticas.length} clases críticas cumplen la meta de cobertura; ${unitarias.clases_que_cumplen_meta} además sin pruebas fallidas`),
    row('1b. Suite completa', 'php artisan test', unitarias.suite_completa.pruebas, unitarias.suite_completa.aprobadas, 'Las 8 fallas son defectos documentados; ninguna prueba previa falla'),
    row('2. E2E frontend', 'Cypress 16.5.0 (Electron)', e2eFront.reduce((s, x) => s + x.pruebas, 0), e2eFront.reduce((s, x) => s + x.aprobadas, 0), 'Aprobado: 6/6 specs'),
    row('3. E2E backend (escenarios)', 'Postman + Newman 6.2.3', e2eBack.escenarios_total, e2eBack.escenarios_ok, 'Con 4 escenarios fallidos (INC-05, INC-07): cabeceras de seguridad y tamaño de cabeceras'),
    row('4. Caja negra', 'Pest con datasets', cajaNegra.total, cajaNegra.ok, 'Aprobado con 6 fallas (INC-03, INC-04); 10 de 12 módulos sin fallas'),
    row('5. Carga y estrés (escenarios oficiales)', 'Apache JMeter 5.6.3', slaOk.length, slaOk.filter((e) => e.estado_sla === 'CUMPLE').length, 'NO aprobado: ningún escenario de 200/300/500 hilos cumple el SLA (INC-08, INC-09)'),
    row('6. Normativa ISO 27001 / OWASP', 'Procedimientos reales (HTTP, BD, código)', normativa.length, normaSi, `${normativa.filter((n) => n.resultado === 'Parcial').length} Parcial y ${normativa.filter((n) => n.resultado === 'No').length} No (INC-04…INC-14)`),
];

writeFileSync(p('resultados.json'), JSON.stringify({ generado: new Date().toISOString().slice(0, 10), entorno, unitarias, e2e_frontend: e2eFront, e2e_backend: e2eBack, caja_negra: cajaNegra, carga, normativa, resumen }, null, 2));
console.log(resumen.map((r) => `${r.bloque.padEnd(42)} ${String(r.aprobadas).padStart(5)}/${String(r.total).padEnd(5)} ${r.exito_pct}%`).join('\n'));
