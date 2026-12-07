<?php
$fechaRegistro = !empty($equipo['created_at']) ? date('d/m/Y H:i', strtotime($equipo['created_at'])) : 'No disponible';
$fechaActualizacion = !empty($equipo['updated_at']) ? date('d/m/Y H:i', strtotime($equipo['updated_at'])) : 'No disponible';
$h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="row g-3">
    <div class="col-12 col-lg-7">
        <div class="card border-0 bg-body-tertiary h-100">
            <div class="card-body">
                <h5 class="mb-3">Identidad del equipo</h5>
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted fw-normal">Nombre</dt>
                    <dd class="col-sm-8 fw-semibold"><?= $h($equipo['equipo'] ?? '—') ?></dd>
                    <dt class="col-sm-4 text-muted fw-normal">Siglas</dt>
                    <dd class="col-sm-8"><?= $h($equipo['siglas'] ?? 'No registradas') ?></dd>
                    <dt class="col-sm-4 text-muted fw-normal">Registro</dt>
                    <dd class="col-sm-8"><?= $h($fechaRegistro) ?></dd>
                    <dt class="col-sm-4 text-muted fw-normal">Última actualización</dt>
                    <dd class="col-sm-8 mb-0"><?= $h($fechaActualizacion) ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-5">
        <div class="card border-0 bg-body-tertiary h-100">
            <div class="card-body">
                <h5 class="mb-3">Observaciones</h5>
                <p class="mb-0"><?= !empty($equipo['observaciones']) ? nl2br($h($equipo['observaciones'])) : 'No hay observaciones registradas.' ?></p>
            </div>
        </div>
    </div>
</div>
