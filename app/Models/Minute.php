<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acta de la Directiva. Solo la ven y gestionan la Directiva (manager) y el admin. */
class Minute extends Model
{
    public const TYPES = ['ordinaria', 'extraordinaria', 'directiva'];

    public const TYPE_LABELS = [
        'ordinaria' => 'Ordinaria',
        'extraordinaria' => 'Extraordinaria',
        'directiva' => 'De directiva',
    ];

    protected $fillable = [
        'date', 'type', 'title', 'description',
        'file_path', 'file_name', 'file_format', 'file_size', 'user_id',
    ];

    /** La ruta del archivo en disco NUNCA viaja al navegador. */
    protected $hidden = ['file_path'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'file_size' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }
}
