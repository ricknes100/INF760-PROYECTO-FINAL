<?php

namespace App\Models;

use App\Support\LineIdentifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Una línea son dos filas (ida y vuelta) enlazadas de forma cruzada con pair_id.
 * pair_id no es asignable en masa: se escribe con App\Support\LinePairing, y desde la
 * aplicación nunca se cambia ni se quita una vez puesto.
 *
 * name es el identificador de ESE sentido; la ida y la vuelta pueden llamarse distinto.
 * Para mostrar la línea se usa siempre $line->label.
 */
class Line extends Model
{
    protected $fillable = [
        'name',
        'direction',
        'color',
        'active'
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    public const DIRECTIONS = ['ida', 'vuelta'];

    protected static function booted(): void
    {
        static::saving(function (Line $line) {
            if (! $line->exists || $line->isDirty('name')) {
                $line->guardIdentifier();
            }

            if (! $line->exists) {
                return;
            }

            $original = $line->getOriginal('pair_id');

            if ($original !== null && $line->isDirty('pair_id')) {
                throw new LogicException('No se puede quitar ni cambiar la pareja de una línea.');
            }

            if ($original !== null && $line->isDirty('direction')) {
                throw new LogicException('No se puede cambiar el sentido de una línea con pareja.');
            }

            if ($line->isDirty('pair_id') && $line->pair_id !== null) {
                $other = static::find($line->pair_id);
                if ($other && $other->direction === $line->direction) {
                    throw new LogicException('Una pareja necesita una ida y una vuelta, nunca dos del mismo sentido.');
                }
            }
        });
    }

    /**
     * Un identificador no puede estar en dos líneas. Solo lo comparten la ida y la vuelta de la
     * misma línea (ya enlazadas, o ambas sin enlazar mientras se está formando la pareja).
     * La fila repetida con el mismo sentido y nombre la rechaza el índice único de la base.
     */
    private function guardIdentifier(): void
    {
        $key = LineIdentifier::key($this->name);

        $taken = static::query()
            ->when($this->exists, fn ($q) => $q->where('id', '!=', $this->id))
            ->get(['id', 'name', 'direction', 'pair_id'])
            ->contains(function (Line $other) use ($key) {
                if (LineIdentifier::key($other->name) !== $key) {
                    return false;
                }
                if ($this->pair_id !== null) {
                    return $other->id !== $this->pair_id;
                }
                if ($other->pair_id !== null) {
                    return true;
                }

                return $other->direction === $this->direction && $other->name !== $this->name;
            });

        if ($taken) {
            throw new LogicException("El identificador {$this->name} ya pertenece a otra línea.");
        }
    }

    /** Etiqueta de la línea completa: "J" o "X/B" (ida primero). */
    public function getLabelAttribute(): string
    {
        $pair = $this->pair_id ? $this->pair : null;

        if (! $pair) {
            return (string) $this->name;
        }

        [$ida, $vuelta] = $this->isVuelta() ? [$pair, $this] : [$this, $pair];

        return LineIdentifier::label($ida->name, $vuelta->name);
    }

    public function pair(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pair_id');
    }

    public function isIda(): bool
    {
        return $this->direction === 'ida';
    }

    public function isVuelta(): bool
    {
        return $this->direction === 'vuelta';
    }

    /** La otra fila de la línea (ida <-> vuelta), o null si no tiene pareja. */
    public function counterpart(): ?self
    {
        return $this->pair;
    }

    /** Alias de counterpart() para no romper llamadas existentes. */
    public function partner(): ?self
    {
        return $this->counterpart();
    }

    /** Fila que representa a la línea completa: la "ida" (o la propia fila si no tiene pareja). */
    public function representative(): self
    {
        return $this->isVuelta() && $this->pair ? $this->pair : $this;
    }

    /** Una fila por línea: la ida, y las filas sin pareja que no sean ida. */
    public function scopeRepresentatives(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('lines.direction', 'ida')->orWhereNull('lines.pair_id'));
    }

    public function route(): HasOne
    {
        return $this->hasOne(Route::class, 'line_id');
    }
}
