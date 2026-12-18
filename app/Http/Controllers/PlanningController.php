<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDailyNote;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\PlanningChange;
use App\Models\Schedule;
use App\Services\AbsenceJustification;
use App\Services\DepartmentAssignment;
use App\Services\PlanningChanges;
use App\Services\ScheduleAssignment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Planificación: justificar ausencias en bloque, programar horarios y cambiar
 * el departamento de un empleado desde un solo lugar.
 */
class PlanningController extends Controller
{
    private const MAX_BULK_EMPLOYEES = 200;

    private const AGENDA_MONTHS = 3;

    public function index(Request $request)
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

        $historial = PlanningChange::with(['user', 'employee'])
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        $feriados = Holiday::whereDate('date', '>=', now()->startOfMonth()->toDateString())
            ->whereDate('date', '<=', now()->addYear()->toDateString())
            ->orderBy('date')
            ->get();

        $agenda = $this->agendaFor($request->integer('agenda'));

        return view('planning.index', compact(
            'departments',
            'schedules',
            'employees',
            'programaciones',
            'cambiosHorario',
            'historial',
            'feriados',
            'agenda',
        ));
    }

    public function previewSchedule(Request $request)
    {
        $validated = $this->validateSchedule($request);

        $preview = (new ScheduleAssignment($request->user()))->preview(
            (string) $validated['empleado'],
            $validated['horario'],
            $validated['desde'],
            $validated['hasta'] ?? null,
        );

        return redirect()->route('planning.index')
            ->with('preview', $preview)
            ->withInput($validated);
    }

    public function assignSchedule(Request $request)
    {
        $validated = $this->validateSchedule($request);
        $user = $request->user();

        $result = (new ScheduleAssignment($user))->assign(
            (string) $validated['empleado'],
            $validated['horario'],
            $validated['desde'],
            $validated['hasta'] ?? null,
        );

        $nonWorking = isset($validated['hasta']) && $validated['hasta'] !== ''
            ? $this->nonWorkingDays(
                [(int) $result['empleado_id']],
                $this->datesBetween($validated['desde'], $validated['hasta']),
            )
            : 0;

        return redirect()->route('planning.index')
            ->with('success', $result['mensaje'])
            ->with('warning', $nonWorking > 0
                ? 'Atención: '.$nonWorking.' día(s) del rango no son laborables con el horario programado.'
                : null);
    }

    public function assignScheduleBulk(Request $request)
    {
        $validated = $request->validate([
            'departamento' => ['nullable', 'integer'],
            'empleados' => ['nullable', 'array'],
            'empleados.*' => ['integer'],
            'horario' => ['required', 'string', 'max:120'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ], [], [
            'departamento' => 'departamento',
            'empleados' => 'empleados',
            'empleados.*' => 'empleado',
            'horario' => 'horario',
            'desde' => 'fecha de inicio',
            'hasta' => 'fecha final',
        ]);

        $ids = array_map('intval', $validated['empleados'] ?? []);

        if ($ids === []) {
            $ids = (new AbsenceJustification($request->user()))
                ->employeeIdsForDepartment($validated['departamento'] ?? null);
        }

        $ids = array_slice(array_values(array_unique($ids)), 0, self::MAX_BULK_EMPLOYEES);

        if ($ids === []) {
            return redirect()->route('planning.index')->with('error', 'No hay empleados activos que coincidan con la selección.');
        }

        $service = new ScheduleAssignment($request->user());
        $asignados = 0;
        $fallidos = 0;

        foreach ($ids as $id) {
            try {
                $service->assign((string) $id, $validated['horario'], $validated['desde'], $validated['hasta'] ?? null);
                $asignados++;
            } catch (\Throwable) {
                $fallidos++;
            }
        }

        $mensaje = 'Horario programado en bloque para '.$asignados.' empleado(s) del '.$validated['desde']
            .(isset($validated['hasta']) && $validated['hasta'] !== '' ? ' al '.$validated['hasta'] : ' en adelante').'.';

        if ($fallidos > 0) {
            $mensaje .= ' '.$fallidos.' no se pudieron guardar (revisa horario, fechas o empleados).';
        }

        return redirect()->route('planning.index')->with('success', $mensaje);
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

    public function undoChange(Request $request, PlanningChange $change)
    {
        $result = (new PlanningChanges($request->user()))->undo($change);

        return redirect()->route('planning.index')->with('success', $result['mensaje']);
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
        $nonWorking = $this->nonWorkingDays($result['empleados_ids'], $validated['dias']);

        return redirect()->route('planning.index')
            ->with('success',
                'Justificación guardada para '.$result['total_empleados'].' empleado(s) en '
                .$result['total_dias'].' día(s). Se crearon '.$result['notas_creadas'].' notas.')
            ->with('warning', $nonWorking > 0
                ? 'Atención: '.$nonWorking.' día(s) de la selección no son laborables para esos empleados.'
                : null);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request): array
    {
        return $request->validate([
            'empleado' => ['required', 'integer'],
            'horario' => ['required', 'string', 'max:120'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ], [], [
            'empleado' => 'empleado',
            'horario' => 'horario',
            'desde' => 'fecha de inicio',
            'hasta' => 'fecha final',
        ]);
    }

    /**
     * Agenda de un empleado: qué horario rige cada día, con permisos y feriados.
     *
     * @return array<string, mixed>|null
     */
    private function agendaFor(int $employeeId): ?array
    {
        if ($employeeId <= 0) {
            return null;
        }

        $employee = Employee::with(['department.schedule.days', 'employeeSchedules.schedule.days', 'user.sedeRelation'])
            ->find($employeeId);

        if ($employee === null) {
            return null;
        }

        $default = Schedule::with('days')->where('is_default', true)->first();
        $inicio = now()->startOfMonth();
        $fin = $inicio->copy()->addMonthsNoOverflow(self::AGENDA_MONTHS)->subDay();

        $notes = EmployeeDailyNote::where('employee_id', $employee->id)
            ->whereBetween('date', [$inicio->toDateString(), $fin->toDateString()])
            ->get()
            ->keyBy(fn (EmployeeDailyNote $note) => Carbon::parse($note->date)->toDateString());

        $feriados = Holiday::whereBetween('date', [$inicio->toDateString(), $fin->toDateString()])->get();
        $sede = $employee->user?->sedeRelation?->code ?? $employee->user?->sede;

        $paleta = ['bg-black', 'bg-slate-600', 'bg-slate-400', 'bg-slate-800', 'bg-slate-300'];
        $horarios = [];
        $meses = [];

        for ($offset = 0; $offset < self::AGENDA_MONTHS; $offset++) {
            $month = now()->startOfMonth()->addMonthsNoOverflow($offset);
            $days = [];

            for ($day = 1; $day <= $month->daysInMonth; $day++) {
                $date = $month->copy()->setDay($day);
                $key = $date->toDateString();
                $schedule = $this->scheduleAt($employee, $key, $default);

                if ($schedule !== null) {
                    $horarios[$schedule->id] ??= [
                        'nombre' => $schedule->name,
                        'color' => $paleta[count($horarios) % count($paleta)],
                    ];
                }

                $holiday = Holiday::covers($key, $sede, $feriados);

                $days[] = [
                    'dia' => $day,
                    'fecha' => $key,
                    'horario' => $schedule?->name,
                    'horario_id' => $schedule?->id,
                    'permiso' => $notes->get($key)?->note,
                    'feriado' => $holiday?->name,
                    'fin_semana' => $date->isWeekend(),
                    'hoy' => $date->isToday(),
                ];
            }

            $meses[] = [
                'titulo' => ucfirst($month->translatedFormat('F Y')),
                'leading' => $month->copy()->startOfMonth()->dayOfWeekIso - 1,
                'dias' => $days,
            ];
        }

        return [
            'empleado' => $employee,
            'meses' => $meses,
            'horarios' => array_values($horarios),
        ];
    }

    /**
     * Horario que rige para el empleado en una fecha, sin consultar la base.
     */
    private function scheduleAt(Employee $employee, string $date, ?Schedule $default): ?Schedule
    {
        $assignment = $employee->employeeSchedules
            ->filter(fn (EmployeeSchedule $item) => $item->start_date !== null
                && $item->start_date->toDateString() <= $date
                && ($item->end_date === null || $item->end_date->toDateString() >= $date))
            ->sortByDesc(fn (EmployeeSchedule $item) => $item->start_date?->timestamp ?? 0)
            ->first();

        return $assignment?->schedule
            ?? $employee->department?->schedule
            ?? $default;
    }

    /**
     * Pares empleado-día que no son laborables con el horario vigente. Sirve
     * para avisar antes de dar por hecho un permiso o una programación.
     *
     * @param  array<int, int|string>  $employeeIds
     * @param  array<int, string>  $dates
     */
    private function nonWorkingDays(array $employeeIds, array $dates): int
    {
        $ids = array_slice(array_values(array_unique(array_map('intval', $employeeIds))), 0, self::MAX_BULK_EMPLOYEES);

        if ($ids === [] || $dates === []) {
            return 0;
        }

        $default = Schedule::with('days')->where('is_default', true)->first();
        $employees = Employee::with(['department.schedule.days', 'employeeSchedules.schedule.days'])
            ->whereIn('id', $ids)
            ->get();

        $total = 0;

        foreach ($employees as $employee) {
            foreach ($dates as $date) {
                $schedule = $this->scheduleAt($employee, $date, $default);
                $day = $schedule?->days->firstWhere('day_of_week', Carbon::parse($date)->dayOfWeekIso);

                if ($day === null || ! $day->is_working_day) {
                    $total++;
                }
            }
        }

        return $total;
    }

    /**
     * @return array<int, string>
     */
    private function datesBetween(string $desde, ?string $hasta): array
    {
        $dates = [];
        $cursor = Carbon::parse($desde)->startOfDay();
        $end = $hasta !== null && $hasta !== '' ? Carbon::parse($hasta)->startOfDay() : $cursor->copy();

        while ($cursor->lessThanOrEqualTo($end)) {
            $dates[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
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
}
