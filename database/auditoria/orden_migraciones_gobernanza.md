# AFEC-LAP — Orden y controles de migraciones de gobernanza

Este documento acompaña a `preflight_gobernanza_afec.sql`. No ejecuta cambios.

## Reglas antes de empezar

1. Hacer respaldo completo de `afec_v2` y verificar que puede restaurarse.
2. Probar primero sobre una copia de la base; no sobre la única copia local.
3. Confirmar versión de MariaDB y comparar estructura real con `database/afec_v2.sql`.
4. Ejecutar el bloque A del preflight antes de la primera migración y conservar sus resultados. A5-A6 muestran la estructura real de las dos tablas que pudieron crearse manualmente; A7 detecta columnas de migraciones no idempotentes que ya existan por una ejecución parcial. Comparar resultados antes de continuar.
5. Revisar manualmente cada resultado. Ninguna migración de este conjunto debe usarse como herramienta para borrar o corregir historial ambiguo.
6. No ejecutar una migración por segunda vez solo porque su archivo exista en Git. Algunas operaciones no son idempotentes y el repositorio no sustituye un registro de migraciones ejecutadas.

## Orden previsto para la base existente AFEC-LAP

| Orden | Archivo | Dependencias / control |
|---|---|---|
| 1 | `20261122_temporadas_por_ambito.sql` | Requiere la estructura base de `tb_temporadas`, el índice `uq_temporadas_nombre` y el organismo AFEC esperado (id 1). Agrega columnas, reasigna las temporadas preexistentes al organismo 1 y elimina el índice anterior. No repetir. |
| 2 | `20261124_administrador_organismo.sql` | Requiere `tb_roles`, `tb_usuario_alcances` y `tb_liga_organismos`. Completa `organismo_id` solo cuando el vínculo gestor permite inferir un único organismo. |
| 3 | `20261125_solicitudes_vinculacion_ligas.sql` | Crea la tabla de solicitudes de vinculación. `CREATE TABLE IF NOT EXISTS` no actualiza una tabla preexistente con estructura distinta. |
| 4 | `20261126_historial_ligas.sql` | Crea el historial administrativo. `CREATE TABLE IF NOT EXISTS` no reconcilia columnas o índices de una tabla preexistente. |
| 5 | `20261128_equipos_liga_propietaria.sql` | Requiere participaciones históricas. Agrega `tb_equipos.liga_id` sin `IF NOT EXISTS`; asigna propietario solo si la evidencia apunta a una liga única. No repetir. |
| 6 | `20261206_autorizacion_afiliacion_equipo.sql` | Requiere equipos, participaciones, afiliados, roles funcionales y afiliaciones. Si la tabla ya existe, comparar todas sus columnas, claves foráneas e índices; `IF NOT EXISTS` no repara diferencias. |
| 7 | `20261206_configuracion_torneos_historicos.sql` | Agrega campos al asistente de torneos y contexto a bloques. Verificar previamente que los nombres y tipos de columnas existentes no diverjan. El backfill solo asigna contexto inequívoco. |
| 8 | `20261206_consentimiento_participacion_equipos.sql` | Agrega metadatos de solicitud/respuesta a `tb_liga_equipos`; confirmar que no haya columnas homónimas con tipos diferentes. |
| 9 | `20261206_identificadores_afiliados_seguros.sql` | Crea la tabla de identificadores protegidos. Configurar las dos claves secretas independientes (mínimo 32 caracteres) en el entorno antes de habilitar la funcionalidad; guardarlas en un respaldo seguro y no cambiarlas ni perderlas después de almacenar identificadores. Nunca incluirlas en el repositorio ni compartirlas. |
| 10 | `20261207_roles_simultaneos_afiliacion.sql` | Ejecutar después de que exista `tb_autorizaciones_afiliacion_equipo` con el índice `uq_aut_afiliacion_pendiente`. Reemplaza la unicidad para incluir `rol_id`; detenerse si el índice esperado no existe o si hay duplicados pendientes. |
| 11 | `20261216_asignaciones_usuarios_aceptacion.sql` | Agrega trazabilidad de quién propone y quién responde una asignación. No cambia el estado de los alcances existentes; las nuevas propuestas se crean pendientes desde la aplicación. Requiere `tb_usuario_alcances` y `tb_usuarios`. |
| 12 | `20261216_solicitudes_alta_equipos.sql` | Crea el flujo de alta de equipos iniciado por ADMIN/ORGANISMO/SUPERVISOR y resuelto por la liga. Requiere `tb_equipos.liga_id` (nullable), `tb_liga_temporadas`, `tb_organismos`, `tb_usuarios` y las tablas de comunicaciones. La participación `tb_liga_equipos` se crea al aprobar. |
| 13 | `20261216_matriz_permisos_base.sql` | Crea los permisos de consulta que consume el enrutador y los asigna a los roles base. El Supervisor recibe consulta de ligas y afiliaciones, sin permisos para resolver autorizaciones. Es idempotente y no sustituye la validación de alcance por entidad. |
| 17 | `20261218_capacidades_supervisor_organismo.sql` | Garantiza los permisos de consulta de ligas y afiliaciones del Supervisor, sin conceder permisos para aprobar solicitudes de alta de equipos o afiliaciones. Idempotente; la aplicación deriva su alcance de las asignaciones aceptadas al Organismo. |
| 15 | `20261216_solicitudes_alta_temporadas.sql` | Agrega trazabilidad de propuesta y respuesta a `tb_temporadas`. ADMIN crea temporadas en estado `pendiente_autorizacion`; el ORGANISMO o la LIGA independiente propietaria debe aprobarlas antes de que puedan configurarse o activarse. |
| 16 | `20261216_temporadas_nombre_reutilizable_tras_rechazo.sql` | Sustituye la unicidad por ámbito para excluir temporadas `rechazada` mediante una columna generada nullable. Conserva el registro rechazado y permite volver a proponer el mismo nombre. Ejecutar una sola vez después de las migraciones de temporadas. |
| 17 | `20261216_historial_torneo_equipos.sql` | Crea `tb_torneo_equipo_historial` para registrar inscripciones, retiros y reincorporaciones de equipos a torneos; importa los retiros existentes que aún conservan fecha. Evita que al guardar la lista de participantes se borren los rastros anteriores. |

## Controles posteriores

1. Ejecutar el bloque B del preflight y guardar los resultados.
2. Investigar duplicados de afiliación por persona + participación + rol antes de diseñar un índice único adicional. No agrupar solo por persona/temporada: los roles simultáneos y distintas participaciones son válidos.
3. Investigar solicitudes pendientes duplicadas antes de reconstruir su índice.
4. Revisar participaciones activas en temporadas finalizadas o vínculos revocados, así como afiliaciones activas/en_proceso asociadas. Conservar los registros; resolver cada caso con una decisión administrativa trazable.
5. Revisar equipos sin `liga_id`. Los equipos con solicitudes de alta registradas permanecen sin propietario hasta que la liga resuelva; los equipos sin solicitud y con participaciones históricas ambiguas no deben recibir propietario por inferencia.
6. Confirmar columnas, índices y FKs con `SHOW CREATE TABLE` en la copia de validación. El preflight B15-B17 contrasta específicamente las tablas de identificadores protegidos, autorizaciones de afiliación con roles simultáneos y trazabilidad de asignaciones, porque algunas pudieron crearse manualmente.
7. Probar flujos de temporada, consentimiento de participación, afiliaciones y edición/cancelación de torneos sobre esa copia.

## Limitación conocida

El preflight es deliberadamente de solo lectura y no decide qué registro histórico es correcto. Tampoco puede probar las transacciones, bloqueos `FOR UPDATE`, CSRF ni el renderizado web. Esas validaciones requieren ejecutar la aplicación y la base en un entorno de pruebas. No declarar la auditoría de despliegue cerrada hasta completar esas pruebas.


## Validación automatizada

La rama incluye `.github/workflows/mariadb-migrations.yml` y `database/auditoria/validar_migraciones_mariadb.sh`. El flujo levanta MariaDB 10.4.32, carga el DDL base, crea únicamente los registros mínimos que exige la migración inicial y aplica las migraciones en el orden indicado. Después verifica la presencia de tablas y columnas de gobernanza.

Esta prueba comprueba compatibilidad DDL desde una base limpia; **no sustituye** el preflight sobre una copia de la base real `afec_v2`, la revisión de sus datos históricos ni las pruebas funcionales con usuarios y permisos reales.
