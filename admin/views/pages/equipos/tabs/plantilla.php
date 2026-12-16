<div class="card border-0 shadow-sm">
    <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-1">Plantilla oficial vigente</h5>
                <p class="text-muted mb-0">Personas con afiliación oficial activa en la participación y temporada actuales del equipo.</p>
            </div>
            <a href="index.php?page=afiliaciones" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-person-vcard me-1"></i>Ir a afiliaciones
            </a>
        </div>

        <?php if (empty($plantilla)): ?>
            <div class="text-center py-4">
                <i class="bi bi-people display-6 text-muted"></i>
                <p class="text-muted mt-2 mb-0">Este equipo todavía no tiene afiliaciones oficiales activas en una temporada vigente.</p>
            </div>
        <?php else: ?>
            <div class="d-flex align-items-center gap-2 mb-3">
                <span class="badge text-bg-primary"><?= count($plantilla) ?> integrante(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>Rol funcional</th>
                            <th>Número de afiliación</th>
                            <th>Fecha de inicio</th>
                            <th>Trámite</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plantilla as $integrante): ?>
                            <tr>
                                <td class="fw-semibold"><?= htmlspecialchars($integrante['nombre_completo'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($integrante['rol_funcional'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($integrante['numero_afiliacion'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= !empty($integrante['fecha_inicio']) ? htmlspecialchars(date('d/m/Y', strtotime($integrante['fecha_inicio'])), ENT_QUOTES, 'UTF-8') : '-' ?></td>
                                <td><span class="badge text-bg-success">Oficial</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
