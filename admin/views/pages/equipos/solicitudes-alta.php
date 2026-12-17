<?php
$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$estados = [
    'pendiente' => ['Pendiente', 'warning'],
    'aprobada' => ['Aprobada', 'success'],
    'rechazada' => ['Rechazada', 'danger']
];
?>
<div class="admin-page-header mb-4">
    <div>
        <h3 class="admin-page-title mb-1">Solicitudes de alta de equipos</h3>
        <p class="admin-page-description mb-0">Revisa los equipos propuestos por organismos o por la administración de plataforma.</p>
    </div>
    <a href="index.php?page=equipos" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver a equipos
    </a>
</div>

<?php if (!empty($solicitudes)): ?>
    <div class="row g-3">
        <?php foreach ($solicitudes as $solicitud): ?>
            <?php
                [$estadoTexto, $estadoColor] = $estados[$solicitud['estado']] ?? ['Atendida', 'secondary'];
                $puedeAprobar = $solicitud['estado'] === 'pendiente'
                    && ($solicitud['liga_estado'] ?? '') === 'activo'
                    && ($solicitud['liga_temporada_estado'] ?? '') === 'activo'
                    && ($solicitud['temporada_estado'] ?? '') === 'activa'
                    && (int) ($solicitud['es_actual'] ?? 0) === 1
                    && ($solicitud['equipo_liga_id'] ?? null) === null
                    && (int) ($solicitud['tiene_historial_participaciones'] ?? 0) === 0;
                $escudo = !empty($solicitud['escudo'])
                    ? ASSETS . '/img/equipos/' . rawurlencode($solicitud['escudo'])
                    : ASSETS . '/img/equipos/default.png';
            ?>
            <div class="col-12">
                <article class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap align-items-start gap-3">
                            <img src="<?= $escape($escudo) ?>" alt="Escudo de <?= $escape($solicitud['equipo']) ?>"
                                 width="64" height="64" class="rounded border object-fit-contain">
                            <div class="flex-grow-1">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <div>
                                        <h5 class="mb-1"><?= $escape($solicitud['equipo']) ?></h5>
                                        <div class="text-muted small">
                                            <?= $escape($solicitud['organismo'] ?: 'Administración de plataforma') ?>
                                            · Temporada <?= $escape($solicitud['temporada']) ?>
                                        </div>
                                    </div>
                                    <span class="badge text-bg-<?= $escape($estadoColor) ?>"><?= $escape($estadoTexto) ?></span>
                                </div>
                                <div class="small text-muted mt-2">
                                    Solicitud: <?= $escape($solicitud['created_at']) ?>
                                    · Registrada por: <?= $escape($solicitud['usuario_solicitante']) ?>
                                </div>
                            </div>
                        </div>

                        <?php if ($solicitud['estado'] === 'pendiente'): ?>
                            <div class="border-top mt-3 pt-3">
                                <p class="mb-3">Si apruebas, el equipo quedará registrado como propiedad permanente de tu liga y activo en esta temporada. Si rechazas, el equipo conservará su registro sin asignarse a tu liga.</p>
                                <div class="d-flex flex-wrap gap-2 align-items-start">
                                    <?php if ($puedeAprobar): ?>
                                        <form method="POST" action="index.php?page=equipos&action=resolverSolicitudAltaEquipo" class="m-0">
                                            <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                            <input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>">
                                            <input type="hidden" name="decision" value="aprobar">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-1"></i>Aprobar alta
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <div class="alert alert-warning py-2 mb-0">La liga, la temporada o la titularidad histórica del equipo no permite aprobar. Esta solicitud solo puede rechazarse; no se modificará el historial.</div>
                                    <?php endif; ?>
                                    <form method="POST" action="index.php?page=equipos&action=resolverSolicitudAltaEquipo" class="d-flex flex-wrap gap-2">
                                        <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                        <input type="hidden" name="solicitud_id" value="<?= (int) $solicitud['id'] ?>">
                                        <input type="hidden" name="decision" value="rechazar">
                                        <input type="text" name="motivo" class="form-control" maxlength="500" required
                                               placeholder="Motivo del rechazo" aria-label="Motivo del rechazo">
                                        <button type="submit" class="btn btn-outline-danger">
                                            <i class="bi bi-x-circle me-1"></i>Rechazar
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="border-top mt-3 pt-3 small text-muted">
                                Resuelta: <?= $escape($solicitud['fecha_respuesta']) ?>
                                <?php if (!empty($solicitud['usuario_respuesta'])): ?>
                                    · Por: <?= $escape($solicitud['usuario_respuesta']) ?>
                                <?php endif; ?>
                                <?php if (!empty($solicitud['motivo_respuesta'])): ?>
                                    <div class="mt-1">Motivo/observaciones: <?= $escape($solicitud['motivo_respuesta']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-inbox display-5 text-muted"></i>
            <h5 class="mt-3">No hay solicitudes de alta</h5>
            <p class="text-muted mb-0">Cuando un organismo o el administrador proponga un equipo para tu liga, aparecerá aquí.</p>
        </div>
    </div>
<?php endif; ?>
