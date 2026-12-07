<?php
$equipoNombre = htmlspecialchars((string) ($equipo['equipo'] ?? 'Equipo'), ENT_QUOTES, 'UTF-8');
$equipoSiglas = trim((string) ($equipo['siglas'] ?? ''));
$escudoNombre = !empty($equipo['escudo']) ? basename((string) $equipo['escudo']) : 'default.png';
$escudoRuta = ASSETS . '/img/equipos/' . rawurlencode($escudoNombre);
?>
<div class="equipos-dashboard-page">
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="d-flex align-items-center justify-content-center rounded-3 border bg-white p-3" style="width:112px;height:112px">
                    <img src="<?= htmlspecialchars($escudoRuta, ENT_QUOTES, 'UTF-8') ?>"
                         alt="Escudo de <?= $equipoNombre ?>"
                         class="img-fluid" style="max-width:100%;max-height:100%;object-fit:contain">
                </div>
                <div class="flex-grow-1">
                    <div class="text-muted small mb-1">Panel del equipo</div>
                    <h3 class="fw-bold mb-1"><?= $equipoNombre ?></h3>
                    <div class="text-muted">
                        <?= $equipoSiglas !== '' ? htmlspecialchars($equipoSiglas, ENT_QUOTES, 'UTF-8') : 'Sin siglas registradas' ?>
                    </div>
                    <div class="small text-muted mt-2">
                        <i class="bi bi-shield-check me-1"></i>Identidad permanente del equipo
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-white">
            <ul class="nav nav-tabs card-header-tabs flex-wrap" id="equipoTabs">
                <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#info"><i class="bi bi-info-circle me-1"></i>Información</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#plantilla"><i class="bi bi-people me-1"></i>Plantilla</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#afiliaciones"><i class="bi bi-person-badge me-1"></i>Afiliaciones</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#documentos"><i class="bi bi-folder me-1"></i>Documentos</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#pagos"><i class="bi bi-cash me-1"></i>Pagos</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#deportivo"><i class="bi bi-trophy me-1"></i>Deportivo</a></li>
            </ul>
        </div>
        <div class="card-body p-3 p-md-4">
            <div class="tab-content">
                <div class="tab-pane fade show active" id="info"><?php require __DIR__ . '/tabs/informacion.php'; ?></div>
                <div class="tab-pane fade" id="plantilla"><?php require __DIR__ . '/tabs/plantilla.php'; ?></div>
                <div class="tab-pane fade" id="afiliaciones"><?php require __DIR__ . '/tabs/afiliaciones.php'; ?></div>
                <div class="tab-pane fade" id="documentos"><?php require __DIR__ . '/tabs/documentos.php'; ?></div>
                <div class="tab-pane fade" id="pagos"><?php require __DIR__ . '/tabs/pagos.php'; ?></div>
                <div class="tab-pane fade" id="deportivo"><?php require __DIR__ . '/tabs/deportivo.php'; ?></div>
            </div>
        </div>
    </div>
</div>

<?php startSection('scripts') ?>
<script src="<?= BASE_URL ?>/public/assets/js/admin/equipos/equipo-dashboard.js"></script>
<?php endSection('scripts') ?>
