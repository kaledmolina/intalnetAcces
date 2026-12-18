<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\PlanningChange;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guarda los cambios de planificación y permite deshacerlos.
 *
 * Cada cambio lleva en `payload` lo necesario para volver al estado anterior:
 * la asignación creada, las que se cerraron y las que se eliminaron.
 */
class PlanningChanges
{
    public function __construct(private readonly User $user) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function record(Employee $employee, string $tipo, string $descripcion, array $payload): PlanningChange
    {
        return PlanningChange::create([
            'user_id' => $this->user->id,
            'employee_id' => $employee->id,
            'tipo' => $tipo,
            'descripcion' => $descripcion,
            'payload' => $payload,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function undo(PlanningChange $change): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede deshacer cambios.');
        }

        if (! $change->estaVigente()) {
            throw ValidationException::withMessages([
                'cambio' => 'Este cambio ya se deshizo.',
            ]);
        }

        $payload = $change->payload ?? [];

        DB::transaction(function () use ($change, $payload) {
            if ($change->tipo === PlanningChange::TIPO_HORARIO) {
                $this->undoSchedule($change, $payload);
            } elseif ($change->tipo === PlanningChange::TIPO_DEPARTAMENTO) {
                Employee::whereKey($change->employee_id)
                    ->update(['department_id' => $payload['antes_id'] ?? null]);
            }

            $change->update([
                'undone_at' => now(),
                'undone_by' => $this->user->id,
            ]);
        });

        return [
            'mensaje' => 'Se deshizo: '.$change->descripcion,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function undoSchedule(PlanningChange $change, array $payload): void
    {
        if (! empty($payload['created_id'])) {
            EmployeeSchedule::whereKey($payload['created_id'])
                ->where('employee_id', $change->employee_id)
                ->delete();
        }

        foreach ($payload['closed'] ?? [] as $closed) {
            EmployeeSchedule::whereKey($closed['id'])
                ->where('employee_id', $change->employee_id)
                ->update(['end_date' => $closed['end_date']]);
        }

        foreach ($payload['deleted'] ?? [] as $deleted) {
            $exists = EmployeeSchedule::where('employee_id', $change->employee_id)
                ->where('schedule_id', $deleted['schedule_id'])
                ->whereDate('start_date', $deleted['start_date'])
                ->exists();

            if ($exists) {
                continue;
            }

            EmployeeSchedule::create([
                'employee_id' => $change->employee_id,
                'schedule_id' => $deleted['schedule_id'],
                'start_date' => $deleted['start_date'],
                'end_date' => $deleted['end_date'],
            ]);
        }
    }
}
