-- AFEC-LAP | Preflight de gobernanza e integridad historica
-- SOLO LECTURA: USE selecciona la base de datos y el resto del archivo son SELECT.
-- No crea, modifica ni elimina datos, indices o tablas.
--
-- Ejecutar sobre una COPIA de afec_v2 antes de aplicar migraciones.
-- Ejecutar los bloques por etapa:
--   A) Antes de 20261122_temporadas_por_ambito.sql.
--   B) Despues de aplicar las migraciones de temporadas, equipos y afiliaciones.
--
-- IMPORTANTE:
--   * No ejecutar migraciones sobre la base productiva/local original sin respaldo.
--   * No corregir automaticamente los hallazgos: son datos historicos que requieren
--     revision y decision explicita.
--   * Los bloques B requieren que existan las tablas/columnas creadas por las
--     migraciones correspondientes.

USE afec_v2;

-- ============================================================================
-- A. PRECONDICIONES ANTES DE 20261122_temporadas_por_ambito.sql
-- ============================================================================

-- A1. La migracion inicial asume que existe el organismo AFEC con id=1.
SELECT id, nombre, estado
FROM tb_organismos
WHERE id = 1;

-- A2. La migracion inicial fue escrita para una sola temporada preexistente
-- y asume expresamente que su ID es 1. Detenerse si no se cumplen AMBAS
-- condiciones: una sola fila y presencia de id=1. La migracion asigna
-- organismo_id=1 a todas las temporadas existentes.
SELECT COUNT(*) AS total_temporadas,
       SUM(CASE WHEN id = 1 THEN 1 ELSE 0 END) AS existe_temporada_id_1,
       GROUP_CONCAT(id ORDER BY id) AS temporada_ids,
       CASE
           WHEN COUNT(*) = 1 AND SUM(CASE WHEN id = 1 THEN 1 ELSE 0 END) = 1
           THEN 'OK'
           ELSE 'DETENER Y REVISAR'
       END AS resultado_preflight
FROM tb_temporadas;

-- A3. Mostrar temporadas existentes y sus relaciones actuales con ligas.
SELECT t.id, t.temporada, t.estado, t.es_actual,
       COUNT(DISTINCT lt.liga_id) AS ligas_relacionadas,
       GROUP_CONCAT(DISTINCT lt.liga_id ORDER BY lt.liga_id) AS liga_ids
FROM tb_temporadas t
LEFT JOIN tb_liga_temporadas lt ON lt.temporada_id = t.id
GROUP BY t.id, t.temporada, t.estado, t.es_actual
ORDER BY t.id;

-- A4. Verificar que la columna/indice que la migracion elimina existe.
SELECT INDEX_NAME, NON_UNIQUE
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'tb_temporadas'
  AND INDEX_NAME = 'uq_temporadas_nombre';

-- A5. Detectar tablas creadas manualmente antes de ejecutar migraciones.
-- CREATE TABLE IF NOT EXISTS no corrige una estructura previa.
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'tb_autorizaciones_afiliacion_equipo',
      'tb_afiliado_identificadores'
  )
ORDER BY TABLE_NAME;

-- A6. Si alguna tabla anterior existe, revisar columnas e índices antes
-- de continuar. Comparar estos resultados con los archivos de migración.
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA = DATABASE()
  AND c.TABLE_NAME IN (
      'tb_autorizaciones_afiliacion_equipo',
      'tb_afiliado_identificadores'
  )
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION;

SELECT s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE,
       GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX) AS columnas
FROM information_schema.STATISTICS s
WHERE s.TABLE_SCHEMA = DATABASE()
  AND s.TABLE_NAME IN (
      'tb_autorizaciones_afiliacion_equipo',
      'tb_afiliado_identificadores'
  )
GROUP BY s.TABLE_NAME, s.INDEX_NAME, s.NON_UNIQUE
ORDER BY s.TABLE_NAME, s.INDEX_NAME;

-- A7. Detectar columnas de migraciones que no son idempotentes.
-- Si alguna ya existe antes de ejecutar su migración, detenerse y revisar
-- qué parte del cambio fue aplicada previamente.
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.COLUMN_TYPE
FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA = DATABASE()
  AND (
      (c.TABLE_NAME = 'tb_equipos' AND c.COLUMN_NAME = 'liga_id')
      OR (c.TABLE_NAME = 'tb_temporadas' AND c.COLUMN_NAME IN (
          'ambito_tipo', 'organismo_id', 'liga_propietaria_id',
          'propietario_id', 'temporada_nombre_vigente',
          'usuario_solicitante_id', 'usuario_respuesta_id',
          'fecha_respuesta', 'motivo_respuesta'
      ))
      OR (c.TABLE_NAME = 'tb_liga_equipos' AND c.COLUMN_NAME IN (
          'usuario_solicitante_id', 'usuario_respuesta_id', 'fecha_respuesta'
      ))
      OR (c.TABLE_NAME = 'tb_usuario_alcances' AND c.COLUMN_NAME IN (
          'usuario_asignador_id', 'usuario_respuesta_id',
          'fecha_respuesta', 'motivo_respuesta'
      ))
  )
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION;

-- ============================================================================
-- B. VALIDACIONES DESPUES DE LAS MIGRACIONES DE GOBERNANZA
-- ============================================================================

-- B1. Temporadas activas multiples dentro del mismo ambito/propietario.
SELECT ambito_tipo, propietario_id,
       COUNT(*) AS temporadas_activas,
       GROUP_CONCAT(id ORDER BY id) AS temporada_ids
FROM tb_temporadas
WHERE estado = 'activa'
GROUP BY ambito_tipo, propietario_id
HAVING COUNT(*) > 1;

-- B2. Temporadas cuyo estado y bandera es_actual no concuerdan.
-- Revisar cada fila; no todas las temporadas activas necesariamente deben
-- compartir la bandera si la regla de negocio del ambito exige una sola actual.
SELECT id, temporada, ambito_tipo, organismo_id, liga_propietaria_id,
       estado, es_actual
FROM tb_temporadas
WHERE (estado = 'activa' AND es_actual <> 1)
   OR (estado <> 'activa' AND es_actual = 1)
ORDER BY ambito_tipo, organismo_id, liga_propietaria_id, id;

-- B3. Participaciones activas vinculadas a una liga-temporada o temporada
-- que ya no esta activa. Se conservan; el resultado requiere revision.
SELECT le.id AS liga_equipo_id, le.equipo_id,
       lt.id AS liga_temporada_id, lt.liga_id, l.estado AS estado_liga,
       lt.estado AS estado_vinculo,
       t.id AS temporada_id, t.temporada, t.estado AS estado_temporada,
       le.estado_participacion
FROM tb_liga_equipos le
INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
INNER JOIN tb_ligas l ON l.id = lt.liga_id
INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
WHERE le.estado_participacion = 'activo'
  AND (l.estado <> 'activo' OR lt.estado <> 'activo' OR t.estado <> 'activa')
ORDER BY t.id, lt.liga_id, le.equipo_id;

-- B4. Afiliaciones activas o en tramite sobre participaciones que ya no estan
-- vigentes. No se desactivan automaticamente: revisar caso por caso.
SELECT a.id AS afiliacion_id, a.afiliado_id, a.rol_id,
       a.estado_afiliacion, a.estado_tramite,
       le.id AS liga_equipo_id, le.estado_participacion,
       lt.estado AS estado_vinculo, l.estado AS estado_liga,
       t.id AS temporada_id, t.estado AS estado_temporada
FROM tb_afiliaciones a
INNER JOIN tb_liga_equipos le ON le.id = a.liga_equipo_id
INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
INNER JOIN tb_ligas l ON l.id = lt.liga_id
INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
WHERE (a.estado_afiliacion = 'activa' OR a.estado_tramite = 'en_proceso')
  AND (le.estado_participacion <> 'activo'
       OR lt.estado <> 'activo'
       OR l.estado <> 'activo'
       OR t.estado <> 'activa')
ORDER BY a.afiliado_id, a.liga_equipo_id, a.rol_id, a.id;

-- B5. Duplicados que impedirian imponer unicidad logica por persona,
-- participacion y rol. Considera afiliaciones activas O en_proceso.
SELECT afiliado_id, liga_equipo_id, rol_id,
       COUNT(*) AS registros_relevantes,
       GROUP_CONCAT(
           CONCAT(id, ':', estado_afiliacion, '/', estado_tramite)
           ORDER BY id SEPARATOR ', '
       ) AS detalle
FROM tb_afiliaciones
WHERE estado_afiliacion = 'activa'
   OR estado_tramite = 'en_proceso'
GROUP BY afiliado_id, liga_equipo_id, rol_id
HAVING COUNT(*) > 1
ORDER BY afiliado_id, liga_equipo_id, rol_id;

-- B6. Solicitudes de autorizacion pendientes duplicadas por persona,
-- participacion y rol. Debe ejecutarse despues de crear la tabla.
SELECT afiliado_id, liga_equipo_id, rol_id,
       COUNT(*) AS solicitudes_pendientes,
       GROUP_CONCAT(id ORDER BY id) AS solicitud_ids
FROM tb_autorizaciones_afiliacion_equipo
WHERE estado = 'pendiente'
GROUP BY afiliado_id, liga_equipo_id, rol_id
HAVING COUNT(*) > 1
ORDER BY afiliado_id, liga_equipo_id, rol_id;

-- B7. Equipos sin liga propietaria y sin solicitud de alta registrada.
-- Los equipos con solicitudes pendientes/rechazadas son parte del flujo nuevo
-- y permanecen sin propietario hasta que una liga apruebe el alta.
-- Los resultados de esta consulta sí requieren revisión manual.
SELECT e.id, e.nombre, e.siglas, e.liga_id
FROM tb_equipos e
WHERE e.liga_id IS NULL
  AND NOT EXISTS (
      SELECT 1
      FROM tb_solicitudes_alta_equipos s
      WHERE s.equipo_id = e.id
  )
ORDER BY e.id;

-- B8. Comprobar si hay equipos relacionados historicamente con mas de una
-- liga; estos no deben recibir propietario inferido automaticamente.
SELECT le.equipo_id,
       COUNT(DISTINCT lt.liga_id) AS ligas_historicas,
       GROUP_CONCAT(DISTINCT lt.liga_id ORDER BY lt.liga_id) AS liga_ids
FROM tb_liga_equipos le
INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
GROUP BY le.equipo_id
HAVING COUNT(DISTINCT lt.liga_id) > 1
ORDER BY le.equipo_id;

-- B9. Asignaciones de usuario pendientes o rechazadas. Esta consulta requiere
-- ejecutar previamente 20261216_asignaciones_usuarios_aceptacion.sql.
SELECT ua.id, ua.usuario_id, u.usuario,
       ua.tipo_entidad, ua.entidad_id, ua.estado,
       ua.usuario_asignador_id, ua.usuario_respuesta_id,
       ua.created_at, ua.fecha_respuesta, ua.motivo_respuesta
FROM tb_usuario_alcances ua
INNER JOIN tb_usuarios u ON u.id = ua.usuario_id
WHERE ua.estado IN ('pendiente', 'rechazado', 'revocado')
ORDER BY ua.created_at DESC, ua.id DESC;

-- B10. Solicitudes de alta de equipos pendientes y resueltas.
-- Requiere 20261216_solicitudes_alta_equipos.sql.
SELECT s.id, s.equipo_id, e.nombre AS equipo,
       lt.liga_id, l.nombre AS liga,
       s.organismo_id, o.nombre AS organismo,
       s.estado, s.usuario_solicitante_id, s.usuario_respuesta_id,
       s.created_at, s.fecha_respuesta, s.motivo_respuesta
FROM tb_solicitudes_alta_equipos s
INNER JOIN tb_equipos e ON e.id = s.equipo_id
INNER JOIN tb_liga_temporadas lt ON lt.id = s.liga_temporada_id
INNER JOIN tb_ligas l ON l.id = lt.liga_id
LEFT JOIN tb_organismos o ON o.id = s.organismo_id
ORDER BY s.created_at DESC, s.id DESC;

-- B11. Permisos de ruta sin asignación a los roles base.
-- Requiere 20261216_matriz_permisos_base.sql.
SELECT r.clave AS rol, p.clave AS permiso
FROM tb_roles r
CROSS JOIN tb_permisos p
LEFT JOIN tb_rol_permisos rp
    ON rp.rol_id = r.id AND rp.permiso_id = p.id
WHERE rp.id IS NULL
  AND (
      (r.clave = 'ADMIN')
      OR (r.clave = 'ORGANISMO' AND p.clave IN (
          'temporadas.ver', 'ligas.ver', 'equipos.ver', 'torneos.ver',
          'afiliaciones.ver', 'organismos.ver', 'usuarios.ver'
      ))
      OR (r.clave = 'LIGA' AND p.clave IN (
          'temporadas.ver', 'ligas.ver', 'liga.ver', 'equipos.ver',
          'torneos.ver', 'afiliaciones.ver'
      ))
      OR (r.clave = 'EQUIPO' AND p.clave IN ('equipos.ver', 'afiliaciones.ver'))
      OR (r.clave = 'SUPERVISOR' AND p.clave IN (
          'temporadas.ver', 'equipos.ver', 'torneos.ver', 'organismos.ver', 'clubes.ver'
      ))
  )
ORDER BY r.clave, p.clave;

-- B12. Propuestas de temporada pendientes y decisiones históricas.
-- Requiere 20261216_solicitudes_alta_temporadas.sql.
SELECT t.id, t.temporada, t.ambito_tipo,
       t.organismo_id, o.nombre AS organismo,
       t.liga_propietaria_id, l.nombre AS liga,
       t.estado, t.usuario_solicitante_id, us.usuario AS solicitante,
       t.usuario_respuesta_id, ur.usuario AS usuario_respuesta,
       t.created_at, t.fecha_respuesta, t.motivo_respuesta
FROM tb_temporadas t
LEFT JOIN tb_organismos o ON o.id = t.organismo_id
LEFT JOIN tb_ligas l ON l.id = t.liga_propietaria_id
LEFT JOIN tb_usuarios us ON us.id = t.usuario_solicitante_id
LEFT JOIN tb_usuarios ur ON ur.id = t.usuario_respuesta_id
WHERE t.estado IN ('pendiente_autorizacion', 'rechazada')
ORDER BY t.created_at DESC, t.id DESC;

-- B13. No debe haber nombres duplicados entre temporadas no rechazadas
-- dentro del mismo ámbito. Requiere la migración de nombre reutilizable.
SELECT ambito_tipo, propietario_id, temporada, COUNT(*) AS registros
FROM tb_temporadas
WHERE estado <> 'rechazada'
GROUP BY ambito_tipo, propietario_id, temporada
HAVING COUNT(*) > 1
ORDER BY ambito_tipo, propietario_id, temporada;

-- B14. Retiros de equipos de torneos que aún no tienen evento histórico.
-- Requiere 20261216_historial_torneo_equipos.sql. Cualquier fila devuelta
-- necesita revisión; los retiros con fecha se importan al crear la tabla.
SELECT te.id, te.torneo_id, te.equipo_id, te.estado_inscripcion,
       te.fecha_retiro, te.motivo_retiro
FROM tb_torneo_equipos te
LEFT JOIN tb_torneo_equipo_historial h
       ON h.torneo_id = te.torneo_id
      AND h.equipo_id = te.equipo_id
      AND h.accion IN ('retiro', 'retiro_historico')
WHERE te.estado_inscripcion = 'retirado'
  AND h.id IS NULL
ORDER BY te.torneo_id, te.equipo_id;

-- B15. Verificar estructura mínima de identificadores protegidos.
-- La tabla pudo haberse creado manualmente antes de ejecutar la migración.
-- Deben aparecer todas las columnas y los dos índices únicos esperados.
SELECT c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA = DATABASE()
  AND c.TABLE_NAME = 'tb_afiliado_identificadores'
  AND c.COLUMN_NAME IN ('afiliado_id', 'tipo', 'hash_busqueda', 'valor_cifrado', 'mascara')
ORDER BY c.ORDINAL_POSITION;

SELECT s.INDEX_NAME, s.NON_UNIQUE,
       GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX) AS columnas
FROM information_schema.STATISTICS s
WHERE s.TABLE_SCHEMA = DATABASE()
  AND s.TABLE_NAME = 'tb_afiliado_identificadores'
  AND s.INDEX_NAME IN ('uq_afiliado_identificador_tipo', 'uq_afiliado_identificador_hash')
GROUP BY s.INDEX_NAME, s.NON_UNIQUE
ORDER BY s.INDEX_NAME;

-- B16. Confirmar que la unicidad de preafiliaciones contempla roles simultáneos.
-- La secuencia esperada es liga_equipo_id, afiliado_id, rol_id, estado_pendiente.
SELECT s.INDEX_NAME, s.NON_UNIQUE,
       GROUP_CONCAT(s.COLUMN_NAME ORDER BY s.SEQ_IN_INDEX) AS columnas
FROM information_schema.STATISTICS s
WHERE s.TABLE_SCHEMA = DATABASE()
  AND s.TABLE_NAME = 'tb_autorizaciones_afiliacion_equipo'
  AND s.INDEX_NAME = 'uq_aut_afiliacion_pendiente'
GROUP BY s.INDEX_NAME, s.NON_UNIQUE;

-- B17. Confirmar columnas de trazabilidad de asignaciones de usuarios.
-- Si la tabla fue migrada parcialmente o creada manualmente, comparar tipos.
SELECT c.COLUMN_NAME, c.COLUMN_TYPE, c.IS_NULLABLE
FROM information_schema.COLUMNS c
WHERE c.TABLE_SCHEMA = DATABASE()
  AND c.TABLE_NAME = 'tb_usuario_alcances'
  AND c.COLUMN_NAME IN (
      'usuario_asignador_id', 'usuario_respuesta_id',
      'fecha_respuesta', 'motivo_respuesta'
  )
ORDER BY c.ORDINAL_POSITION;

-- ============================================================================
-- FIN. Cualquier resultado debe documentarse y resolverse antes de crear
-- restricciones unicas adicionales o habilitar cambios sobre datos historicos.
-- ============================================================================
