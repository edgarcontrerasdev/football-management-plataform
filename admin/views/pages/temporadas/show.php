<div class="temporada-show-page">
<div class="container mt-4">

    <h3><?= htmlspecialchars($temporada['temporada']) ?></h3>
    <p class="text-muted temporada-detail-subtitle">Detalle de temporada</p>

    <table class="table table-bordered mt-3">
        <tr>
            <th>Propietario</th>
            <td>
                <?= htmlspecialchars($temporada['organismo_nombre'] ?? $temporada['liga_propietaria_nombre'] ?? 'No definido'); ?>
                <span class="text-muted small">
                    (<?= ($temporada['ambito_tipo'] ?? '') === 'organismo' ? 'Organismo' : 'Liga independiente'; ?>)
                </span>
            </td>
        </tr>
        <tr>
            <th>Estado</th>
            <td><?= htmlspecialchars(ucfirst((string) $temporada['estado']), ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
        <tr>
            <th>Fecha inicio</th>
            <td><?= htmlspecialchars((string) $temporada['fecha_inicio'], ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
        <tr>
            <th>Fecha fin</th>
            <td><?= htmlspecialchars((string) $temporada['fecha_fin'], ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
        <tr>
            <th>Descripción</th>
            <td><?= htmlspecialchars((string) ($temporada['observaciones'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
        </tr>
    </table>

    <?php if (($temporada['ambito_tipo'] ?? '') === 'organismo'): ?>
        <section class="card mt-4 mb-4">
            <div class="card-header">
                <h5 class="mb-0">Ligas participantes</h5>
            </div>
            <div class="card-body">
                <p class="text-muted small">
                    Desde aquí puedes autorizar o rechazar qué ligas gestionadas por este organismo participan en la temporada.
                </p>
                <?php if (empty($ligasParticipantes)): ?>
                    <div class="alert alert-light border mb-0">Este organismo todavía no tiene ligas gestoras vinculadas.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr><th>Liga</th><th>Participación</th><?php if ($puedeGestionarParticipantes): ?><th>Acciones</th><?php endif; ?></tr></thead>
                            <tbody>
                            <?php foreach ($ligasParticipantes as $ligaParticipante): ?>
                                <?php
                                    $puedeGestionarLiga = $puedeGestionarParticipantes && !empty($ligaParticipante['puede_gestionar']);
                                    $temporadaPermiteAutorizarLiga = in_array(($ligaParticipante['estado_temporada'] ?? ''), ['borrador', 'planeada'], true)
                                        || (($ligaParticipante['estado_temporada'] ?? '') === 'activa' && (int) ($ligaParticipante['es_actual'] ?? 0) === 1);
                                    $puedeAprobarLiga = $puedeGestionarLiga
                                        && ($ligaParticipante['estado_liga'] ?? '') === 'activo'
                                        && $temporadaPermiteAutorizarLiga;
                                    $estadoParticipacion = $ligaParticipante['estado_participacion'];
                                    $claseEstado = $estadoParticipacion === 'activo'
                                        ? 'success'
                                        : ($estadoParticipacion === 'pendiente'
                                            ? 'warning'
                                            : (in_array($estadoParticipacion, ['rechazado', 'revocado'], true) ? 'danger' : 'secondary'));
                                    $etiquetaEstado = $estadoParticipacion === 'no_vinculada'
                                        ? 'Sin solicitud'
                                        : ($estadoParticipacion === 'revocado' ? 'Autorización retirada' : ucfirst($estadoParticipacion));
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= htmlspecialchars($ligaParticipante['liga_nombre'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if (!empty($ligaParticipante['siglas'])): ?><small class="text-muted"><?= htmlspecialchars($ligaParticipante['siglas'], ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-<?= $claseEstado ?>"><?= htmlspecialchars($etiquetaEstado, ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <?php if ($puedeGestionarParticipantes): ?>
                                        <td>
                                            <?php if ($puedeGestionarLiga): ?>
                                            <div class="d-flex flex-wrap gap-2">
                                                <?php if ($estadoParticipacion !== 'activo' && $puedeAprobarLiga): ?>
                                                    <form method="POST" action="index.php?page=temporadas&action=resolverParticipacionLiga">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="temporada_id" value="<?= (int) $temporada['id'] ?>">
                                                        <input type="hidden" name="liga_id" value="<?= (int) $ligaParticipante['liga_id'] ?>">
                                                        <input type="hidden" name="decision" value="aprobar">
                                                        <button type="submit" class="btn btn-sm btn-success">Autorizar</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($estadoParticipacion === 'pendiente' && !$puedeAprobarLiga): ?>
                                                    <span class="small text-warning align-self-center">La liga o la temporada no está vigente para autorizar; solo puedes rechazar esta solicitud pendiente.</span>
                                                <?php elseif ($estadoParticipacion === 'no_vinculada' && !$temporadaPermiteAutorizarLiga): ?>
                                                    <span class="small text-muted align-self-center">La temporada no admite nuevas solicitudes de participación.</span>
                                                <?php endif; ?>
                                                <?php if (
                                                    $estadoParticipacion === 'pendiente'
                                                    || ($estadoParticipacion === 'no_vinculada' && $temporadaPermiteAutorizarLiga)
                                                ): ?>
                                                    <form method="POST" action="index.php?page=temporadas&action=resolverParticipacionLiga">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="temporada_id" value="<?= (int) $temporada['id'] ?>">
                                                        <input type="hidden" name="liga_id" value="<?= (int) $ligaParticipante['liga_id'] ?>">
                                                        <input type="hidden" name="decision" value="rechazar">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Rechazar</button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($estadoParticipacion === 'activo' && $temporadaPermiteAutorizarLiga): ?>
                                                    <form method="POST" action="index.php?page=temporadas&action=resolverParticipacionLiga"
                                                          onsubmit="return confirm('¿Retirar la autorización de esta liga? Se conservará el historial de equipos y participaciones.');">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="temporada_id" value="<?= (int) $temporada['id'] ?>">
                                                        <input type="hidden" name="liga_id" value="<?= (int) $ligaParticipante['liga_id'] ?>">
                                                        <input type="hidden" name="decision" value="retirar">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Retirar autorización</button>
                                                    </form>
                                                <?php elseif ($estadoParticipacion === 'activo' && !$temporadaPermiteAutorizarLiga): ?>
                                                    <span class="small text-muted align-self-center">Participación histórica: no admite cambios.</span>
                                                <?php endif; ?>
                                            </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Solo consulta: la liga no está activa o el vínculo de gestión no está vigente</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="d-flex gap-2">

        <?php if ($puedeGestionarTemporada && in_array($temporada['estado'], ['borrador', 'planeada'], true)): ?>

            <a href="index.php?page=temporadas&action=edit&id=<?= (int) $temporada['id'] ?>"
               class="btn btn-warning">
               Editar
            </a>

            <form method="POST" action="index.php?page=temporadas&action=activar" class="d-inline">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id" value="<?= (int) $temporada['id']; ?>">
                <button type="submit" class="btn btn-sm btn-success"
                    data-confirm="¿Confirmas que quieres activar esta temporada? Si aceptas se desactivará automáticamente la temporada ACTIVA">
                    Activar
                </button>
            </form>

            <?php if ($temporada['estado'] === 'borrador'): ?>
                <form method="POST" action="index.php?page=temporadas&action=delete" class="d-inline">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="id" value="<?= (int) $temporada['id']; ?>">
                    <button type="submit" class="btn btn-sm btn-alert"
                        data-confirm="¿Deseas eliminar esta temporada?">
                        Eliminar
                    </button>
                </form>
            <?php endif; ?>

        <?php elseif ($puedeGestionarTemporada && $temporada['estado'] === 'activa'): ?>
            <form method="POST" action="index.php?page=temporadas&action=finalizar" class="d-inline">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id" value="<?= (int) $temporada['id']; ?>">
                <button type="submit" class="btn btn-sm btn-warning"
                    data-confirm="¿Finalizar esta temporada? La información se conservará para consulta y no se podrán realizar nuevas operaciones deportivas.">
                    Finalizar
                </button>
            </form>
        <?php elseif ($puedeGestionarTemporada && $temporada['estado'] === 'finalizada'): ?>
            <form method="POST" action="index.php?page=temporadas&action=cerrar" class="d-inline">
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="id" value="<?= (int) $temporada['id']; ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger"
                    data-confirm="¿Cerrar definitivamente esta temporada? Quedará disponible únicamente para consulta.">
                    Cerrar
                </button>
            </form>
        <?php endif; ?>

        <a href="index.php?page=temporadas" class="btn btn-light">
            Volver
        </a>

    </div>

</div>


<?php startSection('scripts') ?>
<script src="<?= BASE_URL ?>/public/assets/js/admin/temporadas/temporada-show.js"></script>
<?php endSection('scripts') ?>

</div>
