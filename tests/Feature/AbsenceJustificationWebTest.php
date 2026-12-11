<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Sede;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AbsenceJustificationWebTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_perfil_del_empleado_justifica_los_dias_elegidos(): void
    {
        $employee = $this->employee();

        $response = $this->actingAs($employee->user)->post(route('employees.notes.range', $employee), [
            'dias' => ['2026-07-05', '2026-07-04', '2026-07-05'],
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
        $this->assertDatabaseHas('employee_daily_notes', [
            'employee_id' => $employee->id,
            'date' => '2026-07-05',
        ]);
    }

    public function test_rechaza_mas_de_92_dias(): void
    {
        $employee = $this->employee();

        $dias = [];
        $cursor = Carbon::parse('2026-01-01');

        for ($i = 0; $i < 93; $i++) {
            $dias[] = $cursor->toDateString();
            $cursor->addDay();
        }

        $response = $this->actingAs($employee->user)->post(route('employees.notes.range', $employee), [
            'dias' => $dias,
            'nota' => 'Permiso personal',
        ]);

        $response->assertSessionHasErrors('dias');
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
