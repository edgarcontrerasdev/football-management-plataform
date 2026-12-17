<?php
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$fechaRegistro = !empty($liga['created_at'])
    ? date('d/m/Y', strtotime((string) $liga['created_at']))
    : 'No disponible';
$puedeEditar = !empty($puedeEditarLiga);
$rolActual = Auth::role();
$ligaIndependiente = empty($liga['organismos']);
?>
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong><i class="fas fa-info-circle me-1"></i>Datos generales</strong>
                <?php if ($puedeEditar): ?>
                    <a class="btn btn-sm btn-outline-primary" href="index.php?page=ligas&amp;action=editar&amp;id=<?= (int) $liga['id'] ?>">Editar</a>
                <?php endif; ?>
            </div>
            <div class="card-body small">
                <p><strong>Nombre:</strong> <?= $h($liga['nombre'] ?? '—') ?></p>
                <p><strong>Siglas:</strong> <?= $h($liga['siglas'] ?? 'No definidas') ?></p>
                <p><strong>Registro:</strong> <?= $h($fechaRegistro) ?></p>
                <p class="mb-0"><strong>Estado:</strong> <?= $h(ucfirst((string) ($liga['estado'] ?? 'Sin estado'))) ?></p>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong><i class="fas fa-envelope me-1"></i>Contacto</strong>
                <?php if ($puedeEditar): ?>
                    <a class="btn btn-sm btn-outline-primary" href="index.php?page=ligas&amp;action=editar&amp;id=<?= (int) $liga['id'] ?>">Editar</a>
                <?php endif; ?>
            </div>
            <div class="card-body small">
                <p><strong>Email:</strong> <?= $h($liga['correo'] ?? 'No registrado') ?></p>
                <p><strong>Teléfono:</strong> <?= $h($liga['telefono'] ?? 'No registrado') ?></p>
                <p class="mb-0"><strong>Redes:</strong> <?= $h($liga['redes_sociales'] ?? 'No registradas') ?></p>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong><i class="fas fa-map-marker-alt me-1"></i>Dirección</strong>
                <span class="badge bg-<?= !empty($direccionTexto) ? 'success' : 'warning text-dark' ?>">
                    <?= !empty($direccionTexto) ? 'Completa' : 'Pendiente' ?>
                </span>
            </div>
            <div class="card-body small">
                <?php if (!empty($direccionTexto)): ?>
                    <p><?= $h($direccionTexto) ?></p>
                <?php else: ?>
                    <p class="text-muted">No se ha registrado la dirección.</p>
                <?php endif; ?>
                <?php if ($puedeEditar): ?>
                    <a class="btn btn-sm btn-outline-primary" href="index.php?page=ligas&amp;action=editar&amp;id=<?= (int) $liga['id'] ?>"><?= !empty($direccionTexto) ? 'Editar dirección' : 'Agregar dirección' ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white"><strong><i class="fas fa-gear me-1"></i>Estado de la liga</strong></div>
            <div class="card-body small">
                <p>
                    <strong>Estatus actual:</strong>
                    <span class="badge bg-<?= ($liga['estado'] ?? '') === 'activo' ? 'success' : (($liga['estado'] ?? '') === 'suspendido' ? 'danger' : 'secondary') ?>">
                        <?= $h(ucfirst((string) ($liga['estado'] ?? 'Sin estado'))) ?>
                    </span>
                </p>
                <p class="text-muted">El estado se administra según la autoridad responsable de la liga.</p>
                <?php if ($rolActual === 'ORGANISMO' || ($rolActual === 'LIGA' && $ligaIndependiente)): ?>
                    <form method="POST"
                          action="index.php?page=ligas&amp;action=cambiarEstado&amp;id=<?= (int) $liga['id'] ?>
<input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">"
                          class="d-flex flex-wrap align-items-center gap-2"
                          onsubmit="return window.Swal ? (event.preventDefault(), Swal.fire({title: '¿Confirmar cambio de estado?', text: 'El estado de la liga cambiará y esto puede afectar su operación.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, cambiar estado', cancelButtonText: 'Cancelar', reverseButtons: true, focusCancel: true}).then(result => { if (result.isConfirmed) event.target.submit(); }), false) : confirm('¿Confirmas cambiar el estado de esta liga?')">
                        <label class="visually-hidden" for="estadoLiga">Nuevo estado</label>
                        <select class="form-select form-select-sm" id="estadoLiga" name="estado" required style="max-width:190px">
                            <?php foreach (['activo' => 'Activa', 'inactivo' => 'Inactiva', 'suspendido' => 'Suspendida'] as $valor => $etiqueta): ?>
                                <option value="<?= $h($valor) ?>" <?= ($liga['estado'] ?? '') === $valor ? 'selected' : '' ?>><?= $h($etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-outline-primary">Actualizar estado</button>
                    </form>
                <?php else: ?>
                    <span class="text-muted">Consulta de estado; no tienes atribuciones para modificarlo.</span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
