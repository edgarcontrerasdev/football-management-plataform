-- AFEC-LAP | Permitir reutilizar el nombre de una temporada rechazada
-- Conserva íntegramente las temporadas rechazadas y su historial.
-- Solo impide duplicados entre temporadas que siguen vigentes en el flujo.

ALTER TABLE tb_temporadas
    DROP INDEX uq_temporadas_ambito_nombre,
    ADD COLUMN temporada_nombre_vigente VARCHAR(50)
        GENERATED ALWAYS AS (
            CASE WHEN estado = 'rechazada' THEN NULL ELSE temporada END
        ) PERSISTENT,
    ADD UNIQUE KEY uq_temporadas_ambito_nombre_vigente
        (ambito_tipo, propietario_id, temporada_nombre_vigente);
