<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Member extends Model
{
     protected $fillable = [
        'person_id',
        'user_id',
        'license_id',
        'birth_date',
        'affiliation_date',
        'status',
    ];

    protected $casts = [
        'birth_date'        => 'date',
        'affiliation_date'  => 'date',
    ];

    protected $appends = ['photo_url'];

    /**
     * URL protegida de la foto (null si no tiene). Solo se calcula si la persona
     * ya está cargada, para no provocar consultas extra. El ?v= cambia al
     * reemplazar la foto y evita que el navegador muestre una versión cacheada.
     */
    public function getPhotoUrlAttribute(): ?string
    {
        if (! $this->relationLoaded('person') || ! $this->person?->photo) {
            return null;
        }

        return route('members.photo', $this).'?v='.substr(md5($this->person->photo), 0, 8);
    }

    /**
     * Ver o descargar la foto y los documentos de este afiliado: quien tiene
     * members.view, o el propio afiliado (solo lo suyo).
     *
     * No es una policy a propósito: el Gate::before de Spatie trata cualquier
     * habilidad como un permiso y falla si no existe.
     */
    public function filesViewableBy(User $user): bool
    {
        return $user->can('members.view') || $this->user_id === $user->id;
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id', 'ci');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function license(): HasOne
    {
        return $this->hasOne(License::class, 'license_number', 'license_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function lines(): BelongsToMany
    {
        return $this->belongsToMany(Line::class, 'line_member')
                    ->withPivot('date', 'status')
                    ->withTimestamps();
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
