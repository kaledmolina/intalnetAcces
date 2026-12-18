<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use Illuminate\Http\Request;

/**
 * Feriados de la empresa. Un feriado sin sede aplica a todas las sedes.
 */
class HolidayController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->isReadOnlyAdmin()) {
            abort(403, 'Tu cuenta es de solo lectura.');
        }

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:120'],
            'sede' => ['nullable', 'string', 'max:64'],
        ], [], [
            'date' => 'fecha',
            'name' => 'nombre',
            'sede' => 'sede',
        ]);

        // Un administrador de sede solo crea feriados de su sede.
        $sede = $user->is_superadmin
            ? ($validated['sede'] ?? null)
            : ($user->sedeRelation?->code ?? $user->sede);

        Holiday::updateOrCreate(
            [
                'user_id' => $user->id,
                'sede' => $sede === '' ? null : $sede,
                'date' => $validated['date'],
            ],
            ['name' => $validated['name']],
        );

        return redirect()->route('planning.index')
            ->with('success', 'Feriado guardado: '.$validated['name'].' ('.$validated['date'].').');
    }

    public function destroy(Request $request, Holiday $holiday)
    {
        if ($request->user()->isReadOnlyAdmin()) {
            abort(403, 'Tu cuenta es de solo lectura.');
        }

        $name = $holiday->name;
        $holiday->delete();

        return redirect()->route('planning.index')->with('success', 'Feriado eliminado: '.$name.'.');
    }
}
