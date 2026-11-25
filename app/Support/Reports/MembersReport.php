<?php

namespace App\Support\Reports;

use App\Models\Member;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/** Informe de afiliados: por defecto los activos; el estado se puede cambiar o ver todos. */
class MembersReport
{
    public const DEFAULT_STATUS = 'activo';

    /** @param array{member_status?: ?string} $filters */
    public function __construct(private array $filters)
    {
    }

    public function status(): string
    {
        return $this->filters['member_status'] ?? self::DEFAULT_STATUS;
    }

    public function query(): Builder
    {
        return Member::query()
            ->when($this->status() !== 'todos', fn ($q) => $q->where('members.status', $this->status()));
    }

    public function rowsQuery(): Builder
    {
        return $this->query()
            ->join('people', 'people.ci', '=', 'members.person_id')
            ->leftJoin('licenses', 'licenses.license_number', '=', 'members.license_id')
            ->select([
                'members.id', 'members.status', 'members.affiliation_date',
                'people.ci', 'people.name', 'people.first_surname', 'people.second_surname', 'people.phone',
                'licenses.license_number', 'licenses.expiration_date',
            ])
            ->withCount('vehicles')
            ->orderBy('people.first_surname')->orderBy('people.second_surname')->orderBy('people.name')
            ->orderBy('members.id');
    }

    public function paginate(int $perPage = 20)
    {
        return $this->rowsQuery()->paginate($perPage)->withQueryString()->through(fn ($m) => $this->row($m));
    }

    public function lazyRows(): LazyCollection
    {
        return $this->rowsQuery()->lazy(1000)->map(fn ($m) => $this->row($m));
    }

    /** @return array{members: int, vehicles: int} Totales en la base de datos (no de la página). */
    public function totals(): array
    {
        return [
            'members' => $this->query()->count(),
            'vehicles' => Vehicle::query()->whereIn('member_id', $this->query()->select('members.id'))->count(),
        ];
    }

    private function row($m): array
    {
        return [
            'id' => $m->id,
            'ci' => $m->ci,
            'member' => trim("{$m->first_surname} {$m->second_surname} {$m->name}"),
            'phone' => $m->phone,
            'status' => $m->status,
            'affiliation_date' => substr((string) $m->getRawOriginal('affiliation_date'), 0, 10),
            'license' => $m->license_number,
            'license_expiration' => $m->expiration_date ? substr((string) $m->expiration_date, 0, 10) : null,
            'vehicles' => (int) $m->vehicles_count,
        ];
    }
}
