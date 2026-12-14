<?php
declare(strict_types=1);

require_once '../app/auth_guard.php';
require_once '../app/conexion.php';
require_once '../app/helpers/TurnstileHelper.php';
require_module_access(3);

$turnstileSiteKey = TurnstileHelper::siteKey();

$puedeCrear = has_module_permission(3, 'crear');

$tiposPermiso = [];
$puedeVacaciones = false;
$saldoVacaciones = 0.0;

if ($conexion) {
    // El catálogo de motivos es exclusivo de los permisos; las vacaciones son una
    // solicitud aparte (radio propio) y no deben aparecer como "motivo".
    $sentenciaTipos = $conexion->query(
        'SELECT id_tipo_permiso, nombre_tipo, requiere_evidencia
         FROM t_tipos_permisos
         WHERE fec_delete IS NULL
           AND LOWER(TRIM(nombre_tipo)) <> \'vacaciones\'
         ORDER BY nombre_tipo'
    );
    $tiposPermiso = $sentenciaTipos->fetchAll(PDO::FETCH_ASSOC);

    // Elegibilidad de vacaciones: mínimo 1 año de servicio y saldo disponible
    // (misma regla de aniversario que proc_calcular_saldo_vacaciones).
    $idUsuarioSesion = $_SESSION['id_usuario'] ?? null;
    if (is_string($idUsuarioSesion) && $idUsuarioSesion !== '') {
        $sentenciaEmpleado = $conexion->prepare(
            'SELECT e.fecha_ingreso, e.fecha_egreso
             FROM t_empleados e
             WHERE e.id_usuario = ? AND e.fec_delete IS NULL LIMIT 1'
        );
        $sentenciaEmpleado->execute([$idUsuarioSesion]);
        $empleado = $sentenciaEmpleado->fetch(PDO::FETCH_ASSOC);

        if ($empleado !== false) {
            $fechaIngreso = $empleado['fecha_ingreso'] ?? null;
            $fechaEgreso  = $empleado['fecha_egreso'] ?? null;
            $fechaCorte = min($fechaEgreso ?? date('Y-m-d'), date('Y-m-d'));
            // Equivalente a TIMESTAMPDIFF(YEAR, fecha_ingreso, fecha_corte) de MariaDB.
            if ($fechaIngreso === null || $fechaIngreso === '') {
                $aniosServicio = 0;
            } else {
                $corte = new DateTimeImmutable($fechaCorte);
                $ingreso = new DateTimeImmutable($fechaIngreso);
                $aniosServicio = (int) $ingreso->diff($corte)->y;
            }

            $sentenciaSaldo = $conexion->prepare('SELECT fun_get_saldo_vacaciones(?) AS saldo');
            $sentenciaSaldo->execute([$idUsuarioSesion]);
            $saldoVacaciones = (float) ($sentenciaSaldo->fetch(PDO::FETCH_ASSOC)['saldo'] ?? 0);

            $puedeVacaciones = $aniosServicio >= 1 && $saldoVacaciones > 0;
        }
    }
}

$csrfToken = htmlspecialchars(csrf_get_token(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Solicitar Permiso o Vacaciones | DLGC</title>
    <link rel="stylesheet" href="/assets/css/firstpage.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/firstpage.css'); ?>">
    <link rel="stylesheet" href="/assets/css/sst.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/sst.css'); ?>">
    <link rel="stylesheet" href="/assets/css/solicitud_permiso.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/solicitud_permiso.css'); ?>">
    <link rel="stylesheet" href="/assets/css/liquid-glass.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/liquid-glass.css'); ?>">
    <script src="/assets/js/liquid-glass.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/liquid-glass.js'); ?>" defer></script>
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.ico">
    <?php if ($turnstileSiteKey !== ''): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
    <?php endif; ?>
</head>
<body
    class="liquid-glass-page"
    data-puede-crear="<?php echo $puedeCrear ? '1' : '0'; ?>"
    data-puede-vacaciones="<?php echo $puedeVacaciones ? '1' : '0'; ?>"
    data-saldo-vacaciones="<?php echo number_format($saldoVacaciones, 1, '.', ''); ?>"
    data-csrf="<?php echo $csrfToken; ?>"
>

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

            <?php $activeItem = 'solicitudes'; include __DIR__ . '/partials/sidebar_nav.php'; ?>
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
                    <h1>Solicitar Permiso o Vacaciones</h1>
                </div>
                
                <div class="top-bar-right">
                    <a href="/templates/firstpage.php" class="icon-btn" aria-label="Volver al inicio">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                    </a>
                    <button id="theme-toggle" class="icon-btn" aria-label="Cambiar modo oscuro/claro">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                    </button>
                </div>
            </header>

            <div class="perm-page fade-in-up">

                <div class="tab-switch" role="tablist" aria-label="Secciones de solicitud de permisos">
                    <button type="button" class="tab-switch-btn active" data-tab="nueva" role="tab" aria-selected="true">Nueva Solicitud</button>
                    <button type="button" class="tab-switch-btn" data-tab="mias" role="tab" aria-selected="false">Mis Solicitudes</button>
                    <span class="tab-switch-indicator" aria-hidden="true"></span>
                </div>

                <!-- Pestaña: Nueva Solicitud -->
                <section id="tab-nueva" class="sst-tab-panel active">
                    <section class="perm-card">
                        <h2 class="perm-card-title">Nueva Solicitud</h2>
                        <form id="permiso-form" class="perm-form" enctype="multipart/form-data">
                            <?php echo csrf_input(); ?>

                            <!-- Tipo de Solicitud -->
                            <div class="perm-section">
                                <h3 class="perm-section-title">Tipo de Solicitud</h3>
                                <div class="perm-radio-group">
                                    <div class="perm-radio-item">
                                        <input type="radio" id="tipo_dias" name="tipo_solicitud" value="dias" required>
                                        <label for="tipo_dias">Permiso por Días</label>
                                    </div>
                                    <div class="perm-radio-item">
                                        <input type="radio" id="tipo_horas" name="tipo_solicitud" value="horas" required>
                                        <label for="tipo_horas">Permiso por Horas</label>
                                    </div>
                                    <?php if ($puedeVacaciones): ?>
                                    <div class="perm-radio-item">
                                        <input type="radio" id="tipo_vacaciones" name="tipo_solicitud" value="vacaciones" required>
                                        <label for="tipo_vacaciones">Vacaciones</label>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php if ($puedeVacaciones): ?>
                                <p class="perm-field-hint" id="vacaciones-hint" style="display: none;">
                                    Saldo disponible: <strong><?php echo number_format($saldoVacaciones, 1, '.', ''); ?></strong> día(s) hábil(es).
                                    Las vacaciones son <strong>remuneradas</strong> (seguirás recibiendo tu sueldo) y se descuentan de este saldo de días, no de tu sueldo.
                                </p>
                                <?php endif; ?>
                            </div>

                            <!-- Selector de Fechas o Horas -->
                            <div class="perm-section" id="dates-section" style="display: none;">
                                <h3 class="perm-section-title">Seleccionar Fechas</h3>

                                <div class="perm-row">
                                    <div class="perm-field">
                                        <label for="fecha_inicio_display">Fecha Inicial</label>
                                        <div class="date-picker" data-target="fecha_inicio">
                                            <input type="text" id="fecha_inicio_display" class="date-picker-input" placeholder="dd/mm/aaaa" readonly autocomplete="off">
                                            <svg class="date-picker-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                            <input type="hidden" id="fecha_inicio" name="fecha_inicio">
                                        </div>
                                    </div>
                                    <div class="perm-field">
                                        <label for="fecha_fin_display">Fecha Final</label>
                                        <div class="date-picker" data-target="fecha_fin">
                                            <input type="text" id="fecha_fin_display" class="date-picker-input" placeholder="dd/mm/aaaa" readonly autocomplete="off">
                                            <svg class="date-picker-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                            <input type="hidden" id="fecha_fin" name="fecha_fin">
                                        </div>
                                    </div>
                                </div>

                                <div class="date-picker-legend">
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--festivo"></i> Festivo nacional (Colombia)</span>
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--festivo-empresa"></i> Festivo de empresa</span>
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--domingo"></i> Domingo</span>
                                </div>

                                <div class="perm-field">
                                    <label for="total_dias">Total de Días Hábiles</label>
                                    <input type="number" id="total_dias" name="total_dias" readonly min="0">
                                    <p class="perm-field-hint">No cuenta domingos ni festivos en Colombia.</p>
                                </div>
                            </div>

                            <div class="perm-section" id="hours-section" style="display: none;">
                                <h3 class="perm-section-title">Seleccionar Horas</h3>

                                <div class="perm-field">
                                    <label for="fecha_permiso_horas_display">Día del Permiso</label>
                                    <div class="date-picker" data-target="fecha_permiso_horas">
                                        <input type="text" id="fecha_permiso_horas_display" class="date-picker-input" placeholder="dd/mm/aaaa" readonly autocomplete="off">
                                        <svg class="date-picker-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                        <input type="hidden" id="fecha_permiso_horas" name="fecha_permiso_horas">
                                    </div>
                                </div>

                                <div class="date-picker-legend">
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--festivo"></i> Festivo nacional (Colombia)</span>
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--festivo-empresa"></i> Festivo de empresa</span>
                                    <span class="date-picker-legend-item"><i class="legend-dot legend-dot--domingo"></i> Domingo</span>
                                </div>

                                <div class="perm-row">
                                    <div class="perm-field">
                                        <label for="hora_inicio_display">Hora de Inicio</label>
                                        <div class="time-picker" data-target="hora_inicio">
                                            <input type="text" id="hora_inicio_display" class="time-picker-input" placeholder="hh:mm" readonly autocomplete="off">
                                            <svg class="time-picker-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            <input type="hidden" id="hora_inicio" name="hora_inicio">
                                        </div>
                                    </div>
                                    <div class="perm-field">
                                        <label for="hora_fin_display">Hora de Fin</label>
                                        <div class="time-picker" data-target="hora_fin">
                                            <input type="text" id="hora_fin_display" class="time-picker-input" placeholder="hh:mm" readonly autocomplete="off">
                                            <svg class="time-picker-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            <input type="hidden" id="hora_fin" name="hora_fin">
                                        </div>
                                    </div>
                                </div>

                                <div class="perm-field">
                                    <label for="total_horas">Total de Horas</label>
                                    <input type="number" id="total_horas" name="total_horas" readonly min="0" step="0.5">
                                </div>
                            </div>

                            <!-- Motivo del Permiso -->
                            <div class="perm-section">
                                <h3 class="perm-section-title">Motivo del Permiso a Tramitar</h3>

                                <div class="perm-field" id="motivo-field">
                                    <label for="motivo">Selecciona un motivo</label>
                                    <select id="motivo" name="motivo" required>
                                        <option value="">Selecciona un motivo</option>
                                        <?php foreach ($tiposPermiso as $tipo): ?>
                                        <option value="<?php echo (int) $tipo['id_tipo_permiso']; ?>"
                                                data-requiere-evidencia="<?php echo $tipo['requiere_evidencia'] == 1 || $tipo['requiere_evidencia'] === '1' || $tipo['requiere_evidencia'] === 't' || $tipo['requiere_evidencia'] === true ? '1' : '0'; ?>">
                                            <?php echo htmlspecialchars($tipo['nombre_tipo']); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="perm-field perm-detalle" id="detalle-motivo-group" style="display: none;">
                                    <label for="detalle_motivo">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: text-bottom; margin-right: 0.4rem;">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                        </svg>
                                        Detalle (opcional)
                                    </label>
                                    <input type="text" id="detalle_motivo" name="detalle_motivo" placeholder="Describe con más detalle el motivo de tu solicitud">
                                </div>

                                <div class="perm-field perm-file" id="evidencia-section" style="display: none;">
                                    <label for="evidencias">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: text-bottom; margin-right: 0.4rem;">
                                            <path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path>
                                        </svg>
                                        Evidencia (JPG, PNG, WebP o PDF, máx. 10MB c/u)
                                    </label>
                                    <input type="file" id="evidencias" name="evidencias[]" accept=".jpg,.jpeg,.png,.webp,.pdf" multiple>
                                    <p class="perm-field-hint">Opcional: adjunta evidencia que respalde tu solicitud.</p>
                                </div>
                            </div>

                            <p id="permiso-form-feedback" class="sst-feedback"></p>

                            <?php if ($turnstileSiteKey !== '' && $puedeCrear): ?>
                            <div class="cf-turnstile" style="margin-bottom: 1rem;" data-sitekey="<?php echo htmlspecialchars($turnstileSiteKey, ENT_QUOTES, 'UTF-8'); ?>" data-action="solicitud_permiso"></div>
                            <?php endif; ?>

                            <!-- Botones -->
                            <div class="perm-actions">
                                <?php if ($puedeCrear): ?>
                                <button type="submit" class="btn btn-primary">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    Enviar Solicitud
                                </button>
                                <?php else: ?>
                                <button type="button" class="btn btn-primary" disabled title="No tienes permiso para crear solicitudes">
                                    Enviar Solicitud
                                </button>
                                <?php endif; ?>
                                <a href="/templates/firstpage.php" class="btn btn-outline">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                    Cancelar
                                </a>
                            </div>

                        </form>
                    </section>
                </section>

                <!-- Pestaña: Mis Solicitudes -->
                <section id="tab-mias" class="sst-tab-panel" hidden>
                    <div class="sst-section-header">
                        <h2>Mis Solicitudes</h2>
                        <p class="sst-section-desc">Historial de tus solicitudes con el estado de cada nivel de aprobación.</p>
                    </div>
                    <div id="lista-mias" class="permiso-lista"></div>
                </section>

            </div>
        </main>
    </div>

    <script src="/assets/js/theme.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/theme.js'); ?>"></script>
    <script src="/assets/js/firstpage.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/firstpage.js'); ?>"></script>
    <script src="/assets/js/tab_switch.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/tab_switch.js'); ?>"></script>
    <script src="/assets/js/solicitud_permiso.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/solicitud_permiso.js'); ?>"></script>
</body>
</html>
