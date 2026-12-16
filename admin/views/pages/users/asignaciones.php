<?php
$escape = static fn($value): string => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
$tipos = [
    'organismo' => 'Organismo',
    'liga' => 'Liga',
    'equipo' => 'Equipo'
];
?>
<div class="admin-page-header mb-4">
    <div>
        <h3 class="admin-page-title mb-1">Mis asignaciones</h3>
        <p class="admin-page-description mb-0">Revisa y responde las asignaciones de acceso que te han propuesto.</p>
    </div>
</div>

<?php if (!empty($asignaciones)): ?>
    <div class="row g-3">
        <?php foreach ($asignaciones as $asignacion): ?>
            <div class="col-12">
                <article class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <span class="badge text-bg-warning mb-2">Pendiente de respuesta</span>
                                <h5 class="mb-1">
                                    <?= $escape($tipos[$asignacion['tipo_entidad']] ?? 'Entidad') ?>:
                                    <?= $escape($asignacion['entidad_nombre'] ?? 'Sin nombre') ?>
                                </h5>
                                <?php if (!empty($asignacion['organismo_nombre']) && $asignacion['tipo_entidad'] !== 'organismo'): ?>
                                    <div class="text-muted small">Organismo: <?= $escape($asignacion['organismo_nombre']) ?></div>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted">Propuesta: <?= $escape($asignacion['created_at']) ?></small>
                        </div>

                        <p class="mb-1"><?= $escape($asignacion['mensaje'] ?? 'Se te ha propuesto una asignación de acceso.') ?></p>
                        <p class="text-muted small mb-3">
                            Propuesta por: <?= $escape($asignacion['usuario_asignador'] ?? 'Administrador del sistema') ?>
                        </p>

                        <div class="d-flex flex-wrap gap-2 align-items-start">
                            <form method="POST" action="index.php?page=asignaciones&action=aceptarAsignacion" class="m-0">
                                <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                <input type="hidden" name="asignacion_id" value="<?= (int) $asignacion['id'] ?>">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-check-circle me-1"></i>Aceptar asignación
                                </button>
                            </form>

                            <form method="POST" action="index.php?page=asignaciones&action=rechazarAsignacion" class="d-flex flex-wrap gap-2 align-items-start">
                                <input type="hidden" name="_csrf_token" value="<?= $escape(Auth::csrfToken()) ?>">
                                <input type="hidden" name="asignacion_id" value="<?= (int) $asignacion['id'] ?>">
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
            <i class="bi bi-clipboard-check display-5 text-muted"></i>
            <h5 class="mt-3"><?= (int) ($alcancesActivos ?? 0) > 0 ? 'No tienes asignaciones pendientes' : 'Tu cuenta aún no tiene un acceso institucional activo' ?></h5>
            <p class="text-muted mb-0">
                <?php if ((int) ($alcancesActivos ?? 0) > 0): ?>
                    Ya puedes ingresar al ámbito que tienes asignado. Aquí aparecerán futuras propuestas de acceso.
                <?php else: ?>
                    No hay propuestas pendientes para esta cuenta. Contacta al administrador que creó tu usuario para revisar la asignación.
                <?php endif; ?>
            </p>
        </div>
    </div>
<?php endif; ?>
