<?php

use App\Models\Assignment;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;

function makeAssignLines(int $n): array
{
    return collect(range(1, $n))->map(fn ($i) => Line::create([
        'name' => "L$i", 'direction' => 'ida', 'color' => '#000000', 'active' => true,
    ]))->all();
}

function makeEligibleMember(string $status = 'activo', bool $vehicle = true): Member
{
    static $seq = 0;
    $seq++;

    $person = Person::create([
        'ci' => (string) (1000000 + $seq), 'name' => "N$seq", 'first_surname' => 'A',
        'second_surname' => 'B', 'phone' => '70000000',
    ]);
    $license = License::create(['license_number' => "LIC$seq", 'expiration_date' => '2030-01-01']);
    $member = Member::create([
        'person_id' => $person->ci,
        'user_id' => User::factory()->create()->id,
        'license_id' => $license->license_number,
        'birth_date' => '1980-01-01',
        'affiliation_date' => '2020-01-01',
        'status' => $status,
    ]);

    if ($vehicle) {
        Vehicle::create([
            'member_id' => $member->id, 'plate' => "PL$seq", 'brand' => 'Toyota',
            'model' => '2015', 'ruat' => "R$seq", 'available' => true,
        ]);
    }

    return $member;
}

/** Línea aprobada asignada al afiliado en la fecha. */
function assignedLineOn(Member $member, string $date): ?int
{
    return Assignment::where('member_id', $member->id)->where('date', $date)
        ->where('status', 'aprobado')->value('line_id');
}

/**
 * Líneas completas (ida + vuelta): devuelve [nombre => ['ida' => Line, 'vuelta' => Line]].
 * Con $withRoutes crea además trazo y paradas para poder mostrarlas en pantalla.
 */
function makeLinePairs(array $names, bool $withRoutes = false): array
{
    $stops = [];
    if ($withRoutes) {
        foreach (range(1, 3) as $i) {
            $stops[] = \App\Models\Stop::firstOrCreate(
                ['name' => "Parada P$i"],
                ['latitude' => -19.58 - $i / 100, 'longitude' => -65.75 - $i / 100]
            );
        }
    }

    $pairs = [];
    foreach ($names as $name) {
        foreach (['ida', 'vuelta'] as $direction) {
            $line = Line::create(['name' => $name, 'direction' => $direction, 'color' => '0ea5e9', 'active' => true]);
            $pairs[$name][$direction] = $line;

            if ($withRoutes) {
                $ordered = $direction === 'ida' ? $stops : array_reverse($stops);
                \App\Support\LineBuilder::saveDirection(
                    $line,
                    collect($ordered)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
                    collect($ordered)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all()
                );
            }
        }

        \App\Support\LinePairing::link($pairs[$name]['ida'], $pairs[$name]['vuelta']);
    }

    return $pairs;
}
