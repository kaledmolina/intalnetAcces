<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AttendanceTool;
use App\Services\AbsenceJustification;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Justifica una ausencia o una llegada tarde de un empleado con una nota: recibe la lista de días y el motivo, y crea o actualiza la nota diaria de cada fecha (máximo 92 días). Con esa nota la ausencia figura como justificada. Solo escribe notas: no modifica marcaciones, empleados ni horarios.')]
class JustificarPermiso extends AttendanceTool
{
    protected string $name = 'justificar_permiso';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'empleado' => ['required', 'string', 'max:120'],
            'dias' => ['required', 'array', 'min:1', 'max:'.AbsenceJustification::MAX_DAYS],
            'dias.*' => ['required', 'date_format:Y-m-d'],
            'nota' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $result = (new AbsenceJustification($this->user()))->justify(
            $validated['empleado'],
            $validated['dias'],
            trim($validated['nota']),
        );

        return $this->respond([
            'data' => [$result],
            'total' => 1,
            'truncated' => false,
            'mensaje' => 'Justificación guardada para '.$result['empleado']
                .' en '.$result['total_dias'].' día(s): '.implode(', ', $result['dias']).'.',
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
            'dias' => $schema->array()
                ->items($schema->string())
                ->min(1)
                ->max(AbsenceJustification::MAX_DAYS)
                ->description('Días a justificar en formato YYYY-MM-DD. Pueden ser seguidos o sueltos; se aceptan hasta 92.')
                ->required(),
            'nota' => $schema->string()
                ->description('Motivo de la ausencia o de la llegada tarde; queda como justificación en cada día.')
                ->required(),
        ];
    }
}
