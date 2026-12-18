-- AFEC-LAP | Capacidades operativas del Supervisor institucional
-- Mantiene el principio de mínimo privilegio: lectura institucional y acceso
-- a flujos de solicitud; nunca concede permisos de resolución/aprobación.

INSERT INTO tb_rol_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM tb_roles r
INNER JOIN tb_permisos p
    ON p.clave IN ('ligas.ver', 'afiliaciones.ver')
WHERE r.clave = 'SUPERVISOR'
  AND r.estado = 'activo'
  AND p.estado = 'activo'
ON DUPLICATE KEY UPDATE
    rol_id = VALUES(rol_id);
