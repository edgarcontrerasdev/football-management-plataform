-- Consentimiento del equipo titular antes de iniciar un trámite de afiliación.
-- La afiliación y el trámite se crean únicamente al aprobarse esta autorización.
CREATE TABLE IF NOT EXISTS tb_autorizaciones_afiliacion_equipo (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    equipo_id INT UNSIGNED NOT NULL,
    liga_equipo_id INT UNSIGNED NOT NULL,
    afiliado_id INT UNSIGNED NOT NULL,
    rol_id INT UNSIGNED NOT NULL,
    usuario_solicitante_id INT UNSIGNED NOT NULL,
    rol_solicitante VARCHAR(20) NOT NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'pendiente',
    usuario_respuesta_id INT UNSIGNED NULL,
    fecha_respuesta DATETIME NULL,
    motivo_respuesta VARCHAR(255) NULL,
    afiliacion_id INT UNSIGNED NULL,
    estado_pendiente TINYINT AS (CASE WHEN estado = 'pendiente' THEN 1 ELSE NULL END) PERSISTENT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_aut_afiliacion_equipo_equipo
        FOREIGN KEY (equipo_id) REFERENCES tb_equipos(id),
    CONSTRAINT fk_aut_afiliacion_equipo_participacion
        FOREIGN KEY (liga_equipo_id) REFERENCES tb_liga_equipos(id),
    CONSTRAINT fk_aut_afiliacion_equipo_afiliado
        FOREIGN KEY (afiliado_id) REFERENCES tb_afiliados(id),
    CONSTRAINT fk_aut_afiliacion_equipo_rol
        FOREIGN KEY (rol_id) REFERENCES tb_roles_funcionales(id),
    CONSTRAINT fk_aut_afiliacion_equipo_afiliacion
        FOREIGN KEY (afiliacion_id) REFERENCES tb_afiliaciones(id),
    CONSTRAINT uq_aut_afiliacion_pendiente
        UNIQUE (liga_equipo_id, afiliado_id, rol_id, estado_pendiente),
    INDEX idx_aut_afiliacion_equipo_estado (equipo_id, estado, created_at),
    INDEX idx_aut_afiliacion_solicitante (usuario_solicitante_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
