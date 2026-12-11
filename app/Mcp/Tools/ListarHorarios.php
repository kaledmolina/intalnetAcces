<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ReadOnlyAttendanceTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Horarios configurados en la empresa: id, nombre, tolerancia, si es el predeterminado y los intervalos de cada día. Úsala para verificar que un horario existe antes de asignarlo con asignar_horario. Solo lectura.')]
class ListarHorarios extends ReadOnlyAttendanceTool
{
    protected string $name = 'listar_horarios';

    public function handle(Request $request): ResponseFactory
    {
        return $this->respond($this->queries()->horarios());
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
