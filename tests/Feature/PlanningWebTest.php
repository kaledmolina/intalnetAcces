<?php

namespace Tests\Feature;

use App\Mcp\Support\AttendanceQueries;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDailyNote;
use App\Models\Holiday;
use App\Models\PlanningChange;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\Sede;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningWebTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_muestra_la_pagina_de_planificacion(): void
    {
        [$user] = $this->escenario();

        $this->actingAs($user)->get(route('planning.index'))
            ->assertOk()
            ->assertSee('Justificar ausencias en bloque')
            ->assertSee('Programar horario');
    }

    public function test_justifica_un_departamento_completo_con_dias_y_motivo(): void
    {
        [$user, $department, $employees] = $this->escenario();

        $response = $this->actingAs($user)->post(route('planning.justify'), [
            'departamento' => $department->id,
            'dias' => ['2026-12-07', '2026-12-08'],
            'nota' => 'Inventario anual',
        ]);

        $response->assertRedirect(route('planning.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseCount('employee_daily_notes', 4);

        foreach ($employees as $employee) {
            $this->assertDatabaseHas('employee_daily_notes', [
                'employee_id' => $employee->id,
                'date' => '2026-12-07',
                'note' => 'Inventario anual',
            ]);
        }
    }

    public function test_programa_horario_y_cambia_departamento(): void
    {
        [$user, $department, $employees] = $this->escenario();
        $otro = Department::create(['user_id' => $user->id, 'name' => 'Ventas']);

        $horario = $this->actingAs($user)->post(route('planning.schedules'), [
            'empleado' => $employees[0]->id,
            'horario' => 'Jornada',
            'desde' => '2026-12-01',
            'hasta' => '2026-12-15',
        ]);

        $horario->assertRedirect(route('planning.index'));
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => $employees[0]->id,
            'start_date' => '2026-12-01 00:00:00',
            'end_date' => '2026-12-15 00:00:00',
        ]);

        $cambio = $this->actingAs($user)->post(route('planning.department'), [
            'empleado' => $employees[0]->id,
            'departamento' => $otro->id,
        ]);

        $cambio->assertRedirect(route('planning.index'));
        $this->assertDatabaseHas('employees', [
            'id' => $employees[0]->id,
            'department_id' => $otro->id,
        ]);
        $this->assertSame($department->id, $employees[1]->department_id);
    }

    public function test_lista_empleados_con_horario_individual_distinto_al_departamento(): void
    {
        [$user, $department, $employees] = $this->escenario();

        $departamentoSchedule = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Oficina 08:00',
            'tolerance_minutes' => 5,
        ]);
        $department->update(['schedule_id' => $departamentoSchedule->id]);

        $tarde = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Tarde 14:00',
            'tolerance_minutes' => 5,
        ]);

        $employees[0]->employeeSchedules()->create([
            'schedule_id' => $tarde->id,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addWeek()->toDateString(),
        ]);

        // El segundo empleado usa el mismo horario del departamento: no debe
        // aparecer en la lista.
        $employees[1]->employeeSchedules()->create([
            'schedule_id' => $departamentoSchedule->id,
            'start_date' => now()->subDay()->toDateString(),
        ]);

        $response = $this->actingAs($user)->get(route('planning.index'));

        $response->assertOk()
            ->assertSee('Horario individual distinto al departamento')
            ->assertSee('1 empleado(s)');

        // Solo revisamos la tabla nueva: los nombres también salen en los
        // selectores y en las listas de los formularios.
        $html = (string) $response->getContent();
        $inicio = strpos($html, 'Horario individual distinto al departamento');
        $fin = strpos($html, 'Programar horario en bloque');
        $seccion = substr($html, (int) $inicio, (int) $fin - (int) $inicio);

        $this->assertStringContainsString($employees[0]->display_name, (string) $seccion);
        $this->assertStringContainsString('Tarde 14:00', (string) $seccion);
        $this->assertStringContainsString('Oficina 08:00', (string) $seccion);
        $this->assertStringNotContainsString($employees[1]->display_name, (string) $seccion);
    }

    public function test_el_horario_individual_manda_solo_dentro_de_sus_fechas(): void
    {
        [$user, $department, $employees] = $this->escenario();

        $departamentoSchedule = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Oficina 08:00',
            'tolerance_minutes' => 5,
        ]);
        $department->update(['schedule_id' => $departamentoSchedule->id]);

        $tarde = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Tarde 14:00',
            'tolerance_minutes' => 10,
        ]);

        $employees[0]->employeeSchedules()->create([
            'schedule_id' => $tarde->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-15',
        ]);

        $employee = $employees[0]->fresh();

        $this->assertSame($tarde->id, $employee->scheduleOn('2026-12-10')?->id);
        $this->assertSame($departamentoSchedule->id, $employee->scheduleOn('2026-12-16')?->id);
        $this->assertSame($departamentoSchedule->id, $employee->scheduleOn('2026-11-30')?->id);
        $this->assertSame($departamentoSchedule->id, $employees[1]->fresh()->scheduleOn('2026-12-10')?->id);
    }

    public function test_la_agenda_muestra_el_horario_de_cada_dia_y_los_permisos(): void
    {
        Carbon::setTestNow('2026-12-05 10:00:00');
        [$user, $department, $employees] = $this->escenario();

        $oficina = Schedule::create(['user_id' => $user->id, 'name' => 'Oficina 08:00', 'tolerance_minutes' => 5]);
        $department->update(['schedule_id' => $oficina->id]);
        $tarde = Schedule::create(['user_id' => $user->id, 'name' => 'Tarde 14:00', 'tolerance_minutes' => 5]);

        $employees[0]->employeeSchedules()->create([
            'schedule_id' => $tarde->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]);
        EmployeeDailyNote::create([
            'employee_id' => $employees[0]->id,
            'date' => '2026-12-09',
            'note' => 'Cita médica',
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->get(route('planning.index', ['agenda' => $employees[0]->id]))
            ->assertOk()
            ->assertSee('Agenda por día')
            ->assertSee('Tarde 14:00')
            ->assertSee('Cita médica')
            ->assertSee('2026-12-09, Tarde 14:00, permiso Cita médica');
    }

    public function test_la_vista_de_impacto_avisa_choques_y_cambios_de_tardanza(): void
    {
        [$user, $department, $employees] = $this->escenario();

        $oficina = Schedule::create(['user_id' => $user->id, 'name' => 'Oficina 08:00', 'tolerance_minutes' => 5]);
        $tarde = Schedule::create(['user_id' => $user->id, 'name' => 'Tarde 14:00', 'tolerance_minutes' => 5]);
        $department->update(['schedule_id' => $oficina->id]);

        // Ya existe un rango que se va a reemplazar.
        $employees[0]->employeeSchedules()->create([
            'schedule_id' => $oficina->id,
            'start_date' => '2026-12-01',
        ]);

        $response = $this->actingAs($user)->post(route('planning.schedules.preview'), [
            'empleado' => $employees[0]->id,
            'horario' => (string) $tarde->id,
            'desde' => '2026-12-05',
            'hasta' => '2026-12-10',
        ]);

        $response->assertRedirect(route('planning.index'));
        $response->assertSessionHas('preview', function (array $preview) {
            return $preview['dias'] === 6
                && $preview['horario'] === 'Tarde 14:00'
                && count($preview['conflictos']) === 1
                && $preview['conflictos'][0]['accion'] === 'se cierra el día anterior';
        });

        $this->actingAs($user)->get(route('planning.index'))
            ->assertSee('Impacto del cambio')
            ->assertSee('Choca con horarios ya programados');
    }

    public function test_el_historial_permite_deshacer_un_horario(): void
    {
        [$user, , $employees] = $this->escenario();
        $tarde = Schedule::create(['user_id' => $user->id, 'name' => 'Tarde 14:00', 'tolerance_minutes' => 5]);

        $this->actingAs($user)->post(route('planning.schedules'), [
            'empleado' => $employees[0]->id,
            'horario' => (string) $tarde->id,
            'desde' => '2026-12-05',
            'hasta' => '2026-12-10',
        ])->assertSessionHas('success');

        $this->assertDatabaseCount('employee_schedules', 1);

        $change = PlanningChange::latest('id')->firstOrFail();
        $this->assertSame(PlanningChange::TIPO_HORARIO, $change->tipo);

        $this->actingAs($user)
            ->post(route('planning.changes.undo', $change))
            ->assertRedirect(route('planning.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('employee_schedules', 0);
        $this->assertNotNull($change->fresh()->undone_at);
    }

    public function test_programa_el_mismo_horario_a_todo_un_departamento(): void
    {
        [$user, $department, $employees] = $this->escenario();
        $tarde = Schedule::create(['user_id' => $user->id, 'name' => 'Tarde 14:00', 'tolerance_minutes' => 5]);

        $this->actingAs($user)->post(route('planning.schedules.bulk'), [
            'departamento' => $department->id,
            'horario' => (string) $tarde->id,
            'desde' => '2026-12-05',
            'hasta' => '2026-12-10',
        ])->assertRedirect(route('planning.index'))->assertSessionHas('success');

        foreach ($employees as $employee) {
            $this->assertDatabaseHas('employee_schedules', [
                'employee_id' => $employee->id,
                'schedule_id' => $tarde->id,
                'start_date' => '2026-12-05 00:00:00',
            ]);
        }
    }

    public function test_un_feriado_no_cuenta_como_ausencia(): void
    {
        Carbon::setTestNow('2026-12-10 10:00:00');
        [$user, , $employees] = $this->escenario();

        // El escenario ya trae un horario predeterminado: le cargamos los días
        // laborables para que el empleado tenga jornada.
        $schedule = Schedule::where('is_default', true)->firstOrFail();

        foreach ([1, 2, 3, 4, 5] as $dayOfWeek) {
            ScheduleDay::create([
                'schedule_id' => $schedule->id,
                'day_of_week' => $dayOfWeek,
                'is_working_day' => true,
                'entry_time' => '08:00:00',
                'exit_time' => '17:00:00',
            ]);
        }

        Holiday::create([
            'user_id' => $user->id,
            'date' => '2026-12-08',
            'name' => 'Feriado de prueba',
        ]);

        $result = (new AttendanceQueries($user))->ausenciasDelPeriodo(
            '2026-12-07',
            '2026-12-09',
            null,
            null,
        );

        $fechas = array_column($result['data'], 'fecha');

        $this->assertNotContains('2026-12-08', $fechas);
        $this->assertContains('2026-12-07', $fechas);
        $this->assertContains('2026-12-09', $fechas);
    }

    /**
     * @return array{0: User, 1: Department, 2: array<int, Employee>}
     */
    private function escenario(): array
    {
        $sede = Sede::create(['code' => 'SEDE-001', 'name' => 'Central']);

        $user = User::create([
            'name' => 'Administrador Central',
            'email' => 'planificacion@example.com',
            'password' => 'secret-password',
            'sede_id' => $sede->id,
            'sede' => $sede->name,
            'is_active' => true,
        ]);

        $department = Department::create(['user_id' => $user->id, 'name' => 'Oficina']);

        $schedule = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Jornada',
            'tolerance_minutes' => 5,
            'is_default' => true,
        ]);

        $employees = [];

        foreach (['Ana Pérez', 'Luis Gómez'] as $index => $nombre) {
            $employees[] = Employee::create([
                'user_id' => $user->id,
                'employee_no' => 'E-20'.$index,
                'name' => $nombre,
                'document_id' => '90000'.$index,
                'department_id' => $department->id,
                'is_active' => true,
            ]);
        }

        return [$user, $department, $employees];
    }
}
