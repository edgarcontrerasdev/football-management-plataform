<?php
    $old = $old ?? ($_SESSION['equipo_old'] ?? []);
    unset($_SESSION['equipo_old']);
?>

<h3 class="users-title mb-1">NUEVO EQUIPO</h3>

<div class="context-bar mb-3">
    <div class="context-icon">
        <i class="fa-solid fa-shield-halved"></i>
    </div>
    <div>
        <strong>Registro de entidad equipo</strong>
        <p class="mb-0">
            <?php if (!empty($requiereLiga)): ?>
                Registra el equipo y solicita su incorporación a una liga. La liga deberá aceptar la solicitud antes de convertirse en su propietaria.
            <?php else: ?>
                Registra un equipo propio de tu liga. Quedará incorporado directamente a tu temporada activa.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger" role="alert">
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<div class="card shadow-sm border-0 equipo-create-card entity-form-card">
    <div class="card-body p-0">
        <form id="formCreateEquipo" action="index.php?page=equipos&action=store" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="row g-0 entity-form-grid">
                <div class="col-lg-8 p-4 entity-form-main">
                    <section class="equipo-form-section entity-form-section">
                        <h6 class="text-uppercase fw-bold mb-3">
                            <i class="fa-solid fa-circle-info me-2"></i>Identidad del equipo
                        </h6>

                        <?php if (!empty($requiereLiga)): ?>
                            <?php if (!empty($equiposReintentables)): ?>
                                <div class="mb-3">
                                    <label class="form-label" for="equipo_existente_id">Reintentar una solicitud rechazada (opcional)</label>
                                    <select id="equipo_existente_id" name="equipo_existente_id" class="form-select">
                                        <option value="0">Registrar un equipo nuevo</option>
                                        <?php foreach ($equiposReintentables as $equipoAnterior): ?>
                                            <option value="<?= (int) $equipoAnterior['id'] ?>" <?= (int) ($old['equipo_existente_id'] ?? 0) === (int) $equipoAnterior['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($equipoAnterior['nombre'], ENT_QUOTES, 'UTF-8') ?><?= !empty($equipoAnterior['siglas']) ? ' (' . htmlspecialchars($equipoAnterior['siglas'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-text text-muted">Si vuelves a solicitar un equipo rechazado, se conservarán su identidad y escudo; no se creará un duplicado.</small>
                                </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label class="form-label" for="liga_id">Liga a la que se solicita el alta <span class="text-danger">*</span></label>
                                <select id="liga_id" name="liga_id" class="form-select" required>
                                    <option value="">Selecciona una liga</option>
                                    <?php foreach (($ligasDisponibles ?? []) as $liga): ?>
                                        <option value="<?= (int) $liga['id'] ?>" <?= (int) ($old['liga_id'] ?? 0) === (int) $liga['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($liga['nombre'], ENT_QUOTES, 'UTF-8') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted">La liga recibirá la solicitud y decidirá si acepta o rechaza el alta.</small>
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label" for="nombre">Nombre del equipo <span class="text-danger">*</span></label>
                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                class="form-control"
                                maxlength="150"
                                value="<?= htmlspecialchars($old['nombre'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Ej. Deportivo San Rafael"
                                <?= (int) ($old['equipo_existente_id'] ?? 0) > 0 ? '' : 'autofocus' ?>
                            >
                            <small class="form-text text-muted">Nombre permanente de la entidad. Si seleccionaste un equipo anterior para reintentar, este campo se ignora y se conserva su identidad original.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="siglas">Siglas o clave corta</label>
                            <input
                                type="text"
                                id="siglas"
                                name="siglas"
                                class="form-control"
                                maxlength="30"
                                value="<?= htmlspecialchars($old['siglas'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                placeholder="Ej. SR"
                            >
                        </div>
                    </section>

                    <section class="equipo-form-section entity-form-section mt-4">
                        <h6 class="text-uppercase fw-bold mb-3">
                            <i class="fa-solid fa-file-lines me-2"></i>Información adicional
                        </h6>
                        <div class="mb-3">
                            <label class="form-label" for="observaciones">Observaciones</label>
                            <textarea
                                id="observaciones"
                                name="observaciones"
                                class="form-control"
                                rows="4"
                                placeholder="Notas internas u observaciones generales"
                            ><?= htmlspecialchars($old['observaciones'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>
                    </section>
                </div>

                <aside class="col-lg-4 p-4 equipo-create-aside entity-form-aside">
                    <section class="equipo-form-section">
                        <h6 class="text-uppercase fw-bold mb-3">
                            <i class="fa-solid fa-image me-2"></i>Escudo del equipo
                        </h6>

                        <?php
                        $imageUploadId = 'escudo';
                        $imageUploadName = 'escudo';
                        $imageUploadSrc = ASSETS . '/img/equipos/default.png';
                        $imageUploadLabel = 'Cambiar escudo';
                        $imageUploadAlt = 'Escudo del equipo';
                        $imageUploadHint = 'Opcional. JPG, PNG o WEBP. Máximo 2 MB.';
                        include ROOT_PATH . '/admin/views/components/image-upload.php';
                        ?>
                        <p class="equipo-crest-note mt-3 mb-0">
                            El escudo registrado aquí corresponde a la entidad equipo. Si su imagen cambia por temporada, se administrará posteriormente en la identidad de temporada.
                        </p>
                    </section>
                </aside>
            </div>

            <div class="equipo-form-actions entity-form-actions d-flex justify-content-end gap-2 p-3">
                <a href="index.php?page=equipos" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Guardar equipo
                </button>
            </div>
        </form>
    </div>
</div>

<?php startSection('scripts'); ?>
<script src="<?= ASSETS ?>/js/admin/equipos/equipo-create.js"></script>
<?php endSection('scripts'); ?>
