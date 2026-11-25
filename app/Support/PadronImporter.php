<?php

namespace App\Support;

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Importación del padrón desde un .xlsx. TODO O NADA: primero se valida el archivo completo en
 * memoria (con los CI, placas, RUAT, licencias y correos existentes precargados, sin consultar la
 * base fila por fila); si hay algún error no se escribe nada, y si todo es válido se importa en
 * UNA transacción.
 *
 * Una fila = un afiliado con hasta un vehículo. Varios vehículos: se repite el CI en filas
 * CONTIGUAS (fila de continuación): solo agrega un vehículo; los demás datos del afiliado deben
 * estar vacíos o coincidir con los de su primera fila. Un CI repetido en filas no contiguas es error.
 *
 * Solo se leen VALORES (nunca se calculan fórmulas ni se ejecutan macros).
 */
class PadronImporter
{
    public const MAX_ROWS = 2000;
    public const MAX_ERRORS = 200;
    public const GENERATED_EMAIL_DOMAIN = 'afiliados.sindicato.local';

    /** Campo => encabezado de la plantilla (en el orden de la plantilla). */
    public const COLUMNS = [
        'ci' => 'CI',
        'name' => 'Nombres',
        'first_surname' => 'Apellido paterno',
        'second_surname' => 'Apellido materno',
        'phone' => 'Teléfono',
        'birth_date' => 'Fecha de nacimiento',
        'affiliation_date' => 'Fecha de afiliación',
        'status' => 'Estado',
        'email' => 'Correo',
        'license_number' => 'Nro. de licencia',
        'expiration_date' => 'Vencimiento de licencia',
        'plate' => 'Placa',
        'brand' => 'Marca',
        'model' => 'Modelo',
        'ruat' => 'RUAT',
    ];

    private const DATE_FIELDS = ['birth_date', 'affiliation_date', 'expiration_date'];
    private const VEHICLE_FIELDS = ['plate', 'brand', 'model', 'ruat'];
    /** Datos del afiliado que una fila de continuación puede repetir (deben coincidir). */
    private const REPEATABLE_FIELDS = ['name', 'first_surname', 'second_surname', 'phone', 'birth_date', 'affiliation_date', 'status', 'email', 'license_number', 'expiration_date'];

    /** @var array<int, array<string, mixed>> */
    private array $errors = [];
    private int $errorCount = 0;

    /** Valores existentes en la base (clave normalizada => índice) y vistos en el archivo (clave => fila). */
    private array $existing = [];
    private array $seen = [];
    /** Valor original (texto) de las fechas no interpretables de la fila actual, para mostrarlo en el error. */
    private array $rawDates = [];

    /**
     * Lee y valida el archivo. Devuelve los afiliados listos para importar y los errores.
     *
     * @return array{groups: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>, error_count: int, rows: int}
     */
    public function analyze(string $path): array
    {
        $this->errors = [];
        $this->errorCount = 0;
        $this->seen = ['ci' => [], 'plate' => [], 'ruat' => [], 'license' => [], 'email' => []];

        $rows = $this->readRows($path);
        if ($rows === null) {
            return ['groups' => [], 'errors' => $this->publicErrors(), 'error_count' => $this->errorCount, 'rows' => 0];
        }

        $this->preload();

        $groups = [];
        $current = null;   // ['key' => clave del CI, 'cells' => celdas de su primera fila, 'data' => afiliado]

        foreach ($rows as $excelRow => $raw) {
            $cells = $this->cells($raw);
            $ciKey = $this->ciKey($cells['ci']);

            // Fila de continuación: mismo CI que la fila de datos inmediatamente anterior.
            if ($current !== null && $ciKey !== '' && $ciKey === $current['key']) {
                $current['data']['vehicles'][] = $this->continuation($excelRow, $cells, $current);

                continue;
            }

            if ($current !== null) {
                $groups[] = $current['data'];
            }
            $current = ['key' => $ciKey, 'cells' => $cells, 'data' => $this->firstRow($excelRow, $cells)];
        }

        if ($current !== null) {
            $groups[] = $current['data'];
        }

        return ['groups' => $groups, 'errors' => $this->publicErrors(), 'error_count' => $this->errorCount, 'rows' => count($rows)];
    }

    /**
     * Inserta los afiliados ya validados, en UNA transacción: si algo falla, no queda nada guardado.
     *
     * @return array{members: int, vehicles: int}
     */
    public function import(array $groups): array
    {
        return DB::transaction(function () use ($groups) {
            $members = 0;
            $vehicles = 0;

            foreach ($groups as $g) {
                $person = Person::create([
                    'ci' => $g['ci'], 'name' => $g['name'], 'first_surname' => $g['first_surname'],
                    'second_surname' => $g['second_surname'], 'phone' => $g['phone'],
                ]);

                $user = MemberAccounts::createUser("{$person->name} {$person->first_surname}", $g['email']);

                $licenseNumber = null;
                if ($g['license_number'] !== null) {
                    $licenseNumber = License::create([
                        'license_number' => $g['license_number'], 'expiration_date' => $g['expiration_date'],
                    ])->license_number;
                }

                $member = Member::create([
                    'person_id' => $person->ci, 'user_id' => $user->id, 'license_id' => $licenseNumber,
                    'birth_date' => $g['birth_date'], 'affiliation_date' => $g['affiliation_date'], 'status' => $g['status'],
                ]);
                $members++;

                foreach ($g['vehicles'] as $v) {
                    Vehicle::create([
                        'member_id' => $member->id, 'plate' => $v['plate'], 'brand' => $v['brand'],
                        'model' => $v['model'], 'ruat' => $v['ruat'],
                    ]);
                    $vehicles++;
                }
            }

            return ['members' => $members, 'vehicles' => $vehicles];
        });
    }

    // ------------------------------------------------------------------ lectura

    /**
     * Filas de datos con su número de fila de Excel (se omiten las completamente vacías).
     *
     * @return array<int, array<string, mixed>>|null  null si el archivo no sirve (error ya registrado)
     */
    private function readRows(string $path): ?array
    {
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);      // solo valores: no se evalúan fórmulas
            $reader->setReadEmptyCells(false);
            $data = $reader->load($path)->getSheet(0)->toArray(null, false, false, false);
        } catch (\Throwable) {
            $this->addError(1, 'Archivo', '', 'No se pudo leer el archivo: debe ser un .xlsx válido.');

            return null;
        }

        $header = array_shift($data) ?? [];
        $index = [];
        foreach ($header as $i => $title) {
            $index[$this->headerKey((string) $title)] ??= $i;
        }

        $map = [];
        foreach (self::COLUMNS as $field => $title) {
            if (isset($index[$this->headerKey($title)])) {
                $map[$field] = $index[$this->headerKey($title)];
            } else {
                $this->addError(1, $title, '', "Falta la columna «{$title}». Use la plantilla descargable.");
            }
        }
        if (count($map) < count(self::COLUMNS)) {
            return null;
        }

        $rows = [];
        foreach ($data as $i => $line) {
            $row = [];
            foreach ($map as $field => $col) {
                $row[$field] = $line[$col] ?? null;
            }
            if (collect($row)->every(fn ($v) => $v === null || trim((string) $v) === '')) {
                continue;
            }
            $rows[$i + 2] = $row;
        }

        if (count($rows) > self::MAX_ROWS) {
            $this->addError(1, 'Archivo', '', 'El archivo tiene más de '.self::MAX_ROWS.' filas de datos. Divídalo en varios archivos.');

            return null;
        }

        return $rows;
    }

    private function headerKey(string $title): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($title)));
    }

    /** Precarga (una consulta por tabla) lo que ya existe en la base. */
    private function preload(): void
    {
        $keys = fn (string $table, string $column, callable $fn) => array_flip(DB::table($table)->pluck($column)->map(fn ($v) => $fn((string) $v))->all());

        $this->existing = [
            'ci' => $keys('people', 'ci', fn ($v) => $this->ciKey($v)),
            'plate' => $keys('vehicles', 'plate', fn ($v) => $this->plateKey($v)),
            'ruat' => $keys('vehicles', 'ruat', fn ($v) => $this->plain($v)),
            'license' => $keys('licenses', 'license_number', fn ($v) => $this->plain($v)),
            'email' => $keys('users', 'email', fn ($v) => Str::lower($v)),
        ];
    }

    // ------------------------------------------------------------------ normalización

    /** Texto limpio: sin espacios sobrantes; los números de Excel (12345.0) sin decimales. */
    private function clean(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_float($value) || is_int($value)) {
            return floor((float) $value) == (float) $value
                ? (string) (int) $value
                : rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
        }

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', (string) $value));
    }

    /** @return array<string, mixed> texto limpio por campo; las fechas quedan crudas para interpretarlas. */
    private function cells(array $raw): array
    {
        $cells = [];
        foreach (self::COLUMNS as $field => $_) {
            $cells[$field] = in_array($field, self::DATE_FIELDS, true) ? $raw[$field] : $this->clean($raw[$field] ?? null);
        }

        return $cells;
    }

    private function compact(string $value): string
    {
        return preg_replace('/\s+/', '', $value);
    }

    /** CI sin espacios ni ceros a la izquierda, en mayúsculas (clave de comparación). */
    private function ciKey(string $ci): string
    {
        $compact = $this->compact($ci);
        $key = ltrim(Str::upper($compact), '0');

        return $key === '' && $compact !== '' ? '0' : $key;
    }

    /** Placa sin espacios ni guiones, en mayúsculas (valor guardado y clave de comparación). */
    private function plateKey(string $plate): string
    {
        return Str::upper(preg_replace('/[\s\-]+/', '', $plate));
    }

    private function plain(string $value): string
    {
        return Str::upper($this->compact($value));
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /** Fecha de Excel (número) o texto dd/mm/aaaa / aaaa-mm-dd. Devuelve Y-m-d o null si no es válida. */
    private function parseDate(mixed $value): ?string
    {
        if ($this->isEmpty($value)) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return ($value < 1 || $value > 100000)
                ? null
                : Carbon::instance(Date::excelToDateTimeObject($value))->toDateString();
        }

        $text = trim((string) $value);

        if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $text, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return "$m[1]-$m[2]-$m[3]";
        }

        return null;
    }

    // ------------------------------------------------------------------ filas

    /** Primera fila de un afiliado: persona, licencia, correo y (opcionalmente) su primer vehículo. */
    private function firstRow(int $row, array $cells): array
    {
        $hasVehicle = collect(self::VEHICLE_FIELDS)->contains(fn ($f) => $cells[$f] !== '');
        $data = $this->personData($row, $cells);

        if ($hasVehicle) {
            $data += $this->vehicleData($cells);
        }

        $rules = MemberRules::person(false) + MemberRules::user(false, false) + MemberRules::member() + MemberRules::license(false);
        if ($hasVehicle) {
            $rules += MemberRules::vehicle(false);
        }
        $this->validate($row, $data, $rules);

        // Duplicados contra la base y dentro del archivo.
        $ciDuplicated = $this->duplicate($row, 'ci', $this->ciKey($cells['ci']), 'ci', 'El CI', $cells['ci']);
        if ($data['license_number'] !== null) {
            $this->duplicate($row, 'license', $this->plain($data['license_number']), 'license_number', 'El número de licencia', $data['license_number']);
        }

        $email = $data['email'];
        $generated = $email === null && $cells['ci'] !== '';
        if ($generated) {
            $email = Str::lower($this->compact($cells['ci'])).'@'.self::GENERATED_EMAIL_DOMAIN;
        }
        // Si el CI ya es un error, el correo generado a partir de él no se vuelve a reportar.
        if ($email !== null && ! ($generated && $ciDuplicated)) {
            $this->duplicate($row, 'email', Str::lower($email), 'email', $generated ? 'El correo generado a partir del CI' : 'El correo', $email);
        }

        $vehicles = [];
        if ($hasVehicle) {
            $this->vehicleDuplicates($row, $cells);
            $vehicles[] = $this->vehicleData($cells) + ['row' => $row];
        }

        return array_merge($data, ['row' => $row, 'email' => $email, 'vehicles' => $vehicles]);
    }

    /**
     * Fila de continuación: agrega un vehículo a un afiliado ya declarado. Los demás datos del
     * afiliado, si se escriben, deben coincidir con los de su primera fila.
     */
    private function continuation(int $row, array $cells, array $current): array
    {
        $first = $current['cells'];
        $firstRow = $current['data']['row'];
        $order = array_flip(array_keys(self::COLUMNS));

        foreach (self::REPEATABLE_FIELDS as $field) {
            if ($this->isEmpty($cells[$field])) {
                continue;
            }

            $same = in_array($field, self::DATE_FIELDS, true)
                ? $this->parseDate($cells[$field]) === $this->parseDate($first[$field])
                : Str::lower((string) $cells[$field]) === Str::lower((string) $first[$field]);

            if (! $same) {
                $this->addError($row, self::COLUMNS[$field], $this->clean($cells[$field]),
                    "No coincide con la fila {$firstRow} del mismo afiliado (una fila repetida solo agrega un vehículo).", $order[$field]);
            }
        }

        // Los cuatro datos del vehículo son obligatorios en la fila de continuación.
        $this->validate($row, $this->vehicleData($cells), MemberRules::vehicle(false));
        $this->vehicleDuplicates($row, $cells);

        return $this->vehicleData($cells) + ['row' => $row];
    }

    /** Persona + licencia + afiliado normalizados (vacío => null; fechas a Y-m-d; estado y correo en minúsculas). */
    private function personData(int $row, array $cells): array
    {
        $order = array_flip(array_keys(self::COLUMNS));
        $data = ['ci' => $cells['ci'] === '' ? null : $this->compact($cells['ci'])];

        foreach (['name', 'first_surname', 'second_surname', 'phone', 'status', 'email', 'license_number'] as $field) {
            $value = $cells[$field];
            $data[$field] = $value === '' ? null : (in_array($field, ['status', 'email'], true) ? Str::lower($value) : $value);

            if ($value !== '' && str_starts_with($value, '=')) {
                $this->addError($row, self::COLUMNS[$field], $value, 'No se permiten fórmulas: la celda no puede empezar con «=».', $order[$field]);
            }
        }

        foreach (self::DATE_FIELDS as $field) {
            // Si no se pudo interpretar se envía un valor que la regla "date" rechaza.
            $data[$field] = $this->isEmpty($cells[$field]) ? null : ($this->parseDate($cells[$field]) ?? 'fecha-no-valida');
            $this->rawDates[$field] = $this->clean($cells[$field]);
        }

        return $data;
    }

    private function vehicleData(array $cells): array
    {
        return [
            'plate' => $cells['plate'] === '' ? null : $this->plateKey($cells['plate']),
            'brand' => $cells['brand'] === '' ? null : $cells['brand'],
            'model' => $cells['model'] === '' ? null : $cells['model'],
            'ruat' => $cells['ruat'] === '' ? null : $cells['ruat'],
        ];
    }

    private function vehicleDuplicates(int $row, array $cells): void
    {
        if ($cells['plate'] !== '') {
            $this->duplicate($row, 'plate', $this->plateKey($cells['plate']), 'plate', 'La placa', $cells['plate']);
        }
        if ($cells['ruat'] !== '') {
            $this->duplicate($row, 'ruat', $this->plain($cells['ruat']), 'ruat', 'El RUAT', $cells['ruat']);
        }
    }

    // ------------------------------------------------------------------ validación y errores

    private function validate(int $row, array $data, array $rules): void
    {
        $validator = Validator::make($data, $rules, MemberRules::messages(), self::COLUMNS);
        if ($validator->passes()) {
            return;
        }

        $order = array_flip(array_keys(self::COLUMNS));
        foreach ($validator->errors()->messages() as $field => $messages) {
            $value = $data[$field] ?? '';
            $this->addError($row, self::COLUMNS[$field] ?? $field, $value === 'fecha-no-valida' ? ($this->rawDates[$field] ?? '') : (string) $value, $messages[0], $order[$field] ?? 99);
        }
    }

    /** Un valor ya existente o repetido en el archivo es un error; nunca se duplica ni sobrescribe. */
    private function duplicate(int $row, string $bucket, string $key, string $field, string $label, ?string $value): bool
    {
        if ($key === '') {
            return false;
        }

        $order = array_search($field, array_keys(self::COLUMNS), true);

        if (isset($this->existing[$bucket][$key])) {
            $this->addError($row, self::COLUMNS[$field], (string) $value, "{$label} ya existe en la base de datos.", $order);

            return true;
        } elseif (isset($this->seen[$bucket][$key])) {
            $this->addError($row, self::COLUMNS[$field], (string) $value, "{$label} se repite: ya aparece en la fila {$this->seen[$bucket][$key]}.", $order);

            return true;
        }

        $this->seen[$bucket][$key] = $row;

        return false;
    }

    private function addError(int $row, string $column, string $value, string $message, int $order = 0): void
    {
        $this->errorCount++;

        if (count($this->errors) < self::MAX_ERRORS) {
            $this->errors[] = ['row' => $row, 'column' => $column, 'value' => $this->display($value), 'message' => $message, 'order' => $order];
        }
    }

    /** Errores ordenados por fila y columna, sin el campo interno de orden. */
    private function publicErrors(): array
    {
        $errors = $this->errors;
        usort($errors, fn ($a, $b) => [$a['row'], $a['order']] <=> [$b['row'], $b['order']]);

        return array_map(fn ($e) => ['row' => $e['row'], 'column' => $e['column'], 'value' => $e['value'], 'message' => $e['message']], $errors);
    }

    private function display(string $value): string
    {
        return mb_strlen($value) > 60 ? mb_substr($value, 0, 57).'…' : $value;
    }
}
