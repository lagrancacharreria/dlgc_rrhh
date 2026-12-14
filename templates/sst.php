<?php
declare(strict_types=1);

require_once '../app/auth_guard.php';
require_once '../app/conexion.php';

require_module_access(25);

date_default_timezone_set('America/Bogota');

$idUsuarioSesion = $_SESSION['id_usuario'] ?? null;

// Datos del encabezado FRCCL-SST leídos de la BD (no de la sesión):
// nombre, documento, dependencia, cargo y correo del empleado autenticado.
$datosEmpleado = null;
if ($conexion && is_string($idUsuarioSesion) && trim($idUsuarioSesion) !== '') {
    $sentenciaEmpleado = $conexion->prepare(
        "SELECT
            CONCAT_WS(' ', u.primer_nombre, NULLIF(u.segundo_nombre, ''), u.primer_apellido, NULLIF(u.segundo_apellido, '')) AS nombre_completo,
            u.tipo_documento,
            u.id_usuario,
            u.correo,
            a.nombre_area AS dependencia,
            c.puesto AS cargo
         FROM t_usuarios u
         LEFT JOIN t_contratos_empleados c
                ON c.id_usuario = u.id_usuario
               AND c.fecha_fin_puesto IS NULL
               AND c.fec_delete IS NULL
         LEFT JOIN t_areas a
                ON a.id_area = c.id_area
         WHERE u.id_usuario = ?
           AND u.fec_delete IS NULL"
    );
    $sentenciaEmpleado->execute([$idUsuarioSesion]);
    $datosEmpleado = $sentenciaEmpleado->fetch(PDO::FETCH_OBJ) ?: null;
    $sentenciaEmpleado->closeCursor();
}
$nombreCompleto = trim((string) ($datosEmpleado->nombre_completo ?? $_SESSION['nombre_completo'] ?? ''));

// Cargar miembros de comités
$miembros = [];
if ($conexion) {
    $sentencia = $conexion->prepare('CALL proc_listar_sst_comite_miembros(?)');
    $sentencia->execute([null]);
    $miembros = $sentencia->fetchAll(PDO::FETCH_OBJ);
    $sentencia->closeCursor();
}

$comiteCopasst = array_filter($miembros, fn($m) => $m->tipo_comite === 'COPASST');
$comiteConvivencia = array_filter($miembros, fn($m) => $m->tipo_comite === 'COMITE_CONVIVENCIA');
$comiteBrigadistas = array_filter($miembros, fn($m) => $m->tipo_comite === 'BRIGADISTAS');

// Cargar quejas del usuario
$quejas = [];
if ($conexion && is_string($idUsuarioSesion) && trim($idUsuarioSesion) !== '') {
    $sentenciaQuejas = $conexion->prepare('CALL proc_listar_sst_quejas_usuario(?)');
    $sentenciaQuejas->execute([$idUsuarioSesion]);
    $quejas = $sentenciaQuejas->fetchAll(PDO::FETCH_OBJ);
    $sentenciaQuejas->closeCursor();
}

// Datos editables de las quejas del usuario (para poblar el formulario al editar).
$quejasEditables = [];
foreach ($quejas as $q) {
    if ((bool) $q->puede_editar) {
        $quejasEditables[(int) $q->id_queja] = [
            'tipo_peticion'         => $q->tipo_peticion,
            'asunto'                => $q->asunto,
            'descripcion'           => $q->descripcion ?? '',
            'hechos_sujeto'         => $q->hechos_sujeto ?? '',
            'hechos_tiempo'         => $q->hechos_tiempo ?? '',
            'hechos_modo'           => $q->hechos_modo ?? '',
            'hechos_lugar'          => $q->hechos_lugar ?? '',
            'hechos_detalles'       => $q->hechos_detalles ?? '',
            'has_evidence'          => (bool) $q->has_evidence,
            'pruebas_descripcion'   => $q->pruebas_descripcion ?? '',
            'sugerencia_prevencion' => $q->sugerencia_prevencion ?? '',
            'sugerencia_correccion' => $q->sugerencia_correccion ?? '',
        ];
    }
}

$csrfToken = htmlspecialchars(csrf_get_token(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Seguridad y Salud en el Trabajo | DLGC</title>
    <link rel="stylesheet" href="/assets/css/firstpage.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/firstpage.css'); ?>">
    <link rel="stylesheet" href="/assets/css/sst.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/sst.css'); ?>">
    <link rel="stylesheet" href="/assets/css/liquid-glass.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/liquid-glass.css'); ?>">
    <script src="/assets/js/liquid-glass.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/liquid-glass.js'); ?>" defer></script>
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.ico">
</head>
<body class="liquid-glass-page">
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

            <?php $activeItem = 'sst'; include __DIR__ . '/partials/sidebar_nav.php'; ?>
            <a href="/templates/ficha_tecnica.php" class="sidebar-profile" aria-label="Ver mi perfil">
                <div class="profile-avatar" aria-hidden="true">
                    <?php if (!empty($_SESSION['foto_perfil'])): ?>
                        <img src="<?php echo htmlspecialchars($_SESSION['foto_perfil']); ?>" alt="Foto de perfil" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                    <?php else: ?>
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
                    <h1>Seguridad y Salud en el Trabajo</h1>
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

            <div class="dashboard-body fade-in-up">
                <div class="tab-switch" role="tablist" aria-label="Secciones SST">
                    <button type="button" class="tab-switch-btn active" role="tab" aria-selected="true" aria-controls="tab-buzon" data-tab="buzon">Buzón</button>
                    <button type="button" class="tab-switch-btn" role="tab" aria-selected="false" aria-controls="tab-copasst" data-tab="copasst">COPASST</button>
                    <button type="button" class="tab-switch-btn" role="tab" aria-selected="false" aria-controls="tab-convivencia" data-tab="convivencia">C. Convivencia</button>
                    <button type="button" class="tab-switch-btn" role="tab" aria-selected="false" aria-controls="tab-brigadistas" data-tab="brigadistas">Brigadistas</button>
                    <span class="tab-switch-indicator" aria-hidden="true"></span>
                </div>

                <section id="tab-copasst" class="sst-tab-panel" role="tabpanel" tabindex="0" hidden>
                    <div class="sst-section-header">
                        <h2 class="card-title">Directorio COPASST</h2>
                        <p class="sst-section-desc">Comité Paritario de Seguridad y Salud en el Trabajo.</p>
                    </div>
                    <?php if (empty($comiteCopasst)): ?>
                        <div class="sst-empty">No hay miembros registrados en el COPASST.</div>
                    <?php else: ?>
                        <div class="sst-grid">
                            <?php foreach ($comiteCopasst as $miembro): ?>
                                <article class="sst-card">
                                    <div class="sst-card-icon" aria-hidden="true">
                                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                    </div>
                                    <div class="sst-card-body">
                                        <h3><?php echo htmlspecialchars($miembro->nombre_completo); ?></h3>
                                        <span class="sst-card-role"><?php echo htmlspecialchars($miembro->cargo); ?></span>
                                        <?php if (!empty($miembro->correo)): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($miembro->correo); ?>" class="sst-card-contact"><?php echo htmlspecialchars($miembro->correo); ?></a>
                                        <?php endif; ?>
                                        <?php if (!empty($miembro->telefono)): ?>
                                            <span class="sst-card-contact"><?php echo htmlspecialchars($miembro->telefono); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section id="tab-convivencia" class="sst-tab-panel" role="tabpanel" tabindex="0" hidden>
                    <div class="sst-section-header">
                        <h2 class="card-title">Comité de Convivencia Laboral</h2>
                        <p class="sst-section-desc">Canal de apoyo para casos de acoso laboral y conflictos.</p>
                    </div>
                    <?php if (empty($comiteConvivencia)): ?>
                        <div class="sst-empty">No hay miembros registrados en el Comité de Convivencia.</div>
                    <?php else: ?>
                        <div class="sst-grid">
                            <?php foreach ($comiteConvivencia as $miembro): ?>
                                <article class="sst-card">
                                    <div class="sst-card-icon" aria-hidden="true">
                                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                    </div>
                                    <div class="sst-card-body">
                                        <h3><?php echo htmlspecialchars($miembro->nombre_completo); ?></h3>
                                        <span class="sst-card-role"><?php echo htmlspecialchars($miembro->cargo); ?></span>
                                        <?php if (!empty($miembro->correo)): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($miembro->correo); ?>" class="sst-card-contact"><?php echo htmlspecialchars($miembro->correo); ?></a>
                                        <?php endif; ?>
                                        <?php if (!empty($miembro->telefono)): ?>
                                            <span class="sst-card-contact"><?php echo htmlspecialchars($miembro->telefono); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section id="tab-brigadistas" class="sst-tab-panel" role="tabpanel" tabindex="0" hidden>
                    <div class="sst-section-header">
                        <h2 class="card-title">Brigada de Emergencias</h2>
                        <p class="sst-section-desc">Integrantes de la brigada: primeros auxilios, prevención y control de incendios, y evacuación.</p>
                    </div>
                    <?php if (empty($comiteBrigadistas)): ?>
                        <div class="sst-empty">No hay miembros registrados en la Brigada de Emergencias.</div>
                    <?php else: ?>
                        <div class="sst-grid">
                            <?php foreach ($comiteBrigadistas as $miembro): ?>
                                <article class="sst-card">
                                    <div class="sst-card-icon" aria-hidden="true">
                                        <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                    </div>
                                    <div class="sst-card-body">
                                        <h3><?php echo htmlspecialchars($miembro->nombre_completo); ?></h3>
                                        <span class="sst-card-role"><?php echo htmlspecialchars($miembro->cargo); ?></span>
                                        <?php if (!empty($miembro->correo)): ?>
                                            <a href="mailto:<?php echo htmlspecialchars($miembro->correo); ?>" class="sst-card-contact"><?php echo htmlspecialchars($miembro->correo); ?></a>
                                        <?php endif; ?>
                                        <?php if (!empty($miembro->telefono)): ?>
                                            <span class="sst-card-contact"><?php echo htmlspecialchars($miembro->telefono); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section id="tab-buzon" class="sst-tab-panel active" role="tabpanel" tabindex="0">
                    <div class="content-split-grid">
                        <section class="data-card">
                            <h2 class="card-title">Nueva Queja / Sugerencia</h2>
                            <form id="sst-queja-form" class="sst-form" data-csrf-token="<?php echo $csrfToken; ?>">
                                <?php echo csrf_input(); ?>
                                <input type="hidden" id="id_queja" name="id_queja" value="">

                                <div class="sst-header-card">
                                    <div class="sst-header-title">Encabezado del formato FRCCL-SST</div>
                                    <div class="sst-header-grid">
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Nombre</span>
                                            <span class="sst-header-value"><?php echo htmlspecialchars($nombreCompleto); ?></span>
                                        </div>
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Documento</span>
                                            <span class="sst-header-value"><?php echo htmlspecialchars(trim(($datosEmpleado->tipo_documento ?? '') . ' ' . ($datosEmpleado->id_usuario ?? ''))); ?></span>
                                        </div>
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Dependencia</span>
                                            <span class="sst-header-value"><?php echo htmlspecialchars((string) ($datosEmpleado->dependencia ?? '')); ?></span>
                                        </div>
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Cargo</span>
                                            <span class="sst-header-value"><?php echo htmlspecialchars((string) ($datosEmpleado->cargo ?? '')); ?></span>
                                        </div>
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Correo</span>
                                            <span class="sst-header-value"><?php echo htmlspecialchars((string) ($datosEmpleado->correo ?? '')); ?></span>
                                        </div>
                                        <div class="sst-header-field">
                                            <span class="sst-header-label">Fecha de diligenciamiento</span>
                                            <span class="sst-header-value"><?php echo date('d/m/Y H:i'); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="tipo_peticion">Tipo de petición</label>
                                    <select id="tipo_peticion" name="tipo_peticion" required>
                                        <option value="">Selecciona...</option>
                                        <option value="QUEJA">Queja</option>
                                        <option value="SUGERENCIA">Sugerencia</option>
                                        <option value="RECLAMO">Reclamo</option>
                                        <option value="DENUNCIA">Denuncia</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="asunto">Asunto</label>
                                    <input type="text" id="asunto" name="asunto" maxlength="150" required placeholder="Resumen breve">
                                </div>

                                <div class="sst-block" id="bloque-descripcion" hidden>
                                    <div class="sst-block-title">Descripción</div>
                                    <div class="form-group">
                                        <label for="descripcion">Descripción</label>
                                        <textarea id="descripcion" name="descripcion" rows="5" maxlength="4000" placeholder="Describe tu solicitud con el mayor detalle posible."></textarea>
                                    </div>
                                </div>

                                <div class="sst-block" id="bloque-queja" hidden>
                                    <div class="sst-block-title">1. Relación de los hechos</div>
                                    <p class="sst-hint">Describe las circunstancias indicando sujeto (quién o quiénes), tiempo (cuándo), modo (cómo) y lugar (dónde).</p>
                                    <div class="form-group">
                                        <label for="hechos_sujeto">Sujeto (quién)</label>
                                        <textarea id="hechos_sujeto" name="hechos_sujeto" rows="2" maxlength="2000"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="hechos_tiempo">Tiempo (cuándo)</label>
                                        <textarea id="hechos_tiempo" name="hechos_tiempo" rows="2" maxlength="2000"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="hechos_modo">Modo (cómo)</label>
                                        <textarea id="hechos_modo" name="hechos_modo" rows="2" maxlength="2000"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="hechos_lugar">Lugar (dónde)</label>
                                        <textarea id="hechos_lugar" name="hechos_lugar" rows="2" maxlength="2000"></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="hechos_detalles">Detalles pertinentes (opcional)</label>
                                        <textarea id="hechos_detalles" name="hechos_detalles" rows="2" maxlength="2000"></textarea>
                                    </div>

                                    <div class="form-group sst-check-group">
                                        <label class="sst-check">
                                            <input type="checkbox" id="has_evidence" name="has_evidence" value="1">
                                            <span>Aporto pruebas</span>
                                        </label>
                                    </div>
                                    <div class="form-group" id="grupo-pruebas-descripcion" hidden>
                                        <label for="pruebas_descripcion">Relación de las pruebas aportadas</label>
                                        <textarea id="pruebas_descripcion" name="pruebas_descripcion" rows="3" maxlength="3000" placeholder="Describe las pruebas que aportas."></textarea>
                                    </div>
                                    <div class="form-group" id="grupo-evidencias" hidden>
                                        <label for="evidencias">Archivos de prueba (JPG, PNG, WebP o PDF · máx. 10 MB cada uno)</label>
                                        <input type="file" id="evidencias" name="evidencias[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf">
                                        <p class="sst-hint" id="evidencias-lista"></p>
                                    </div>
                                </div>

                                <div class="sst-block" id="bloque-sugerencia" hidden>
                                    <div class="sst-block-title">2. Sugerencias</div>
                                    <div class="form-group">
                                        <label for="sugerencia_prevencion">2.1 Prevención</label>
                                        <textarea id="sugerencia_prevencion" name="sugerencia_prevencion" rows="4" maxlength="3000" placeholder="Sugerencias orientadas a actividades de prevención del acoso laboral (capacitación, divulgación, etc.)."></textarea>
                                    </div>
                                    <div class="form-group">
                                        <label for="sugerencia_correccion">2.2 Corrección</label>
                                        <textarea id="sugerencia_correccion" name="sugerencia_correccion" rows="4" maxlength="3000" placeholder="Sugerencias orientadas a actividades de corrección (manera de presentar quejas, procesos y procedimientos de atención, etc.)."></textarea>
                                    </div>
                                </div>

                                <div class="form-group sst-check-group">
                                    <label class="sst-check">
                                        <input type="checkbox" id="firma_electronica" name="firma_electronica" value="1">
                                        <span>Confirmo que la información es veraz y que la presento en mi nombre (firma electrónica).</span>
                                    </label>
                                </div>

                                <div class="form-actions">
                                    <button type="submit" id="btn-enviar-queja" class="btn btn-primary">Enviar</button>
                                    <button type="button" id="btn-cancelar-edicion" class="btn btn-outline" style="display:none;">Cancelar edición</button>
                                </div>
                            </form>
                            <div id="sst-form-feedback" class="sst-feedback" role="status" aria-live="polite"></div>
                        </section>

                        <section class="data-card">
                            <h2 class="card-title">Mis solicitudes</h2>
                            <?php if (empty($quejas)): ?>
                                <div class="sst-empty">Aún no has enviado ninguna queja o sugerencia.</div>
                            <?php else: ?>
                                <div class="sst-quejas-list">
                                    <?php foreach ($quejas as $queja): ?>
                                        <?php
                                        $evidenciasQueja = [];
                                        if ((int) ($queja->cantidad_evidencias ?? 0) > 0) {
                                            $sEv = $conexion->prepare('CALL proc_listar_sst_queja_evidencias(?)');
                                            $sEv->execute([(int) $queja->id_queja]);
                                            $evidenciasQueja = $sEv->fetchAll(PDO::FETCH_OBJ);
                                            $sEv->closeCursor();
                                        }
                                        ?>
                                        <article class="sst-queja-card" data-id="<?php echo (int) $queja->id_queja; ?>">
                                            <div class="sst-queja-header">
                                                <span class="sst-queja-type"><?php echo htmlspecialchars($queja->tipo_peticion); ?></span>
                                                <span class="sst-queja-status status-<?php echo strtolower(str_replace([' ', '_'], '-', $queja->estado)); ?>"><?php echo htmlspecialchars($queja->estado); ?></span>
                                            </div>
                                            <h3 class="sst-queja-subject"><?php echo htmlspecialchars($queja->asunto); ?></h3>

                                            <?php if ($queja->tipo_peticion === 'QUEJA'): ?>
                                                <div class="sst-queja-desc">
                                                    <p><strong>Sujeto:</strong> <?php echo nl2br(htmlspecialchars($queja->hechos_sujeto ?? '')); ?></p>
                                                    <p><strong>Tiempo:</strong> <?php echo nl2br(htmlspecialchars($queja->hechos_tiempo ?? '')); ?></p>
                                                    <p><strong>Modo:</strong> <?php echo nl2br(htmlspecialchars($queja->hechos_modo ?? '')); ?></p>
                                                    <p><strong>Lugar:</strong> <?php echo nl2br(htmlspecialchars($queja->hechos_lugar ?? '')); ?></p>
                                                    <?php if (!empty($queja->hechos_detalles)): ?>
                                                        <p><strong>Detalles:</strong> <?php echo nl2br(htmlspecialchars($queja->hechos_detalles)); ?></p>
                                                    <?php endif; ?>
                                                    <?php if ((bool) $queja->has_evidence): ?>
                                                        <p><strong>Pruebas:</strong> <?php echo nl2br(htmlspecialchars($queja->pruebas_descripcion ?? '')); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php elseif ($queja->tipo_peticion === 'SUGERENCIA'): ?>
                                                <div class="sst-queja-desc">
                                                    <?php if (!empty($queja->sugerencia_prevencion)): ?>
                                                        <p><strong>2.1 Prevención:</strong> <?php echo nl2br(htmlspecialchars($queja->sugerencia_prevencion)); ?></p>
                                                    <?php endif; ?>
                                                    <?php if (!empty($queja->sugerencia_correccion)): ?>
                                                        <p><strong>2.2 Corrección:</strong> <?php echo nl2br(htmlspecialchars($queja->sugerencia_correccion)); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <p class="sst-queja-desc"><?php echo nl2br(htmlspecialchars($queja->descripcion ?? '')); ?></p>
                                            <?php endif; ?>

                                            <?php if (!empty($evidenciasQueja)): ?>
                                                <div class="sst-evidencias">
                                                    <?php foreach ($evidenciasQueja as $ev): ?>
                                                        <a class="evidencia-link" href="/app/sst_evidencia_archivo.php?id_evidencia=<?php echo (int) $ev->id_evidencia; ?>" target="_blank" rel="noopener">Ver adjunto: <?php echo htmlspecialchars($ev->nombre_original); ?></a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>

                                            <?php if ((bool) $queja->ampliacion_solicitada): ?>
                                                <div class="sst-queja-response">
                                                    <strong>Ampliación solicitada por el Comité:</strong>
                                                    <p><?php echo nl2br(htmlspecialchars($queja->ampliacion_motivo ?? '')); ?></p>
                                                    <?php if (!empty($queja->ampliacion_respuesta)): ?>
                                                        <strong>Tu respuesta:</strong>
                                                        <p><?php echo nl2br(htmlspecialchars($queja->ampliacion_respuesta)); ?></p>
                                                    <?php else: ?>
                                                        <form class="sst-ampliacion-form" data-id="<?php echo (int) $queja->id_queja; ?>">
                                                            <textarea name="ampliacion_respuesta" rows="2" maxlength="4000" placeholder="Responde la ampliación solicitada" required></textarea>
                                                            <button type="submit" class="btn btn-sm btn-primary">Responder ampliación</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>

                                            <?php if (!empty($queja->respuesta)): ?>
                                                <div class="sst-queja-response">
                                                    <strong>Respuesta:</strong>
                                                    <p><?php echo nl2br(htmlspecialchars($queja->respuesta)); ?></p>
                                                </div>
                                            <?php endif; ?>
                                            <div class="sst-queja-footer">
                                                <span class="sst-queja-date"><?php echo date('d/m/Y H:i', strtotime($queja->fec_insert)); ?></span>
                                                <div class="sst-queja-footer-actions">
                                                    <a class="sst-pdf-btn" href="/app/sst_descargar_pdf.php?id_queja=<?php echo (int) $queja->id_queja; ?>" title="Descargar PDF" target="_blank" rel="noopener">
                                                        <i class="fas fa-file-pdf" aria-hidden="true"></i> PDF
                                                    </a>
                                                    <?php if ((bool) $queja->puede_editar): ?>
                                                        <button type="button" class="btn btn-sm btn-warning btn-edit-queja" data-id="<?php echo (int) $queja->id_queja; ?>">Editar</button>
                                                    <?php endif; ?>
                                                    <?php if (!in_array($queja->estado, ['CERRADA', 'CANCELADO_USUARIO', 'CANCELADO_ENCARGADO'], true)): ?>
                                                        <button type="button" class="btn btn-sm btn-danger btn-cancel-queja" data-id="<?php echo (int) $queja->id_queja; ?>">Cancelar</button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </section>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <script>
        window.SST_QUEJAS_EDITABLES = <?php echo json_encode($quejasEditables, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    </script>
    <script src="/assets/js/theme.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/theme.js'); ?>"></script>
    <script src="/assets/js/tab_switch.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/tab_switch.js'); ?>"></script>
    <script src="/assets/js/sst.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/sst.js'); ?>"></script>
</body>
</html>
