<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/PortalRepository.php';

function portal_tab_por_accion(string $action): string
{
    if (str_contains($action, 'equipo')) {
        return 'equipos';
    }

    if (str_contains($action, 'usuario')) {
        return 'usuarios';
    }

    if (str_contains($action, 'materia') || str_contains($action, 'seccion')) {
        return 'academico';
    }

    return 'reservas';
}

$allowedTabs = RolePolicy::allowedTabs();
$requestedTab = (string) ($_GET['tab'] ?? 'reservas');
if ($requestedTab !== '' && !in_array($requestedTab, $allowedTabs, true)) {
    if (in_array($requestedTab, ['reservas', 'equipos', 'usuarios', 'academico'], true)) {
        flash('warning', 'No tiene permisos para acceder a esa sección.');
        redirect('index.php?tab=reservas');
    }
    $requestedTab = 'reservas';
}
$tab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'reservas';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_guard('index.php');

    $action = (string) ($_POST['accion'] ?? '');
    $tab = portal_tab_por_accion($action);

    try {
        $reservationService = new ReservationService();
        $inventoryService = new InventoryService();
        $userService = new UserService();

        switch ($action) {
            case 'crear_reserva':
                $tab = 'reservas';
                $reservationService->crear($_POST);
                flash('success', 'Reserva creada y equipo asignado.');
                break;

            case 'actualizar_reserva':
                $tab = 'reservas';
                $reservationService->actualizar((int) ($_POST['id_reserva'] ?? 0), $_POST);
                flash('success', 'Reserva actualizada.');
                break;

            case 'finalizar_reserva':
                $tab = 'reservas';
                $reservationService->finalizar((int) ($_POST['id_reserva'] ?? 0));
                flash('success', 'Reserva finalizada y equipo liberado.');
                break;

            case 'cancelar_reserva':
                $tab = 'reservas';
                $reservationService->cancelar((int) ($_POST['id_reserva'] ?? 0));
                flash('success', 'Reserva cancelada y equipo liberado.');
                break;

            case 'eliminar_reserva':
                $tab = 'reservas';
                $reservationService->eliminar((int) ($_POST['id_reserva'] ?? 0));
                flash('success', 'Reserva eliminada.');
                break;

            case 'crear_equipo':
                $tab = 'equipos';
                $inventoryService->crearEquipo($_POST);
                flash('success', 'Equipo registrado con estado Disponible.');
                break;

            case 'actualizar_equipo':
                $tab = 'equipos';
                $inventoryService->actualizarEquipo((int) ($_POST['id_equipo'] ?? 0), $_POST);
                flash('success', 'Equipo actualizado.');
                break;

            case 'eliminar_equipo':
                $tab = 'equipos';
                $inventoryService->eliminarEquipo((int) ($_POST['id_equipo'] ?? 0));
                flash('success', 'Equipo eliminado.');
                break;

            case 'crear_usuario':
                $tab = 'usuarios';
                $userService->crear($_POST);
                flash('success', 'Usuario creado.');
                break;

            case 'actualizar_usuario':
                $tab = 'usuarios';
                $updatedId = (int) ($_POST['id_usuario'] ?? 0);
                $userService->actualizar($updatedId, $_POST);
                if ($updatedId === (int) usuario_id()) {
                    AuthService::refreshSession($updatedId);
                }
                flash('success', 'Usuario actualizado.');
                break;

            case 'eliminar_usuario':
                $tab = 'usuarios';
                $userService->eliminar((int) ($_POST['id_usuario'] ?? 0));
                flash('success', 'Usuario eliminado.');
                break;

            case 'crear_materia':
                $tab = 'academico';
                $inventoryService->crearMateria($_POST);
                flash('success', 'Materia creada exitosamente.');
                break;

            case 'actualizar_materia':
                $tab = 'academico';
                $inventoryService->actualizarMateria((int) ($_POST['id_materia'] ?? 0), $_POST);
                flash('success', 'Materia actualizada.');
                break;

            case 'eliminar_materia':
                $tab = 'academico';
                $inventoryService->eliminarMateria((int) ($_POST['id_materia'] ?? 0));
                flash('success', 'Materia eliminada exitosamente.');
                break;

            case 'crear_seccion':
                $tab = 'academico';
                $inventoryService->crearSeccion($_POST);
                flash('success', 'Sección creada exitosamente.');
                break;

            case 'actualizar_seccion':
                $tab = 'academico';
                $inventoryService->actualizarSeccion((int) ($_POST['id_seccion'] ?? 0), $_POST);
                flash('success', 'Sección actualizada.');
                break;

            case 'eliminar_seccion':
                $tab = 'academico';
                $inventoryService->eliminarSeccion((int) ($_POST['id_seccion'] ?? 0));
                flash('success', 'Sección eliminada exitosamente.');
                break;

            default:
                throw new InvalidArgumentException('Acción no reconocida.');
        }

        ReservationService::invalidarCacheVencimientos();
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_parity_cache']);
        }
    } catch (InvalidArgumentException $validationError) {
        flash('danger', $validationError->getMessage());
    } catch (PDOException $databaseError) {
        registrar_error($databaseError, 'panel: ' . $action);

        if (es_error_duplicado($databaseError)) {
            flash('danger', 'La cédula, el correo o el código ya están registrados.');
        } elseif (es_error_llave_foranea($databaseError)) {
            flash('danger', 'El registro está relacionado con otros datos y no puede completarse la operación.');
        } else {
            flash('danger', 'No fue posible guardar los cambios en ambos motores de base de datos.');
        }
    } catch (Throwable $error) {
        registrar_error($error, 'panel: ' . $action);
        flash('danger', 'No fue posible completar la operación.');
    }

    if (!in_array($tab, $allowedTabs, true)) {
        $tab = 'reservas';
    }

    redirect('index.php?tab=' . urlencode($tab));
}

$currentUser = current_user();
$filters = limpiar_filtros_reserva($_GET);
$repository = new PortalRepository();
ReservationService::sincronizarSiCorresponde($repository->engine(), 30);
$kpis = $repository->kpis($currentUser);
$reservations = $repository->reservas($filters, $currentUser);
$equipment = $repository->equipos();
$canViewDirectory = RolePolicy::canViewDirectory($currentUser);
$canViewAcademic = RolePolicy::can('academico.ver', $currentUser);
$canManageAcademic = RolePolicy::can('academico.gestionar', $currentUser);
$canAssignOthers = RolePolicy::can('reservas.asignar_todos', $currentUser)
    || RolePolicy::can('reservas.asignar_estudiantes', $currentUser);
$reservationLimits = RolePolicy::reservationLimits($currentUser);
$maxDaysReserva = (int) ($reservationLimits['max_dias_futuro'] ?? RESERVA_MAX_DIAS_FUTURO);
$maxActivasReserva = $reservationLimits['max_activas'] ?? null;

$users = $canViewDirectory ? $repository->usuarios($currentUser) : [];
$catalogosBase = $repository->catalogosBase();
$roles = $catalogosBase['roles'];
$rolesGestionables = array_values(array_filter(
    $roles,
    static fn (array $role): bool => RolePolicy::canManageRole((string) $role['nombre_rol'])
));
$canCreateUsers = RolePolicy::canManageUsers();
$canManageEquipment = RolePolicy::canManageEquipment();
$categories = $catalogosBase['categorias'];
$subjects = $repository->materias();
$sections = $repository->secciones();
$days = $catalogosBase['dias'];
if (RolePolicy::isAdmin($currentUser)) {
    $userOptions = $users;
} elseif (RolePolicy::isDocente($currentUser)) {
    $userOptions = array_merge([[
        'id_usuario' => (int) ($currentUser['id'] ?? 0),
        'cedula' => (string) ($currentUser['cedula'] ?? ''),
        'nombre' => (string) ($currentUser['nombre'] ?? ''),
        'apellido' => (string) ($currentUser['apellido'] ?? ''),
        'bloqueado' => false,
        'nombre_rol' => (string) ($currentUser['nombre_rol'] ?? 'Docente'),
    ]], $users);
} else {
    $userOptions = [];
}
$equipmentOptions = $equipment;
$equiposOperativos = [];
$equiposInoperativos = [];
foreach ($equipmentOptions as $option) {
    if (in_array($option['estado'], ['Fuera de servicio', 'Mantenimiento'], true)) {
        $equiposInoperativos[] = $option;
    } else {
        $equiposOperativos[] = $option;
    }
}
$readingEngine = $repository->engineLabel();

$defaultRoleId = 0;
foreach ($rolesGestionables as $role) {
    if ($role['nombre_rol'] === 'Estudiante') {
        $defaultRoleId = (int) $role['id_rol'];
        break;
    }
}
if ($defaultRoleId === 0 && $rolesGestionables !== []) {
    $defaultRoleId = (int) $rolesGestionables[0]['id_rol'];
}

$createMeta = [
    'reservas' => ['target' => '#modalNuevaReserva', 'label' => 'Nueva reserva', 'icon' => 'bi-calendar-plus'],
    'equipos' => ['target' => '#modalNuevoEquipo', 'label' => 'Nuevo equipo', 'icon' => 'bi-pc-display'],
    'usuarios' => ['target' => '#modalNuevoUsuario', 'label' => RolePolicy::isDocente() ? 'Nuevo estudiante' : 'Nuevo usuario', 'icon' => 'bi-person-plus'],
    'academico' => ['target' => '#modalNuevaMateria', 'label' => 'Nueva materia', 'icon' => 'bi-plus-lg'],
][$tab];

$createDisabled = ($tab === 'usuarios' && !$canCreateUsers)
    || ($tab === 'equipos' && !$canManageEquipment)
    || ($tab === 'academico');

$pageTitle = 'Panel de control';
$activeNav = 'dashboard';
$pageScripts = ['assets/js/dashboard.js'];

require __DIR__ . '/includes/header.php';
?>

<?php
$horaActual = date('H:i:s');
$turnoActivo = 'Fuera de turno';
$horarioTurno = rango_horario('07:00:00', '22:00:00');
$enServicio = false;

foreach (TURNOS_SECCION as $tNombre => $tConf) {
    if ($horaActual >= $tConf['inicio'] && $horaActual < $tConf['fin']) {
        $turnoActivo = 'Turno ' . $tNombre;
        $horarioTurno = turno_info($tNombre)['label'] ?? $tConf['label'];
        $enServicio = true;
        break;
    }
}
?>
<div class="page-heading">
    <h1>Panel de control</h1>
</div>

<?php
$reservasActivas = (int) $kpis['reservas_activas'];
$equiposLibres = (int) $kpis['equipos_disponibles'];
$equiposEnUso = (int) ($kpis['equipos_en_uso'] ?? 0);
$equiposMant = (int) ($kpis['equipos_mantenimiento'] ?? 0);
$equiposFuera = (int) ($kpis['equipos_fuera_servicio'] ?? 0);
$equiposTotal = (int) $kpis['equipos_total'];

$pctDisp = $equiposTotal > 0 ? round(($equiposLibres / $equiposTotal) * 100, 2) : 0;
$pctUso = $equiposTotal > 0 ? round(($equiposEnUso / $equiposTotal) * 100, 2) : 0;
$pctMant = $equiposTotal > 0 ? round(($equiposMant / $equiposTotal) * 100, 2) : 0;
$pctFuera = $equiposTotal > 0 ? round(($equiposFuera / $equiposTotal) * 100, 2) : 0;
?>
<div class="bento-grid">
    <article class="bento-card bento-hero">
        <div class="bento-content">
            <div class="bento-card-header justify-content-between">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <span class="bento-icon-badge text-primary"><i class="bi bi-calendar2-check" aria-hidden="true"></i></span>
                    <span class="bento-card-label">
                        <?php if (RolePolicy::isEstudiante()): ?>
                            Mis reservas
                        <?php elseif (RolePolicy::isDocente()): ?>
                            Reservas académicas
                        <?php else: ?>
                            Reservas
                        <?php endif; ?>
                    </span>
                </div>
                <?php if ($reservasActivas > 0): ?>
                    <span class="bento-tag"><span class="status-dot-pulse" aria-hidden="true"></span> En curso</span>
                <?php else: ?>
                    <span class="bento-tag is-idle"><span class="status-dot-idle" aria-hidden="true"></span> Sin sesiones</span>
                <?php endif; ?>
            </div>
            <div class="bento-metric-single">
                <div class="bento-metric-group">
                    <span class="bento-value"><?= $reservasActivas ?></span>
                    <span class="bento-title">activas</span>
                </div>
                <span class="bento-subtext">
                    <?php if (RolePolicy::isEstudiante()): ?>
                        Cupo: <?= $reservasActivas ?> / <?= (int) $maxActivasReserva ?> activas
                    <?php elseif (RolePolicy::isDocente()): ?>
                        Propias y de estudiantes
                    <?php else: ?>
                        Sesiones activas del laboratorio
                    <?php endif; ?>
                </span>
            </div>
            <div class="bento-footer-stat">
                <span class="bento-subtext">Historial</span>
                <span class="bento-pill"><?= (int) $kpis['reservas_total'] ?> total</span>
            </div>
        </div>
    </article>

    <article class="bento-card bento-equipos">
        <div class="bento-content">
            <div class="bento-card-header">
                <span class="bento-icon-badge text-emerald"><i class="bi bi-pc-display" aria-hidden="true"></i></span>
                <span class="bento-card-label">Equipos</span>
            </div>
            <div class="bento-metric-single">
                <span class="bento-value"><?= $equiposLibres ?> <small class="bento-value-den">/ <?= $equiposTotal ?></small></span>
                <span class="bento-subtext">Disponibles para reserva</span>
            </div>
            <div class="bento-inventory-foot">
                <div class="inventory-bar" role="img"
                     aria-label="Distribución de equipos: <?= $equiposLibres ?> disponibles, <?= $equiposEnUso ?> en uso, <?= $equiposMant ?> en mantenimiento, <?= $equiposFuera ?> fuera de servicio">
                    <?php if ($equiposLibres > 0): ?>
                        <span class="inventory-seg seg-available" style="width: <?= $pctDisp ?>%;" title="Disponible: <?= $equiposLibres ?>"></span>
                    <?php endif; ?>
                    <?php if ($equiposEnUso > 0): ?>
                        <span class="inventory-seg seg-in-use" style="width: <?= $pctUso ?>%;" title="En uso: <?= $equiposEnUso ?>"></span>
                    <?php endif; ?>
                    <?php if ($equiposMant > 0): ?>
                        <span class="inventory-seg seg-maintenance" style="width: <?= $pctMant ?>%;" title="Mantenimiento: <?= $equiposMant ?>"></span>
                    <?php endif; ?>
                    <?php if ($equiposFuera > 0): ?>
                        <span class="inventory-seg seg-offline" style="width: <?= $pctFuera ?>%;" title="Fuera de servicio: <?= $equiposFuera ?>"></span>
                    <?php endif; ?>
                </div>
                <div class="inventory-legend mt-2">
                    <span class="inv-leg-item<?= $equiposLibres === 0 ? ' is-zero' : '' ?>">
                        <span class="inv-dot seg-available" aria-hidden="true"></span>
                        <span>Disp.</span> <strong><?= $equiposLibres ?></strong>
                    </span>
                    <span class="inv-leg-item<?= $equiposEnUso === 0 ? ' is-zero' : '' ?>">
                        <span class="inv-dot seg-in-use" aria-hidden="true"></span>
                        <span>Uso</span> <strong><?= $equiposEnUso ?></strong>
                    </span>
                    <span class="inv-leg-item<?= $equiposMant === 0 ? ' is-zero' : '' ?>">
                        <span class="inv-dot seg-maintenance" aria-hidden="true"></span>
                        <span>Mant.</span> <strong><?= $equiposMant ?></strong>
                    </span>
                    <span class="inv-leg-item<?= $equiposFuera === 0 ? ' is-zero' : '' ?>">
                        <span class="inv-dot seg-offline" aria-hidden="true"></span>
                        <span>Fuera</span> <strong><?= $equiposFuera ?></strong>
                    </span>
                </div>
            </div>
        </div>
    </article>

    <?php if (RolePolicy::isEstudiante()): ?>
        <article class="bento-card bento-usuarios">
            <div class="bento-content">
                <div class="bento-card-header">
                    <span class="bento-icon-badge text-indigo"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
                    <span class="bento-card-label">Mi historial</span>
                </div>
                <div class="bento-metric-single">
                    <span class="bento-value"><?= (int) $kpis['finalizadas_total'] ?></span>
                    <span class="bento-subtext">Prácticas finalizadas</span>
                </div>
                <div class="bento-footer-stat">
                    <span class="bento-subtext">Anticipación máx.</span>
                    <span class="bento-pill"><?= (int) $maxDaysReserva ?> días</span>
                </div>
            </div>
        </article>
    <?php else: ?>
        <article class="bento-card bento-usuarios">
            <div class="bento-content">
                <div class="bento-card-header">
                    <span class="bento-icon-badge text-indigo"><i class="bi bi-people" aria-hidden="true"></i></span>
                    <span class="bento-card-label"><?= RolePolicy::isDocente() ? 'Estudiantes' : 'Usuarios' ?></span>
                </div>
                <div class="bento-metric-single">
                    <span class="bento-value"><?= (int) $kpis['usuarios_activos'] ?></span>
                    <span class="bento-subtext">Cuentas activas</span>
                </div>
                <div class="bento-footer-stat">
                    <span class="bento-subtext"><?= RolePolicy::isDocente() ? 'Bajo supervisión' : 'Docentes y alumnos' ?></span>
                    <span class="bento-pill"><?= (int) $kpis['usuarios_total'] ?> <?= RolePolicy::isDocente() ? 'estudiantes' : 'usuarios' ?></span>
                </div>
            </div>
        </article>
    <?php endif; ?>

    <article class="bento-card bento-categorias">
        <div class="bento-content">
            <div class="bento-card-header">
                <span class="bento-icon-badge text-amber"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
                <span class="bento-card-label">Turno activo</span>
            </div>
            <div class="bento-metric-single">
                <span class="bento-value bento-value-text"><?= e($turnoActivo) ?></span>
                <span class="bento-subtext"><?= e($horarioTurno) ?></span>
            </div>
            <div class="bento-footer-stat">
                <span class="bento-subtext"><?= $enServicio ? 'En servicio' : 'En pausa' ?></span>
                <span class="bento-pill"><?= count($sections) ?> secciones</span>
            </div>
        </div>
    </article>
</div>

<section class="content-card">
    <div class="panel-head">
        <div class="module-tabs-wrapper">
            <ul class="nav entity-tabs" id="entityTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link entity-tab-btn<?= $tab === 'reservas' ? ' active' : '' ?>" id="tabReservas"
                            data-bs-toggle="tab" data-bs-target="#paneReservas" data-url-tab="reservas"
                            data-create-target="#modalNuevaReserva" data-create-label="Nueva reserva" data-create-icon="bi-calendar-plus"
                            type="button" role="tab" aria-controls="paneReservas" aria-selected="<?= $tab === 'reservas' ? 'true' : 'false' ?>">
                        <i class="bi bi-calendar3 tab-icon" aria-hidden="true"></i>
                        <span class="tab-title">Reservas</span>
                        <span class="tab-count"><?= (int) $kpis['reservas_total'] ?></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link entity-tab-btn<?= $tab === 'equipos' ? ' active' : '' ?>" id="tabEquipos"
                            data-bs-toggle="tab" data-bs-target="#paneEquipos" data-url-tab="equipos"
                            <?php if ($canManageEquipment): ?>
                            data-create-target="#modalNuevoEquipo" data-create-label="Nuevo equipo" data-create-icon="bi-pc-display"
                            <?php else: ?>
                            data-create-disabled="1"
                            <?php endif; ?>
                            type="button" role="tab" aria-controls="paneEquipos" aria-selected="<?= $tab === 'equipos' ? 'true' : 'false' ?>">
                        <i class="bi bi-pc-display tab-icon" aria-hidden="true"></i>
                        <span class="tab-title">Equipos</span>
                        <span class="tab-count"><?= (int) $kpis['equipos_total'] ?></span>
                    </button>
                </li>
                <?php if ($canViewDirectory): ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link entity-tab-btn<?= $tab === 'usuarios' ? ' active' : '' ?>" id="tabUsuarios"
                            data-bs-toggle="tab" data-bs-target="#paneUsuarios" data-url-tab="usuarios"
                            <?php if ($canCreateUsers): ?>
                            data-create-target="#modalNuevoUsuario" data-create-label="<?= RolePolicy::isDocente() ? 'Nuevo estudiante' : 'Nuevo usuario' ?>" data-create-icon="bi-person-plus"
                            <?php else: ?>
                            data-create-disabled="1"
                            <?php endif; ?>
                            type="button" role="tab" aria-controls="paneUsuarios" aria-selected="<?= $tab === 'usuarios' ? 'true' : 'false' ?>">
                        <i class="bi bi-people tab-icon" aria-hidden="true"></i>
                        <span class="tab-title"><?= RolePolicy::isDocente() ? 'Estudiantes' : 'Usuarios' ?></span>
                        <span class="tab-count"><?= (int) $kpis['usuarios_total'] ?></span>
                    </button>
                </li>
                <?php endif; ?>
                <?php if ($canViewAcademic): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link entity-tab-btn<?= $tab === 'academico' ? ' active' : '' ?>" id="tabAcademico"
                                data-bs-toggle="tab" data-bs-target="#paneAcademico" data-url-tab="academico"
                                data-create-disabled="1"
                                type="button" role="tab" aria-controls="paneAcademico" aria-selected="<?= $tab === 'academico' ? 'true' : 'false' ?>">
                            <i class="bi bi-mortarboard tab-icon" aria-hidden="true"></i>
                            <span class="tab-title">Materias y Secciones</span>
                            <span class="tab-count"><?= count($subjects) + count($sections) ?></span>
                        </button>
                    </li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="panel-actions">
            <button class="btn btn-primary<?= $createDisabled ? ' d-none' : '' ?>" type="button" id="btnCrear"
                    data-bs-toggle="modal" data-bs-target="<?= e($createMeta['target']) ?>">
                <i class="bi <?= e($createMeta['icon']) ?>" id="btnCrearIcon" aria-hidden="true"></i>
                <span id="btnCrearLabel"><?= e($createMeta['label']) ?></span>
            </button>
        </div>
    </div>

    <div class="tab-content" id="entityTabContent">
        <div class="tab-pane fade<?= $tab === 'reservas' ? ' show active' : '' ?>" id="paneReservas"
             role="tabpanel" aria-labelledby="tabReservas" tabindex="0">
            <div class="table-toolbar">
                <div class="status-pills-group" role="group" aria-label="Filtrar por estado">
                    <a href="<?= e(query_con_engine_actual(['tab' => 'reservas', 'estado' => null])) ?>"
                       class="status-pill-btn<?= ($filters['estado'] ?? '') === '' ? ' active' : '' ?>"
                       data-filter-status="">
                        Todas <span class="pill-count"><?= (int) $kpis['reservas_total'] ?></span>
                    </a>
                    <a href="<?= e(query_con_engine_actual(['tab' => 'reservas', 'estado' => 'Activa'])) ?>"
                       class="status-pill-btn is-active<?= ($filters['estado'] ?? '') === 'Activa' ? ' active' : '' ?>"
                       data-filter-status="Activa">
                        <span class="status-pip online" aria-hidden="true"></span> En curso <span class="pill-count"><?= (int) $kpis['reservas_activas'] ?></span>
                    </a>
                    <a href="<?= e(query_con_engine_actual(['tab' => 'reservas', 'estado' => 'Finalizada'])) ?>"
                       class="status-pill-btn is-finished<?= ($filters['estado'] ?? '') === 'Finalizada' ? ' active' : '' ?>"
                       data-filter-status="Finalizada">
                        <i class="bi bi-check2" aria-hidden="true"></i> Finalizadas <span class="pill-count"><?= (int) $kpis['finalizadas_total'] ?></span>
                    </a>
                    <?php $canceladasCount = max(0, (int) $kpis['reservas_total'] - (int) $kpis['reservas_activas'] - (int) $kpis['finalizadas_total']); ?>
                    <a href="<?= e(query_con_engine_actual(['tab' => 'reservas', 'estado' => 'Cancelada'])) ?>"
                       class="status-pill-btn is-cancelled<?= ($filters['estado'] ?? '') === 'Cancelada' ? ' active' : '' ?>"
                       data-filter-status="Cancelada">
                        <i class="bi bi-x-lg" aria-hidden="true"></i> Canceladas <span class="pill-count"><?= $canceladasCount ?></span>
                    </a>
                </div>

                <div class="toolbar-actions ms-auto">
                    <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#filtrosAvanzados" aria-expanded="<?= filtros_activos($filters) ? 'true' : 'false' ?>" aria-controls="filtrosAvanzados">
                        <i class="bi bi-sliders me-1" aria-hidden="true"></i>
                        <span>Filtros detallados</span>
                    </button>
                </div>
            </div>

            <div class="collapse<?= filtros_activos($filters) ? ' show' : '' ?>" id="filtrosAvanzados">
                <form class="filter-panel" id="filtrosReserva" method="get" action="index.php" data-filter-form="1">
                    <input type="hidden" name="tab" value="reservas">
                    <input type="hidden" name="estado" id="filtroEstadoInput" value="<?= e($filters['estado'] ?? '') ?>">
                    <div class="filter-grid<?= RolePolicy::isEstudiante() ? ' filter-grid-student' : '' ?>">
                        <?php if (!RolePolicy::isEstudiante()): ?>
                        <div>
                            <label class="form-label" for="f_cedula">Cédula</label>
                            <div class="search-wrap">
                                <i class="bi bi-person-vcard" aria-hidden="true"></i>
                                <input class="form-control" type="text" id="f_cedula" name="cedula"
                                       value="<?= e($filters['cedula']) ?>" placeholder="Cédula" maxlength="50" autocomplete="off">
                            </div>
                        </div>
                        <div>
                            <label class="form-label" for="f_nombre">Nombre</label>
                            <div class="search-wrap">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <input class="form-control" type="text" id="f_nombre" name="nombre"
                                       value="<?= e($filters['nombre']) ?>" placeholder="Nombre" maxlength="50" autocomplete="off">
                            </div>
                        </div>
                        <?php endif; ?>
                        <div>
                            <label class="form-label" for="f_categoria">Categoría</label>
                            <select class="form-select" id="f_categoria" name="categoria">
                                <option value="">Todas</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= e($category['nombre_categoria']) ?>"<?= selected_attr($filters['categoria'], $category['nombre_categoria']) ?>>
                                        <?= e($category['nombre_categoria']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="f_materia">Materia</label>
                            <select class="form-select" id="f_materia" name="materia">
                                <option value="">Todas</option>
                                <?php foreach ($subjects as $subject): ?>
                                    <option value="<?= e($subject['nombre_materia']) ?>"<?= selected_attr($filters['materia'], $subject['nombre_materia']) ?>>
                                        <?= e($subject['nombre_materia']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="f_dia">Día</label>
                            <select class="form-select" id="f_dia" name="dia">
                                <option value="">Todos</option>
                                <?php foreach ($days as $day): ?>
                                    <option value="<?= e($day['nombre_dia']) ?>"<?= selected_attr($filters['dia'], $day['nombre_dia']) ?>>
                                        <?= e($day['nombre_dia']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="f_seccion">Sección</label>
                            <select class="form-select" id="f_seccion" name="seccion">
                                <option value="">Todas</option>
                                <?php foreach ($sections as $section): ?>
                                    <option value="<?= e($section['codigo_seccion']) ?>"<?= selected_attr($filters['seccion'], $section['codigo_seccion']) ?>>
                                        <?= e($section['codigo_seccion']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="filter-actions">
                            <button class="btn btn-primary" type="submit" title="Filtrar">
                                <i class="bi bi-funnel" aria-hidden="true"></i>
                            </button>
                            <a class="btn btn-light" href="index.php?tab=reservas" id="limpiarFiltros" title="Limpiar filtros">
                                <i class="bi bi-eraser" aria-hidden="true"></i>
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table data-table align-middle">
                    <thead>
                    <tr>
                        <th style="width: 70px;">N.º</th>
                        <th>Usuario</th>
                        <th>Equipo y Categoría</th>
                        <th>Materia y Sección</th>
                        <th>Fecha y Horario</th>
                        <th>Estado</th>
                        <th class="text-end" style="width: 120px;">Acciones</th>
                    </tr>
                    </thead>
                    <tbody id="reservasBody">
                    <?php
                    $reservas = $reservations;
                    require __DIR__ . '/includes/partials/reservas_rows.php';
                    ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span><strong id="reservasVisibleCount"><?= count($reservations) ?></strong> <span id="reservasCountLabel"><?= filtros_activos($filters) ? 'coincidencias' : 'registros' ?></span></span>
            </div>
        </div>

        <div class="tab-pane fade<?= $tab === 'equipos' ? ' show active' : '' ?>" id="paneEquipos"
             role="tabpanel" aria-labelledby="tabEquipos" tabindex="0">
            <div class="filter-panel">
                <div class="local-search">
                    <label class="form-label" for="buscarEquipo">Buscar equipo</label>
                    <div class="search-wrap">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input class="form-control" type="search" id="buscarEquipo" placeholder="Código, nombre, categoría"
                               data-local-filter="tablaEquipos" data-count-target="equiposCount" maxlength="50" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table data-table align-middle" id="tablaEquipos">
                    <thead>
                    <tr>
                        <th>Código</th>
                        <th>Equipo</th>
                        <th>Categoría</th>
                        <th>Estado</th>
                        <th>Reservas</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($equipment === []): ?>
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-pc-display" aria-hidden="true"></i>
                                    <strong>Sin equipos registrados</strong>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($equipment as $item): ?>
                            <?php
                            $equipmentRecord = [
                                'id_equipo' => (int) $item['id_equipo'],
                                'codigo_inventario' => (string) $item['codigo_inventario'],
                                'nombre_equipo' => (string) $item['nombre_equipo'],
                                'estado' => (string) $item['estado'],
                                'id_categoria' => $item['id_categoria'] !== null ? (int) $item['id_categoria'] : '',
                            ];
                            $equipmentSearch = implode(' ', [
                                $item['codigo_inventario'],
                                $item['nombre_equipo'],
                                $item['nombre_categoria'] ?? '',
                                $item['estado'],
                            ]);
                            ?>
                            <tr data-search="<?= e($equipmentSearch) ?>">
                                <td><span class="code-chip"><?= e($item['codigo_inventario']) ?></span></td>
                                <td><strong><?= e($item['nombre_equipo']) ?></strong></td>
                                <td>
                                    <?php if (!empty($item['nombre_categoria'])): ?>
                                        <?= e($item['nombre_categoria']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= badge_estado_equipo($item['estado']) ?></td>
                                <td><span class="role-chip"><?= (int) $item['total_reservas'] ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <?php if ($canManageEquipment): ?>
                                            <?php if ($item['estado'] === 'En uso'): ?>
                                                <button class="btn-table" type="button" disabled
                                                        title="No se puede editar mientras esté en uso"
                                                        aria-label="No se puede editar mientras esté en uso <?= e($item['codigo_inventario']) ?>">
                                                    <i class="bi bi-lock" aria-hidden="true"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn-table" type="button"
                                                        data-bs-toggle="modal" data-bs-target="#modalEditarEquipo"
                                                        data-record="<?= json_attr($equipmentRecord) ?>"
                                                        data-modal-title="Editar equipo"
                                                        title="Editar equipo" aria-label="Editar equipo <?= e($item['codigo_inventario']) ?>">
                                                    <i class="bi bi-pencil" aria-hidden="true"></i>
                                                </button>
                                            <?php endif; ?>
                                            <form method="post" action="index.php" data-confirm="¿Eliminar este equipo?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="accion" value="eliminar_equipo">
                                                <input type="hidden" name="id_equipo" value="<?= (int) $item['id_equipo'] ?>">
                                                <button class="btn-table danger" type="submit" title="Eliminar equipo" aria-label="Eliminar equipo <?= e($item['codigo_inventario']) ?>">
                                                    <i class="bi bi-trash3" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <button class="btn-table" type="button" disabled title="Inventario solo lectura" aria-label="Inventario solo lectura">
                                                <i class="bi bi-lock" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr data-local-empty class="d-none">
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <strong>Sin coincidencias</strong>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span><strong id="equiposCount"><?= count($equipment) ?></strong> registros</span>
            </div>
        </div>

        <?php if ($canViewDirectory): ?>
        <div class="tab-pane fade<?= $tab === 'usuarios' ? ' show active' : '' ?>" id="paneUsuarios"
             role="tabpanel" aria-labelledby="tabUsuarios" tabindex="0">
            <div class="filter-panel">
                <div class="local-search">
                    <label class="form-label" for="buscarUsuario">Buscar usuario</label>
                    <div class="search-wrap">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input class="form-control" type="search" id="buscarUsuario" placeholder="Cédula, nombre, correo, rol"
                               data-local-filter="tablaUsuarios" data-count-target="usuariosCount" maxlength="50" autocomplete="off">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table data-table align-middle" id="tablaUsuarios">
                    <thead>
                    <tr>
                        <th>Cédula</th>
                        <th>Usuario</th>
                        <th>Teléfono</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Reservas</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($users === []): ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-people" aria-hidden="true"></i>
                                    <strong>Sin usuarios registrados</strong>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $userItem): ?>
                            <?php
                            $blocked = valor_bool($userItem['bloqueado']);
                            $userRecord = [
                                'id_usuario' => (int) $userItem['id_usuario'],
                                'cedula' => (string) $userItem['cedula'],
                                'nombre' => (string) $userItem['nombre'],
                                'apellido' => (string) $userItem['apellido'],
                                'correo' => (string) $userItem['correo'],
                                'telefono' => (string) $userItem['telefono'],
                                'id_rol' => (int) $userItem['id_rol'],
                                'bloqueado' => $blocked ? '1' : '0',
                            ];
                            $userSearch = implode(' ', [
                                $userItem['cedula'],
                                $userItem['nombre'],
                                $userItem['apellido'],
                                $userItem['correo'],
                                $userItem['telefono'],
                                $userItem['nombre_rol'],
                                $blocked ? 'bloqueado' : 'activo',
                            ]);
                            $isSelf = (int) $userItem['id_usuario'] === usuario_id();
                            $canEditItem = RolePolicy::canEditUser($userItem);
                            $canDeleteItem = RolePolicy::canDeleteUser($userItem);
                            ?>
                            <tr data-search="<?= e($userSearch) ?>">
                                <td><span class="code-chip"><?= e($userItem['cedula']) ?></span></td>
                                <td>
                                    <div class="cell-stack">
                                        <strong><?= e($userItem['nombre'] . ' ' . $userItem['apellido']) ?></strong>
                                        <small><?= e($userItem['correo']) ?></small>
                                    </div>
                                </td>
                                <td><?= e($userItem['telefono']) ?></td>
                                <td><?= badge_rol((string) $userItem['nombre_rol']) ?></td>
                                <td><?= badge_bloqueo($userItem['bloqueado']) ?></td>
                                <td><span class="role-chip"><?= (int) $userItem['total_reservas'] ?></span></td>
                                <td>
                                    <div class="table-actions">
                                        <?php if ($canEditItem): ?>
                                            <button class="btn-table" type="button"
                                                    data-bs-toggle="modal" data-bs-target="#modalEditarUsuario"
                                                    data-record="<?= json_attr($userRecord) ?>"
                                                    data-modal-title="Editar usuario"
                                                    title="Editar usuario" aria-label="Editar usuario <?= e($userItem['cedula']) ?>">
                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                        <?php if ($canDeleteItem): ?>
                                            <form method="post" action="index.php" data-confirm="¿Eliminar este usuario?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="accion" value="eliminar_usuario">
                                                <input type="hidden" name="id_usuario" value="<?= (int) $userItem['id_usuario'] ?>">
                                                <button class="btn-table danger" type="submit" title="Eliminar usuario" aria-label="Eliminar usuario <?= e($userItem['cedula']) ?>">
                                                    <i class="bi bi-trash3" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        <?php elseif ($isSelf): ?>
                                            <button class="btn-table" type="button" disabled title="Cuenta activa" aria-label="Cuenta activa">
                                                <i class="bi bi-person-check" aria-hidden="true"></i>
                                            </button>
                                        <?php else: ?>
                                            <button class="btn-table" type="button" disabled title="Sin permiso de gestión" aria-label="Sin permiso de gestión">
                                                <i class="bi bi-lock" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr data-local-empty class="d-none">
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-search" aria-hidden="true"></i>
                                    <strong>Sin coincidencias</strong>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span><strong id="usuariosCount"><?= count($users) ?></strong> registros</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canViewAcademic): ?>
        <div class="tab-pane fade<?= $tab === 'academico' ? ' show active' : '' ?>" id="paneAcademico"
             role="tabpanel" aria-labelledby="tabAcademico" tabindex="0">
            <div class="p-3 p-md-4">
                <div class="row g-4">
                    <!-- Tarjeta Materias -->
                    <div class="col-lg-6">
                        <div class="card academic-card h-100">
                            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-book-half text-primary fs-5" aria-hidden="true"></i>
                                    <h2 class="h6 mb-0 fw-bold">Materias</h2>
                                    <span class="count-pill"><?= count($subjects) ?></span>
                                </div>
                                <?php if ($canManageAcademic): ?>
                                    <button class="btn btn-sm btn-primary" type="button"
                                            data-bs-toggle="modal" data-bs-target="#modalNuevaMateria">
                                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nueva materia
                                    </button>
                                <?php else: ?>
                                    <span class="code-chip text-muted">Solo consulta</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table data-table align-middle mb-0">
                                        <thead>
                                        <tr>
                                            <th>Código</th>
                                            <th>Nombre</th>
                                            <th>Trayecto</th>
                                            <th>Reservas</th>
                                            <?php if ($canManageAcademic): ?>
                                                <th class="text-end">Acciones</th>
                                            <?php endif; ?>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php if ($subjects === []): ?>
                                            <tr>
                                                <td colspan="<?= $canManageAcademic ? '5' : '4' ?>" class="text-center text-muted py-4">Sin materias registradas</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($subjects as $sItem): ?>
                                                <?php
                                                $sRecord = [
                                                    'id_materia' => (int) $sItem['id_materia'],
                                                    'codigo_materia' => (string) $sItem['codigo_materia'],
                                                    'nombre_materia' => (string) $sItem['nombre_materia'],
                                                    'trayecto' => trayecto_normalizado((string) $sItem['trayecto']),
                                                ];
                                                ?>
                                                <tr>
                                                    <td><span class="code-chip"><?= e($sItem['codigo_materia']) ?></span></td>
                                                    <td><strong><?= e($sItem['nombre_materia']) ?></strong></td>
                                                    <td><span class="trayecto-chip"><?= e($sItem['trayecto']) ?></span></td>
                                                    <td><span class="role-chip"><?= (int) ($sItem['total_reservas'] ?? 0) ?></span></td>
                                                    <?php if ($canManageAcademic): ?>
                                                    <td>
                                                        <div class="table-actions">
                                                            <button class="btn-table" type="button"
                                                                    data-bs-toggle="modal" data-bs-target="#modalEditarMateria"
                                                                    data-record="<?= json_attr($sRecord) ?>"
                                                                    data-modal-title="Editar materia"
                                                                    title="Editar materia" aria-label="Editar materia <?= e($sItem['codigo_materia']) ?>">
                                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                                            </button>
                                                            <form method="post" action="index.php" data-confirm="¿Eliminar esta materia?">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="accion" value="eliminar_materia">
                                                                <input type="hidden" name="id_materia" value="<?= (int) $sItem['id_materia'] ?>">
                                                                <button class="btn-table danger" type="submit" title="Eliminar materia" aria-label="Eliminar materia <?= e($sItem['codigo_materia']) ?>">
                                                                    <i class="bi bi-trash3" aria-hidden="true"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tarjeta Secciones -->
                    <div class="col-lg-6">
                        <div class="card academic-card h-100">
                            <div class="card-header py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi bi-people-fill text-success fs-5" aria-hidden="true"></i>
                                    <h2 class="h6 mb-0 fw-bold">Secciones</h2>
                                    <span class="count-pill count-pill-success"><?= count($sections) ?></span>
                                </div>
                                <?php if ($canManageAcademic): ?>
                                    <button class="btn btn-sm btn-primary" type="button"
                                            data-bs-toggle="modal" data-bs-target="#modalNuevaSeccion">
                                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nueva sección
                                    </button>
                                <?php else: ?>
                                    <span class="code-chip text-muted">Solo consulta</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table data-table align-middle mb-0">
                                        <thead>
                                        <tr>
                                            <th>Código</th>
                                            <th>Turno</th>
                                            <th>Horario permitido</th>
                                            <th>Reservas</th>
                                            <?php if ($canManageAcademic): ?>
                                                <th class="text-end">Acciones</th>
                                            <?php endif; ?>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php if ($sections === []): ?>
                                            <tr>
                                                <td colspan="<?= $canManageAcademic ? '5' : '4' ?>" class="text-center text-muted py-4">Sin secciones registradas</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($sections as $secItem): ?>
                                                <?php
                                                $tInfo = turno_info((string) $secItem['turno']);
                                                $secRecord = [
                                                    'id_seccion' => (int) $secItem['id_seccion'],
                                                    'codigo_seccion' => (string) $secItem['codigo_seccion'],
                                                    'turno' => turno_normalizado((string) $secItem['turno']),
                                                ];
                                                ?>
                                                <tr>
                                                    <td><span class="code-chip"><?= e($secItem['codigo_seccion']) ?></span></td>
                                                    <td><?= badge_turno((string) $secItem['turno']) ?></td>
                                                    <td><small class="text-muted"><i class="bi bi-clock me-1"></i><?= e($tInfo['label'] ?? '') ?></small></td>
                                                    <td><span class="role-chip"><?= (int) ($secItem['total_reservas'] ?? 0) ?></span></td>
                                                    <?php if ($canManageAcademic): ?>
                                                    <td>
                                                        <div class="table-actions">
                                                            <button class="btn-table" type="button"
                                                                    data-bs-toggle="modal" data-bs-target="#modalEditarSeccion"
                                                                    data-record="<?= json_attr($secRecord) ?>"
                                                                    data-modal-title="Editar sección"
                                                                    title="Editar sección" aria-label="Editar sección <?= e($secItem['codigo_seccion']) ?>">
                                                                <i class="bi bi-pencil" aria-hidden="true"></i>
                                                            </button>
                                                            <form method="post" action="index.php" data-confirm="¿Eliminar esta sección?">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="accion" value="eliminar_seccion">
                                                                <input type="hidden" name="id_seccion" value="<?= (int) $secItem['id_seccion'] ?>">
                                                                <button class="btn-table danger" type="submit" title="Eliminar sección" aria-label="Eliminar sección <?= e($secItem['codigo_seccion']) ?>">
                                                                    <i class="bi bi-trash3" aria-hidden="true"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-footer">
                <span><strong><?= count($subjects) ?></strong> materias · <strong><?= count($sections) ?></strong> secciones</span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php
require __DIR__ . '/includes/partials/modals_reservas.php';
require __DIR__ . '/includes/partials/modals_equipos.php';
require __DIR__ . '/includes/partials/modals_usuarios.php';
require __DIR__ . '/includes/partials/modals_academico.php';
require __DIR__ . '/includes/footer.php';
?>
