<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeDailyNote;
use App\Models\EmployeeSchedule;
use App\Models\PlanningChange;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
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
    public function assign(string $employeeRef, string $scheduleRef, ?string $desde = null, ?string $hasta = null): array
    {
        if ($this->user->isReadOnlyAdmin()) {
            throw new AuthorizationException('Tu cuenta es de solo lectura: no puede cambiar horarios.');
        }

        [$employee, $schedule, $start, $end] = $this->resolve($employeeRef, $scheduleRef, $desde, $hasta);

        $active = $employee->employeeSchedules()
            ->where(function ($query) use ($start) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $start->toDateString());
            })
            ->latest('start_date')
            ->first();

        if ($active !== null
            && (int) $active->schedule_id === (int) $schedule->id
            && $active->start_date?->toDateString() === $start->toDateString()
            && $active->end_date?->toDateString() === $end?->toDateString()) {
            return [
                ...$this->result($employee, $schedule, $start, $end),
                'accion' => 'sin_cambios',
                'reemplazadas' => 0,
                'mensaje' => $employee->name.' ya tiene el horario '.$schedule->name.' '.$this->rangeText($start, $end).'.',
            ];
        }

        $creada = null;
        $eliminadas = [];
        $cerradas = [];

        DB::transaction(function () use ($employee, $schedule, $start, $end, &$creada, &$eliminadas, &$cerradas) {
            foreach ($this->overlapping($employee, $start, $end) as $assignment) {
                $assignmentStart = $assignment->start_date?->toDateString();

                if ($assignmentStart !== null && $assignmentStart >= $start->toDateString()) {
                    $eliminadas[] = [
                        'schedule_id' => $assignment->schedule_id,
                        'start_date' => $assignment->start_date?->toDateString(),
                        'end_date' => $assignment->end_date?->toDateString(),
                    ];
                    $assignment->delete();

                    continue;
                }

                $cerradas[] = [
                    'id' => $assignment->id,
                    'end_date' => $assignment->end_date?->toDateString(),
                ];
                $assignment->update(['end_date' => $start->copy()->subDay()->toDateString()]);
            }

            $creada = EmployeeSchedule::create([
                'employee_id' => $employee->id,
                'schedule_id' => $schedule->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end?->toDateString(),
            ]);
        });

        (new PlanningChanges($this->user))->record(
            $employee,
            PlanningChange::TIPO_HORARIO,
            'Horario '.$schedule->name.' para '.$employee->name.' '.$this->rangeText($start, $end).'.',
            [
                'created_id' => $creada?->id,
                'deleted' => $eliminadas,
                'closed' => $cerradas,
                'schedule' => $schedule->name,
            ],
        );

        $reemplazadas = count($eliminadas) + count($cerradas);

        return [
            ...$this->result($employee, $schedule, $start, $end),
            'accion' => 'asignado',
            'reemplazadas' => $reemplazadas,
            'mensaje' => 'Horario '.$schedule->name.' asignado a '.$employee->name.' '.$this->rangeText($start, $end).'.'
                .($reemplazadas > 0
                    ? ' Reemplazó '.$reemplazadas.' programación(es) anterior(es).'
                    : ''),
        ];
    }

    /**
     * Calcula el efecto de la asignación sin guardarla: días, permisos,
     * choques con otros rangos y cambios de tardanza.
     *
     * @return array<string, mixed>
     */
    public function preview(string $employeeRef, string $scheduleRef, ?string $desde = null, ?string $hasta = null): array
    {
        [$employee, $schedule, $start, $end] = $this->resolve($employeeRef, $scheduleRef, $desde, $hasta);

        $conflictos = $this->overlapping($employee, $start, $end)->map(fn (EmployeeSchedule $assignment) => [
            'horario' => $assignment->schedule?->name,
            'desde' => $assignment->start_date?->toDateString(),
            'hasta' => $assignment->end_date?->toDateString(),
            'accion' => $assignment->start_date !== null && $assignment->start_date->toDateString() >= $start->toDateString()
                ? 'se elimina'
                : 'se cierra el día anterior',
        ])->values()->all();

        $permisos = EmployeeDailyNote::where('employee_id', $employee->id)
            ->when(
                $end !== null,
                fn ($query) => $query->whereBetween('date', [$start->toDateString(), $end->toDateString()]),
                fn ($query) => $query->whereDate('date', '>=', $start->toDateString()),
            )
            ->orderBy('date')
            ->get()
            ->map(fn (EmployeeDailyNote $note) => [
                'fecha' => Carbon::parse($note->date)->toDateString(),
                'nota' => $note->note,
            ])
            ->all();

        $tardanzas = $this->latenessChanges($employee, $schedule, $start, $end);

        return [
            'empleado_id' => $employee->id,
            'empleado' => $employee->name,
            'documento' => $employee->document_id,
            'departamento' => $employee->department?->name,
            'horario_id' => $schedule->id,
            'horario' => $schedule->name,
            'desde' => $start->toDateString(),
            'hasta' => $end?->toDateString(),
            'dias' => $end !== null ? (int) $start->diffInDays($end) + 1 : null,
            'conflictos' => $conflictos,
            'permisos' => $permisos,
            'tardanzas' => $tardanzas,
        ];
    }

    /**
     * @return array{0: Employee, 1: Schedule, 2: Carbon, 3: Carbon|null}
     */
    private function resolve(string $employeeRef, string $scheduleRef, ?string $desde, ?string $hasta): array
    {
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

        $start = $desde !== null && $desde !== ''
            ? Carbon::parse($desde)->startOfDay()
            : now()->startOfDay();

        $end = $hasta !== null && $hasta !== ''
            ? Carbon::parse($hasta)->startOfDay()
            : null;

        if ($end !== null && $end->lessThan($start)) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final no puede ser anterior a la fecha de inicio.',
            ]);
        }

        return [$employee, $schedule, $start, $end];
    }

    /**
     * Rangos individuales que se cruzan con el periodo solicitado.
     *
     * @return Collection<int, EmployeeSchedule>
     */
    private function overlapping(Employee $employee, Carbon $start, ?Carbon $end): Collection
    {
        return $employee->employeeSchedules()
            ->with('schedule')
            ->where(function ($query) use ($start) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $start->toDateString());
            })
            ->when($end !== null, fn ($query) => $query->where('start_date', '<=', $end->toDateString()))
            ->orderBy('start_date')
            ->get();
    }

    /**
     * Compara la tardanza guardada con la que tendría el nuevo horario.
     *
     * @return array<string, mixed>
     */
    private function latenessChanges(Employee $employee, Schedule $schedule, Carbon $start, ?Carbon $end): array
    {
        $service = app(HikvisionService::class);

        $records = AttendanceRecord::where('employee_id', $employee->id)
            ->whereDate('event_time', '>=', $start->toDateString())
            ->when($end !== null, fn ($query) => $query->whereDate('event_time', '<=', $end->toDateString()))
            ->whereDate('event_time', '<=', now()->toDateString())
            ->orderBy('event_time')
            ->get()
            ->groupBy(fn (AttendanceRecord $record) => $record->event_time->toDateString())
            ->map(fn (Collection $group) => $group->first());

        $cambios = [];
        $pasan = 0;
        $dejan = 0;

        foreach ($records as $date => $record) {
            $antes = [
                'tarde' => (bool) $record->is_late,
                'minutos' => abs((int) $record->late_minutes),
            ];

            $nuevo = $service->lateStatusForSchedule($employee, $schedule, $record->event_time);

            $despues = [
                'tarde' => (bool) $nuevo['is_late'],
                'minutos' => abs((int) $nuevo['late_minutes']),
            ];

            if ($antes === $despues) {
                continue;
            }

            if ($despues['tarde'] && ! $antes['tarde']) {
                $pasan++;
            } elseif (! $despues['tarde'] && $antes['tarde']) {
                $dejan++;
            }

            $cambios[] = [
                'fecha' => (string) $date,
                'antes_tarde' => $antes['tarde'],
                'antes_minutos' => $antes['minutos'],
                'despues_tarde' => $despues['tarde'],
                'despues_minutos' => $despues['minutos'],
            ];
        }

        return [
            'evaluadas' => $records->count(),
            'total' => count($cambios),
            'pasan_a_tarde' => $pasan,
            'dejan_de_ser_tarde' => $dejan,
            'cambios' => array_slice($cambios, 0, 20),
        ];
    }

    private function rangeText(Carbon $start, ?Carbon $end): string
    {
        if ($end === null) {
            return 'desde '.$start->toDateString();
        }

        return 'del '.$start->toDateString().' al '.$end->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Employee $employee, Schedule $schedule, Carbon $start, ?Carbon $end): array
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
            'hasta' => $end?->toDateString(),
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
