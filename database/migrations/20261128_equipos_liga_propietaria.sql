-- Asigna una liga propietaria a cada equipo.
-- Ejecutar una sola vez sobre la base existente afec_v2.
--
-- La columna se agrega inicialmente como NULL para no asignar equipos
-- históricos a una liga incorrecta. Se rellenan automáticamente solo los
-- equipos que tienen participación histórica en una única liga.
-- Los equipos sin relación o relacionados con varias ligas deben revisarse
-- y asignarse manualmente antes de hacer la columna NOT NULL.

ALTER TABLE tb_equipos
    ADD COLUMN liga_id INT UNSIGNED NULL AFTER nombre,
    ADD INDEX idx_equipos_liga (liga_id),
    ADD CONSTRAINT fk_equipos_liga
        FOREIGN KEY (liga_id) REFERENCES tb_ligas(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT;

UPDATE tb_equipos e
INNER JOIN (
    SELECT equipo_id, MIN(liga_id) AS liga_id
    FROM (
        SELECT DISTINCT le.equipo_id, lt.liga_id
        FROM tb_liga_equipos le
        INNER JOIN tb_liga_temporadas lt
            ON lt.id = le.liga_temporada_id
    ) relaciones
    GROUP BY equipo_id
    HAVING COUNT(DISTINCT liga_id) = 1
) propietario ON propietario.equipo_id = e.id
SET e.liga_id = propietario.liga_id;

-- Verificación posterior:
-- SELECT id, nombre FROM tb_equipos WHERE liga_id IS NULL;
-- Cada resultado requiere asignación manual a su liga propietaria.
-- Una vez resueltos todos, puede aplicarse:
-- ALTER TABLE tb_equipos MODIFY liga_id INT UNSIGNED NOT NULL;
