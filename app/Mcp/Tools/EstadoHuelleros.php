<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ReadOnlyAttendanceTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Estado de los huelleros (biométricos) de la sede del token: si están conectados, cuándo fue su última sincronización y cuándo llegó la última marcación. Úsalo cuando una consulta devuelva cero registros o una sede completa sin marcaciones, para distinguir entre "nadie llegó" y "el huellero está desconectado o sin reporte". Solo lectura.')]
class EstadoHuelleros extends ReadOnlyAttendanceTool
{
    protected string $name = 'estado_huelleros';

    public function handle(Request $request): ResponseFactory
    {
        $validated = $request->validate([
            'sede' => ['nullable', 'string', 'max:64'],
        ]);

        return $this->respond($this->queries()->estadoHuelleros($validated['sede'] ?? null));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'sede' => $schema->string()
                ->description('Código o nombre de sede. Si se omite, se usa la sede del token.')
                ->nullable(),
        ];
    }
}
