import { defineConfig } from 'cypress';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const root = resolve(import.meta.dirname, '../..');
const out = resolve(root, 'docs/pruebas/cypress');

export default defineConfig({
    e2e: {
        baseUrl: process.env.E2E_URL || 'http://127.0.0.1:8765',
        specPattern: 'cypress/e2e/**/*.cy.js',
        supportFile: 'cypress/support/e2e.js',
        fixturesFolder: 'cypress/fixtures',
        screenshotsFolder: resolve(out, 'screenshots'),
        videosFolder: resolve(out, 'videos'),
        downloadsFolder: resolve(out, 'downloads'),
        video: true,
        videoCompression: 32,
        viewportWidth: 1366,
        viewportHeight: 768,
        defaultCommandTimeout: 10000,
        retries: 0,
        setupNodeEvents(on) {
            // Resultado por spec (para el informe): duración real, pruebas, capturas y video.
            on('after:spec', (spec, results) => {
                mkdirSync(resolve(out, 'specs'), { recursive: true });
                writeFileSync(resolve(out, 'specs', `${spec.name.replace('.cy.js', '')}.json`), JSON.stringify({
                    spec: spec.name,
                    durationMs: results.stats.duration,
                    tests: results.stats.tests, passes: results.stats.passes, failures: results.stats.failures,
                    startedAt: results.stats.startedAt, endedAt: results.stats.endedAt,
                    cases: results.tests.map((t) => ({ title: t.title.join(' > '), state: t.state, displayError: t.displayError })),
                    screenshots: results.screenshots.map((s) => s.path),
                    video: results.video,
                }, null, 2));
            });

            on('task', {
                deleteDownloads() {
                    rmSync(resolve(out, 'downloads'), { recursive: true, force: true });
                    mkdirSync(resolve(out, 'downloads'), { recursive: true });
                    return null;
                },
                // Espera (hasta 15 s) a que aparezca un archivo con esa extensión en la carpeta de descargas.
                async findDownload(ext) {
                    const dir = resolve(out, 'downloads');
                    for (let i = 0; i < 30; i++) {
                        const hit = existsSync(dir) ? readdirSync(dir).find((f) => f.endsWith(ext)) : undefined;
                        if (hit) return hit;
                        await new Promise((r) => setTimeout(r, 500));
                    }
                    return null;
                },
                // Lee un .xlsx con PHP (ZipArchive) y devuelve el texto de sus celdas: comprueba el CONTENIDO exportado.
                xlsxText(file) {
                    const script = resolve(import.meta.dirname, 'scripts/xlsx-text.php');
                    return JSON.parse(execFileSync('php', [script, file], { encoding: 'utf8', shell: true }));
                },
            });
        },
    },
});
