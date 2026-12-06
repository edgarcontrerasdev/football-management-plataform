<?php
$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<div class="afiliaciones-page">
    <div class="admin-page-header d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h3 class="admin-page-title mb-1">Afiliaciones</h3>
            <p class="admin-page-description mb-0">Registro, consulta de antecedentes y autorización de trámites de jugadores.</p>
        </div>
        <span class="badge text-bg-primary"><i class="bi bi-shield-check me-1"></i> Consentimiento del equipo obligatorio</span>
    </div>

    <?php if ($rolActual === 'EQUIPO'): ?>
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Solicitudes pendientes de autorización</h5>
                <p class="text-muted small">La liga u organismo no puede iniciar el trámite sin tu aprobación.</p>
                <?php if (!$pendientes): ?>
                    <div class="alert alert-light border mb-0">No tienes solicitudes pendientes.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr><th>Jugador</th><th>Rol</th><th>Liga</th><th>Temporada</th><th>Solicitó</th><th>Decisión</th></tr></thead>
                            <tbody>
                            <?php foreach ($pendientes as $p): ?>
                                <tr>
                                    <td class="fw-semibold"><?= $h(trim($p['nombres'].' '.$p['apellido_paterno'].' '.$p['apellido_materno'])) ?></td>
                                    <td><?= $h($p['rol_funcional']) ?></td>
                                    <td><?= $h($p['liga']) ?></td>
                                    <td><?= $h($p['temporada']) ?></td>
                                    <td><?= $h($p['rol_solicitante']) ?></td>
                                    <td>
                                        <form method="post" action="index.php?page=afiliaciones&action=responder" class="d-flex flex-wrap gap-1">
                                            <input type="hidden" name="_csrf_token" value="<?= $h(Auth::csrfToken()) ?>">
                                            <input type="hidden" name="solicitud_id" value="<?= (int)$p['id'] ?>">
                                            <button class="btn btn-sm btn-success" name="decision" value="aprobar" data-confirm="¿Autorizar el inicio del trámite de afiliación?">Autorizar</button>
                                            <button class="btn btn-sm btn-outline-danger" name="decision" value="rechazar">Rechazar</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <div class="col-12 col-xl-5">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body p-4">
                        <h5 class="mb-1">Buscar jugador</h5>
                        <p class="text-muted small">Consulta por CURP, NUI o nombre antes de crear una ficha nueva.</p>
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
                <h5 class="mb-1">Solicitar afiliación</h5>
                <p class="text-muted small">Selecciona una participación activa. El equipo titular deberá autorizar antes de que se genere la afiliación.</p>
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
                    <button class="btn btn-primary mt-3" type="submit" <?= !$participaciones || !$rolesFuncionales ? 'disabled' : '' ?>>Enviar solicitud de autorización</button>
                </form>
                <?php if (!$participaciones): ?><div class="alert alert-warning mt-3 mb-0">No hay participaciones activas disponibles para tramitar afiliaciones.</div><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<script src="<?= ASSETS ?>/js/admin/afiliaciones/afiliaciones.js"></script>
