<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AttendanceTool;
use App\Services\DepartmentAssignment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Cambia el departamento de un empleado. Recibe el empleado y el departamento por id o nombre exacto; si el departamento no existe, no hace cambios. Omite el departamento para dejar al empleado sin departamento. No crea departamentos ni cambia horarios. Un usuario de solo lectura no puede usarla.')]
class CambiarDepartamento extends AttendanceTool
{
    protected string $name = 'cambiar_departamento';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'empleado' => ['required', 'string', 'max:120'],
            'departamento' => ['nullable', 'string', 'max:120'],
        ]);

        $result = (new DepartmentAssignment($this->user()))->change(
            $validated['empleado'],
            $validated['departamento'] ?? null,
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
            'departamento' => $schema->string()
                ->description('Id o nombre exacto del departamento. Omítelo para dejar al empleado sin departamento.')
                ->nullable(),
        ];
    }
}
