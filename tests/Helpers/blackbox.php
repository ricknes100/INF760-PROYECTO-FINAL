<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;

/*
|--------------------------------------------------------------------------
| Ayudas de las pruebas de CAJA NEGRA (tests/Feature/BlackBox)
|--------------------------------------------------------------------------
| Cada caso se identifica con CN-xx en el nombre. cnVerdict() compara lo esperado con lo obtenido y,
| si BLACKBOX_LOG apunta a un archivo, agrega una línea JSON por caso (entrada, esperado, obtenido,
| estado) para armar el informe. Sin esa variable las pruebas corren igual y no escriben nada.
*/

/** Roles + sin usuarios demo. Se llama desde beforeEach de cada archivo. */
function cnSetup(): void
{
    test()->seed(RolePermissionSeeder::class);
    User::where('email', 'like', '%@sindicato.com')->delete();
}

function cnUser(string $role, array $attrs = []): User
{
    return User::factory()->create($attrs)->assignRole($role);
}

/** Claves con error de validación de la última respuesta (sesión o JSON). */
function cnErrorKeys($response = null): array
{
    $keys = [];
    $bag = session('errors');
    if (is_array($bag)) {   // la sesión de pruebas guarda la bolsa serializada: {default: {messages: {campo: [...]}}}
        $keys = array_merge($keys, array_keys($bag['default']['messages'] ?? []));
    } elseif ($bag) {
        $keys = array_merge($keys, $bag->getBag('default')->keys());
    }
    if ($response && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
        $json = $response->json();
        $keys = array_merge($keys, array_keys($json['errors'] ?? []));
    }

    return array_values(array_unique($keys));
}

/** Resume una respuesta: ['status' => int, 'errors' => string[]] */
function cnResult($response): array
{
    return ['status' => $response->getStatusCode(), 'errors' => cnErrorKeys($response)];
}

function cnOutcome(array $r): string
{
    if ($r['errors']) {
        return 'rechazado (error en '.implode(', ', $r['errors']).')';
    }

    return $r['status'] >= 400 ? "HTTP {$r['status']}" : "aceptado (HTTP {$r['status']})";
}

/** ¿Cumple lo esperado? 'ok' = sin errores y HTTP < 400; ['campo', ...] = esos campos con error; int = código HTTP. */
function cnMatches(array $r, array|string|int $expect): bool
{
    return match (true) {
        $expect === 'ok' => $r['errors'] === [] && $r['status'] < 400,
        is_int($expect) => $r['status'] === $expect,
        default => $r['status'] < 400 || $r['status'] === 422 ? array_diff($expect, $r['errors']) === [] : false,
    };
}

function cnExpectLabel(array|string|int $expect): string
{
    return match (true) {
        $expect === 'ok' => 'aceptado',
        is_int($expect) => "HTTP $expect",
        default => 'rechazado (error en '.implode(', ', $expect).')',
    };
}

/** Registra el caso y falla la prueba si lo obtenido no es lo esperado. */
function cnVerdict(string $module, string $technique, string $id, string $input, array|string|int $expect, array $result, ?string $obtainedOverride = null): void
{
    $ok = cnMatches($result, $expect);
    cnRecord($module, $technique, $id, $input, cnExpectLabel($expect), $obtainedOverride ?? cnOutcome($result), $ok);

    expect($ok)->toBeTrue("$id [$module] $input → esperado: ".cnExpectLabel($expect).'; obtenido: '.($obtainedOverride ?? cnOutcome($result)));
}

/** Veredicto con valores propios (para comprobaciones que no son una respuesta HTTP). */
function cnCheck(string $module, string $technique, string $id, string $input, string $expected, string $obtained, bool $ok): void
{
    cnRecord($module, $technique, $id, $input, $expected, $obtained, $ok);

    expect($ok)->toBeTrue("$id [$module] $input → esperado: $expected; obtenido: $obtained");
}

function cnRecord(string $module, string $technique, string $id, string $input, string $expected, string $obtained, bool $ok): void
{
    $path = getenv('BLACKBOX_LOG');
    if (! $path) {
        return;
    }

    file_put_contents($path, json_encode([
        'id' => $id, 'modulo' => $module, 'tecnica' => $technique, 'entrada' => $input,
        'esperado' => $expected, 'obtenido' => $obtained, 'estado' => $ok ? 'OK' : 'FALLA',
    ], JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND | LOCK_EX);
}

/** Archivo real en disco de $bytes bytes: el MIME se detecta por el contenido, no por el nombre. */
function cnFile(string $kind, int $bytes, ?string $name = null): UploadedFile
{
    $head = match ($kind) {
        'png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHvHq2wAAAABJRU5ErkJggg=='),
        'jpg' => hex2bin('ffd8ffe000104a46494600010100000100010000').str_repeat("\0", 8)."\xff\xd9",
        'pdf' => "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF",
        'gif' => 'GIF89a'."\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;",
        'txt' => 'texto plano sin firma de imagen',
        'exe' => "MZ\x90\x00\x03\x00\x00\x00",
        'html' => '<html><body>hola</body></html>',
        default => $kind,
    };

    $path = tempnam(sys_get_temp_dir(), 'cn');
    file_put_contents($path, strlen($head) >= $bytes ? $head : $head.str_repeat('0', $bytes - strlen($head)));

    $name ??= 'archivo.'.($kind === 'jpg' ? 'jpg' : $kind);
    $mime = match ($kind) { 'png' => 'image/png', 'jpg' => 'image/jpeg', 'pdf' => 'application/pdf', 'gif' => 'image/gif', default => 'application/octet-stream' };

    return new UploadedFile($path, $name, $mime, null, true);
}

const CN_KB = 1024;
const CN_MB = 1024 * 1024;

// --- Líneas, paradas y tramos (autónomo: no depende de otros helpers de tests) ---

/** Paradas nuevas separadas ~110 m entre sí. */
function cnStops(int $n): array
{
    static $seq = 0;

    return array_map(function () use (&$seq) {
        $seq++;

        return App\Models\Stop::create(['name' => "Parada CN $seq", 'latitude' => -19.58 - $seq / 1000, 'longitude' => -65.75 - $seq / 1000]);
    }, range(1, $n));
}

/** Tramo A→B con 3 puntos de paso sobre la recta (se reutiliza si existe). */
function cnSegment(App\Models\Stop $from, App\Models\Stop $to): App\Models\Segment
{
    $s = App\Models\Segment::where('origin_stop_id', $from->id)->where('destination_stop_id', $to->id)->first();
    if (! $s) {
        $s = App\Models\Segment::create(['name' => "CN {$from->id}-{$to->id}", 'origin_stop_id' => $from->id, 'destination_stop_id' => $to->id]);
        foreach ([1, 2, 3] as $i) {
            $s->waypoints()->create(['position' => $i,
                'latitude' => round($from->latitude + ($to->latitude - $from->latitude) * $i / 4, 6),
                'longitude' => round($from->longitude + ($to->longitude - $from->longitude) * $i / 4, 6)]);
        }
    }

    return $s->load(['originStop', 'destinationStop', 'waypoints']);
}

/** Un sentido válido: trazo = tramos concatenados (o el $path dado), vínculos y paradas. */
function cnDirection(array $stops, ?array $path = null, ?array $banner = null): array
{
    $stops = array_values($stops);
    $links = [];
    $auto = [['lat' => (float) $stops[0]->latitude, 'lng' => (float) $stops[0]->longitude]];
    for ($i = 1; $i < count($stops); $i++) {
        $seg = cnSegment($stops[$i - 1], $stops[$i]);
        $links[] = ['order' => $i, 'segment_id' => $seg->id, 'reversed' => false];
        array_push($auto, ...array_slice($seg->polyline(), 1));
    }
    $banner ??= range(0, min(5, count($stops)) - 1);

    return [
        'path' => $path ?? $auto,
        'segments' => $links,
        'stops' => array_map(fn ($s, $i) => ['id' => $s->id, 'inBanner' => in_array($i, $banner, true)], $stops, array_keys($stops)),
    ];
}

/** Payload de línea (mismo identificador en ambos sentidos). */
function cnLinePayload(array $stops, array $over = []): array
{
    return $over + ['name' => 'K', 'mode' => 'same', 'color' => '#0ea5e9',
        'ida' => cnDirection($stops), 'vuelta' => cnDirection(array_reverse($stops))];
}

/** $n puntos repartidos sobre la recta entre dos puntos (para el límite de 500 puntos del trazo). */
function cnStraightPath(array $a, array $b, int $n): array
{
    return array_map(fn ($i) => [
        'lat' => $a['lat'] + ($b['lat'] - $a['lat']) * $i / ($n - 1),
        'lng' => $a['lng'] + ($b['lng'] - $a['lng']) * $i / ($n - 1),
    ], range(0, $n - 1));
}
