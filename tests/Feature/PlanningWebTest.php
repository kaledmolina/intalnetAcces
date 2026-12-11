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
