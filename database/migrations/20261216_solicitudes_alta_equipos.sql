-- AFEC-LAP | Solicitudes de alta de equipos iniciadas por ADMIN u ORGANISMO
-- La identidad del equipo queda sin liga propietaria hasta que la liga acepte.
-- La participación en temporada se crea únicamente al aprobar la solicitud.

CREATE TABLE tb_solicitudes_alta_equipos (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    equipo_id INT UNSIGNED NOT NULL,
    liga_temporada_id INT UNSIGNED NOT NULL,
    organismo_id INT UNSIGNED NULL,
    usuario_solicitante_id INT UNSIGNED NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'pendiente',
    estado_pendiente TINYINT
        AS (CASE WHEN estado = 'pendiente' THEN 1 ELSE NULL END) PERSISTENT,
    usuario_respuesta_id INT UNSIGNED NULL,
    fecha_respuesta DATETIME NULL,
    motivo_respuesta VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_solicitud_alta_equipo_equipo
        FOREIGN KEY (equipo_id) REFERENCES tb_equipos(id),
    CONSTRAINT fk_solicitud_alta_equipo_liga_temporada
        FOREIGN KEY (liga_temporada_id) REFERENCES tb_liga_temporadas(id),
    CONSTRAINT fk_solicitud_alta_equipo_organismo
        FOREIGN KEY (organismo_id) REFERENCES tb_organismos(id),
    CONSTRAINT fk_solicitud_alta_equipo_solicitante
        FOREIGN KEY (usuario_solicitante_id) REFERENCES tb_usuarios(id),
    CONSTRAINT fk_solicitud_alta_equipo_respuesta
        FOREIGN KEY (usuario_respuesta_id) REFERENCES tb_usuarios(id),
    UNIQUE KEY uq_solicitud_alta_equipo_pendiente
        (equipo_id, liga_temporada_id, estado_pendiente),
    INDEX idx_solicitud_alta_liga_estado (liga_temporada_id, estado),
    INDEX idx_solicitud_alta_organismo (organismo_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
