<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AttendanceTool;
use App\Services\AbsenceJustification;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Justifica los días de permiso de un empleado: crea o actualiza la nota diaria de cada fecha del rango (máximo 92 días) con el motivo indicado, y esas ausencias pasan a figurar como justificadas. Es la única herramienta que escribe, y solo escribe notas: no modifica marcaciones, empleados ni horarios.')]
class JustificarPermiso extends AttendanceTool
{
    protected string $name = 'justificar_permiso';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'empleado' => ['required', 'string', 'max:120'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'nota' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $result = (new AbsenceJustification($this->user()))->justify(
            $validated['empleado'],
            $validated['desde'],
            $validated['hasta'],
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
            'desde' => $schema->string()
                ->description('Primer día del permiso en formato YYYY-MM-DD.')
                ->required(),
            'hasta' => $schema->string()
                ->description('Último día del permiso en formato YYYY-MM-DD (máximo 92 días desde "desde").')
                ->required(),
            'nota' => $schema->string()
                ->description('Motivo del permiso; queda como justificación en cada día.')
                ->required(),
        ];
    }
}
