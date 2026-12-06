-- Extiende el esquema de torneos para soportar el asistente de configuración existente.
-- Compatible con MariaDB 10.4; IF NOT EXISTS evita duplicar columnas ya presentes.

ALTER TABLE tb_torneos
    ADD COLUMN IF NOT EXISTS inscripcion DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS fianza DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN IF NOT EXISTS moneda CHAR(3) NOT NULL DEFAULT 'MXN',
    ADD COLUMN IF NOT EXISTS requiere_pagos TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS modalidad VARCHAR(40) NOT NULL DEFAULT 'todos contra todos',
    ADD COLUMN IF NOT EXISTS tiene_liguilla TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS segunda_vuelta_puntos TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS permite_inconcluso TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS tipo_bloques VARCHAR(20) NOT NULL DEFAULT 'uno',
    ADD COLUMN IF NOT EXISTS comparte_bloques TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE tb_bloques_competencia
    ADD COLUMN IF NOT EXISTS liga_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS temporada_id INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS vueltas_planeadas DECIMAL(4,1) NOT NULL DEFAULT 1.0,
    ADD COLUMN IF NOT EXISTS impacta_estadisticas TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN IF NOT EXISTS impacta_suspensiones TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS estado VARCHAR(30) NOT NULL DEFAULT 'planeado';

ALTER TABLE tb_torneo_bloques
    ADD COLUMN IF NOT EXISTS impacta_suspensiones TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE tb_bloques_competencia
    ADD INDEX IF NOT EXISTS idx_bloques_liga_temporada (liga_id, temporada_id);

-- Recupera el contexto de bloques existentes solo cuando todas sus asociaciones
-- históricas apuntan a una misma liga y temporada. Los bloques compartidos entre
-- contextos distintos permanecen sin asignación para no inventar su propietario.
UPDATE tb_bloques_competencia bc
INNER JOIN (
    SELECT
        tb.bloque_id,
        MIN(lt.liga_id) AS liga_id,
        MIN(lt.temporada_id) AS temporada_id
    FROM tb_torneo_bloques tb
    INNER JOIN tb_torneos t ON t.id = tb.torneo_id
    INNER JOIN tb_liga_temporadas lt ON lt.id = t.liga_temporada_id
    GROUP BY tb.bloque_id
    HAVING COUNT(DISTINCT CONCAT(lt.liga_id, ':', lt.temporada_id)) = 1
) contexto ON contexto.bloque_id = bc.id
SET bc.liga_id = contexto.liga_id,
    bc.temporada_id = contexto.temporada_id
WHERE bc.liga_id IS NULL
  AND bc.temporada_id IS NULL;
