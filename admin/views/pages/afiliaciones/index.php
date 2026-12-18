<?php
$h = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="afiliaciones-page">
    <div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="admin-page-title mb-1">Preafiliaciones y afiliaciones</h3>
            <p class="admin-page-description mb-0">Registro de personas, solicitudes, consentimiento del equipo y revisión institucional.</p>
        </div>
        <span class="badge text-bg-primary"><i class="bi bi-shield-check me-1"></i> Revisión y autorización por etapas</span>
    </div>

    <?php if (in_array($rolActual, ['LIGA', 'ORGANISMO'], true)): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Solicitudes de preafiliación enviadas por equipos</h5>
                <p class="text-muted small">Revisa las solicitudes iniciadas por los equipos de tus ligas. Al aprobar, se abre un trámite que todavía requiere revisión institucional final.</p>
                <?php if (empty($pendientesRevision)): ?>
                    <div class="alert alert-light border mb-0">No hay solicitudes de equipos pendientes de revisión.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Persona</th><th>Rol</th><th>Equipo</th><th>Liga / temporada</th><th>Solicitada</th><th>Decisión</th></tr></thead>
                            <tbody>
                            <?php foreach ($pendientesRevision as $p): ?>
                                <?php $participacionVigente = $p['estado_participacion'] === 'activo' && $p['estado_vinculo'] === 'activo' && $p['estado_temporada'] === 'activa' && ($p['estado_liga'] ?? 'activo') === 'activo' && (int) $p['es_actual'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h(trim($p['nombres'].' '.$p['apellido_paterno'].' '.$p['apellido_materno'])) ?></td>
                                    <td><?= $h($p['rol_funcional']) ?></td>
                                    <td><?= $h($p['equipo']) ?></td>
                                    <td><?= $h($p['liga'].' · '.$p['temporada']) ?></td>
                                    <td><?= $h($p['created_at']) ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if ($participacionVigente): ?>
                                                <form method="post" action="index.php?page=afiliaciones&action=resolverSolicitudEquipo" class="afiliacion-accion">
                                                    <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                    <input type="hidden" name="solicitud_id" value="<?= (int)$p['id'] ?>">
                                                    <input type="hidden" name="decision" value="aprobar">
                                                    <button class="btn btn-sm btn-success" type="submit">Aprobar</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning align-self-center">Temporada no vigente</span>
                                            <?php endif; ?>
                                            <form method="post" action="index.php?page=afiliaciones&action=resolverSolicitudEquipo" class="afiliacion-accion d-flex gap-1">
                                                <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                <input type="hidden" name="solicitud_id" value="<?= (int)$p['id'] ?>">
                                                <input type="hidden" name="decision" value="rechazar">
                                                <input class="form-control form-control-sm" name="motivo" maxlength="255" required placeholder="Motivo">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Rechazar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Afiliaciones pendientes de revisión final</h5>
                <p class="text-muted small">Activa oficialmente solo después de comprobar los requisitos y documentos correspondientes.</p>
                <?php if (empty($tramitesPendientes)): ?>
                    <div class="alert alert-light border mb-0">No hay afiliaciones pendientes de revisión final.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Persona</th><th>Rol</th><th>Equipo</th><th>Liga / temporada</th><th>Decisión</th></tr></thead>
                            <tbody>
                            <?php foreach ($tramitesPendientes as $t): ?>
                                <?php $participacionVigente = $t['estado_participacion'] === 'activo' && $t['estado_vinculo'] === 'activo' && $t['estado_temporada'] === 'activa' && ($t['estado_liga'] ?? 'activo') === 'activo' && (int) $t['es_actual'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h(trim($t['nombres'].' '.$t['apellido_paterno'].' '.$t['apellido_materno'])) ?></td>
                                    <td><?= $h($t['rol_funcional']) ?></td>
                                    <td><?= $h($t['equipo']) ?></td>
                                    <td><?= $h($t['liga'].' · '.$t['temporada']) ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if ($participacionVigente): ?>
                                                <form method="post" action="index.php?page=afiliaciones&action=resolverTramiteAfiliacion" class="afiliacion-accion">
                                                    <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                    <input type="hidden" name="afiliacion_id" value="<?= (int)$t['afiliacion_id'] ?>">
                                                    <input type="hidden" name="decision" value="activar">
                                                    <button class="btn btn-sm btn-success" type="submit">Activar afiliación</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning align-self-center">Temporada no vigente</span>
                                            <?php endif; ?>
                                            <form method="post" action="index.php?page=afiliaciones&action=resolverTramiteAfiliacion" class="afiliacion-accion d-flex gap-1">
                                                <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                <input type="hidden" name="afiliacion_id" value="<?= (int)$t['afiliacion_id'] ?>">
                                                <input type="hidden" name="decision" value="rechazar">
                                                <input class="form-control form-control-sm" name="motivo" maxlength="500" required placeholder="Motivo">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Rechazar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($rolActual === 'EQUIPO'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Solicitudes que requieren autorización de tu equipo</h5>
                <p class="text-muted small">La liga, el organismo o su supervisor pueden solicitar tu consentimiento antes de iniciar una preafiliación.</p>
                <?php if (empty($pendientes)): ?>
                    <div class="alert alert-light border mb-0">No tienes solicitudes pendientes de autorización.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Persona</th><th>Rol</th><th>Liga</th><th>Temporada</th><th>Solicitó</th><th>Decisión</th></tr></thead>
                            <tbody>
                            <?php foreach ($pendientes as $p): ?>
                                <?php $participacionVigente = $p['estado_participacion'] === 'activo' && $p['estado_vinculo'] === 'activo' && $p['estado_temporada'] === 'activa' && ($p['estado_liga'] ?? 'activo') === 'activo' && (int) $p['es_actual'] === 1; ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h(trim($p['nombres'].' '.$p['apellido_paterno'].' '.$p['apellido_materno'])) ?></td>
                                    <td><?= $h($p['rol_funcional']) ?></td>
                                    <td><?= $h($p['liga']) ?></td>
                                    <td><?= $h($p['temporada']) ?></td>
                                    <td><?= $h($p['rol_solicitante']) ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if ($participacionVigente): ?>
                                                <form method="post" action="index.php?page=afiliaciones&action=responder" class="afiliacion-accion">
                                                    <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                    <input type="hidden" name="solicitud_id" value="<?= (int)$p['id'] ?>">
                                                    <input type="hidden" name="decision" value="aprobar">
                                                    <button class="btn btn-sm btn-success" type="submit">Autorizar</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning align-self-center">Temporada no vigente</span>
                                            <?php endif; ?>
                                            <form method="post" action="index.php?page=afiliaciones&action=responder" class="afiliacion-accion d-flex gap-1">
                                                <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                                <input type="hidden" name="solicitud_id" value="<?= (int)$p['id'] ?>">
                                                <input type="hidden" name="decision" value="rechazar">
                                                <input class="form-control form-control-sm" name="motivo" maxlength="255" required placeholder="Motivo">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Rechazar</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Historial de preafiliaciones de tu equipo</h5>
                <p class="text-muted small">Consulta el estado de las solicitudes que tu equipo inició o autorizó.</p>
                <?php if (empty($solicitudesPropias)): ?>
                    <div class="alert alert-light border mb-0">Todavía no hay solicitudes registradas.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Persona</th><th>Rol</th><th>Liga / temporada</th><th>Estado de solicitud</th><th>Afiliación</th><th>Observaciones</th></tr></thead>
                            <tbody>
                            <?php foreach ($solicitudesPropias as $s): ?>
                                <?php
                                    $estadoAfiliacion = $s['estado_afiliacion'] ?? '';
                                    $estadoTramite = $s['estado_tramite'] ?? '';
                                    if ($s['estado'] === 'rechazada' || $estadoTramite === 'rechazado') {
                                        $estadoSolicitud = $estadoTramite === 'rechazado' ? 'Rechazada en revisión' : 'Rechazada';
                                        $colorSolicitud = 'danger';
                                    } elseif ($estadoAfiliacion === 'activa') {
                                        $estadoSolicitud = 'Afiliación oficial';
                                        $colorSolicitud = 'success';
                                    } elseif ($estadoTramite === 'en_proceso') {
                                        $estadoSolicitud = 'En revisión institucional';
                                        $colorSolicitud = 'warning';
                                    } elseif ($s['estado'] === 'aprobada') {
                                        $estadoSolicitud = 'Autorizada';
                                        $colorSolicitud = 'info';
                                    } else {
                                        $estadoSolicitud = 'Pendiente';
                                        $colorSolicitud = 'secondary';
                                    }
                                ?>
                                <tr>
                                    <td><?= $h(trim($s['nombres'].' '.$s['apellido_paterno'].' '.$s['apellido_materno'])) ?></td>
                                    <td><?= $h($s['rol_funcional']) ?></td>
                                    <td><?= $h($s['liga'].' · '.$s['temporada']) ?></td>
                                    <td><span class="badge text-bg-<?= $colorSolicitud ?>"><?= $h($estadoSolicitud) ?></span></td>
                                    <td><?= $h($estadoAfiliacion ?: 'Sin afiliación') ?></td>
                                    <td><?= $h($s['motivo_respuesta'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($rolActual === 'SUPERVISOR'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Mis solicitudes de preafiliación</h5>
                <p class="text-muted small">Consulta las solicitudes que enviaste y las respuestas de los equipos. La revisión institucional final corresponde a la Liga o al Organismo.</p>
                <?php if (empty($solicitudesPropias)): ?>
                    <div class="alert alert-light border mb-0">Todavía no has enviado solicitudes de preafiliación.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Persona</th><th>Equipo</th><th>Liga / temporada</th><th>Estado</th><th>Observaciones</th></tr></thead>
                            <tbody>
                            <?php foreach ($solicitudesPropias as $s): ?>
                                <?php
                                    $estadoAfiliacion = $s['estado_afiliacion'] ?? '';
                                    $estadoTramite = $s['estado_tramite'] ?? '';
                                    if ($s['estado'] === 'rechazada' || $estadoTramite === 'rechazado') {
                                        $estadoSolicitud = 'Rechazada';
                                        $colorSolicitud = 'danger';
                                    } elseif ($estadoAfiliacion === 'activa') {
                                        $estadoSolicitud = 'Afiliación oficial';
                                        $colorSolicitud = 'success';
                                    } elseif ($estadoTramite === 'en_proceso') {
                                        $estadoSolicitud = 'En revisión institucional';
                                        $colorSolicitud = 'warning';
                                    } elseif ($s['estado'] === 'aprobada') {
                                        $estadoSolicitud = 'Autorizada por el equipo';
                                        $colorSolicitud = 'info';
                                    } else {
                                        $estadoSolicitud = 'Pendiente de autorización del equipo';
                                        $colorSolicitud = 'secondary';
                                    }
                                ?>
                                <tr>
                                    <td><?= $h(trim($s['nombres'].' '.$s['apellido_paterno'].' '.$s['apellido_materno'])) ?></td>
                                    <td><?= $h($s['equipo']) ?></td>
                                    <td><?= $h($s['liga'].' · '.$s['temporada']) ?></td>
                                    <td><span class="badge text-bg-<?= $colorSolicitud ?>"><?= $h($estadoSolicitud) ?></span></td>
                                    <td><?= $h($s['motivo_respuesta'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-12 col-xl-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-4">
                    <h5 class="mb-1">Buscar jugador</h5>
                    <p class="text-muted small">Consulta por CURP, NUI o nombre antes de crear una ficha nueva. La búsqueda exacta reutiliza fichas registradas en otras ligas; solo se muestra el historial de tu ámbito.</p>
                    <form id="afiliacion-buscar" class="mb-3">
                        <label class="form-label" for="af-tipo">Tipo de búsqueda</label>
                        <select class="form-select mb-2" id="af-tipo">
                            <option value="CURP">CURP</option><option value="NUI">NUI</option><option value="NOMBRE">Nombre completo</option>
                        </select>
                        <div class="input-group">
                            <input class="form-control" id="af-valor" required minlength="3" placeholder="Escribe el dato que deseas buscar">
                            <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i>Buscar</button>
                        </div>
                    </form>
                    <div id="af-resultados" aria-live="polite">
                        <div class="alert alert-light border small mb-0">Los resultados y antecedentes aparecerán aquí.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-7">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h5 class="mb-1">Registrar nueva ficha</h5>
                    <p class="text-muted small">Solo registra una persona después de comprobar que no existe. Esto no la afilia automáticamente.</p>
                    <form id="afiliacion-crear" action="index.php?page=afiliaciones&action=crear" method="post">
                        <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Nombre(s)</label><input class="form-control" name="nombres" required></div>
                            <div class="col-md-6"><label class="form-label">Apellido paterno</label><input class="form-control" name="apellido_paterno" required></div>
                            <div class="col-md-6"><label class="form-label">Apellido materno</label><input class="form-control" name="apellido_materno"></div>
                            <div class="col-md-6"><label class="form-label">Fecha de nacimiento</label><input class="form-control" type="date" name="fecha_nacimiento"></div>
                            <div class="col-md-6"><label class="form-label">CURP</label><input class="form-control text-uppercase" name="curp" maxlength="18"></div>
                            <div class="col-md-6"><label class="form-label">NUI</label><input class="form-control" name="nui" maxlength="40"></div>
                            <div class="col-md-6"><label class="form-label">Sexo</label><select class="form-select" name="sexo"><option value="">No especificado</option><option value="M">Masculino</option><option value="F">Femenino</option></select></div>
                            <div class="col-md-6"><label class="form-label">Nacionalidad</label><input class="form-control" name="nacionalidad" value="Mexicana"></div>
                        </div>
                        <button class="btn btn-outline-primary mt-3" type="submit"><i class="bi bi-person-plus me-1"></i>Guardar ficha</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body p-4">
            <h5 class="mb-1">Solicitar preafiliación</h5>
            <?php if ($rolActual === 'EQUIPO'): ?>
                <p class="text-muted small">Tu equipo inicia la solicitud. La liga y el organismo gestor recibirán el aviso para revisar y autorizar el trámite.</p>
            <?php elseif ($rolActual === 'SUPERVISOR'): ?>
                <p class="text-muted small">Puedes proponer la preafiliación de una persona dentro de tu organismo. El equipo titular deberá autorizar el inicio del trámite; tú no puedes aprobar esa autorización.</p>
            <?php else: ?>
                <p class="text-muted small">La liga u organismo solicita el consentimiento del equipo titular antes de iniciar el trámite.</p>
            <?php endif; ?>
            <form id="afiliacion-solicitar" action="index.php?page=afiliaciones&action=solicitar" method="post">
                <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Jugador encontrado</label>
                        <select class="form-select" id="af-afiliado" name="afiliado_id" required disabled><option value="">Primero busca o registra un jugador</option></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Equipo / liga / temporada</label>
                        <select class="form-select" name="liga_equipo_id" required>
                            <option value="">Selecciona participación</option>
                            <?php foreach ($participaciones as $p): ?>
                                <option value="<?= (int)$p['liga_equipo_id'] ?>"><?= $h($p['equipo'].' · '.$p['liga'].' · '.$p['temporada']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Rol funcional</label>
                        <select class="form-select" name="rol_id" required>
                            <option value="">Selecciona rol</option>
                            <?php foreach ($rolesFuncionales as $r): ?><option value="<?= (int)$r['id'] ?>"><?= $h($r['nombre']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button class="btn btn-primary mt-3" type="submit" <?= !$participaciones || !$rolesFuncionales ? 'disabled' : '' ?>>Enviar solicitud</button>
            </form>
            <?php if (!$participaciones): ?><div class="alert alert-warning mt-3 mb-0">No hay participaciones activas disponibles para tramitar afiliaciones.</div><?php endif; ?>
        </div>
    </div>
</div>

<script src="<?= ASSETS ?>/js/admin/afiliaciones/afiliaciones.js"></script>
