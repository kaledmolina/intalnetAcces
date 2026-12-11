<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\ScheduleDay;
use App\Models\Sede;
use App\Models\User;
use App\Services\HikvisionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La tardanza de una marcación se calcula con el horario vigente en la fecha
 * de la marcación, no con el horario de hoy.
 */
class HikvisionLatenessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_la_tardanza_de_un_dia_pasado_usa_el_horario_de_esa_fecha(): void
    {
        Carbon::setTestNow('2026-12-11 09:00:00');

        $sede = Sede::create(['code' => 'SEDE-001', 'name' => 'Central']);

        $user = User::create([
            'name' => 'Administrador Central',
            'email' => 'tardanzas@example.com',
            'password' => 'secret-password',
            'sede_id' => $sede->id,
            'sede' => $sede->name,
            'is_active' => true,
        ]);

        $department = Department::create(['user_id' => $user->id, 'name' => 'Operaciones']);

        $oficina = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Oficina 08:00',
            'tolerance_minutes' => 5,
            'is_default' => true,
        ]);

        $tarde = Schedule::create([
            'user_id' => $user->id,
            'name' => 'Tarde 14:00',
            'tolerance_minutes' => 5,
        ]);

        foreach ([$oficina, $tarde] as $schedule) {
            foreach ([5, 6] as $dayOfWeek) {
                ScheduleDay::create([
                    'schedule_id' => $schedule->id,
                    'day_of_week' => $dayOfWeek,
                    'is_working_day' => true,
                    'entry_time' => $schedule->id === $tarde->id ? '14:00:00' : '08:00:00',
                    'exit_time' => $schedule->id === $tarde->id ? '22:00:00' : '17:00:00',
                ]);
            }
        }

        $department->update(['schedule_id' => $oficina->id]);

        $employee = Employee::create([
            'user_id' => $user->id,
            'employee_no' => 'E-500',
            'name' => 'Carlos Tarde',
            'document_id' => '555000',
            'department_id' => $department->id,
            'is_active' => true,
        ]);

        // Turno de tarde solo del 1 al 10 de diciembre. Hoy es 11: vuelve
        // al horario de oficina.
        $employee->employeeSchedules()->create([
            'schedule_id' => $tarde->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]);

        $service = app(HikvisionService::class);
        $employee = $employee->fresh();

        // Sábado 5 de diciembre, dentro del turno de tarde: 14:10 son 10
        // minutos de tardanza contra la entrada de las 14:00.
        $pasado = $service->lateStatusFor($employee, Carbon::parse('2026-12-05 14:10:00'));

        $this->assertTrue($pasado['is_late']);
        // La sincronización guarda los minutos en negativo; las pantallas e
        // informes los leen con abs().
        $this->assertSame(-10, $pasado['late_minutes']);

        // A las 08:30 de ese mismo día todavía no llega tarde: su turno era
        // a las 14:00. Con el horario del departamento serían 30 minutos.
        $temprano = $service->lateStatusFor($employee, Carbon::parse('2026-12-05 08:30:00'));

        $this->assertFalse($temprano['is_late']);
        $this->assertSame(0, $temprano['late_minutes']);

        // Hoy, fuera del rango, rige el horario del departamento: 08:30 son
        // 30 minutos de tardanza.
        $hoy = $service->lateStatusFor($employee, Carbon::parse('2026-12-11 08:30:00'));

        $this->assertTrue($hoy['is_late']);
        $this->assertSame(-30, $hoy['late_minutes']);
    }
}
