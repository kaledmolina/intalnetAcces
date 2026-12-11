@extends('layouts.app')

@section('title', 'Planificación - IntalnetAcces')
@section('page-header', 'Planificación')
@section('page-sub-header', 'Permisos por departamento, cambio de departamento y programación de horarios')

@section('content')
<div class="space-y-6">

    @if($errors->any())
        <div class="p-4 rounded-2xl bg-red-50 border border-red-200 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-red-700 mb-1">Revisa el formulario</p>
            <ul class="list-disc list-inside text-xs font-semibold text-red-700 space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">

        <!-- Justificación masiva -->
        <div class="xl:col-span-2 bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4 mb-5">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900 flex items-center">
                        <i data-lucide="calendar-check" class="w-4 h-4 mr-2"></i>
                        Justificar ausencias en bloque
                    </h3>
                    <p class="text-xs text-slate-500 font-semibold mt-1">
                        Elige un departamento o personas, marca los días en el calendario y escribe el motivo. Se guarda una nota por persona y día.
                    </p>
                </div>
                <span class="shrink-0 whitespace-nowrap bg-black text-white text-[10px] font-black px-2.5 py-1 rounded-full uppercase">Hasta 92 días</span>
            </div>

            <form method="POST" action="{{ route('planning.justify') }}" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="planning_department" class="block text-[11px] font-extrabold text-slate-700 mb-1">Departamento</label>
                        <select name="departamento" id="planning_department" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                            <option value="">Todo el personal activo</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}" @selected(old('departamento') == $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                        <p class="text-[10px] text-slate-400 font-semibold mt-1.5">Si marcas empleados abajo, se usan ellos y no el departamento.</p>
                    </div>

                    <div>
                        <label for="planning_note" class="block text-[11px] font-extrabold text-slate-700 mb-1">Motivo</label>
                        <input type="text" name="nota" id="planning_note" required maxlength="500" value="{{ old('nota') }}" placeholder="Ej. permiso por capacitación" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                    </div>
                </div>

                <details class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <summary class="cursor-pointer text-[11px] font-extrabold text-slate-700 flex items-center">
                        <i data-lucide="users" class="w-3.5 h-3.5 mr-2"></i>
                        Elegir personas específicas (opcional)
                    </summary>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1 mt-3 max-h-56 overflow-y-auto">
                        @foreach($employees as $employee)
                            <label class="flex items-center p-2 bg-white hover:bg-slate-100 rounded-lg cursor-pointer border border-slate-200">
                                <input type="checkbox" name="empleados[]" value="{{ $employee->id }}" class="w-4 h-4 text-black bg-white border-slate-300 rounded focus:ring-black" @checked(in_array($employee->id, old('empleados', [])))>
                                <span class="ml-2 text-[11px] font-bold text-slate-900 truncate">{{ $employee->display_name }}</span>
                                <span class="ml-auto text-[9px] text-slate-400 font-mono">{{ $employee->department->name ?? '—' }}</span>
                            </label>
                        @endforeach
                    </div>
                </details>

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-[11px] font-extrabold text-slate-700">Días</label>
                        <button type="button" id="planning_clear" class="text-[10px] font-extrabold text-slate-500 hover:text-red-600 uppercase tracking-wider">Limpiar días</button>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                        @foreach(range(0, 2) as $offset)
                            @php
                                $month = now()->startOfMonth()->addMonths($offset);
                                $first = $month->copy()->startOfMonth();
                                $leading = $first->dayOfWeekIso - 1;
                            @endphp
                            <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                                <p class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">{{ ucfirst($month->translatedFormat('F Y')) }}</p>
                                <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-slate-400 uppercase mb-1">
                                    @foreach(['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $weekday)
                                        <span>{{ $weekday }}</span>
                                    @endforeach
                                </div>
                                <div class="grid grid-cols-7 gap-1">
                                    @for($i = 0; $i < $leading; $i++)
                                        <span></span>
                                    @endfor
                                    @for($day = 1; $day <= $month->daysInMonth; $day++)
                                        @php $date = $month->copy()->day($day); @endphp
                                        <button type="button"
                                                data-planning-day="{{ $date->toDateString() }}"
                                                aria-pressed="false"
                                                aria-label="{{ ucfirst($date->translatedFormat('l j \\de F \\de Y')) }}"
                                                class="planning-day h-8 w-full rounded-lg border border-transparent text-[11px] font-bold text-slate-600 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-black {{ $date->isWeekend() ? 'text-slate-400' : '' }} {{ $date->isToday() ? 'border-black' : '' }}">
                                            {{ $day }}
                                        </button>
                                    @endfor
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div id="planning_days"></div>

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mt-3">
                        <p id="planning_count" class="text-[10px] text-slate-400 font-semibold">Ningún día seleccionado.</p>
                        <button type="submit" id="planning_submit" disabled class="bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-4 py-2 rounded-xl transition-colors focus:outline-none disabled:opacity-40 disabled:cursor-not-allowed">
                            Guardar justificación
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Columna derecha -->
        <div class="space-y-6">

            <!-- Programar horario -->
            <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
                    <i data-lucide="calendar-clock" class="w-4 h-4 mr-2"></i>
                    Programar horario
                </h3>
                <p class="text-[11px] text-slate-500 font-semibold mb-3">
                    Asigna un horario existente a un empleado por un periodo. Sirve para turnos por semanas: mañana un periodo y tarde otro.
                </p>

                <form method="POST" action="{{ route('planning.schedules') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Empleado</label>
                        <select name="empleado" required class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" @selected(old('empleado') == $employee->id)>{{ $employee->display_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Horario</label>
                        <select name="horario" required class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                            @foreach($schedules as $schedule)
                                <option value="{{ $schedule->id }}" title="{{ $schedule->formatted_summary }}">{{ $schedule->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Desde</label>
                            <input type="date" name="desde" required value="{{ old('desde', now()->toDateString()) }}" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                        </div>
                        <div>
                            <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Hasta</label>
                            <input type="date" name="hasta" value="{{ old('hasta') }}" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                        </div>
                    </div>
                    <p class="text-[10px] text-slate-400 font-semibold">Sin fecha final, el horario queda vigente hasta el próximo cambio.</p>
                    <button type="submit" class="w-full bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                        Guardar horario
                    </button>
                </form>
            </div>

            <!-- Cambiar departamento -->
            <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
                    <i data-lucide="building-2" class="w-4 h-4 mr-2"></i>
                    Cambiar departamento
                </h3>

                <form method="POST" action="{{ route('planning.department') }}" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Empleado</label>
                        <select name="empleado" id="planning_dept_employee" required class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" data-departamento="{{ $employee->department_id }}">{{ $employee->display_name }} — {{ $employee->department->name ?? 'Sin departamento' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Nuevo departamento</label>
                        <select name="departamento" id="planning_dept_target" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                            <option value="">Sin departamento</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="w-full bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                        Cambiar departamento
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Programaciones recientes -->
    <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
        <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
            <i data-lucide="history" class="w-4 h-4 mr-2"></i>
            Programaciones recientes
        </h3>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-left text-xs">
                <thead class="bg-slate-100 text-slate-700 uppercase text-[10px] font-black tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Empleado</th>
                        <th class="px-3 py-2.5">Departamento</th>
                        <th class="px-3 py-2.5">Horario</th>
                        <th class="px-3 py-2.5">Desde</th>
                        <th class="px-3 py-2.5">Hasta</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse($programaciones as $programacion)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2.5 font-bold text-slate-900">{{ $programacion->employee->display_name }}</td>
                            <td class="px-3 py-2.5 text-slate-500 font-semibold">{{ $programacion->employee->department->name ?? '—' }}</td>
                            <td class="px-3 py-2.5 font-semibold text-slate-800">{{ $programacion->schedule->name }}</td>
                            <td class="px-3 py-2.5 font-mono text-slate-600">{{ $programacion->start_date?->toDateString() }}</td>
                            <td class="px-3 py-2.5 font-mono text-slate-600">{{ $programacion->end_date?->toDateString() ?? 'Sin fin' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-slate-400 font-semibold">Todavía no hay horarios programados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Empleados con horario individual distinto al del departamento -->
    <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3 mb-4">
            <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center">
                <i data-lucide="user-cog" class="w-4 h-4 mr-2"></i>
                Horario individual distinto al departamento
            </h3>
            <span class="shrink-0 whitespace-nowrap bg-slate-100 text-slate-700 text-[10px] font-black px-2.5 py-1 rounded-full uppercase border border-slate-200">
                {{ $cambiosHorario->count() }} empleado(s)
            </span>
        </div>
        <p class="text-[11px] text-slate-500 font-semibold mb-4">
            Esta lista son los empleados que hoy usan un horario programado distinto al de su departamento. Su tardanza se calcula con el horario individual.
        </p>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-xs">
                <thead class="bg-slate-100 text-slate-700 uppercase text-[10px] font-black tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Empleado</th>
                        <th class="px-3 py-2.5">Departamento</th>
                        <th class="px-3 py-2.5">Horario del departamento</th>
                        <th class="px-3 py-2.5">Horario individual</th>
                        <th class="px-3 py-2.5">Desde</th>
                        <th class="px-3 py-2.5">Hasta</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse($cambiosHorario as $cambio)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2.5 font-bold text-slate-900">{{ $cambio['empleado']->display_name }}</td>
                            <td class="px-3 py-2.5 text-slate-500 font-semibold">{{ $cambio['departamento']->name }}</td>
                            <td class="px-3 py-2.5 font-semibold text-slate-800">{{ $cambio['horario_departamento']->name }}</td>
                            <td class="px-3 py-2.5 font-semibold text-slate-800">{{ $cambio['horario_individual']->name }}</td>
                            <td class="px-3 py-2.5 font-mono text-slate-600">{{ $cambio['desde']?->toDateString() }}</td>
                            <td class="px-3 py-2.5 font-mono text-slate-600">{{ $cambio['hasta']?->toDateString() ?? 'Sin fin' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-slate-400 font-semibold">Todos los empleados activos siguen el horario de su departamento.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const days = new Set(@json(array_values(old('dias', []))));
        const buttons = document.querySelectorAll('[data-planning-day]');
        const box = document.getElementById('planning_days');
        const count = document.getElementById('planning_count');
        const submit = document.getElementById('planning_submit');
        const clear = document.getElementById('planning_clear');

        function render() {
            const sorted = Array.from(days).sort();

            buttons.forEach(button => {
                const active = days.has(button.dataset.planningDay);
                // Estilo en línea: gana sobre hover:bg-slate-100, si no el día
                // seleccionado se ve gris al pasar el mouse.
                button.style.backgroundColor = active ? '#000000' : '';
                button.style.color = active ? '#ffffff' : '';
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            if (box) {
                box.innerHTML = sorted
                    .map(day => `<input type="hidden" name="dias[]" value="${day}">`)
                    .join('');
            }

            if (count) {
                count.textContent = sorted.length === 0
                    ? 'Ningún día seleccionado.'
                    : `${sorted.length} día(s) seleccionado(s).`;
            }

            if (submit) {
                submit.disabled = sorted.length === 0;
            }
        }

        buttons.forEach(button => {
            button.addEventListener('click', () => {
                const day = button.dataset.planningDay;

                if (days.has(day)) {
                    days.delete(day);
                } else if (days.size >= 92) {
                    alert('Puedes justificar como máximo 92 días por vez.');
                    return;
                } else {
                    days.add(day);
                }

                render();
            });
        });

        clear?.addEventListener('click', () => {
            days.clear();
            render();
        });

        // Al elegir un empleado, preselectiona su departamento actual.
        const departmentEmployee = document.getElementById('planning_dept_employee');
        const departmentTarget = document.getElementById('planning_dept_target');

        function syncDepartment() {
            if (!departmentEmployee || !departmentTarget) return;

            const option = departmentEmployee.selectedOptions[0];
            const current = option?.dataset.departamento ?? '';

            departmentTarget.value = current && departmentTarget.querySelector(`option[value="${current}"]`)
                ? current
                : '';
        }

        departmentEmployee?.addEventListener('change', syncDepartment);
        syncDepartment();

        render();
    })();
</script>
@endpush
