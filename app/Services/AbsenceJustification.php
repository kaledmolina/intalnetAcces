<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDailyNote;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Justifica días de permiso de un empleado creando la nota diaria
 * (`employee_daily_notes`) de cada fecha elegida, que es la misma nota que
 * el panel y las herramientas del MCP leen como "justificada".
 *
 * Solo escribe notas: no toca marcaciones, empleados ni horarios.
 */
class AbsenceJustification
{
    public const MAX_DAYS = 92;

    public const MAX_BULK_NOTES = 5000;

    public function __construct(private readonly User $user) {}

    /**
     * @param  array<int, string>  $dias  Fechas sueltas en formato Y-m-d.
     * @return array<string, mixed>
     */
    public function justify(string $employeeRef, array $dias, string $nota): array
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

        $dates = $this->normalizeDays($dias);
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
            'nota' => $nota,
            'dias' => $dates,
            'total_dias' => count($dates),
            'creadas' => $creadas,
            'actualizadas' => $actualizadas,
        ];
    }

    /**
     * Justifica los mismos días para varios empleados a la vez.
     *
     * @param  array<int, int|string>  $employeeIds  Ids internos ya resueltos.
     * @param  array<int, string>  $dias
     * @return array<string, mixed>
     */
    public function justifyMany(array $employeeIds, array $dias, string $nota): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede justificar ausencias.');
        }

        $dates = $this->normalizeDays($dias);
        $ids = array_values(array_unique(array_map('intval', $employeeIds)));

        $employees = $this->employeesQuery()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        if ($employees->isEmpty()) {
            throw ValidationException::withMessages([
                'empleados' => 'No hay empleados activos que coincidan con la selección en tu empresa o sede.',
            ]);
        }

        if ($employees->count() * count($dates) > self::MAX_BULK_NOTES) {
            throw ValidationException::withMessages([
                'dias' => 'La selección genera más de '.self::MAX_BULK_NOTES.' notas. Reduce los empleados o los días.',
            ]);
        }

        $creadas = 0;
        $actualizadas = 0;

        DB::transaction(function () use ($employees, $dates, $nota, &$creadas, &$actualizadas) {
            foreach ($employees as $employee) {
                foreach ($dates as $date) {
                    $note = EmployeeDailyNote::updateOrCreate(
                        ['employee_id' => $employee->id, 'date' => $date],
                        ['note' => $nota, 'user_id' => $this->user->id],
                    );

                    $note->wasRecentlyCreated ? $creadas++ : $actualizadas++;
                }
            }
        });

        return [
            'empleados' => $employees->pluck('name')->all(),
            'empleados_ids' => $employees->pluck('id')->all(),
            'total_empleados' => $employees->count(),
            'nota' => $nota,
            'dias' => $dates,
            'total_dias' => count($dates),
            'notas_creadas' => $creadas,
            'notas_actualizadas' => $actualizadas,
            'total_notas' => $creadas + $actualizadas,
        ];
    }

    /**
     * Ids de empleados activos del alcance del usuario, opcionalmente de un
     * departamento. Sin departamento devuelve todo el personal activo.
     *
     * @return array<int, int>
     */
    public function employeeIdsForDepartment(?int $departmentId): array
    {
        return $this->employeesQuery()
            ->where('is_active', true)
            ->when($departmentId !== null, fn ($query) => $query->where('department_id', $departmentId))
            ->pluck('id')
            ->all();
    }

    /**
     * Resuelve ids de empleados por id interno, documento o número.
     *
     * @param  array<int, string>  $refs
     * @return array<int, int>
     */
    public function employeeIdsForRefs(array $refs): array
    {
        $refs = array_values(array_filter(array_map(fn ($ref) => trim((string) $ref), $refs)));

        if ($refs === []) {
            return [];
        }

        return $this->employeesQuery()
            ->where('is_active', true)
            ->where(function ($query) use ($refs) {
                $query->whereIn('document_id', $refs)
                    ->orWhereIn('employee_no', $refs)
                    ->orWhereIn('id', array_map('intval', $refs));
            })
            ->pluck('id')
            ->all();
    }

    /**
     * Departamento por id o nombre exacto dentro de la empresa del usuario.
     */
    public function departmentIdByRef(string $ref): ?int
    {
        $ref = trim($ref);
        $id = Department::where('id', $ref)
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($ref)])
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Empleado por id, documento o número, limitado a la empresa del usuario
     * (global scope) y a su sede cuando no es superadmin.
     */
    private function employee(string $employeeRef): ?Employee
    {
        return $this->employeesQuery()
            ->where(function ($query) use ($employeeRef) {
                $query->where('id', $employeeRef)
                    ->orWhere('document_id', $employeeRef)
                    ->orWhere('employee_no', $employeeRef);
            })
            ->first();
    }

    private function employeesQuery()
    {
        $query = Employee::with(['department', 'user.sedeRelation']);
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

        return $query;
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
     * Quita duplicados, ordena y valida la lista de días.
     *
     * @param  array<int, string>  $dias
     * @return array<int, string>
     */
    private function normalizeDays(array $dias): array
    {
        $dates = [];

        foreach ($dias as $dia) {
            $dia = trim((string) $dia);

            try {
                $date = Carbon::createFromFormat('!Y-m-d', $dia);
            } catch (Throwable) {
                $date = null;
            }

            if ($date === null || $date->format('Y-m-d') !== $dia) {
                throw ValidationException::withMessages([
                    'dias' => 'Cada día debe ser una fecha válida en formato YYYY-MM-DD.',
                ]);
            }

            $dates[$date->toDateString()] = true;
        }

        if ($dates === []) {
            throw ValidationException::withMessages([
                'dias' => 'Selecciona al menos un día.',
            ]);
        }

        if (count($dates) > self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'dias' => 'No se pueden justificar más de '.self::MAX_DAYS.' días por vez.',
            ]);
        }

        $result = array_keys($dates);
        sort($result);

        return $result;
    }
}
