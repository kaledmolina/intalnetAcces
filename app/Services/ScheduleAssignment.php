<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asigna a un empleado un horario que ya existe en su empresa.
 *
 * No crea ni edita horarios: valida que el horario exista y cierra la
 * asignación individual anterior antes de crear la nueva.
 */
class ScheduleAssignment
{
    public function __construct(private readonly User $user) {}

    /**
     * @return array<string, mixed>
     */
    public function assign(string $employeeRef, string $scheduleRef, ?string $desde = null): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede cambiar horarios.');
        }

        $employee = $this->employee($employeeRef);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'empleado' => 'Empleado no encontrado en tu empresa o sede.',
            ]);
        }

        $schedule = $this->schedule($scheduleRef);

        if ($schedule === null) {
            throw ValidationException::withMessages([
                'horario' => 'No existe un horario con ese id o nombre en tu empresa. Consulta listar_horarios.',
            ]);
        }

        $departmentSchedule = $employee->department?->schedule;

        if ($departmentSchedule !== null) {
            throw ValidationException::withMessages([
                'horario' => 'El empleado toma el horario de su departamento ('.$employee->department->name
                    .' → '.$departmentSchedule->name.'), y ese horario tiene prioridad. '
                    .'Cambia el horario del departamento o quita esa asignación para usar un horario individual.',
            ]);
        }

        $start = $desde !== null && $desde !== ''
            ? Carbon::parse($desde)->startOfDay()
            : now()->startOfDay();

        $active = $employee->employeeSchedules()
            ->where(function ($query) use ($start) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $start->toDateString());
            })
            ->latest('start_date')
            ->first();

        if ($active !== null
            && (int) $active->schedule_id === (int) $schedule->id
            && $active->start_date?->toDateString() === $start->toDateString()) {
            return [
                ...$this->result($employee, $schedule, $start),
                'accion' => 'sin_cambios',
                'mensaje' => $employee->name.' ya tiene el horario '.$schedule->name.' desde '.$start->toDateString().'.',
            ];
        }

        DB::transaction(function () use ($employee, $schedule, $start) {
            $open = $employee->employeeSchedules()
                ->where(function ($query) use ($start) {
                    $query->whereNull('end_date')
                        ->orWhere('end_date', '>=', $start->toDateString());
                })
                ->get();

            foreach ($open as $assignment) {
                $assignmentStart = $assignment->start_date?->toDateString();

                if ($assignmentStart !== null && $assignmentStart >= $start->toDateString()) {
                    $assignment->delete();

                    continue;
                }

                $assignment->update(['end_date' => $start->copy()->subDay()->toDateString()]);
            }

            EmployeeSchedule::create([
                'employee_id' => $employee->id,
                'schedule_id' => $schedule->id,
                'start_date' => $start->toDateString(),
            ]);
        });

        return [
            ...$this->result($employee, $schedule, $start),
            'accion' => 'asignado',
            'mensaje' => 'Horario '.$schedule->name.' asignado a '.$employee->name.' desde '.$start->toDateString().'.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Employee $employee, Schedule $schedule, Carbon $start): array
    {
        return [
            'empleado_id' => $employee->id,
            'empleado' => $employee->name,
            'documento' => $employee->document_id,
            'sede' => $employee->user?->sedeRelation?->code ?? $employee->user?->sede,
            'departamento' => $employee->department?->name,
            'horario_id' => $schedule->id,
            'horario' => $schedule->name,
            'tolerancia_minutos' => (int) $schedule->tolerance_minutes,
            'desde' => $start->toDateString(),
        ];
    }

    /**
     * Empleado por id, documento o número, limitado a la empresa del usuario
     * (global scope) y a su sede cuando no es superadmin.
     */
    private function employee(string $employeeRef): ?Employee
    {
        $query = Employee::with(['department.schedule', 'user.sedeRelation'])
            ->where(function ($query) use ($employeeRef) {
                $query->where('id', $employeeRef)
                    ->orWhere('document_id', $employeeRef)
                    ->orWhere('employee_no', $employeeRef);
            });

        $codes = $this->sedeCodes();

        if ($codes !== []) {
            $query->whereHas('user', function ($user) use ($codes) {
                $user->where(function ($scope) use ($codes) {
                    $scope->whereIn('sede', $codes)
                        ->orWhereHas('sedeRelation', function ($relation) use ($codes) {
                            $relation->whereIn('code', $codes)->orWhereIn('name', $codes);
                        });
                });
            });
        }

        return $query->first();
    }

    private function schedule(string $scheduleRef): ?Schedule
    {
        return Schedule::with('days')
            ->where(function ($query) use ($scheduleRef) {
                $query->where('id', $scheduleRef)
                    ->orWhereRaw('LOWER(name) = ?', [mb_strtolower(trim($scheduleRef))]);
            })
            ->first();
    }

    /**
     * @return array<int, string>
     */
    private function sedeCodes(): array
    {
        if ($this->user->is_superadmin) {
            return [];
        }

        $relation = $this->user->sedeRelation;

        return array_values(array_unique(array_filter([
            $relation?->code,
            $relation?->name,
            $this->user->sede,
        ])));
    }
}
