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

    @if(session('warning'))
        <div class="p-4 rounded-2xl bg-amber-50 border border-amber-300 shadow-sm">
            <p class="text-xs font-black uppercase tracking-wider text-amber-800 flex items-center">
                <i data-lucide="alert-triangle" class="w-4 h-4 mr-2"></i>
                Aviso
            </p>
            <p class="text-xs font-semibold text-amber-800 mt-1">{{ session('warning') }}</p>
        </div>
    @endif

    @php $preview = session('preview'); @endphp
    @if($preview)
        <div class="bw-card p-6 rounded-2xl bg-white border-2 border-black shadow-sm">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4 mb-4">
                <div>
                    <h3 class="text-sm font-black uppercase tracking-wider text-slate-900 flex items-center">
                        <i data-lucide="scan-eye" class="w-4 h-4 mr-2"></i>
                        Impacto del cambio (no guardado)
                    </h3>
                    <p class="text-xs text-slate-500 font-semibold mt-1">
                        {{ $preview['empleado'] }} pasará al horario {{ $preview['horario'] }} del {{ $preview['desde'] }}
                        {{ $preview['hasta'] ? 'al '.$preview['hasta'] : 'en adelante' }}.
                    </p>
                </div>
                <a href="{{ route('planning.index') }}" class="text-[10px] font-black uppercase text-slate-500 hover:text-black">Cerrar</a>
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <p class="text-[9px] font-black uppercase text-slate-400 tracking-wider">Empleado</p>
                    <p class="text-xs font-bold text-slate-900 mt-1">{{ $preview['empleado'] }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <p class="text-[9px] font-black uppercase text-slate-400 tracking-wider">Días</p>
                    <p class="text-xs font-bold text-slate-900 mt-1">{{ $preview['dias'] ?? 'Sin fecha final' }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <p class="text-[9px] font-black uppercase text-slate-400 tracking-wider">Permisos en el rango</p>
                    <p class="text-xs font-bold text-slate-900 mt-1">{{ count($preview['permisos']) }}</p>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                    <p class="text-[9px] font-black uppercase text-slate-400 tracking-wider">Tardanzas que cambian</p>
                    <p class="text-xs font-bold text-slate-900 mt-1">
                        {{ $preview['tardanzas']['total'] }} de {{ $preview['tardanzas']['evaluadas'] }} días marcados
                    </p>
                </div>
            </div>

            @if(count($preview['conflictos']) > 0)
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-300 mb-4">
                    <p class="text-[11px] font-black uppercase tracking-wider text-amber-800 mb-1">Choca con horarios ya programados</p>
                    <ul class="text-xs font-semibold text-amber-900 space-y-0.5">
                        @foreach($preview['conflictos'] as $conflicto)
                            <li>
                                {{ $conflicto['horario'] }}: {{ $conflicto['desde'] }} → {{ $conflicto['hasta'] ?? 'sin fin' }}
                                ({{ $conflicto['accion'] }})
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(count($preview['permisos']) > 0)
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 mb-4">
                    <p class="text-[11px] font-black uppercase tracking-wider text-slate-700 mb-1">Permisos que caen en el rango</p>
                    <p class="text-xs font-semibold text-slate-600">
                        @foreach($preview['permisos'] as $permiso)
                            {{ $permiso['fecha'] }}@if(!$loop->last), @endif
                        @endforeach
                    </p>
                </div>
            @endif

            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 mb-4">
                <p class="text-[11px] font-black uppercase tracking-wider text-slate-700 mb-1">Tardanzas</p>
                <p class="text-xs font-semibold text-slate-600">
                    {{ $preview['tardanzas']['pasan_a_tarde'] }} día(s) pasarían a tardanza y
                    {{ $preview['tardanzas']['dejan_de_ser_tarde'] }} dejarían de ser tardanza.
                    Solo se evalúan días con marcación hasta hoy.
                </p>

                @if(count($preview['tardanzas']['cambios']) > 0)
                    <div class="overflow-x-auto mt-3">
                        <table class="w-full text-left text-[11px]">
                            <thead class="text-slate-500 uppercase text-[9px] font-black tracking-wider">
                                <tr>
                                    <th class="py-1 pr-3">Fecha</th>
                                    <th class="py-1 pr-3">Antes</th>
                                    <th class="py-1">Con el nuevo horario</th>
                                </tr>
                            </thead>
                            <tbody class="text-slate-700 font-semibold">
                                @foreach($preview['tardanzas']['cambios'] as $cambio)
                                    <tr class="border-t border-slate-200">
                                        <td class="py-1 pr-3 font-mono">{{ $cambio['fecha'] }}</td>
                                        <td class="py-1 pr-3">{{ $cambio['antes_tarde'] ? 'Tarde, '.$cambio['antes_minutos'].' min' : 'A tiempo' }}</td>
                                        <td class="py-1">{{ $cambio['despues_tarde'] ? 'Tarde, '.$cambio['despues_minutos'].' min' : 'A tiempo' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-end gap-2">
                <a href="{{ route('planning.index') }}" class="text-center bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                    Cancelar
                </a>
                <form method="POST" action="{{ route('planning.schedules') }}">
                    @csrf
                    <input type="hidden" name="empleado" value="{{ $preview['empleado_id'] }}">
                    <input type="hidden" name="horario" value="{{ $preview['horario_id'] }}">
                    <input type="hidden" name="desde" value="{{ $preview['desde'] }}">
                    <input type="hidden" name="hasta" value="{{ $preview['hasta'] }}">
                    <button type="submit" class="w-full bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-5 py-2 rounded-xl transition-colors">
                        Confirmar y guardar
                    </button>
                </form>
            </div>
        </div>
    @endif

    <!-- Agenda por día -->
    <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4 border-b border-slate-100 pb-4 mb-4">
            <div>
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center">
                    <i data-lucide="calendar-range" class="w-4 h-4 mr-2"></i>
                    Agenda por día
                </h3>
                <p class="text-[11px] text-slate-500 font-semibold mt-1">
                    Mira qué horario rige cada día, con sus permisos y feriados. Son los 3 meses siguientes.
                </p>
            </div>

            <form method="GET" action="{{ route('planning.index') }}" class="flex gap-2 w-full lg:w-auto">
                <select name="agenda" class="flex-1 lg:w-72 bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                    <option value="">Elegir empleado…</option>
                    @foreach($employees as $employee)
                        <option value="{{ $employee->id }}" @selected($agenda && $agenda['empleado']->id === $employee->id)>{{ $employee->display_name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                    Ver agenda
                </button>
            </form>
        </div>

        @if($agenda)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 mb-4 text-[10px] font-bold text-slate-600">
                <span class="font-black uppercase tracking-wider text-slate-900">{{ $agenda['empleado']->display_name }}</span>
                @foreach($agenda['horarios'] as $horario)
                    <span class="flex items-center">
                        <span class="h-2 w-2 rounded-full {{ $horario['color'] }} mr-1.5"></span>{{ $horario['nombre'] }}
                    </span>
                @endforeach
                <span class="flex items-center"><span class="h-2 w-2 rounded-full bg-white border border-black mr-1.5"></span>P = permiso</span>
                <span class="flex items-center"><span class="h-2 w-2 rounded-full bg-amber-300 border border-amber-500 mr-1.5"></span>Feriado</span>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                @foreach($agenda['meses'] as $mes)
                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                        <p class="text-[10px] font-black uppercase tracking-wider text-slate-500 mb-2">{{ $mes['titulo'] }}</p>
                        <div class="grid grid-cols-7 gap-1 text-center text-[9px] font-black text-slate-400 uppercase mb-1">
                            @foreach(['L', 'M', 'X', 'J', 'V', 'S', 'D'] as $weekday)
                                <span>{{ $weekday }}</span>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-7 gap-1">
                            @for($i = 0; $i < $mes['leading']; $i++)
                                <span></span>
                            @endfor
                            @foreach($mes['dias'] as $dia)
                                <div class="relative h-9 w-full rounded-lg border {{ $dia['hoy'] ? 'border-black' : 'border-transparent' }} {{ $dia['fin_semana'] ? 'bg-slate-100' : 'bg-white' }} {{ $dia['feriado'] ? 'ring-1 ring-amber-400' : '' }} flex flex-col items-center justify-center"
                                     title="{{ $dia['fecha'] }}{{ $dia['horario'] ? ' · '.$dia['horario'] : ' · Sin horario' }}{{ $dia['permiso'] ? ' · Permiso: '.$dia['permiso'] : '' }}{{ $dia['feriado'] ? ' · Feriado: '.$dia['feriado'] : '' }}"
                                     aria-label="{{ $dia['fecha'] }}{{ $dia['horario'] ? ', '.$dia['horario'] : ', sin horario' }}{{ $dia['permiso'] ? ', permiso '.$dia['permiso'] : '' }}{{ $dia['feriado'] ? ', feriado '.$dia['feriado'] : '' }}">
                                    <span class="text-[10px] font-bold {{ $dia['fin_semana'] ? 'text-slate-400' : 'text-slate-700' }}">{{ $dia['dia'] }}</span>
                                    @if($dia['horario'])
                                        @php $color = collect($agenda['horarios'])->firstWhere('nombre', $dia['horario'])['color'] ?? 'bg-slate-400'; @endphp
                                        <span class="mt-0.5 h-1.5 w-1.5 rounded-full {{ $color }}"></span>
                                    @endif
                                    @if($dia['permiso'])
                                        <span class="absolute -top-1 -right-1 text-[8px] font-black bg-white border border-black text-black rounded-full w-3.5 h-3.5 flex items-center justify-center">P</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <p class="text-xs text-slate-400 font-semibold">Elige un empleado para ver su agenda de horarios, permisos y feriados.</p>
        @endif
    </div>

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
                    <button type="submit" formaction="{{ route('planning.schedules.preview') }}" class="w-full bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                        Ver impacto
                    </button>
                    <button type="submit" class="w-full bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                        Guardar sin revisar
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

    <!-- Programación de horarios en bloque -->
    <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
        <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
            <i data-lucide="layers" class="w-4 h-4 mr-2"></i>
            Programar horario en bloque
        </h3>
        <p class="text-[11px] text-slate-500 font-semibold mb-4">
            Asigna el mismo horario a todo un departamento o a una lista de personas. Sirve para cambiar el turno de un área completa.
        </p>

        <form method="POST" action="{{ route('planning.schedules.bulk') }}" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Departamento</label>
                    <select name="departamento" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                        <option value="">Todo el personal activo</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Horario</label>
                    <select name="horario" required class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                        @foreach($schedules as $schedule)
                            <option value="{{ $schedule->id }}">{{ $schedule->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Desde</label>
                    <input type="date" name="desde" required value="{{ now()->toDateString() }}" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-extrabold text-slate-700 mb-1">Hasta</label>
                    <input type="date" name="hasta" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2.5 focus:ring-black focus:border-black outline-none">
                </div>
            </div>

            <details class="bg-slate-50 border border-slate-200 rounded-xl p-3">
                <summary class="cursor-pointer text-[11px] font-extrabold text-slate-700 flex items-center">
                    <i data-lucide="users" class="w-3.5 h-3.5 mr-2"></i>
                    Elegir personas específicas (opcional)
                </summary>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1 mt-3 max-h-56 overflow-y-auto">
                    @foreach($employees as $employee)
                        <label class="flex items-center p-2 bg-white hover:bg-slate-100 rounded-lg cursor-pointer border border-slate-200">
                            <input type="checkbox" name="empleados[]" value="{{ $employee->id }}" class="w-4 h-4 text-black bg-white border-slate-300 rounded focus:ring-black">
                            <span class="ml-2 text-[11px] font-bold text-slate-900 truncate">{{ $employee->display_name }}</span>
                            <span class="ml-auto text-[9px] text-slate-400 font-mono">{{ $employee->department->name ?? '—' }}</span>
                        </label>
                    @endforeach
                </div>
            </details>

            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <p class="text-[10px] text-slate-400 font-semibold">Si marcas personas, se usan ellas y no el departamento. Máximo 200 por vez.</p>
                <button type="submit" class="bg-black hover:bg-slate-800 text-white font-extrabold text-xs px-4 py-2 rounded-xl transition-colors">
                    Programar en bloque
                </button>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">
        <!-- Historial de cambios -->
        <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
            <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
                <i data-lucide="history" class="w-4 h-4 mr-2"></i>
                Historial de cambios
            </h3>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[560px] text-left text-[11px]">
                    <thead class="bg-slate-100 text-slate-700 uppercase text-[9px] font-black tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="px-2 py-2">Fecha</th>
                            <th class="px-2 py-2">Usuario</th>
                            <th class="px-2 py-2">Cambio</th>
                            <th class="px-2 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse($historial as $cambio)
                            <tr class="hover:bg-slate-50 {{ $cambio->estaVigente() ? '' : 'opacity-60' }}">
                                <td class="px-2 py-2 font-mono text-slate-600">{{ $cambio->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="px-2 py-2 font-semibold text-slate-700">{{ $cambio->user?->name ?? '—' }}</td>
                                <td class="px-2 py-2 text-slate-600">
                                    {{ $cambio->descripcion }}
                                    @unless($cambio->estaVigente())
                                        <span class="block text-[9px] font-black uppercase text-slate-400">Deshecho</span>
                                    @endunless
                                </td>
                                <td class="px-2 py-2 text-right">
                                    @unless(auth()->user()->isReadOnlyAdmin())
                                        @if($cambio->estaVigente())
                                            <form method="POST" action="{{ route('planning.changes.undo', $cambio) }}" onsubmit="return confirm('¿Deshacer este cambio?')">
                                                @csrf
                                                <button type="submit" class="text-[9px] font-black uppercase tracking-wider text-slate-600 hover:text-black border border-slate-300 rounded-lg px-2 py-1">
                                                    Deshacer
                                                </button>
                                            </form>
                                        @endif
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-2 py-6 text-center text-slate-400 font-semibold">Todavía no hay cambios registrados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="text-[10px] text-slate-400 font-semibold mt-3">
                Deshacer un horario borra la asignación creada y restaura los rangos que se cerraron o eliminaron.
            </p>
        </div>

        <!-- Feriados -->
        <div class="bw-card p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
            <h3 class="text-xs font-black uppercase tracking-wider text-slate-900 flex items-center border-b border-slate-100 pb-3 mb-4">
                <i data-lucide="calendar-off" class="w-4 h-4 mr-2"></i>
                Calendario de feriados
            </h3>

            @unless(auth()->user()->isReadOnlyAdmin())
                <form method="POST" action="{{ route('holidays.store') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-2 mb-4">
                    @csrf
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-700 mb-1">Fecha</label>
                        <input type="date" name="date" required value="{{ old('date') }}" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2 focus:ring-black focus:border-black outline-none">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-700 mb-1">Nombre</label>
                        <input type="text" name="name" required maxlength="120" value="{{ old('name') }}" placeholder="Ej. Día de la Independencia" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2 focus:ring-black focus:border-black outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-700 mb-1">Sede (vacío = todas)</label>
                        <div class="flex gap-1">
                            <input type="text" name="sede" maxlength="64" value="{{ old('sede') }}" placeholder="Todas" class="w-full bg-slate-50 border border-slate-300 text-slate-900 text-xs font-semibold rounded-xl p-2 focus:ring-black focus:border-black outline-none">
                            <button type="submit" class="bg-black hover:bg-slate-800 text-white font-extrabold text-[10px] px-2.5 rounded-xl">+</button>
                        </div>
                    </div>
                </form>
            @endunless

            <div class="overflow-x-auto max-h-64 overflow-y-auto">
                <table class="w-full min-w-[420px] text-left text-[11px]">
                    <thead class="bg-slate-100 text-slate-700 uppercase text-[9px] font-black tracking-wider border-b border-slate-200">
                        <tr>
                            <th class="px-2 py-2">Fecha</th>
                            <th class="px-2 py-2">Feriado</th>
                            <th class="px-2 py-2">Sede</th>
                            <th class="px-2 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse($feriados as $feriado)
                            <tr class="hover:bg-slate-50">
                                <td class="px-2 py-2 font-mono text-slate-600">{{ $feriado->date?->toDateString() }}</td>
                                <td class="px-2 py-2 font-bold text-slate-900">{{ $feriado->name }}</td>
                                <td class="px-2 py-2 text-slate-500 font-semibold">{{ $feriado->sede ?? 'Todas' }}</td>
                                <td class="px-2 py-2 text-right">
                                    @unless(auth()->user()->isReadOnlyAdmin())
                                        <form method="POST" action="{{ route('holidays.destroy', $feriado) }}" onsubmit="return confirm('¿Eliminar este feriado?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[9px] font-black uppercase tracking-wider text-red-600 hover:text-red-700">Eliminar</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-2 py-6 text-center text-slate-400 font-semibold">No hay feriados cargados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="text-[10px] text-slate-400 font-semibold mt-3">
                Los feriados no cuentan como ausencia en los informes.
            </p>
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
