<div class="equipos-index-page">
    <div class="admin-page-header mb-4">
        <div>
            <h3 class="admin-page-title mb-1">Equipos</h3>
            <p class="admin-page-description mb-0">Administración y consulta de equipos registrados</p>
        </div>
        <?php if (!empty($solicitudesAltaUrl)): ?>
            <a href="<?= htmlspecialchars($solicitudesAltaUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-primary">
                <i class="bi bi-inbox me-1"></i>Solicitudes de alta
                <?php if ((int) ($solicitudesAltaPendientes ?? 0) > 0): ?>
                    <span class="badge text-bg-warning ms-1"><?= (int) $solicitudesAltaPendientes ?></span>
                <?php endif; ?>
            </a>
        <?php endif; ?>
    </div>

    <?php include ROOT_PATH.'/admin/views/components/table-toolbox.php'; ?>
    <?php include ROOT_PATH. '/admin/views/components/table-content.php'; ?>
</div>
