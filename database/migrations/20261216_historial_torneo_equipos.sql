-- AFEC-LAP | Historial de inscripciones, retiros y reincorporaciones a torneos
-- Conserva cada movimiento sin depender de los campos resumidos de tb_torneo_equipos.

CREATE TABLE IF NOT EXISTS tb_torneo_equipo_historial (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    torneo_id INT UNSIGNED NOT NULL,
    equipo_id INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NULL,
    accion VARCHAR(30) NOT NULL,
    estado_anterior VARCHAR(30) NULL,
    estado_nuevo VARCHAR(30) NOT NULL,
    motivo VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_torneo_equipo_historial_torneo
        FOREIGN KEY (torneo_id) REFERENCES tb_torneos(id),
    CONSTRAINT fk_torneo_equipo_historial_equipo
        FOREIGN KEY (equipo_id) REFERENCES tb_equipos(id),
    CONSTRAINT fk_torneo_equipo_historial_usuario
        FOREIGN KEY (usuario_id) REFERENCES tb_usuarios(id)
        ON DELETE SET NULL,
    INDEX idx_torneo_equipo_historial_torneo_fecha (torneo_id, created_at),
    INDEX idx_torneo_equipo_historial_equipo_fecha (equipo_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Importa retiros que aún conservan fecha/motivo en la fila vigente.
INSERT INTO tb_torneo_equipo_historial
    (torneo_id, equipo_id, usuario_id, accion, estado_anterior, estado_nuevo, motivo, created_at)
SELECT te.torneo_id, te.equipo_id, NULL, 'retiro_historico',
       NULL, 'retirado', te.motivo_retiro,
       COALESCE(te.fecha_retiro, te.updated_at, te.created_at)
FROM tb_torneo_equipos te
WHERE te.estado_inscripcion = 'retirado'
  AND te.fecha_retiro IS NOT NULL
  AND NOT EXISTS (
      SELECT 1
      FROM tb_torneo_equipo_historial h
      WHERE h.torneo_id = te.torneo_id
        AND h.equipo_id = te.equipo_id
        AND h.accion = 'retiro_historico'
        AND h.created_at = COALESCE(te.fecha_retiro, te.updated_at, te.created_at)
  );
