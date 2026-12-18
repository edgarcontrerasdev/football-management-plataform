-- AFEC-LAP | Matriz inicial de permisos por rol
-- Completa los catálogos que consume AuthorizationService.
-- No cambia los alcances por organismo, liga o equipo.

INSERT INTO tb_permisos (clave, nombre, modulo, descripcion, estado) VALUES
    ('temporadas.ver', 'Consultar temporadas', 'temporadas', 'Consultar temporadas dentro del ámbito autorizado.', 'activo'),
    ('ligas.ver', 'Consultar ligas', 'ligas', 'Consultar ligas dentro del ámbito autorizado.', 'activo'),
    ('liga.ver', 'Consultar panel de liga', 'ligas', 'Acceder al panel de la liga asignada.', 'activo'),
    ('equipos.ver', 'Consultar equipos', 'equipos', 'Consultar equipos y plantillas dentro del ámbito autorizado.', 'activo'),
    ('torneos.ver', 'Consultar torneos', 'torneos', 'Consultar torneos dentro del ámbito autorizado.', 'activo'),
    ('afiliaciones.ver', 'Consultar afiliaciones', 'afiliaciones', 'Consultar trámites y afiliaciones permitidos por el ámbito.', 'activo'),
    ('organismos.ver', 'Consultar organismos', 'organismos', 'Consultar organismos autorizados.', 'activo'),
    ('usuarios.ver', 'Consultar usuarios', 'usuarios', 'Administrar cuentas dentro del ámbito permitido.', 'activo'),
    ('clubes.ver', 'Consultar clubes', 'clubes', 'Consultar el catálogo de clubes.', 'activo')
ON DUPLICATE KEY UPDATE
    nombre = VALUES(nombre),
    modulo = VALUES(modulo),
    descripcion = VALUES(descripcion),
    estado = 'activo';

INSERT INTO tb_rol_permisos (rol_id, permiso_id)
SELECT r.id, p.id
FROM tb_roles r
CROSS JOIN tb_permisos p
WHERE
    r.clave = 'ADMIN'
    OR (r.clave = 'ORGANISMO' AND p.clave IN (
        'temporadas.ver', 'ligas.ver', 'equipos.ver', 'torneos.ver',
        'afiliaciones.ver', 'organismos.ver', 'usuarios.ver'
    ))
    OR (r.clave = 'LIGA' AND p.clave IN (
        'temporadas.ver', 'ligas.ver', 'liga.ver', 'equipos.ver',
        'torneos.ver', 'afiliaciones.ver'
    ))
    OR (r.clave = 'EQUIPO' AND p.clave IN (
        'equipos.ver', 'afiliaciones.ver'
    ))
    OR (r.clave = 'SUPERVISOR' AND p.clave IN (
        'temporadas.ver', 'ligas.ver', 'equipos.ver', 'torneos.ver',
        'afiliaciones.ver', 'organismos.ver', 'clubes.ver'
    ))
ON DUPLICATE KEY UPDATE
    rol_id = VALUES(rol_id);
