<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    public const TYPES = ['carnet', 'licencia', 'otro'];

    protected $fillable = ['member_id', 'type', 'name', 'path', 'format', 'size'];

    /** La ruta interna del disco nunca se envía al navegador. */
    protected $hidden = ['path'];

    protected $casts = ['size' => 'integer'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
