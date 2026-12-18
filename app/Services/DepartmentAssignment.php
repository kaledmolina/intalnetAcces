<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\PlanningChange;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Cambia el departamento de un empleado.
 *
 * No crea departamentos ni toca horarios: solo actualiza el departamento del
 * empleado dentro de la empresa y la sede del usuario.
 */
class DepartmentAssignment
{
    public function __construct(private readonly User $user) {}

    /**
     * @return array<string, mixed>
     */
    public function change(string $employeeRef, ?string $departmentRef): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede cambiar departamentos.');
        }

        $employee = $this->employee($employeeRef);

        if ($employee === null) {
            throw ValidationException::withMessages([
                'empleado' => 'Empleado no encontrado en tu empresa o sede.',
            ]);
        }

        $anterior = $employee->department?->name;
        $departmentRef = $departmentRef === null ? '' : trim($departmentRef);
        $department = $departmentRef === '' ? null : $this->department($departmentRef);

        if ($departmentRef !== '' && $department === null) {
            throw ValidationException::withMessages([
                'departamento' => 'No existe un departamento con ese id o nombre en tu empresa. Consulta catalogo_sedes_departamentos.',
            ]);
        }

        $anteriorId = $employee->department_id;

        $employee->update(['department_id' => $department?->id]);

        if ((int) $anteriorId !== (int) $department?->id) {
            (new PlanningChanges($this->user))->record(
                $employee,
                PlanningChange::TIPO_DEPARTAMENTO,
                $employee->name.' pasó de '.($anterior ?? 'sin departamento').' a '.($department?->name ?? 'sin departamento').'.',
                [
                    'antes_id' => $anteriorId,
                    'despues_id' => $department?->id,
                ],
            );
        }

        return [
            'empleado_id' => $employee->id,
            'empleado' => $employee->name,
            'documento' => $employee->document_id,
            'sede' => $employee->user?->sedeRelation?->code ?? $employee->user?->sede,
            'departamento_anterior' => $anterior,
            'departamento' => $department?->name,
            'horario_departamento' => $department?->schedule?->name,
            'accion' => $anterior === $department?->name ? 'sin_cambios' : 'actualizado',
            'mensaje' => $department === null
                ? $employee->name.' quedó sin departamento.'
                : $employee->name.' ahora pertenece al departamento '.$department->name.'.',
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

    private function department(string $ref): ?Department
    {
        return Department::with('schedule')
            ->where(function ($query) use ($ref) {
                $query->where('id', $ref)
                    ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($ref)]);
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
