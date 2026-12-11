<?php

namespace App\Models;

use App\Support\EmployeeName;
use App\Traits\BelongsToTenant;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'user_id',
        'employee_no',
        'name',
        'document_id',
        'department_id',
        'position',
        'phone',
        'email',
        'is_active',
        'has_fingerprint',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'has_fingerprint' => 'boolean',
    ];

    /**
     * Campos de presentación incluidos también al serializar a JSON.
     */
    protected $appends = [
        'display_name',
        'initials',
    ];

    /**
     * Nombre del empleado listo para mostrarse en la interfaz.
     */
    public function getDisplayNameAttribute(): string
    {
        return EmployeeName::format($this->name);
    }

    /**
     * Iniciales del empleado para avatares.
     */
    public function getInitialsAttribute(): string
    {
        return EmployeeName::initials($this->name);
    }

    /**
     * Usuario dueño del empleado (de donde se deriva su sede).
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relación con asignación de horarios.
     */
    public function employeeSchedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }

    /**
     * Relación con Departamento.
     */
    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Relación con marcaciones de asistencia.
     */
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * Obtener el horario activo del empleado para hoy.
     *
     * La asignación individual programada (con fecha de inicio y fin) manda
     * sobre el horario del departamento, para poder cambiar turnos por semanas.
     */
    public function currentSchedule(): ?Schedule
    {
        return $this->scheduleOn(now());
    }

    /**
     * Horario vigente del empleado en una fecha concreta.
     *
     * Se usa para calcular tardanzas de marcaciones de días pasados: la
     * programación individual puede haber cambiado desde entonces.
     */
    public function scheduleOn(Carbon|string $date): ?Schedule
    {
        $day = $date instanceof Carbon
            ? $date->toDateString()
            : Carbon::parse($date)->toDateString();

        // PRIORIDAD 1: Asignación de horario individual vigente en la fecha
        $activeAssign = $this->employeeSchedules()
            ->where('start_date', '<=', $day)
            ->where(function ($q) use ($day) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', $day);
            })
            ->latest('start_date')
            ->first();

        if ($activeAssign) {
            return $activeAssign->schedule;
        }

        // PRIORIDAD 2: Horario del departamento (si el empleado pertenece a uno y este tiene horario)
        if ($this->department_id && $this->department && $this->department->schedule_id) {
            return $this->department->schedule;
        }

        // PRIORIDAD 3: Horario general por defecto de la empresa
        return Schedule::where('is_default', true)->first();
    }
}
