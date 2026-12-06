<div class="torneo-detalle-page" data-torneo-id="<?= (int) $torneo['id'] ?>">

<div class="container-fluid py-4">

    <!-- HEADER -->
    <?php require __DIR__ . '/partials/detalles/header.php'; ?>

    <?php if (!empty($esHistorico)): ?>
        <div class="alert alert-secondary d-flex align-items-start gap-2" role="status">
            <i class="bi bi-archive mt-1"></i>
            <div>
                <strong>Consulta histórica</strong>
                <div class="small">Este torneo pertenece a una temporada finalizada, una vinculación inactiva o un torneo cancelado. Su información se conserva y no admite modificaciones.</div>
            </div>
        </div>
    <?php endif; ?>

    <!-- kpis -->
    <?php require __DIR__ . '/partials/detalles/kpis.php'; ?>


    <!-- SIGUIENTE PASO RECOMENDADO -->
    <?php require __DIR__ . '/partials/detalles/siguiente-paso.php'; ?>

    <?php require __DIR__ . '/partials/detalles/time-line.php'; ?>

    <!-- PROGRESO -->

    <!-- MODULOS -->
    <?php require __DIR__ . '/partials/detalles/modulos.php'; ?>
</div>

<!-- modal para agregar equipos al torneo -->
<?php if (!empty($puedeGestionar)) require __DIR__ . '/partials/detalles/modal-equipos.php'; ?>
<!-- modal para administrar bloques -->
<?php if (!empty($puedeGestionar)) require __DIR__ . '/partials/detalles/modal-bloques.php'; ?>

<script src="<?= ASSETS ?>/js/admin/torneos/torneo-detail.js"></script>
</div>
