<?php

$moduleId = 7;
$requiredAction = 'crear';
require_once __DIR__ . '/../../app/src_guard.php';

// Validate CSRF token before processing mutation.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
}
if (
    !isset($_POST['id_usuario']) ||
    !isset($_POST['id_eps']) ||
    !isset($_POST['id_arl']) ||
    !isset($_POST['id_caja']) ||
    !isset($_POST['id_pension']) ||
    !isset($_POST['id_cesantia'])
) {
    header('Location: forma_afiliaciones_empleados.php?error=datos');
    exit();
}

require_once __DIR__ . '/../../app/helpers/InputSanitizer.php';

$id_usuario = InputSanitizer::boundedText($_POST['id_usuario'] ?? null, 20);
$id_eps = InputSanitizer::intValue($_POST['id_eps'] ?? null, 1);
$id_arl = InputSanitizer::intValue($_POST['id_arl'] ?? null, 1);
$id_caja = InputSanitizer::intValue($_POST['id_caja'] ?? null, 1);
$id_pension = InputSanitizer::intValue($_POST['id_pension'] ?? null, 1);
$id_cesantia = InputSanitizer::intValue($_POST['id_cesantia'] ?? null, 1);

if ($id_usuario === null || $id_eps === null || $id_arl === null || $id_caja === null || $id_pension === null || $id_cesantia === null) {
    header('Location: forma_afiliaciones_empleados.php?error=datos');
    exit();
}

require_once __DIR__ . '/../../app/conexion.php';

$sentencia = $conexion->prepare(<<<SQL
    SELECT 1
    FROM t_empleados e
    INNER JOIN t_usuarios u ON u.id_usuario = e.id_usuario
    WHERE e.id_usuario = ?
      AND e.fec_delete IS NULL
      AND u.fec_delete IS NULL
      AND NOT EXISTS (
          SELECT 1
          FROM t_afiliaciones_empleados ae
          WHERE ae.id_usuario = e.id_usuario
      )
    LIMIT 1
SQL
);
$sentencia->execute([$id_usuario]);
if ($sentencia->fetchColumn() === false) {
    header('Location: listar_afiliaciones_empleados.php?error=empleado_no_pendiente');
    exit();
}

$sentencia = $conexion->prepare('SELECT fun_insert_afiliaciones_empleados(?, ?, ?, ?, ?, ?);');
$sentencia->execute([
    $id_usuario,
    $id_eps,
    $id_arl,
    $id_caja,
    $id_pension,
    $id_cesantia
]);
$resultado = (string) $sentencia->fetchColumn();

if (stripos($resultado, 'funcion') !== false || stripos($resultado, 'correctamente') !== false) {
    header('Location: listar_afiliaciones_empleados.php?success=' . urlencode('Afiliación creada correctamente.'));
    exit();
}

header('Location: forma_afiliaciones_empleados.php?error=' . urlencode($resultado));
exit();