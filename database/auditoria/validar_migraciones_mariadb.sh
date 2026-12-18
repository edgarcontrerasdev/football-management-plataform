#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DB_NAME="${MYSQL_DATABASE:-afec_v2}"
MYSQL_HOST="${MYSQL_HOST:-127.0.0.1}"
MYSQL_PORT="${MYSQL_PORT:-3306}"
MYSQL_USER="${MYSQL_USER:-root}"

mysql_cmd() {
    mariadb --protocol=tcp -h "$MYSQL_HOST" -P "$MYSQL_PORT" -u "$MYSQL_USER" "$@"
}

echo "==> Cargando DDL base limpio"
mysql_cmd < "$ROOT_DIR/database/afec_v2.sql"

echo "==> Preparando los dos registros requeridos por la migración inicial"
mysql_cmd "$DB_NAME" <<'SQL'
INSERT INTO tb_organismos (id, nombre, tipo, estado)
VALUES (1, 'Asociación de Fútbol del Estado de Colima A.C.', 'asociacion', 'activo');

INSERT INTO tb_temporadas
    (id, temporada, fecha_inicio, fecha_fin, estado, es_actual)
VALUES
    (1, 'TEMPORADA DE PRUEBA', '2026-08-01', '2027-07-31', 'planeada', 0);
SQL

migrations=(
    20261122_temporadas_por_ambito.sql
    20261124_administrador_organismo.sql
    20261125_solicitudes_vinculacion_ligas.sql
    20261126_historial_ligas.sql
    20261128_equipos_liga_propietaria.sql
    20261206_autorizacion_afiliacion_equipo.sql
    20261206_configuracion_torneos_historicos.sql
    20261206_consentimiento_participacion_equipos.sql
    20261206_identificadores_afiliados_seguros.sql
    20261207_roles_simultaneos_afiliacion.sql
    20261216_asignaciones_usuarios_aceptacion.sql
    20261216_solicitudes_alta_equipos.sql
    20261216_matriz_permisos_base.sql
    20261218_capacidades_supervisor_organismo.sql
    20261216_solicitudes_alta_temporadas.sql
    20261216_temporadas_nombre_reutilizable_tras_rechazo.sql
    20261216_historial_torneo_equipos.sql
)

for migration in "${migrations[@]}"; do
    echo "==> Aplicando $migration"
    mysql_cmd "$DB_NAME" < "$ROOT_DIR/database/migrations/$migration"
done

echo "==> Comprobando estructura final"
checks="$(mysql_cmd --batch --skip-column-names "$DB_NAME" <<'SQL'
SELECT IF(
    (SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME IN (
         'tb_liga_organismo_solicitudes',
         'tb_liga_historial',
         'tb_autorizaciones_afiliacion_equipo',
         'tb_afiliado_identificadores',
         'tb_solicitudes_alta_equipos',
         'tb_torneo_equipo_historial'
       )) = 6,
    'OK: tablas de gobernanza',
    'ERROR: faltan tablas de gobernanza'
);

SELECT IF(
    (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND (
         (TABLE_NAME = 'tb_temporadas' AND COLUMN_NAME IN (
           'ambito_tipo', 'organismo_id', 'liga_propietaria_id',
           'propietario_id', 'temporada_nombre_vigente',
           'usuario_solicitante_id', 'usuario_respuesta_id',
           'fecha_respuesta', 'motivo_respuesta'
         ))
         OR (TABLE_NAME = 'tb_usuario_alcances' AND COLUMN_NAME IN (
           'usuario_asignador_id', 'usuario_respuesta_id',
           'fecha_respuesta', 'motivo_respuesta'
         ))
         OR (TABLE_NAME = 'tb_equipos' AND COLUMN_NAME = 'liga_id')
         OR (TABLE_NAME = 'tb_liga_equipos' AND COLUMN_NAME IN (
           'usuario_solicitante_id', 'usuario_respuesta_id', 'fecha_respuesta'
         ))
       )) = 17,
    'OK: columnas de gobernanza',
    'ERROR: faltan columnas de gobernanza'
);
SQL
)"

printf '%s\n' "$checks"
grep -q "OK: tablas de gobernanza" <<< "$checks"
grep -q "OK: columnas de gobernanza" <<< "$checks"

supervisor_permissions="$(mysql_cmd --batch --skip-column-names "$DB_NAME" <<'SQL'
SELECT COUNT(*)
FROM tb_rol_permisos rp
INNER JOIN tb_roles r ON r.id = rp.rol_id AND r.clave = 'SUPERVISOR'
INNER JOIN tb_permisos p ON p.id = rp.permiso_id
WHERE p.clave IN ('ligas.ver', 'afiliaciones.ver');
SQL
)"
if [[ "$supervisor_permissions" != "2" ]]; then
    echo "ERROR: el supervisor no tiene los permisos de consulta requeridos."
    exit 1
fi

echo "OK: permisos de consulta del supervisor"
echo "==> Migraciones compatibles con MariaDB 10.4."
