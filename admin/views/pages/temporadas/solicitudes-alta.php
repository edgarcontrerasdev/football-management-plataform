<?php
$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
?>
<div class="admin-page-header mb-4">
    <div>
        <h3 class="admin-page-title mb-1">Solicitudes de temporada</h3>
        <p class="admin-page-description mb-0">El administrador de plataforma propone una temporada; el responsable del ámbito decide si autoriza su configuración.</p>
    </div>
    <a href="index.php?page=temporadas" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver a temporadas
    </a>
</div>

<?php if (!empty($solicitudes)): ?>
    <div class="row g-3">
        <?php foreach ($solicitudes as $solicitud): ?>
            <?php
                $propietarioActivo = $solicitud['ambito_tipo'] === 'organismo'
                    ? ($solicitud['organismo_estado'] ?? '') === 'activo'
                    : ($solicitud['liga_estado'] ?? '') === 'activo';
            ?>
            <div class="col-12">
                <article class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div>
                                <span class="badge text-bg-warning mb-2">Pendiente de aprobación</span>
                                <h5 class="mb-1"><?= $escape($solicitud['temporada']) ?></h5>
                                <div class="text-muted small">
                                    Ámbito: <?= $solicitud['ambito_tipo'] === 'organismo' ? 'Organismo' : 'Liga independiente' ?>
                                    · <?= $escape($solicitud['propietario_nombre']) ?>
                                </div>
                            </div>
                            <small class="text-muted">Propuesta: <?= $escape($solicitud['created_at']) ?></small>
                        </div>

                        <div class="row g-3 mt-2">
                            <div class="col-sm-6">
                                <div class="small text-muted">Inicio</div>
                                <div class="fw-semibold"><?= $escape($solicitud['fecha_inicio']) ?></div>
                            </div>
                            <div class="col-sm-6">
                                <div class="small text-muted">Fin</div>
                                <div class="fw-semibold"><?= $escape($solicitud['fecha_fin']) ?></div>
                            </div>
                        </div>
                        <?php if (!empty($solicitud['observaciones'])): ?>
                            <p class="mt-3 mb-2"><?= nl2br($escape($solicitud['observaciones'])) ?></p>
                        <?php endif; ?>
                        <p class="small text-muted mb-3">Solicitada por: <?= $escape($solicitud['solicitante'] ?? 'Administrador de plataforma') ?></p>

                        <div class="border-top pt-3 d-flex flex-wrap gap-2 align-items-start">
                            <?php if ($propietarioActivo): ?>
                                <form method="POST" action="index.php?page=temporadas&action=resolverSolicitudAltaTemporada" class="m-0">
                                    <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                    <input type="hidden" name="temporada_id" value="<?= (int) $solicitud['id'] ?>">
                                    <input type="hidden" name="decision" value="aprobar">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-circle me-1"></i>Aprobar creación
                                    </button>
                                </form>
                            <?php else: ?>
                                <div class="alert alert-warning py-2 mb-0">El propietario está inactivo. Esta solicitud solo puede rechazarse.</div>
                            <?php endif; ?>
                            <form method="POST" action="index.php?page=temporadas&action=resolverSolicitudAltaTemporada" class="d-flex flex-wrap gap-2">
                                <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                <input type="hidden" name="temporada_id" value="<?= (int) $solicitud['id'] ?>">
                                <input type="hidden" name="decision" value="rechazar">
                                <input type="text" name="motivo" class="form-control" maxlength="500" required
                                       placeholder="Motivo del rechazo" aria-label="Motivo del rechazo">
                                <button type="submit" class="btn btn-outline-danger">
                                    <i class="bi bi-x-circle me-1"></i>Rechazar
                                </button>
                            </form>
                        </div>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-calendar-check display-5 text-muted"></i>
            <h5 class="mt-3">No hay solicitudes pendientes</h5>
            <p class="text-muted mb-0">Cuando el administrador proponga una temporada para tu ámbito, aparecerá aquí.</p>
        </div>
    </div>
<?php endif; ?>
