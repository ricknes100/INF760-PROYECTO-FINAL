<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fila de la tabla pivote line_member: la asignación de una línea a un afiliado en una fecha. */
class Assignment extends Model
{
    protected $table = 'line_member';

    protected $fillable = ['line_id', 'member_id', 'date', 'status', 'generation_id'];

    protected $casts = ['date' => 'date:Y-m-d'];

    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function generation(): BelongsTo
    {
        return $this->belongsTo(AssignmentGeneration::class, 'generation_id');
    }
}
