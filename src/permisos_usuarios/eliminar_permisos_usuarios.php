<?php

$moduleId = 21;
$requiredAction = 'eliminar';
require_once __DIR__ . '/../../app/src_guard.php';

// Validate CSRF token before processing mutation.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
}

$id_usuario = trim((string) ($_POST['id_usuario'] ?? ''));
$id_operacion = (int) ($_POST['id_operacion'] ?? 0);
$id_modulo = (int) ($_POST['id_modulo'] ?? 0);
$eliminarCategoria = isset($_POST['eliminar_categoria']) && (string) $_POST['eliminar_categoria'] === '1';

$redirigirListado = static function (string $clave, string $valor) use ($id_usuario, $id_modulo): void {
    $parametros = [$clave => $valor];
    if ($id_usuario !== '') {
        $parametros['abrir_usuario'] = $id_usuario;
    }
    if ($id_modulo > 0) {
        $parametros['abrir_modulo'] = $id_modulo;
    }

    header('Location: listar_permisos_usuarios.php?' . http_build_query($parametros));
    exit();
};

if (!isset($_POST['id_usuario']) || (!$eliminarCategoria && !isset($_POST['id_operacion']))) {
    $redirigirListado('error', 'datos');
}

if ($id_usuario === '' || ($eliminarCategoria ? $id_modulo <= 0 : $id_operacion <= 0)) {
    $redirigirListado('error', 'ids');
}

require_once __DIR__ . '/../../app/conexion.php';

if ($eliminarCategoria) {
    $consultaOperaciones = $conexion->prepare('
        SELECT uo.id_operacion
        FROM t_usuarios_operaciones uo
        INNER JOIN t_usuarios u ON u.id_usuario = uo.id_usuario AND u.fec_delete IS NULL
        INNER JOIN t_operaciones o ON o.id_operacion = uo.id_operacion AND o.fec_delete IS NULL
        INNER JOIN t_modulos m ON m.id_modulo = o.id_modulo AND m.fec_delete IS NULL
        WHERE uo.id_usuario = ? AND m.id_modulo = ?
        ORDER BY o.id_operacion
    ');
    $consultaOperaciones->execute([$id_usuario, $id_modulo]);
    $operaciones = $consultaOperaciones->fetchAll(PDO::FETCH_COLUMN);

    if ($operaciones === []) {
        $redirigirListado('error', 'delete');
    }

    try {
        $conexion->beginTransaction();
        $eliminarPermiso = $conexion->prepare('SELECT fun_delete_permisos_usuarios(?, ?);');

        foreach ($operaciones as $idOperacion) {
            $eliminarPermiso->execute([$id_usuario, (int) $idOperacion]);
            $resultado = $eliminarPermiso->fetchColumn();
            $ok = $resultado === true || $resultado === 1 || $resultado === '1' || $resultado === 't' || $resultado === 'true';

            if (!$ok) {
                $conexion->rollBack();
                $redirigirListado('error', 'delete');
            }
        }

        $conexion->commit();
    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        error_log('Error al eliminar permisos de usuario por categoría: ' . $e->getMessage());
        $redirigirListado('error', 'delete');
    }

    $redirigirListado('success', 'Se eliminaron todos los permisos de la categoría correctamente.');
}

$sentencia = $conexion->prepare('SELECT fun_delete_permisos_usuarios(?, ?);');
$sentencia->execute([$id_usuario, $id_operacion]);
$resultado = $sentencia->fetchColumn();
$ok = $resultado === true || $resultado === 1 || $resultado === '1' || $resultado === 't' || $resultado === 'true';

if ($ok) {
    $redirigirListado('success', 'Permiso de usuario eliminado correctamente.');
}

$redirigirListado('error', 'delete');
