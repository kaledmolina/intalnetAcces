<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio hecho desde la planificación, con lo necesario para deshacerlo.
 */
class PlanningChange extends Model
{
    use BelongsToTenant;

    public const TIPO_HORARIO = 'horario';

    public const TIPO_DEPARTAMENTO = 'departamento';

    protected $fillable = [
        'user_id',
        'employee_id',
        'tipo',
        'descripcion',
        'payload',
        'undone_at',
        'undone_by',
    ];

    protected $casts = [
        'payload' => 'array',
        'undone_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function estaVigente(): bool
    {
        return $this->undone_at === null;
    }
}
