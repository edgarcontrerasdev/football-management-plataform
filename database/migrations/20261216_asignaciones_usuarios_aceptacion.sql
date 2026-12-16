-- AFEC-LAP | Aceptacion e historial de asignaciones de usuarios
-- Compatible con MariaDB 10.4. Ejecutar una sola vez despues del respaldo.
-- Los alcances existentes conservan su estado y acceso; solo las nuevas
-- asignaciones creadas por la aplicacion se insertaran como pendientes.

ALTER TABLE tb_usuario_alcances
    ADD COLUMN usuario_asignador_id INT UNSIGNED NULL AFTER usuario_id,
    ADD COLUMN fecha_respuesta DATETIME NULL AFTER fecha_fin,
    ADD COLUMN usuario_respuesta_id INT UNSIGNED NULL AFTER usuario_asignador_id,
    ADD COLUMN motivo_respuesta VARCHAR(500) NULL AFTER observaciones,
    ADD INDEX idx_usuario_alcances_usuario_estado (usuario_id, estado),
    ADD CONSTRAINT fk_usuario_alcances_asignador
        FOREIGN KEY (usuario_asignador_id) REFERENCES tb_usuarios(id),
    ADD CONSTRAINT fk_usuario_alcances_respuesta
        FOREIGN KEY (usuario_respuesta_id) REFERENCES tb_usuarios(id);
