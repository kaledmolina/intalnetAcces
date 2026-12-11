<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Schedule;
use App\Services\AbsenceJustification;
use App\Services\DepartmentAssignment;
use App\Services\ScheduleAssignment;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Planificación: justificar ausencias en bloque, programar horarios y cambiar
 * el departamento de un empleado desde un solo lugar.
 */
class PlanningController extends Controller
{
    public function index()
    {
        $departments = Department::with('schedule')->orderBy('name')->get();
        $schedules = Schedule::with('days')->orderByDesc('is_default')->orderBy('name')->get();
        $employees = Employee::with('department')->where('is_active', true)->orderBy('name')->get();

        $programaciones = EmployeeSchedule::with(['employee', 'schedule'])
            ->whereHas('employee')
            ->orderByDesc('start_date')
            ->limit(20)
            ->get();

        $cambiosHorario = $this->schedulesDifferentFromDepartment();

        return view('planning.index', compact('departments', 'schedules', 'employees', 'programaciones', 'cambiosHorario'));
    }

    /**
     * Empleados activos cuyo horario individual vigente hoy no es el de su
     * departamento. Son los que cambian de jornada por una programación.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function schedulesDifferentFromDepartment()
    {
        $today = now()->toDateString();

        return Employee::with(['department.schedule', 'employeeSchedules.schedule'])
            ->where('is_active', true)
            ->whereHas('department', fn ($query) => $query->whereNotNull('schedule_id'))
            ->orderBy('name')
            ->get()
            ->map(function (Employee $employee) use ($today) {
                $asignacion = $employee->employeeSchedules
                    ->filter(fn (EmployeeSchedule $item) => $item->start_date !== null
                        && $item->start_date->toDateString() <= $today
                        && ($item->end_date === null || $item->end_date->toDateString() >= $today))
                    ->sortByDesc(fn (EmployeeSchedule $item) => $item->start_date?->timestamp ?? 0)
                    ->first();

                $departamento = $employee->department;

                if ($asignacion?->schedule === null
                    || (int) $asignacion->schedule_id === (int) $departamento->schedule_id) {
                    return null;
                }

                return [
                    'empleado' => $employee,
                    'departamento' => $departamento,
                    'horario_departamento' => $departamento->schedule,
                    'horario_individual' => $asignacion->schedule,
                    'desde' => $asignacion->start_date,
                    'hasta' => $asignacion->end_date,
                ];
            })
            ->filter()
            ->values();
    }

    public function justify(Request $request)
    {
        $validated = $request->validate([
            'departamento' => ['nullable', 'integer'],
            'empleados' => ['nullable', 'array'],
            'empleados.*' => ['integer'],
            'dias' => ['required', 'array', 'min:1', 'max:'.AbsenceJustification::MAX_DAYS],
            'dias.*' => ['required', 'date_format:Y-m-d'],
            'nota' => ['required', 'string', 'min:3', 'max:500'],
        ], [], [
            'departamento' => 'departamento',
            'empleados' => 'empleados',
            'dias' => 'días',
            'dias.*' => 'día',
            'nota' => 'motivo',
        ]);

        $service = new AbsenceJustification($request->user());
        $ids = $validated['empleados'] ?? [];

        if ($ids === []) {
            $ids = $service->employeeIdsForDepartment($validated['departamento'] ?? null);
        }

        $result = $service->justifyMany($ids, $validated['dias'], trim($validated['nota']));

        return redirect()->route('planning.index')->with(
            'success',
            'Justificación guardada para '.$result['total_empleados'].' empleado(s) en '
            .$result['total_dias'].' día(s). Se crearon '.$result['notas_creadas'].' notas.',
        );
    }

    public function assignSchedule(Request $request)
    {
        $validated = $request->validate([
            'empleado' => ['required', 'integer'],
            'horario' => ['required', 'string', 'max:120'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ], [], [
            'empleado' => 'empleado',
            'horario' => 'horario',
            'desde' => 'fecha de inicio',
            'hasta' => 'fecha final',
        ]);

        $result = (new ScheduleAssignment($request->user()))->assign(
            (string) $validated['empleado'],
            $validated['horario'],
            $validated['desde'],
            $validated['hasta'] ?? null,
        );

        return redirect()->route('planning.index')->with('success', $result['mensaje']);
    }

    public function changeDepartment(Request $request)
    {
        $validated = $request->validate([
            'empleado' => ['required', 'integer'],
            'departamento' => ['nullable', 'integer'],
        ], [], [
            'empleado' => 'empleado',
            'departamento' => 'departamento',
        ]);

        $result = (new DepartmentAssignment($request->user()))->change(
            (string) $validated['empleado'],
            isset($validated['departamento']) ? (string) $validated['departamento'] : null,
        );

        return redirect()->route('planning.index')->with('success', $result['mensaje']);
    }
}
