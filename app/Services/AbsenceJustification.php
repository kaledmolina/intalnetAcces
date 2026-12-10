<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeDailyNote;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Justifica días de permiso de un empleado creando la nota diaria
 * (`employee_daily_notes`) de cada fecha del rango, que es la misma nota que
 * el panel y las herramientas del MCP leen como "justificada".
 *
 * Solo escribe notas: no toca marcaciones, empleados ni horarios.
 */
class AbsenceJustification
{
    public const MAX_DAYS = 92;

    public function __construct(private readonly User $user) {}

    /**
     * @return array<string, mixed>
     */
    public function justify(string $employeeRef, string $desde, string $hasta, string $nota): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede justificar ausencias.');
        }

        $employee = $this->employee($employeeRef);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'empleado' => 'Empleado no encontrado en tu empresa o sede.',
            ]);
        }

        $dates = $this->datesBetween($desde, $hasta);
        $creadas = 0;
        $actualizadas = 0;

        DB::transaction(function () use ($employee, $dates, $nota, &$creadas, &$actualizadas) {
            foreach ($dates as $date) {
                $note = EmployeeDailyNote::updateOrCreate(
                    ['employee_id' => $employee->id, 'date' => $date],
                    ['note' => $nota, 'user_id' => $this->user->id],
                );

                $note->wasRecentlyCreated ? $creadas++ : $actualizadas++;
            }
        });

        return [
            'empleado_id' => $employee->id,
            'empleado' => $employee->name,
            'documento' => $employee->document_id,
            'sede' => $employee->user?->sedeRelation?->code ?? $employee->user?->sede,
            'departamento' => $employee->department?->name,
            'desde' => $desde,
            'hasta' => $hasta,
            'nota' => $nota,
            'dias' => $dates,
            'total_dias' => count($dates),
            'creadas' => $creadas,
            'actualizadas' => $actualizadas,
        ];
    }

    /**
     * Empleado por id, documento o número, limitado a la empresa del usuario
     * (global scope) y a su sede cuando no es superadmin.
     */
    private function employee(string $employeeRef): ?Employee
    {
        $query = Employee::with(['department', 'user.sedeRelation'])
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

    /**
     * @return array<int, string>
     */
    private function datesBetween(string $desde, string $hasta): array
    {
        $start = Carbon::parse($desde)->startOfDay();
        $end = Carbon::parse($hasta)->startOfDay();

        if ($end->lessThan($start)) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final no puede ser anterior a la inicial.',
            ]);
        }

        if ($start->diffInDays($end) + 1 > self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'hasta' => 'El rango no puede superar los '.self::MAX_DAYS.' días.',
            ]);
        }

        $dates = [];

        for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor->addDay()) {
            $dates[] = $cursor->toDateString();
        }

        return $dates;
    }
}
