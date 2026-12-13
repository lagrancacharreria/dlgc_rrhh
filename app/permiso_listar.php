<?php
declare(strict_types=1);

/**
 * Endpoint de listado de solicitudes de permiso, según la bandeja solicitada (?vista=mias|rrhh).
 * - mias: solo las solicitudes del usuario en sesión.
 * - rrhh: TODAS las solicitudes del sistema (requiere permiso VER del módulo 27).
 * Para rrhh, por defecto solo se listan las solicitudes PENDIENTES de ese nivel (la bandeja
 * se vacía al resolver); con ?historial=1 se lista el historial completo ya resuelto por ese nivel.
 */

require_once __DIR__ . '/session_bootstrap.php';
require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/auth_guard.php';

header('Content-Type: application/json; charset=utf-8');

function responderJson(bool $success, string $message, int $httpCode = 200, array $extra = []): void
{
    http_response_code($httpCode);
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

$idUsuario = $_SESSION['id_usuario'] ?? null;
if (!is_string($idUsuario) || trim($idUsuario) === '') {
    responderJson(false, 'Sesión inválida.', 401);
}

$vista = strtolower(trim($_GET['vista'] ?? 'mias'));
$historial = filter_var($_GET['historial'] ?? false, FILTER_VALIDATE_BOOLEAN);

$filtroSql = '';
$parametros = [];
$ordenSql = 'sp.fec_insert DESC';

switch ($vista) {
    case 'mias':
        if (!has_module_permission(3, 'crear') && !has_module_access(3)) {
            responderJson(false, 'No tienes acceso al módulo de Solicitudes y Permisos.', 403);
        }
        $filtroSql = 'sp.id_empleado = ?';
        $parametros[] = $idUsuario;
        break;

    case 'rrhh':
        if (!has_module_access(27)) {
            responderJson(false, 'No tienes permiso para ver la bandeja de RRHH.', 403);
        }
        $filtroSql = "ar.estado " . ($historial ? "<> 'PENDIENTE'" : "= 'PENDIENTE'");
        if ($historial) {
            $ordenSql = 'ar.fec_resolucion DESC';
        }
        break;

    default:
        responderJson(false, 'Vista no válida.', 400);
}


try {
    $sentencia = $conexion->prepare(
        "SELECT
            sp.id_permiso, sp.id_empleado, sp.id_jefe_responsable, sp.es_por_horas,
            sp.fecha_inicio, sp.fecha_fin, sp.hora_inicio, sp.hora_fin, sp.estado,
            sp.metodo_descuento, sp.fec_insert,
            ue.primer_nombre AS empleado_nombre, ue.segundo_nombre AS empleado_segundo_nombre,
            ue.primer_apellido AS empleado_apellido, ue.segundo_apellido AS empleado_segundo_apellido,
            uj.primer_nombre AS jefe_nombre, uj.primer_apellido AS jefe_apellido,
            ar.estado AS estado_rrhh, ar.observacion AS observacion_rrhh, ar.fec_resolucion AS fec_resolucion_rrhh,
            uar.primer_nombre AS aprobador_rrhh_nombre, uar.primer_apellido AS aprobador_rrhh_apellido,
            (SELECT COUNT(*) FROM t_permisos_evidencias e WHERE e.id_permiso = sp.id_permiso AND e.fec_delete IS NULL) AS total_evidencias,
            (SELECT GROUP_CONCAT(tp.nombre_tipo ORDER BY tp.nombre_tipo SEPARATOR ', ')
               FROM t_solicitudes_permisos_motivos spm
               INNER JOIN t_tipos_permisos tp ON tp.id_tipo_permiso = spm.id_tipo_permiso
              WHERE spm.id_permiso = sp.id_permiso AND spm.fec_delete IS NULL) AS motivos,
            (SELECT GROUP_CONCAT(NULLIF(TRIM(spmd.detalle_motivo), '') SEPARATOR ' ')
               FROM t_solicitudes_permisos_motivos spmd
              WHERE spmd.id_permiso = sp.id_permiso AND spmd.fec_delete IS NULL) AS detalle_motivo
         FROM t_solicitudes_permisos sp
         INNER JOIN t_usuarios ue ON ue.id_usuario = sp.id_empleado
         LEFT JOIN t_usuarios uj ON uj.id_usuario = sp.id_jefe_responsable
         LEFT JOIN t_permisos_aprobaciones ar ON ar.id_permiso = sp.id_permiso AND ar.nivel_aprobacion = 'RRHH' AND ar.fec_delete IS NULL
         LEFT JOIN t_usuarios uar ON uar.id_usuario = ar.id_aprobador
         WHERE sp.fec_delete IS NULL
           AND {$filtroSql}
         ORDER BY {$ordenSql}"
    );
    $sentencia->execute($parametros);
    $solicitudes = $sentencia->fetchAll(PDO::FETCH_ASSOC);

    // Adjuntar la lista de evidencias de cada solicitud (para verlas/descargarlas).
    if (!empty($solicitudes)) {
        $ids = array_map(static fn (array $s): int => (int) $s['id_permiso'], $solicitudes);
        $placeholdersEv = implode(',', array_fill(0, count($ids), '?'));
        $sentenciaEv = $conexion->prepare(
            "SELECT id_evidencia, id_permiso, nombre_original, mime_type, tamano_bytes
               FROM t_permisos_evidencias
              WHERE id_permiso IN ({$placeholdersEv}) AND fec_delete IS NULL
              ORDER BY fec_insert, id_evidencia"
        );
        $sentenciaEv->execute($ids);

        $evidenciasPorPermiso = [];
        foreach ($sentenciaEv->fetchAll(PDO::FETCH_ASSOC) as $ev) {
            $ev['url'] = '/app/evidencia_archivo.php?id_evidencia=' . (int) $ev['id_evidencia'];
            $evidenciasPorPermiso[(int) $ev['id_permiso']][] = $ev;
        }

        foreach ($solicitudes as &$sol) {
            $sol['evidencias'] = $evidenciasPorPermiso[(int) $sol['id_permiso']] ?? [];
        }
        unset($sol);
    }

    responderJson(true, 'Listado obtenido correctamente.', 200, ['solicitudes' => $solicitudes]);

} catch (PDOException $e) {
    error_log('Error al listar solicitudes de permiso: ' . $e->getMessage());
    responderJson(false, 'Error del servidor al consultar las solicitudes.', 500);
}
