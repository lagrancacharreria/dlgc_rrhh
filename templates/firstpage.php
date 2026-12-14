<?php
require_once '../app/auth_guard.php';
require_once '../app/conexion.php';

require_module_access(1);

$rolPerfil = 'Sin cargo';
$idUsuarioSesion = $_SESSION['id_usuario'] ?? null;
$nombreSesion = $_SESSION['nombre_completo'] ?? 'Usuario';
$nombreSaludo = is_string($nombreSesion) ? trim($nombreSesion) : 'Usuario';
$nombreSaludo = $nombreSaludo !== ''
    ? mb_convert_case($nombreSaludo, MB_CASE_TITLE, 'UTF-8')
    : 'Usuario';

if (is_string($idUsuarioSesion) && trim($idUsuarioSesion) !== '') {
    $sentenciaRol = $conexion->prepare(
        "SELECT c.puesto
         FROM t_contratos_empleados c
         WHERE c.id_usuario = ?
           AND c.fec_delete IS NULL
         ORDER BY c.fecha_inicio_puesto DESC, c.id_contrato DESC
         LIMIT 1"
    );

    $sentenciaRol->execute([$idUsuarioSesion]);
    $puestoContrato = $sentenciaRol->fetchColumn();

    if ($puestoContrato !== false && trim((string) $puestoContrato) !== '') {
        $rolPerfil = (string) $puestoContrato;
    }
}

$saldoVacaciones = null;
if (is_string($idUsuarioSesion) && trim($idUsuarioSesion) !== '') {
    $sentenciaSaldo = $conexion->prepare('CALL proc_calcular_saldo_vacaciones(?)');
    $sentenciaSaldo->execute([$idUsuarioSesion]);
    $filaSaldo = $sentenciaSaldo->fetch(PDO::FETCH_ASSOC);
    $sentenciaSaldo->closeCursor();
    if ($filaSaldo !== false) {
        $saldoVacaciones = $filaSaldo;
    }
}

$diasIncapacidadAprobadosAnio = 0;
$solicitudesEnProceso = 0;
$ultimosTramites = [];

// Métricas y tabla de gestión: visibles solo según el acceso a módulos del usuario.
$verMetricaEmpleados = has_module_access(4);
$verMetricaAfiliaciones = has_module_access(7);
$verMetricaSst = has_module_access(26);

// Las métricas de aprobación y trámites de empresa requieren acceso a la bandeja
// de RRHH (módulo 27), único nivel de aprobación de permisos y vacaciones.
$verMetricaRrhh = has_module_access(27);
$mostrarPanelGestion = $verMetricaEmpleados || $verMetricaAfiliaciones || $verMetricaSst || $verMetricaRrhh;

// Tarjeta de trámites de empresa: RRHH (módulo 27) o afiliaciones (módulo 7).
$verTramitesEmpresa = $verMetricaRrhh || $verMetricaAfiliaciones;

$totalEmpleadosActivos = 0;
$empleadosSinAfiliacion = 0;
$casosSstAbiertos = 0;
$solicitudesPendientesRrhh = 0;
$solicitudesUltimosSieteDias = 0;
$ultimosTramitesAdmin = [];

function formatearFechaCorta(string $fecha): string {
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $ts = strtotime($fecha);
    if ($ts === false) {
        return htmlspecialchars($fecha);
    }
    return date('j', $ts) . ' ' . ucfirst($meses[(int) date('n', $ts) - 1]) . ', ' . date('Y', $ts);
}

function claseBadgeEstado(string $estado): string {
    return in_array($estado, ['APROBADO', 'Activo', 'Registrada'], true) ? 'status-approved' : 'status-pending';
}

function textoBadgeEstado(string $estado): string {
    return match ($estado) {
        'APROBADO' => 'Aprobada',
        'PENDIENTE' => 'Pendiente',
        'EN_REVISION' => 'En revisión',
        'RECHAZADO' => 'Rechazada',
        'CANCELADO' => 'Cancelada',
        default => $estado,
    };
}

function formatearDuracionTramite(array $tramite): string {
    if (!empty($tramite['es_por_horas'])) {
        $horas = (float) $tramite['duracion'];
        $entero = ($horas == (int) $horas);
        return number_format($horas, $entero ? 0 : 1, '.', ',') . ' hora' . ($horas == 1 ? '' : 's');
    }
    $dias = (int) $tramite['duracion'];
    return $dias . ' día' . ($dias === 1 ? '' : 's');
}

function formatearDiasMetrica(float $valor): string {
    if ($valor == (int) $valor) {
        return (string) (int) $valor;
    }
    return number_format($valor, 1, '.', ',');
}

if (is_string($idUsuarioSesion) && trim($idUsuarioSesion) !== '') {
    $stmtIncap = $conexion->prepare("SELECT COALESCE(SUM(
            CASE
                WHEN sp.es_por_horas THEN TIME_TO_SEC(TIMEDIFF(sp.hora_fin, sp.hora_inicio)) / 3600 / 8
                ELSE fun_dias_habiles_rango(sp.fecha_inicio, sp.fecha_fin)
            END
        ), 0) AS dias
        FROM t_solicitudes_permisos sp
        WHERE sp.id_empleado = ?
          AND sp.estado = 'APROBADO'
          AND sp.fec_delete IS NULL
          AND EXISTS (
              SELECT 1
              FROM t_solicitudes_permisos_motivos spm
              INNER JOIN t_tipos_permisos tp ON tp.id_tipo_permiso = spm.id_tipo_permiso
              WHERE spm.id_permiso = sp.id_permiso
                AND spm.fec_delete IS NULL
                AND (tp.nombre_tipo LIKE 'Incapacidad%' OR tp.nombre_tipo LIKE 'Consulta Médica')
          )
          AND YEAR(sp.fecha_inicio) = YEAR(CURRENT_DATE)");
    $stmtIncap->execute([$idUsuarioSesion]);
    $diasIncapacidadAprobadosAnio = (float) $stmtIncap->fetchColumn();

    $stmtProc = $conexion->prepare("SELECT COUNT(*)
        FROM t_solicitudes_permisos
        WHERE id_empleado = ?
          AND estado IN ('PENDIENTE', 'EN_REVISION')
          AND fec_delete IS NULL");
    $stmtProc->execute([$idUsuarioSesion]);
    $solicitudesEnProceso = (int) $stmtProc->fetchColumn();

    $stmtUlt = $conexion->prepare("SELECT sp.id_permiso, sp.fecha_inicio, sp.fecha_fin, sp.es_por_horas,
               sp.estado,
               CASE
                   WHEN sp.es_por_horas THEN ROUND(TIME_TO_SEC(TIMEDIFF(sp.hora_fin, sp.hora_inicio)) / 3600, 1)
                   ELSE fun_dias_habiles_rango(sp.fecha_inicio, sp.fecha_fin)
               END AS duracion,
               CASE
                   WHEN sp.metodo_descuento = 'VACACIONES' THEN 'Vacaciones'
                   ELSE GROUP_CONCAT(tp.nombre_tipo ORDER BY tp.nombre_tipo SEPARATOR ', ')
               END AS tipos
        FROM t_solicitudes_permisos sp
        LEFT JOIN t_solicitudes_permisos_motivos spm ON sp.id_permiso = spm.id_permiso
        LEFT JOIN t_tipos_permisos tp ON spm.id_tipo_permiso = tp.id_tipo_permiso
        WHERE sp.id_empleado = ?
          AND sp.fec_delete IS NULL
        GROUP BY sp.id_permiso
        ORDER BY sp.fec_insert DESC
        LIMIT 5");
    $stmtUlt->execute([$idUsuarioSesion]);
    $ultimosTramites = $stmtUlt->fetchAll(PDO::FETCH_ASSOC);
}

if ($verMetricaEmpleados) {
    $stmt = $conexion->query("SELECT COUNT(*) FROM t_empleados WHERE fec_delete IS NULL AND (fecha_egreso IS NULL OR fecha_egreso > CURRENT_DATE)");
    $totalEmpleadosActivos = (int) $stmt->fetchColumn();
}

if ($verMetricaAfiliaciones) {
    $stmt = $conexion->query("SELECT COUNT(*)
        FROM t_empleados e
        WHERE e.fec_delete IS NULL
          AND (e.fecha_egreso IS NULL OR e.fecha_egreso > CURRENT_DATE)
          AND NOT EXISTS (
              SELECT 1 FROM t_afiliaciones_empleados a
              WHERE a.id_usuario = e.id_usuario AND a.fec_delete IS NULL
          )");
    $empleadosSinAfiliacion = (int) $stmt->fetchColumn();
}

if ($verMetricaSst) {
    $stmtCasosSst = $conexion->query("SELECT COUNT(*)
        FROM t_sst_buzon_quejas
        WHERE fec_delete IS NULL
          AND estado IN ('RECIBIDA', 'EN_REVISION', 'AMPLIACION_SOLICITADA')");
    $casosSstAbiertos = (int) $stmtCasosSst->fetchColumn();
}

if ($verMetricaRrhh) {
    $stmtPendientesRrhh = $conexion->query("SELECT COUNT(*)
        FROM t_solicitudes_permisos sp
        INNER JOIN t_permisos_aprobaciones ar
                ON ar.id_permiso = sp.id_permiso
               AND ar.nivel_aprobacion = 'RRHH'
               AND ar.estado = 'PENDIENTE'
               AND ar.fec_delete IS NULL
        WHERE sp.fec_delete IS NULL");
    $solicitudesPendientesRrhh = (int) $stmtPendientesRrhh->fetchColumn();

    $stmt = $conexion->query("SELECT COUNT(*)
        FROM t_solicitudes_permisos
        WHERE fec_insert >= NOW() - INTERVAL 7 DAY
          AND fec_delete IS NULL");
    $solicitudesUltimosSieteDias = (int) $stmt->fetchColumn();
}

if ($verTramitesEmpresa) {
    $stmtUltAdmin = $conexion->query("WITH ultimos AS (
        SELECT
            'Permiso' AS tipo_tramite,
            CASE
                WHEN sp.metodo_descuento = 'VACACIONES' THEN 'Vacaciones'
                ELSE GROUP_CONCAT(DISTINCT tp.nombre_tipo ORDER BY tp.nombre_tipo SEPARATOR ', ')
            END AS detalle,
            DATE(sp.fec_insert) AS fecha_registro,
            sp.estado
        FROM t_solicitudes_permisos sp
        JOIN t_usuarios u ON sp.id_empleado = u.id_usuario
        LEFT JOIN t_solicitudes_permisos_motivos spm ON sp.id_permiso = spm.id_permiso
        LEFT JOIN t_tipos_permisos tp ON spm.id_tipo_permiso = tp.id_tipo_permiso
        WHERE sp.fec_delete IS NULL
        GROUP BY sp.id_permiso, sp.metodo_descuento, sp.fec_insert, sp.estado

        UNION ALL

        SELECT
            'Afiliación' AS tipo_tramite,
            CONCAT('EPS: ', e.nombre_eps, ' | ARL: ', a.nombre_arl) AS detalle,
            DATE(ae.fec_insert) AS fecha_registro,
            'Activo' AS estado
        FROM t_afiliaciones_empleados ae
        JOIN t_usuarios u ON ae.id_usuario = u.id_usuario
        JOIN t_eps e ON ae.id_eps = e.id_eps
        JOIN t_arl a ON ae.id_arl = a.id_arl
        WHERE ae.fec_delete IS NULL
    )
    SELECT tipo_tramite, detalle, fecha_registro, estado
    FROM ultimos
    ORDER BY fecha_registro DESC
    LIMIT 5");
    $ultimosTramitesAdmin = $stmtUltAdmin ? $stmtUltAdmin->fetchAll(PDO::FETCH_ASSOC) : [];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Empleado | DLGC</title>
    <link rel="stylesheet" href="/assets/css/firstpage.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/firstpage.css'); ?>">
    <link rel="stylesheet" href="/assets/css/liquid-glass.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/liquid-glass.css'); ?>">
    <script src="/assets/js/liquid-glass.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/liquid-glass.js'); ?>" defer></script>
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.ico">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.ico">
</head>
<body class="dashboard-home liquid-glass-page">
    <div class="dashboard-container">
        
        <aside class="sidebar" id="sidebar" aria-label="Menú principal">
            <div class="sidebar-top">
                <a href="/templates/firstpage.php" class="logo" aria-label="Inicio">
                    <img src="/assets/img/logo1.png" alt="Distribuciones La Gran Cacharrería">
                </a>
                <button id="close-sidebar" class="icon-btn mobile-only" aria-label="Cerrar menú">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>

            <?php
            // El sidebar único aplica la visibilidad de módulos según los permisos RBAC.
            $activeItem = 'inicio';
            include __DIR__ . '/partials/sidebar_nav.php';
            ?>
            <a href="/templates/ficha_tecnica.php" class="sidebar-profile" aria-label="Ver mi perfil">
                <div class="profile-avatar" aria-hidden="true">
    <?php if (!empty($_SESSION['foto_perfil'])): ?>
        <img src="<?php echo htmlspecialchars($_SESSION['foto_perfil']); ?>" 
             alt="Foto de perfil" 
             style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
    <?php else: ?>
        <!-- Tu SVG original como respaldo -->
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
            <circle cx="12" cy="7" r="4"></circle>
        </svg>
    <?php endif; ?>
</div>
                <div class="profile-info">
                    <span class="profile-name"><?php echo htmlspecialchars($_SESSION['nombre_completo'] ?? 'Usuario'); ?></span>
                    <span class="profile-role"><?php include __DIR__ . '/partials/profile_role.php'; ?></span>
                </div>
            </a>
        </aside>

        <main class="main-content">
            
            <header class="top-bar">
                <div class="top-bar-left">
                    <button id="open-sidebar" class="icon-btn mobile-only" aria-label="Abrir menú de navegación">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                    </button>
                    <h1>Dashboard</h1>
                </div>
                
                <div class="top-bar-right">
                        <a href="../app/logout.php" class="icon-btn" aria-label="Cerrar sesión">                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    </a>
                    <button id="theme-toggle" class="icon-btn" aria-label="Cambiar modo oscuro/claro">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                    </button>
                </div>
            </header>

            <div class="dashboard-body fade-in-up">
                
                <section class="welcome-card" aria-labelledby="welcome-title">
                    <div class="welcome-text">
                        <p class="welcome-eyebrow"><span aria-hidden="true"></span> PORTAL DE TALENTO HUMANO</p>
                        <h2 id="welcome-title">Hola, <span><?php echo htmlspecialchars($nombreSaludo, ENT_QUOTES, 'UTF-8'); ?></span></h2>
                        <p class="welcome-description">Tus gestiones de RR. HH. y la información de tu equipo, en un solo lugar.</p>
                        <a class="welcome-action" href="#personal-metrics-title">
                            Explorar mis indicadores
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M5 12h14"></path>
                                <path d="m13 6 6 6-6 6"></path>
                            </svg>
                        </a>
                    </div>
                    <div class="welcome-visual" aria-hidden="true">
                        <span class="welcome-orbit"></span>
                        <div class="welcome-icon">
                            <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="18" cy="16" r="6"></circle>
                                <path d="M6.5 38v-3a11.5 11.5 0 0 1 23 0v3"></path>
                                <path d="M32 13a5.5 5.5 0 0 1 0 10.5"></path>
                                <path d="M35 29a9 9 0 0 1 6.5 8.6V38H34"></path>
                            </svg>
                        </div>
                        <span class="welcome-tag">DLGC <span aria-hidden="true">·</span> RR. HH.</span>
                    </div>
                </section>

                <section class="metrics-section" aria-labelledby="personal-metrics-title">
                    <h2 class="metrics-section-title" id="personal-metrics-title">Mis indicadores</h2>
                    <div class="metrics-grid">
                        <div class="metric-card">
                            <span class="metric-title">Vacaciones disponibles</span>
                            <?php if ($saldoVacaciones === null || (int) $saldoVacaciones['anios_servicio'] < 1): ?>
                            <span class="metric-value">0 <small>Días</small></span>
                            <small class="metric-hint">Aún no cumples tu primer año de servicio.</small>
                            <?php else: ?>
                            <span class="metric-value"><?php echo (int) $saldoVacaciones['saldo_disponible']; ?> <small>Días</small></span>
                            <?php if ($saldoVacaciones['alerta_vencimiento_proximo']): ?>
                            <small class="metric-hint metric-hint--warning">⚠ Se pierden en <?php echo (int) $saldoVacaciones['dias_para_vencer']; ?> día(s) (<?php echo htmlspecialchars($saldoVacaciones['periodo_fin']); ?>)</small>
                            <?php else: ?>
                            <small class="metric-hint">Ciclo vigente hasta <?php echo htmlspecialchars($saldoVacaciones['periodo_fin']); ?></small>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <a class="metric-card metric-card--link" href="/templates/solicitud_permiso.php">
                            <span class="metric-title">Mis solicitudes en curso</span>
                            <span class="metric-value"><?php echo (int) $solicitudesEnProceso; ?> <small>En curso</small></span>
                            <small class="metric-hint">Pendientes o en revisión</small>
                        </a>
                        <div class="metric-card">
                            <span class="metric-title">Días de incapacidad aprobados</span>
                            <span class="metric-value"><?php echo formatearDiasMetrica($diasIncapacidadAprobadosAnio); ?> <small>Días</small></span>
                            <small class="metric-hint">Este año</small>
                        </div>
                    </div>
                </section>

                <?php if ($mostrarPanelGestion): ?>
                <section class="metrics-section" aria-labelledby="management-metrics-title">
                    <h2 class="metrics-section-title" id="management-metrics-title">Indicadores de gestión</h2>
                    <div class="metrics-grid">
                        <?php if ($verMetricaRrhh): ?>
                        <a class="metric-card metric-card--link" href="/templates/bandeja_permisos.php">
                            <span class="metric-title">Pendientes en Bandeja RRHH</span>
                            <span class="metric-value"><?php echo (int) $solicitudesPendientesRrhh; ?> <small>Por atender</small></span>
                        </a>
                        <?php endif; ?>
                        <?php if ($verMetricaSst): ?>
                        <a class="metric-card metric-card--link" href="/src/sst/listar_quejas.php">
                            <span class="metric-title">Casos SST abiertos</span>
                            <span class="metric-value"><?php echo (int) $casosSstAbiertos; ?> <small>En gestión</small></span>
                        </a>
                        <?php endif; ?>
                        <?php if ($verMetricaAfiliaciones): ?>
                        <a class="metric-card metric-card--link" href="/src/afiliaciones_empleados/listar_afiliaciones_empleados.php">
                            <span class="metric-title">Empleados sin afiliación registrada</span>
                            <span class="metric-value"><?php echo (int) $empleadosSinAfiliacion; ?> <small>Activos</small></span>
                        </a>
                        <?php endif; ?>
                        <?php if ($verMetricaEmpleados): ?>
                        <a class="metric-card metric-card--link" href="/src/empleados/listar_empleados.php">
                            <span class="metric-title">Empleados activos</span>
                            <span class="metric-value"><?php echo (int) $totalEmpleadosActivos; ?> <small>En la empresa</small></span>
                        </a>
                        <?php endif; ?>
                        <?php if ($verMetricaRrhh): ?>
                        <div class="metric-card">
                            <span class="metric-title">Solicitudes radicadas</span>
                            <span class="metric-value"><?php echo (int) $solicitudesUltimosSieteDias; ?> <small>Últimos 7 días</small></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </section>
                <?php endif; ?>

                <div class="content-split-grid content-split-grid--stacked">

                    <section class="data-card carousel-card" aria-labelledby="carousel-title">
                        <div class="carousel-header">
                            <h3 id="carousel-title" class="card-title">Últimos Trámites e Incapacidades (TÚ)</h3>
                            <?php if ($verTramitesEmpresa): ?>
                            <div class="carousel-controls">
                                <button type="button" class="carousel-nav-btn" data-carousel-prev aria-label="Tarjeta anterior">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                </button>
                                <div class="carousel-dots" role="tablist" aria-label="Seleccionar tarjeta">
                                    <button type="button" class="carousel-dot active" data-carousel-dot="0" role="tab" aria-selected="true" aria-label="Mis trámites"></button>
                                    <button type="button" class="carousel-dot" data-carousel-dot="1" role="tab" aria-selected="false" aria-label="Trámites de la empresa"></button>
                                </div>
                                <button type="button" class="carousel-nav-btn" data-carousel-next aria-label="Tarjeta siguiente">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="carousel-viewport">
                            <div class="carousel-track" id="tramites-carousel-track">
                                <div class="carousel-slide" data-slide-title="Últimos Trámites e Incapacidades (TÚ)">
                                    <div class="table-responsive">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Tipo de Solicitud</th>
                                                    <th>Fecha de Inicio</th>
                                                    <th>Duración</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($ultimosTramites)): ?>
                                                <tr>
                                                    <td colspan="4" class="text-center">No hay trámites recientes</td>
                                                </tr>
                                                <?php else: ?>
                                                <?php foreach ($ultimosTramites as $tramite): ?>
                                                <tr>
                                                    <td><?php
                                                        $tipoTramite = trim($tramite['tipos'] ?? '');
                                                        echo htmlspecialchars($tipoTramite !== '' ? $tipoTramite : 'Solicitud de permiso');
                                                    ?></td>
                                                    <td><?php echo formatearFechaCorta($tramite['fecha_inicio']); ?></td>
                                                    <td><?php echo formatearDuracionTramite($tramite); ?></td>
                                                    <td><span class="badge <?php echo claseBadgeEstado($tramite['estado']); ?>"><?php echo textoBadgeEstado($tramite['estado']); ?></span></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <?php if ($verTramitesEmpresa): ?>
                                <div class="carousel-slide" data-slide-title="Últimos Trámites y Afiliaciones de la Empresa">
                                    <div class="table-responsive">
                                        <table>
                                            <thead>
                                                <tr>
                                                    <th>Tipo de Trámite</th>
                                                    <th>Entidad / Detalle</th>
                                                    <th>Fecha Registro</th>
                                                    <th>Estado</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($ultimosTramitesAdmin)): ?>
                                                <tr>
                                                    <td colspan="4" class="text-center">No hay trámites recientes</td>
                                                </tr>
                                                <?php else: ?>
                                                <?php foreach ($ultimosTramitesAdmin as $tramite): ?>
                                                <tr>
                                                    <td>
                                                        <?php if ($tramite['tipo_tramite'] === 'Afiliación'): ?>
                                                        Afiliación de Empleado
                                                        <?php else: ?>
                                                        Solicitud de Permiso
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($tramite['detalle'] ?? ''); ?></td>
                                                    <td><?php echo formatearFechaCorta($tramite['fecha_registro']); ?></td>
                                                    <td><span class="badge <?php echo claseBadgeEstado($tramite['estado']); ?>"><?php echo textoBadgeEstado($tramite['estado']); ?></span></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>

                </div>

            </div>
        </main>
    </div>

    <script src="/assets/js/theme.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/theme.js'); ?>"></script>
    <script src="/assets/js/firstpage.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/firstpage.js'); ?>"></script>
</body>
</html>