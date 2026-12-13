<?php
declare(strict_types=1);

$moduleId = 21;
require_once __DIR__ . '/../../app/src_guard.php';
require_once __DIR__ . '/../../app/conexion.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
    exit();
}

$idUsuario = trim((string) ($_GET['id_usuario'] ?? ''));
if ($idUsuario === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Debe seleccionar un usuario válido.']);
    exit();
}

try {
    $sentencia = $conexion->prepare("
        SELECT DISTINCT permisos.id_operacion
        FROM (
            SELECT ro.id_operacion
            FROM t_usuarios u
            INNER JOIN t_roles_operaciones ro
                ON ro.id_rol = u.id_rol
               AND ro.fec_delete IS NULL
            WHERE u.id_usuario = ?
              AND u.fec_delete IS NULL

            UNION

            SELECT uo.id_operacion
            FROM t_usuarios u
            INNER JOIN t_usuarios_operaciones uo
                ON uo.id_usuario = u.id_usuario
               AND uo.fec_delete IS NULL
            WHERE uo.id_usuario = ?
              AND u.fec_delete IS NULL
        ) AS permisos
        INNER JOIN t_operaciones o
            ON o.id_operacion = permisos.id_operacion
           AND o.fec_delete IS NULL
        INNER JOIN t_modulos m
            ON m.id_modulo = o.id_modulo
           AND m.fec_delete IS NULL
        ORDER BY permisos.id_operacion
    ");
    $sentencia->execute([$idUsuario, $idUsuario]);

    echo json_encode([
        'operation_ids' => array_map('intval', $sentencia->fetchAll(PDO::FETCH_COLUMN)),
    ]);
} catch (PDOException $e) {
    error_log('Error al consultar permisos efectivos del usuario: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'No fue posible consultar los permisos actuales del usuario.']);
}
