<?php

namespace App\Mcp\Tools\Concerns;

use App\Mcp\Support\AttendanceQueries;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;

/**
 * Base de las herramientas del servidor: resuelve el usuario del token
 * (con permiso mcp:read), valida rangos y arma la respuesta.
 */
abstract class AttendanceTool extends Tool
{
    protected function ensureMaxRange(string $desde, string $hasta, int $maxDays = 92): void
    {
        $days = Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) + 1;

        if ($days > $maxDays) {
            throw ValidationException::withMessages([
                'hasta' => 'El rango no puede superar los '.$maxDays.' días.',
            ]);
        }
    }

    protected function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new AuthenticationException('Se requiere un token válido.');
        }

        $token = $user->currentAccessToken();

        if ($token !== null && ! $user->tokenCan('mcp:read')) {
            throw new AuthorizationException('El token no tiene el permiso mcp:read.');
        }

        return $user;
    }

    protected function queries(): AttendanceQueries
    {
        return new AttendanceQueries($this->user());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function respond(array $payload): ResponseFactory
    {
        Log::info('mcp.attendance.tool_called', [
            'tool' => $this->name(),
            'user_id' => auth()->id(),
            'rows' => count($payload['data'] ?? []),
            'total' => $payload['total'] ?? null,
            'truncated' => $payload['truncated'] ?? false,
        ]);

        return Response::structured([
            'herramienta' => $this->name(),
            ...$payload,
        ]);
    }
}
