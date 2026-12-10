<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceJustificationWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_perfil_del_empleado_justifica_un_rango_de_dias(): void
    {
        $employee = $this->employee();

        $response = $this->actingAs($employee->user)->post(route('employees.notes.range', $employee), [
            'desde' => '2026-07-04',
            'hasta' => '2026-07-05',
            'nota' => 'Permiso personal',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertDatabaseCount('employee_daily_notes', 2);
        $this->assertDatabaseHas('employee_daily_notes', [
            'employee_id' => $employee->id,
            'date' => '2026-07-04',
            'note' => 'Permiso personal',
            'user_id' => $employee->user_id,
        ]);
    }

    public function test_rechaza_un_rango_mayor_a_92_dias(): void
    {
        $employee = $this->employee();

        $response = $this->actingAs($employee->user)->post(route('employees.notes.range', $employee), [
            'desde' => '2026-01-01',
            'hasta' => '2026-12-31',
            'nota' => 'Permiso personal',
        ]);

        $response->assertSessionHasErrors('hasta');
        $this->assertDatabaseCount('employee_daily_notes', 0);
    }

    private function employee(): Employee
    {
        $sede = Sede::create(['code' => 'SEDE-001', 'name' => 'Central']);

        $user = User::create([
            'name' => 'Administrador Central',
            'email' => 'central@example.com',
            'password' => 'secret-password',
            'sede_id' => $sede->id,
            'sede' => $sede->name,
            'is_active' => true,
        ]);

        return Employee::create([
            'user_id' => $user->id,
            'employee_no' => 'E-101',
            'name' => 'Ana Pérez',
            'document_id' => '123456',
            'is_active' => true,
        ]);
    }
}
