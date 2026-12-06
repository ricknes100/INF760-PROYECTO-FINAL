// Crea .env.e2e (solo pruebas), el árbol storage-e2e/ y la base database/e2e.sqlite vacía.
// NUNCA toca .env, database.sqlite ni storage/. Uso: node tests/e2e/scripts/setup-env.mjs
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, writeFileSync, closeSync, openSync } from 'node:fs';
import { resolve, join } from 'node:path';

const root = resolve(import.meta.dirname, '../../..');
const slash = (p) => p.split(String.fromCharCode(92)).join('/');

for (const d of ['app/private', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'framework/testing', 'logs']) {
    mkdirSync(join(root, 'storage-e2e', d), { recursive: true });
}

const dbFile = join(root, 'database', 'e2e.sqlite');
if (!existsSync(dbFile)) closeSync(openSync(dbFile, 'w'));

const env = `# Entorno SOLO para pruebas E2E / API / carga (generado por tests/e2e/scripts/setup-env.mjs).
APP_NAME="Sindicato E2E"
APP_ENV=e2e
APP_KEY=base64:${randomBytes(32).toString('base64')}
APP_DEBUG=false
APP_URL=http://127.0.0.1:8765
APP_LOCALE=en
APP_TIMEZONE=America/La_Paz
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
DB_DATABASE=${slash(dbFile)}
SESSION_DRIVER=file
SESSION_LIFETIME=120
CACHE_STORE=file
QUEUE_CONNECTION=sync
BROADCAST_CONNECTION=null
FILESYSTEM_DISK=local
MAIL_MAILER=array
LARAVEL_STORAGE_PATH=${slash(join(root, 'storage-e2e'))}
VITE_MAPBOX_TOKEN=
`;
writeFileSync(join(root, '.env.e2e'), env);
console.log('Listo: .env.e2e, storage-e2e/ y database/e2e.sqlite');
