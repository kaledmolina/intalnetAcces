<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\AttendanceTool;
use App\Services\AbsenceJustification;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Justifica los mismos días para varios empleados a la vez: por departamento o por una lista de empleados. Crea o actualiza la nota diaria de cada persona y fecha (máximo 92 días y 5000 notas). Sin departamento ni empleados, aplica a todo el personal activo del token. Solo escribe notas: no modifica marcaciones, empleados ni horarios.')]
class JustificarPermisoGrupal extends AttendanceTool
{
    protected string $name = 'justificar_permiso_grupal';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'departamento' => ['nullable', 'string', 'max:120'],
            'empleados' => ['nullable', 'array', 'max:200'],
            'empleados.*' => ['required', 'string', 'max:120'],
            'dias' => ['required', 'array', 'min:1', 'max:'.AbsenceJustification::MAX_DAYS],
            'dias.*' => ['required', 'date_format:Y-m-d'],
            'nota' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $service = new AbsenceJustification($this->user());
        $ids = $service->employeeIdsForRefs($validated['empleados'] ?? []);

        if ($ids === [] && ! empty($validated['departamento'])) {
            $departmentId = $service->departmentIdByRef($validated['departamento']);

            if ($departmentId === null) {
                throw ValidationException::withMessages([
                    'departamento' => 'No existe un departamento con ese id o nombre en tu empresa. Consulta catalogo_sedes_departamentos.',
                ]);
            }

            $ids = $service->employeeIdsForDepartment($departmentId);
        }

        if ($ids === [] && empty($validated['departamento']) && empty($validated['empleados'])) {
            $ids = $service->employeeIdsForDepartment(null);
        }

        $result = $service->justifyMany($ids, $validated['dias'], trim($validated['nota']));

        return $this->respond([
            'data' => [$result],
            'total' => 1,
            'truncated' => false,
            'mensaje' => 'Justificación guardada para '.$result['total_empleados'].' empleado(s) en '
                .$result['total_dias'].' día(s). Se crearon '.$result['notas_creadas']
                .' notas y se actualizaron '.$result['notas_actualizadas'].'.',
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'departamento' => $schema->string()
                ->description('Id o nombre exacto del departamento. Úsalo solo, sin empleados.')
                ->nullable(),
            'empleados' => $schema->array()
                ->items($schema->string())
                ->max(200)
                ->description('Lista de empleados por id interno, documento o número. Tiene prioridad sobre departamento.')
                ->nullable(),
            'dias' => $schema->array()
                ->items($schema->string())
                ->min(1)
                ->max(AbsenceJustification::MAX_DAYS)
                ->description('Días a justificar en formato YYYY-MM-DD, seguidos o sueltos.')
                ->required(),
            'nota' => $schema->string()
                ->description('Motivo que queda en la nota diaria de cada empleado y fecha.')
                ->required(),
        ];
    }
}
