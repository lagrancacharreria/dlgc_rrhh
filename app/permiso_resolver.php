<?php
declare(strict_types=1);

/**
 * Endpoint para aprobar/rechazar una solicitud de permiso. El flujo es de un solo nivel:
 * RRHH (módulo 27) es el único que resuelve la solicitud.
 */

require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth_guard.php';
require_once __DIR__ . '/helpers/Mailer.php';
require_once __DIR__ . '/helpers/PortalEmailTemplate.php';

header('Content-Type: application/json; charset=utf-8');

function responderJson(bool $success, string $message, int $httpCode = 200, array $extra = []): void
{
    http_response_code($httpCode);
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderJson(false, 'Método no permitido.', 405);
}

if (!csrf_validate(false)) {
    responderJson(false, 'Token de seguridad inválido o ausente. Recarga la página e inténtalo de nuevo.', 403);
}

$idActor = $_SESSION['id_usuario'] ?? null;
if (!is_string($idActor) || trim($idActor) === '') {
    responderJson(false, 'Sesión inválida.', 401);
}

$idPermiso   = (int) ($_POST['id_permiso'] ?? 0);
$accion      = strtoupper(trim($_POST['accion'] ?? ''));
$observacion = trim($_POST['observacion'] ?? '') ?: null;
$metodoDescuento = strtoupper(trim($_POST['metodo_descuento'] ?? '')) ?: null;

if ($idPermiso <= 0) {
    responderJson(false, 'El ID de la solicitud no es válido.', 400);
}
if (!in_array($accion, ['APROBADO', 'RECHAZADO'], true)) {
    responderJson(false, 'La acción debe ser APROBADO o RECHAZADO.', 400);
}
if ($accion === 'APROBADO' && !in_array($metodoDescuento, ['DINERO', 'VACACIONES', 'NO'], true)) {
    responderJson(false, 'Debes indicar si el permiso es remunerado (Sí, Vacaciones o No) antes de aprobar.', 400);
}

if (!has_module_permission(27, 'actualizar')) {
    responderJson(false, 'No tienes permiso para resolver solicitudes como RRHH.', 403);
}

try {
    $sentencia = $conexion->prepare(
        'CALL proc_resolver_permisos_aprobaciones(?, ?, ?, ?, ?, ?)'
    );
    $sentencia->execute([
        $idPermiso,
        'RRHH',
        $idActor,
        $accion,
        $observacion,
        $metodoDescuento,
    ]);
    $resultado = $sentencia->fetch(PDO::FETCH_ASSOC);
    $sentencia->closeCursor();

    if ($resultado === false || !filter_var($resultado['exito'], FILTER_VALIDATE_BOOLEAN)) {
        responderJson(false, $resultado['mensaje'] ?? 'No se pudo resolver la aprobación.', 400);
    }

    notificarResolucionSolicitud($conexion, $idPermiso, $accion, $resultado['nuevo_estado_solicitud']);

    responderJson(true, $resultado['mensaje'], 200, ['nuevo_estado_solicitud' => $resultado['nuevo_estado_solicitud']]);

} catch (PDOException $e) {
    error_log('Error al resolver aprobación de permiso: ' . $e->getMessage());
    responderJson(false, 'Error del servidor al procesar la aprobación.', 500);
}

/**
 * Notifica al empleado dueño de la solicitud cuando RRHH resuelve su solicitud.
 */
function notificarResolucionSolicitud(PDO $conexion, int $idPermiso, string $accion, ?string $nuevoEstado): void
{
    if (!in_array($nuevoEstado, ['APROBADO', 'RECHAZADO'], true)) {
        return;
    }

    try {
        $sentencia = $conexion->prepare(
            "SELECT u.correo, u.primer_nombre, u.segundo_nombre, u.primer_apellido, u.segundo_apellido,
                    sp.es_por_horas, sp.fecha_inicio, sp.fecha_fin, sp.hora_inicio, sp.hora_fin,
                    sp.metodo_descuento, ar.observacion, ar.fec_resolucion,
                    (SELECT GROUP_CONCAT(tp.nombre_tipo ORDER BY tp.nombre_tipo SEPARATOR ', ')
                       FROM t_solicitudes_permisos_motivos spm
                       INNER JOIN t_tipos_permisos tp ON tp.id_tipo_permiso = spm.id_tipo_permiso
                      WHERE spm.id_permiso = sp.id_permiso AND spm.fec_delete IS NULL) AS motivos,
                    (SELECT GROUP_CONCAT(NULLIF(TRIM(spmd.detalle_motivo), '') SEPARATOR ' ')
                       FROM t_solicitudes_permisos_motivos spmd
                      WHERE spmd.id_permiso = sp.id_permiso AND spmd.fec_delete IS NULL) AS detalle_motivo
             FROM t_solicitudes_permisos sp
             INNER JOIN t_usuarios u ON u.id_usuario = sp.id_empleado
             LEFT JOIN t_permisos_aprobaciones ar
                    ON ar.id_permiso = sp.id_permiso
                   AND ar.nivel_aprobacion = 'RRHH'
                   AND ar.fec_delete IS NULL
             WHERE sp.id_permiso = ?"
        );
        $sentencia->execute([$idPermiso]);
        $empleado = $sentencia->fetch(PDO::FETCH_ASSOC);

        if ($empleado === false || empty($empleado['correo'])) {
            return;
        }

        $nombreEmpleado = trim(implode(' ', array_filter([
            $empleado['primer_nombre'] ?? '',
            $empleado['segundo_nombre'] ?? '',
            $empleado['primer_apellido'] ?? '',
            $empleado['segundo_apellido'] ?? '',
        ], static fn ($parte): bool => trim((string) $parte) !== '')));
        if ($nombreEmpleado === '') {
            $nombreEmpleado = 'colaborador(a)';
        }

        $estadoTexto = $nuevoEstado === 'APROBADO' ? 'aprobada' : 'rechazada';
        $esVacaciones = ($empleado['metodo_descuento'] ?? null) === 'VACACIONES';
        $tipoSolicitud = $esVacaciones
            ? 'Vacaciones'
            : (trim((string) ($empleado['motivos'] ?? '')) ?: 'Permiso');
        $tipoSolicitudTexto = $esVacaciones ? 'vacaciones' : 'permiso';
        $fechaInicio = (new DateTimeImmutable((string) $empleado['fecha_inicio']))->format('d/m/Y');
        $fechaFin = (new DateTimeImmutable((string) $empleado['fecha_fin']))->format('d/m/Y');
        $esPorHoras = !empty($empleado['es_por_horas']);
        $periodo = $fechaInicio === $fechaFin ? $fechaInicio : "{$fechaInicio} al {$fechaFin}";

        $detalles = [
            'Número de solicitud' => '#' . $idPermiso,
            'Tipo de solicitud' => $tipoSolicitud,
            'Periodo solicitado' => $periodo,
        ];
        if ($esPorHoras) {
            $detalles['Horario'] = substr((string) $empleado['hora_inicio'], 0, 5)
                . ' a ' . substr((string) $empleado['hora_fin'], 0, 5);
        }
        $detalleMotivo = trim((string) ($empleado['detalle_motivo'] ?? ''));
        if ($detalleMotivo !== '') {
            $detalles['Detalle'] = $detalleMotivo;
        }
        if ($nuevoEstado === 'APROBADO') {
            $metodosDescuento = [
                'DINERO' => 'Remunerado (se paga normal)',
                'VACACIONES' => 'Con cargo a vacaciones (remunerado)',
                'N/A' => 'No remunerado (se descuenta del sueldo)',
            ];
            $metodoDescuento = (string) ($empleado['metodo_descuento'] ?? '');
            if (isset($metodosDescuento[$metodoDescuento])) {
                $detalles['Reconocimiento'] = $metodosDescuento[$metodoDescuento];
            }
        }
        $observacion = trim((string) ($empleado['observacion'] ?? ''));
        if ($observacion !== '') {
            $detalles['Observación de RRHH'] = $observacion;
        } elseif ($nuevoEstado === 'RECHAZADO') {
            $detalles['Observación de RRHH'] = 'No se agregó una observación adicional.';
        }
        if (!empty($empleado['fec_resolucion'])) {
            $detalles['Fecha de respuesta'] = (new DateTimeImmutable((string) $empleado['fec_resolucion']))->format('d/m/Y H:i');
        }

        $subject = "Tu solicitud de {$tipoSolicitudTexto} #{$idPermiso} fue {$estadoTexto}";
        $introduccion = "Tu solicitud de {$tipoSolicitudTexto} fue {$estadoTexto} por el equipo de RRHH.";
        $baseUrl = getenv('APP_URL');
        if ($baseUrl === false || trim($baseUrl) === '') {
            $baseUrl = 'https://lagrancacharreria.tech';
        }
        $url = rtrim(trim($baseUrl), '/') . '/templates/solicitud_permiso.php';
        $body = PortalEmailTemplate::renderHtml(
            'Resolución de solicitud de permiso',
            $nombreEmpleado,
            $introduccion,
            $detalles,
            $url,
            'Ir a mis solicitudes'
        );
        $altBody = PortalEmailTemplate::renderText($nombreEmpleado, $introduccion, $detalles, $url);

        (new Mailer())->send($empleado['correo'], $nombreEmpleado, $subject, $body, $altBody);
    } catch (Throwable $e) {
        error_log('notificarResolucionSolicitud: no se pudo enviar la notificación: ' . $e->getMessage());
    }
}
