<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AttendanceTool;
use App\Services\ScheduleAssignment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Cambia el horario de un empleado asignándole un horario que ya existe. Verifica que el empleado y el horario existan en la empresa; si el horario no existe, no hace cambios. Cierra la asignación individual anterior y crea la nueva desde la fecha indicada (hoy por defecto). No crea ni edita horarios. Un usuario de solo lectura no puede usarla.')]
class AsignarHorario extends AttendanceTool
{
    protected string $name = 'asignar_horario';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'empleado' => ['required', 'string', 'max:120'],
            'horario' => ['required', 'string', 'max:120'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $result = (new ScheduleAssignment($this->user()))->assign(
            $validated['empleado'],
            $validated['horario'],
            $validated['desde'] ?? null,
        );

        return $this->respond([
            'data' => [$result],
            'total' => 1,
            'truncated' => false,
            'mensaje' => $result['mensaje'],
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'empleado' => $schema->string()
                ->description('Id interno, documento o número de empleado.')
                ->required(),
            'horario' => $schema->string()
                ->description('Id o nombre exacto del horario. Usa listar_horarios para ver los disponibles.')
                ->required(),
            'desde' => $schema->string()
                ->description('Fecha de inicio en formato YYYY-MM-DD. Si se omite, se usa hoy.')
                ->nullable(),
        ];
    }
}
