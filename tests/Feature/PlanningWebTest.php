<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningWebTest extends TestCase
{
    use RefreshDatabase;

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
        // selectores de los formularios.
        $seccion = strstr((string) $response->getContent(), 'Horario individual distinto al departamento');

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
