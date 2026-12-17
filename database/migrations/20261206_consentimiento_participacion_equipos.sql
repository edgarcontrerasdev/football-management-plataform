-- AFEC-LAP: consentimiento expreso del equipo para participar por temporada.
-- La participación sigue viviendo en tb_liga_equipos; no se elimina historial.
ALTER TABLE tb_liga_equipos
    ADD COLUMN IF NOT EXISTS usuario_solicitante_id INT UNSIGNED NULL AFTER fecha_solicitud,
    ADD COLUMN IF NOT EXISTS usuario_respuesta_id INT UNSIGNED NULL AFTER usuario_solicitante_id,
    ADD COLUMN IF NOT EXISTS fecha_respuesta DATETIME NULL AFTER usuario_respuesta_id;

ALTER TABLE tb_liga_equipos
    ADD INDEX IF NOT EXISTS idx_liga_equipos_consentimiento (equipo_id, estado_participacion, fecha_solicitud),
    ADD CONSTRAINT fk_liga_equipos_usuario_solicitante
        FOREIGN KEY (usuario_solicitante_id) REFERENCES tb_usuarios(id),
    ADD CONSTRAINT fk_liga_equipos_usuario_respuesta
        FOREIGN KEY (usuario_respuesta_id) REFERENCES tb_usuarios(id);
