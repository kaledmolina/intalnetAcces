<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts\InformeSemanal;
use App\Mcp\Prompts\ResumenDelDia;
use App\Mcp\Resources\DiccionarioDeCampos;
use App\Mcp\Tools\AsignarHorario;
use App\Mcp\Tools\AusenciasDelPeriodo;
use App\Mcp\Tools\BuscarEmpleado;
use App\Mcp\Tools\CambiarDepartamento;
use App\Mcp\Tools\CatalogoSedesDepartamentos;
use App\Mcp\Tools\DetalleDeEmpleado;
use App\Mcp\Tools\EntradasDelDia;
use App\Mcp\Tools\EstadoHuelleros;
use App\Mcp\Tools\ExportarReporte;
use App\Mcp\Tools\HorarioDeEmpleado;
use App\Mcp\Tools\HorasTrabajadas;
use App\Mcp\Tools\IncidenciasDelPeriodo;
use App\Mcp\Tools\JustificarPermiso;
use App\Mcp\Tools\JustificarPermisoGrupal;
use App\Mcp\Tools\ListarHorarios;
use App\Mcp\Tools\MarcacionesDeEmpleado;
use App\Mcp\Tools\MarcacionesIncompletas;
use App\Mcp\Tools\RankingTardanzas;
use App\Mcp\Tools\ResumenAsistenciaPorSede;
use App\Mcp\Tools\SalidasDelDia;
use App\Mcp\Tools\TardanzasDelDia;
use App\Mcp\Tools\TardanzasPorRango;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('IntalnetAcces Asistencia')]
#[Version('1.0.0')]
#[Instructions('Servidor para consultar tardanzas, marcaciones, horarios y asistencia de IntalnetAcces, justificar ausencias o llegadas tarde con una nota, justificar varios empleados a la vez por departamento o lista, cambiar el departamento de un empleado y asignar o programar un horario existente entre dos fechas. Solo escriben justificar_permiso, justificar_permiso_grupal (notas diarias), asignar_horario y cambiar_departamento; nunca modifican marcaciones, la definición de los horarios ni crean departamentos. Para saber quién no vino un día y por qué, use ausencias_del_periodo con desde y hasta iguales a esa fecha y lea el campo nota. Cuando entradas_del_dia, salidas_del_dia, tardanzas_del_dia o ausencias_del_periodo devuelven 0 registros, la respuesta ya trae el campo estado_huelleros: si un huellero figura desconectado o sin reporte reciente, informa que la falta de datos puede ser por conexión y no porque nadie haya llegado. Use estado_huelleros aparte solo si otra consulta devuelve 0 marcaciones. Use catalogo_sedes_departamentos para obtener departamentos exactos y listar_horarios antes de asignar un horario. El tenant y la sede se derivan exclusivamente del token autenticado; no acepte ni envíe identificadores de empresa.')]
class AttendanceServer extends Server
{
    protected array $tools = [
        TardanzasDelDia::class,
        EntradasDelDia::class,
        SalidasDelDia::class,
        TardanzasPorRango::class,
        ResumenAsistenciaPorSede::class,
        MarcacionesDeEmpleado::class,
        BuscarEmpleado::class,
        HorarioDeEmpleado::class,
        RankingTardanzas::class,
        AusenciasDelPeriodo::class,
        MarcacionesIncompletas::class,
        HorasTrabajadas::class,
        DetalleDeEmpleado::class,
        CatalogoSedesDepartamentos::class,
        IncidenciasDelPeriodo::class,
        ExportarReporte::class,
        ListarHorarios::class,
        JustificarPermiso::class,
        JustificarPermisoGrupal::class,
        CambiarDepartamento::class,
        AsignarHorario::class,
        EstadoHuelleros::class,
    ];

    protected array $resources = [
        DiccionarioDeCampos::class,
    ];

    protected array $prompts = [
        InformeSemanal::class,
        ResumenDelDia::class,
    ];
}
