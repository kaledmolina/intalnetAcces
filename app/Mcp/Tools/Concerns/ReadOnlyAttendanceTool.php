<?php

namespace App\Mcp\Tools\Concerns;

/**
 * Herramienta de consulta: no modifica datos. La comprobación del token y el
 * formato de respuesta viven en AttendanceTool.
 */
abstract class ReadOnlyAttendanceTool extends AttendanceTool {}
