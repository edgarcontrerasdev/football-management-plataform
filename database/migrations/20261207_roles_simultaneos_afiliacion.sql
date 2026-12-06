-- Ajusta la unicidad de solicitudes pendientes para respetar los roles simultáneos.
-- Una persona puede solicitar varios roles en la misma participación,
-- pero no puede duplicar una solicitud pendiente del mismo rol.
ALTER TABLE tb_autorizaciones_afiliacion_equipo
    DROP INDEX uq_aut_afiliacion_pendiente,
    ADD CONSTRAINT uq_aut_afiliacion_pendiente
        UNIQUE (liga_equipo_id, afiliado_id, rol_id, estado_pendiente);
