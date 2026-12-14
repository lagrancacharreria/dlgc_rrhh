<?php
declare(strict_types=1);

/**
 * Módulo Gestor de Archivos (30): creación documental para empleados y control
 * de versiones de los archivos físicos de RRHH.
 *
 * Acceso restringido por RBAC: auth_guard + require_module_access(30).
 * La carga inicial puede crear el documento para un empleado; las posteriores
 * crean versiones que quedan disponibles en el modal "Ver versiones".
 * Toda consulta a base de datos se hace con procedimientos almacenados.
 */

require_once '../app/auth_guard.php';
require_once '../app/conexion.php';
require_once '../app/helpers/TurnstileHelper.php';

$turnstileSiteKey = TurnstileHelper::siteKey();

require_module_access(30);

date_default_timezone_set('America/Bogota');

$puedeCrear = has_module_permission(30, 'crear');
$puedeAprobar = has_module_permission(30, 'actualizar');
$puedeRechazar = has_module_permission(30, 'eliminar');

$documentos = [];
$sentenciaDocs = $conexion->prepare('CALL proc_listar_documentos_gestor()');
$sentenciaDocs->execute();
$documentos = $sentenciaDocs->fetchAll(PDO::FETCH_OBJ);
$sentenciaDocs->closeCursor();

$tiposDocumento = [];
$sentenciaTipos = $conexion->prepare('CALL proc_listar_tipos_documento()');
$sentenciaTipos->execute();
$tiposDocumento = $sentenciaTipos->fetchAll(PDO::FETCH_OBJ);
$sentenciaTipos->closeCursor();

$empleadosActivos = [];
if ($puedeCrear) {
    $sentenciaEmpleados = $conexion->prepare('CALL proc_listar_empleados_gestor()');
    $sentenciaEmpleados->execute();
    $empleadosActivos = $sentenciaEmpleados->fetchAll(PDO::FETCH_OBJ);
    $sentenciaEmpleados->closeCursor();
}

function formatearFechaGestor(?string $fecha): string
{
    if (empty($fecha)) {
        return 'N/A';
    }

    $dt = date_create($fecha);
    return $dt === false
        ? htmlspecialchars($fecha, ENT_QUOTES, 'UTF-8')
        : $dt->format('d/m/Y H:i');
}

function formatearTamanoGestor(?int $bytes): string
{
    if ($bytes === null || $bytes <= 0) {
        return 'N/A';
    }

    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }

    return number_format($bytes / 1024, 0, ',', '.') . ' KB';
}

$csrfToken = htmlspecialchars(csrf_get_token(), ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestor de Archivos | DLGC</title>
    <link rel="stylesheet" href="/assets/css/firstpage.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/firstpage.css'); ?>">
    <link rel="stylesheet" href="/assets/css/gestor_archivos.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/gestor_archivos.css'); ?>">
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/liquid-glass.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/liquid-glass.css'); ?>">
    <script src="/assets/js/liquid-glass.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/liquid-glass.js'); ?>" defer></script>
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon.ico">
    <?php if ($turnstileSiteKey !== ''): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" defer></script>
    <?php endif; ?>
</head>
<body
    class="liquid-glass-page"
    data-csrf="<?php echo $csrfToken; ?>"
    data-puede-crear="<?php echo $puedeCrear ? '1' : '0'; ?>"
    data-puede-aprobar="<?php echo $puedeAprobar ? '1' : '0'; ?>"
    data-puede-rechazar="<?php echo $puedeRechazar ? '1' : '0'; ?>"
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

            <?php $activeItem = 'gestor_archivos'; include __DIR__ . '/partials/sidebar_nav.php'; ?>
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
                    <h1>Gestor de Archivos</h1>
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

                <section class="gestor-header">
                    <div class="gestor-header-info">
                        <h2>Archivos de documentos RRHH</h2>
                        <p class="text-muted">Consulta el archivo vigente de cada documento y su historial de versiones.</p>
                    </div>
                    <div class="gestor-header-acciones">
                        <?php if ($puedeCrear): ?>
                            <button type="button" id="gestor-btn-crear" class="gestor-btn gestor-btn-primary">
                                <i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i>
                                Registrar documento para empleado
                            </button>
                        <?php endif; ?>
                        <button type="button" id="gestor-btn-actualizar" class="gestor-btn gestor-btn-outline">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                            Actualizar
                        </button>
                    </div>
                </section>

                <div id="gestor-alertas" class="gestor-alertas" hidden></div>

                <section class="gestor-card">
                    <div class="gestor-card-header">
                        <h3>Pendientes de aprobación</h3>
                        <span class="text-muted" id="gestor-pendientes-contador">0 pendiente(s)</span>
                    </div>
                    <div class="gestor-table-wrap">
                        <table class="gestor-table">
                            <thead>
                                <tr>
                                    <th>Documento</th>
                                    <th>Empleado</th>
                                    <th>Archivo</th>
                                    <th>Enviado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="gestor-pendientes-tbody">
                                <tr><td colspan="5" class="gestor-empty">Cargando pendientes...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="gestor-card">
                    <div class="gestor-card-header">
                        <div>
                            <h3>Documentos y archivos vigentes</h3>
                            <span class="text-muted" id="gestor-contador"><?php echo count($documentos); ?> documento(s)</span>
                        </div>
                        <label class="gestor-busqueda" for="gestor-buscar">
                            <span class="gestor-busqueda-campo">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <input type="search" id="gestor-buscar" aria-label="Buscar documentos vigentes" placeholder="Buscar..." autocomplete="off">
                            </span>
                        </label>
                    </div>

                    <div class="gestor-modal-overlay" id="gestor-modal-rechazar" hidden>
                        <div class="gestor-modal" role="dialog" aria-modal="true" aria-labelledby="gestor-rechazar-titulo">
                            <div class="gestor-modal-header">
                                <h3 id="gestor-rechazar-titulo">Rechazar versión</h3>
                                <button type="button" class="icon-btn gestor-modal-cerrar" aria-label="Cerrar modal">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                </button>
                            </div>
                            <div class="gestor-modal-alertas" role="alert" aria-live="assertive" aria-atomic="true" hidden></div>
                            <form id="gestor-form-rechazar" class="gestor-form" novalidate>
                                <?php echo csrf_input(); ?>
                                <input type="hidden" name="id_version" id="gestor-rechazar-id-version">
                                <div class="gestor-form-campo">
                                    <label for="gestor-rechazar-motivo">Motivo <span class="gestor-obligatorio">*</span></label>
                                    <textarea id="gestor-rechazar-motivo" name="motivo" maxlength="255" minlength="3" rows="4" required></textarea>
                                </div>
                                <div class="gestor-modal-footer">
                                    <button type="submit" class="gestor-btn gestor-btn-primary">Rechazar y eliminar</button>
                                    <button type="button" class="gestor-btn gestor-btn-outline gestor-modal-cerrar">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <div id="gestor-tbody" class="gestor-explorador" aria-live="polite">
                        <div class="gestor-empty">Cargando documentos...</div>
                    </div>
                </section>
            </div>
        </main>
    </div>

    <!-- Modal: historial de versiones -->
    <div class="gestor-modal-overlay" id="gestor-modal-versiones" hidden>
        <div class="gestor-modal" role="dialog" aria-modal="true" aria-labelledby="gestor-versiones-titulo">
            <div class="gestor-modal-header">
                <h3 id="gestor-versiones-titulo">Historial de versiones</h3>
                <button type="button" class="icon-btn gestor-modal-cerrar" aria-label="Cerrar modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>
            <div class="gestor-modal-alertas" role="alert" aria-live="assertive" aria-atomic="true" hidden></div>
            <div class="gestor-modal-body">
                <div id="gestor-versiones-list" class="gestor-versiones-list" aria-live="polite">
                    <p class="gestor-cargando">Cargando versiones...</p>
                </div>
            </div>
            <div class="gestor-modal-footer">
                <?php if ($puedeCrear): ?>
                    <button type="button" id="gestor-versiones-subir" class="gestor-btn gestor-btn-primary">Subir nueva versión</button>
                <?php endif; ?>
                <button type="button" class="gestor-btn gestor-btn-outline gestor-modal-cerrar">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- Modal: subir nueva versión -->
    <div class="gestor-modal-overlay" id="gestor-modal-subir" hidden>
        <div class="gestor-modal" role="dialog" aria-modal="true" aria-labelledby="gestor-subir-titulo">
            <div class="gestor-modal-header">
                <h3 id="gestor-subir-titulo">Subir nueva versión</h3>
                <button type="button" class="icon-btn gestor-modal-cerrar" aria-label="Cerrar modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                </button>
            </div>
            <div class="gestor-modal-alertas" role="alert" aria-live="assertive" aria-atomic="true" hidden></div>
            <form id="gestor-form-subir" class="gestor-form" novalidate>
                <?php echo csrf_input(); ?>
                <input type="hidden" name="id_documento" id="gestor-subir-id-documento">
                <div class="gestor-form-campo">
                    <label for="gestor-subir-archivo">Archivo (PDF, JPG, PNG o WebP — máx. 10 MB) <span class="gestor-obligatorio">*</span></label>
                    <input type="file" id="gestor-subir-archivo" name="archivo" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required>
                </div>
                <div class="gestor-form-campo">
                    <label for="gestor-subir-observacion">Observación (opcional)</label>
                    <textarea id="gestor-subir-observacion" name="observacion" maxlength="255" rows="3" placeholder="Ej: Se actualiza por Otro Sí"></textarea>
                    <span class="gestor-ayuda">La versión anterior se conserva en el historial.</span>
                </div>
                <?php if ($turnstileSiteKey !== ''): ?>
                <div class="cf-turnstile" style="margin-bottom: 0.75rem;" data-sitekey="<?php echo htmlspecialchars($turnstileSiteKey, ENT_QUOTES, 'UTF-8'); ?>" data-action="gestor_archivo"></div>
                <?php endif; ?>
                <div class="gestor-form-acciones">
                    <button type="submit" id="gestor-subir-guardar" class="gestor-btn gestor-btn-primary">Subir archivo</button>
                    <button type="button" class="gestor-btn gestor-btn-outline gestor-modal-cerrar">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($puedeCrear): ?>
    <!-- Modal: crear documento para un empleado -->
    <div class="gestor-modal-overlay" id="gestor-modal-crear" hidden>
        <div class="gestor-modal" role="dialog" aria-modal="true" aria-labelledby="gestor-crear-titulo">
            <div class="gestor-modal-header">
                <h3 id="gestor-crear-titulo">Registrar documento para empleado</h3>
                <button type="button" class="icon-btn gestor-modal-cerrar" aria-label="Cerrar modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="18" x2="18" y2="6"></line></svg>
                </button>
            </div>
            <div class="gestor-modal-alertas" role="alert" aria-live="assertive" aria-atomic="true" hidden></div>
            <form id="gestor-form-crear" class="gestor-form" enctype="multipart/form-data" novalidate>
                <?php echo csrf_input(); ?>
                <div class="gestor-form-campo">
                    <label for="gestor-crear-empleado">Empleado <span class="gestor-obligatorio">*</span></label>
                    <div class="gestor-empleado-busqueda">
                        <input type="search" id="gestor-crear-empleado" role="combobox" aria-autocomplete="list"
                            aria-controls="gestor-crear-empleado-resultados" aria-expanded="false"
                            aria-describedby="gestor-crear-empleado-ayuda" autocomplete="off"
                            placeholder="Buscar por nombre o identificación..." required>
                        <input type="hidden" id="gestor-crear-empleado-id" name="id_usuario_destino">
                        <div id="gestor-crear-empleado-resultados" class="gestor-empleado-resultados"
                            role="listbox" aria-label="Resultados de empleados" hidden>
                        <?php foreach ($empleadosActivos as $empleado): ?>
                            <?php
                            $idEmpleado = (string) $empleado->id_usuario;
                            $nombreEmpleado = (string) $empleado->nombre_empleado;
                            $etiquetaEmpleado = $nombreEmpleado . ' (' . $idEmpleado . ')';
                            ?>
                            <button type="button" class="gestor-empleado-opcion" role="option"
                                data-id="<?php echo htmlspecialchars($idEmpleado, ENT_QUOTES, 'UTF-8'); ?>"
                                data-label="<?php echo htmlspecialchars($etiquetaEmpleado, ENT_QUOTES, 'UTF-8'); ?>"
                                data-search="<?php echo htmlspecialchars($etiquetaEmpleado, ENT_QUOTES, 'UTF-8'); ?>">
                                <span><?php echo htmlspecialchars($nombreEmpleado, ENT_QUOTES, 'UTF-8'); ?></span>
                                <small><?php echo htmlspecialchars($idEmpleado, ENT_QUOTES, 'UTF-8'); ?></small>
                            </button>
                        <?php endforeach; ?>
                        </div>
                    </div>
                    <span class="gestor-ayuda" id="gestor-crear-empleado-ayuda">
                        Escribe el nombre o la identificación y selecciona un resultado.
                    </span>
                    <?php if (count($empleadosActivos) === 0): ?>
                        <span class="gestor-ayuda">No hay empleados activos disponibles para seleccionar.</span>
                    <?php endif; ?>
                </div>
                <div class="gestor-form-campo">
                    <label for="gestor-crear-tipo">Tipo de documento <span class="gestor-obligatorio">*</span></label>
                    <select id="gestor-crear-tipo" name="id_tipo_documento" required>
                        <option value="">Selecciona un tipo...</option>
                        <?php foreach ($tiposDocumento as $tipo): ?>
                            <option value="<?php echo (int) $tipo->id_tipo_documento; ?>">
                                <?php echo htmlspecialchars((string) $tipo->nombre, ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="gestor-form-campo">
                    <label for="gestor-crear-titulo-documento">Título <span class="gestor-obligatorio">*</span></label>
                    <input type="text" id="gestor-crear-titulo-documento" name="titulo" maxlength="150" minlength="3" placeholder="Ej: Certificado laboral" required>
                    <span class="gestor-ayuda">Entre 3 y 150 caracteres.</span>
                </div>
                <div class="gestor-form-campo">
                    <label for="gestor-crear-archivo">Archivo (PDF, JPG, PNG o WebP — máx. 10 MB) <span class="gestor-obligatorio">*</span></label>
                    <input type="file" id="gestor-crear-archivo" name="archivo" accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/jpeg,image/png,image/webp" required>
                </div>
                <?php if ($turnstileSiteKey !== ''): ?>
                <div class="cf-turnstile" style="margin-bottom: 0.75rem;" data-sitekey="<?php echo htmlspecialchars($turnstileSiteKey, ENT_QUOTES, 'UTF-8'); ?>" data-action="gestor_archivo"></div>
                <?php endif; ?>
                <div class="gestor-form-acciones">
                    <button type="submit" id="gestor-crear-guardar" class="gestor-btn gestor-btn-primary">Crear documento</button>
                    <button type="button" class="gestor-btn gestor-btn-outline gestor-modal-cerrar">Cancelar</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script src="/assets/js/theme.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/theme.js'); ?>"></script>
    <script src="/assets/js/firstpage.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/firstpage.js'); ?>"></script>
    <script src="/assets/js/gestor_archivos.js?v=<?php echo filemtime(__DIR__ . '/../assets/js/gestor_archivos.js'); ?>" defer></script>
</body>
</html>
