<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Feriado de una sede. Con `sede` vacío aplica a todas las sedes.
 */
class Holiday extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'user_id',
        'sede',
        'date',
        'name',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * ¿La fecha es feriado para esta sede?
     */
    public static function covers(string $date, ?string $sede, ?iterable $holidays = null): ?self
    {
        $holidays ??= static::query()->get();

        foreach ($holidays as $holiday) {
            if ($holiday->date->toDateString() !== $date) {
                continue;
            }

            if ($holiday->sede === null || $holiday->sede === '' || $holiday->sede === $sede) {
                return $holiday;
            }
        }

        return null;
    }
}
