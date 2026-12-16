-- AFEC-LAP | Aprobacion de temporadas iniciadas por ADMIN
-- Las temporadas creadas por ORGANISMO o LIGA conservan su alta directa.
-- ADMIN solo puede proponerlas; el responsable del ambito debe aprobarlas.

ALTER TABLE tb_temporadas
    ADD COLUMN usuario_solicitante_id INT UNSIGNED NULL AFTER observaciones,
    ADD COLUMN usuario_respuesta_id INT UNSIGNED NULL AFTER usuario_solicitante_id,
    ADD COLUMN fecha_respuesta DATETIME NULL AFTER usuario_respuesta_id,
    ADD COLUMN motivo_respuesta VARCHAR(500) NULL AFTER fecha_respuesta,
    ADD INDEX idx_temporadas_solicitud_organismo (ambito_tipo, organismo_id, estado),
    ADD INDEX idx_temporadas_solicitud_liga (ambito_tipo, liga_propietaria_id, estado),
    ADD CONSTRAINT fk_temporadas_usuario_solicitante
        FOREIGN KEY (usuario_solicitante_id) REFERENCES tb_usuarios(id),
    ADD CONSTRAINT fk_temporadas_usuario_respuesta
        FOREIGN KEY (usuario_respuesta_id) REFERENCES tb_usuarios(id);
