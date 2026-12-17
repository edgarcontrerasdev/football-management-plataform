# Modelo operativo y de autorizaciones AFEC-LAP

## Objetivo

Alinear AFEC-LAP con el proceso institucional real sin reemplazar las entidades e historiales que ya existen. Este documento es la referencia funcional para los ajustes de código y migraciones de la rama `feature/gobernanza-historicos-afec`.

## Roles de acceso

- **ADMIN**: administra la plataforma y puede iniciar altas de organismos, ligas, equipos, temporadas y cuentas. No sustituye la aceptación del responsable designado cuando el proceso la requiera.
- **ORGANISMO**: administra los organismos que tiene asignados; crea ligas y temporadas propias; consulta las ligas gestionadas, sus equipos y plantillas; puede solicitar la incorporación de equipos a una liga.
- **LIGA**: administra su liga; registra equipos propios; inscribe equipos en temporadas activas; consulta sus plantillas y atiende solicitudes de incorporación de equipos.
- **EQUIPO**: administra su equipo y solicita la preafiliación de jugadores; consulta sus solicitudes y plantilla.
- **SUPERVISOR**: rol previsto para consulta y supervisión con alcances explícitos. Su alta desde la interfaz está deshabilitada en esta fase hasta definir y probar su asignación institucional.

## Separación de conceptos

1. La cuenta de usuario identifica a una persona que inicia sesión.
2. El rol determina las operaciones permitidas.
3. El alcance determina sobre qué organismo, liga o equipo se pueden ejercer esos permisos.
4. La solicitud/aceptación determina si una relación o asignación propuesta ya puede producir efectos.
5. La participación en temporada y la afiliación de una persona son registros históricos separados de la identidad permanente.

Un usuario no debe obtener acceso a una entidad solo porque alguien haya escrito su ID en un formulario. Todo alcance debe validarse en servidor y conservar su historial.

## Flujos institucionales

### Organismos
- ADMIN registra el organismo. Desde su detalle puede crear la cuenta del responsable y proponer la asignación; si la cuenta ya existe, la asignación se propone desde la administración de usuarios. El usuario debe aceptarla.
- El registro y la asignación del responsable deben quedar trazables.
- El responsable designado recibe una notificación y acepta o rechaza su asignación.
- Mientras la asignación no esté aceptada, no debe habilitar administración efectiva del organismo.
- Si la persona aún no tiene cuenta, ADMIN u ORGANISMO crea la cuenta y propone su asignación. El usuario inicia sesión con sus credenciales y acepta o rechaza el ámbito desde `Mis asignaciones`; la cuenta puede existir, pero el ámbito no concede acceso hasta ser aceptado.

### Ligas
- ORGANISMO puede crear una liga dentro de su ámbito y queda como organismo gestor.
- ADMIN puede crear ligas independientes y asignarles un responsable. Las ligas vinculadas a un organismo se crean desde el ámbito de ese ORGANISMO.
- Si el alta o asignación necesita un responsable de liga, se crea una asignación pendiente y el responsable debe aceptarla.
- Las relaciones organismo-liga existentes y su historial se conservan. Solo un vínculo activo con `es_gestor = 1` confiere administración y determina que una liga utiliza el calendario del organismo; un vínculo colaborador sin facultad gestora no elimina el carácter independiente de la liga.

### Equipos
- LIGA crea equipos de su propiedad.
- ORGANISMO o ADMIN pueden iniciar el alta/incorporación de un equipo para una liga, pero la liga propietaria debe recibir y resolver la solicitud.
- La aceptación de la liga crea/activa la participación correspondiente; el rechazo conserva motivo, fecha y responsable.
- La identidad permanente del equipo no se duplica por temporada. Se conserva `tb_equipos.liga_id` como liga propietaria y `tb_liga_equipos` como participación histórica en una temporada concreta.

### Temporadas
- ORGANISMO crea temporadas de su ámbito.
- La temporada es propiedad del organismo y puede habilitar ligas mediante `tb_liga_temporadas`.
- No se deben crear temporadas duplicadas por liga cuando el organismo administra el calendario común, salvo que el producto habilite expresamente un ámbito de liga independiente.
- Las temporadas finalizadas/cerradas no admiten nuevas modificaciones de participación.

### Preafiliación y afiliación
- EQUIPO inicia la preafiliación de una persona para una participación concreta y un rol funcional.
- El consentimiento para iniciar el trámite no equivale a afiliación oficial.
- La afiliación permanece inactiva/en trámite hasta que se complete la revisión documental y la autorización institucional definida.
- La misma persona puede tener roles funcionales distintos y registros en otras participaciones; se impide solo la duplicidad activa/en trámite de la misma persona + participación + rol.
- Las bajas y cambios se conservan como historial.

## Usuarios y asignaciones

- La cuenta y sus alcances deben administrarse por separado.
- Un alcance se compone de usuario + tipo de entidad + entidad; el rol principal permanece en `tb_usuarios.rol_id`.
- Una cuenta conserva un solo rol principal y recibe únicamente el alcance operativo de ese rol: ORGANISMO recibe organismo, LIGA recibe liga y EQUIPO recibe equipo. La liga propietaria de un equipo se conserva como contexto de validación, no como un segundo permiso para la cuenta EQUIPO.
- ADMIN puede crear cuentas y proponer asignaciones.
- ORGANISMO solo puede proponer/administrar cuentas dentro de su organismo y para ligas/equipos de su ámbito, sin crear ADMIN ni ORGANISMO globales.
- Una asignación propuesta queda pendiente hasta la aceptación del usuario designado. El usuario puede tener una cuenta activa y una asignación pendiente; no recibe acceso al ámbito pendiente hasta aceptar.
- Rechazar o revocar una asignación no elimina la cuenta ni borra el historial.
- La asignación aceptada se activa con fecha, actor y evidencia de aceptación.
- En esta primera implementación cada cuenta conserva un solo rol principal y un alcance operativo. Una cuenta EQUIPO recibe solo el alcance de su equipo; no recibe permisos de administración de la liga propietaria. La asignación valida que la liga propietaria siga activa y dentro del ámbito del asignador, sin exigir que el equipo tenga una participación vigente en una temporada concreta. No se admite todavía administrar varios equipos o varios roles desde una misma cuenta. Si el usuario rechaza la propuesta, la cuenta sigue existiendo, pero no obtiene acceso al ámbito rechazado; la administración puede proponer una nueva designación.

## Matriz resumida de autorización

| Operación | ADMIN | ORGANISMO | LIGA | EQUIPO | SUPERVISOR |
|---|---|---|---|---|
| Crear organismo | Sí, con responsable designado | No | No | No | No |
| Crear liga | Sí, independiente | Sí, dentro de su ámbito | No | No | No |
| Crear temporada de organismo | Sí, como propuesta | Sí, dentro de su ámbito | No | No | No |
| Crear equipo propio | Sí, sujeto a autorización cuando aplique | Solicita incorporación | Sí | No | No |
| Solicitar incorporación de equipo a liga | Sí | Sí | No | No | No |
| Resolver solicitud de incorporación | Consulta/administración excepcional trazable | No, salvo que también sea la liga resolutora | Sí, liga propietaria | No | No |
| Consultar equipos y plantillas | Global | Ligas gestionadas | Su liga | Su equipo | Solo con alcance explícito |
| Solicitar preafiliación | Solo en representación autorizada | Solo con autorización del equipo | Solo con autorización del equipo | Sí | No |
| Crear y asignar usuarios | Global | Dentro de su ámbito | No en esta fase | No | No |

## Hallazgos y estado de implementación en la rama feature

1. `tb_usuarios` conserva un solo `rol_id`. Una cuenta tiene un rol principal y un alcance operativo: ORGANISMO, LIGA o EQUIPO. EQUIPO recibe únicamente el alcance del equipo; se valida la propiedad permanente y la vigencia de su liga propietaria, sin exigir una temporada activa ni conceder permisos de LIGA. No se admite todavía administrar varios equipos o roles desde una misma cuenta.
2. `Auth` guarda un solo rol en sesión y `AuthorizationService` resuelve permisos usando ese rol y los alcances activos.
3. Las altas y cambios de alcance desde `UsersController` ahora crean propuestas pendientes, registran al usuario que las propone y generan comunicaciones dirigidas al usuario designado. La persona debe aceptar o rechazar desde `Mis asignaciones`. Un alcance pendiente no concede acceso; el enrutador exige el tipo de alcance operativo correspondiente al rol (organismo, liga o equipo) antes de permitir el acceso al módulo.
4. La creación del organismo continúa siendo una operación ADMIN. Su responsable se asigna desde el acceso directo `Asignar responsable` en el detalle del organismo, usando el flujo de aceptación de usuarios. El organismo no obtiene administrador efectivo hasta que la asignación sea aceptada.
5. La creación de ligas conserva el flujo actual. El responsable de liga se asigna desde el detalle de la liga; si la liga pertenece a un organismo, la asignación debe respetar ese vínculo gestor.
6. ADMIN y ORGANISMO pueden registrar un equipo como solicitud para una liga. El equipo permanece sin liga propietaria hasta la decisión. La liga recibe comunicación y puede aprobar o rechazar; al aprobar se asigna la propiedad y se crea la participación activa de temporada. LIGA registra directamente sus propios equipos.
7. La consulta de equipos de ORGANISMO y LIGA incluye equipos propios, participantes e historiales de solicitudes de las ligas dentro de su ámbito. La edición permanente continúa reservada a la liga propietaria.
8. La plantilla oficial se consulta desde afiliaciones activas vinculadas a participaciones y temporadas vigentes. Los datos se filtran por las ligas autorizadas para evitar exponer plantillas de otras ligas.
9. Las tablas existentes `tb_comunicaciones` y `tb_comunicacion_destinatarios` se reutilizan para avisos; no se crea un sistema de notificaciones paralelo.
10. El enrutador ahora declara roles permitidos por módulo. AJAX conserva acciones específicas con comprobación de rol; los controladores deben seguir validando alcance, estado y CSRF.
11. La matriz de permisos base se incorpora mediante `20261216_matriz_permisos_base.sql`. Los permisos no sustituyen la validación del ámbito institucional.
12. EQUIPO puede iniciar directamente una solicitud de preafiliación. LIGA u ORGANISMO también pueden iniciarla, pero requieren consentimiento del equipo titular. Cuando el equipo o el responsable institucional autoriza el inicio, se crea una afiliación inactiva/en trámite; LIGA u ORGANISMO realiza una revisión final y puede activarla oficialmente o rechazarla. Cada decisión conserva historial y genera avisos. La carga y validación digital de documentos todavía no está integrada: antes de activar, el responsable debe comprobar los requisitos fuera del flujo documental automatizado.
13. ADMIN puede proponer temporadas para un organismo o una liga independiente. La propuesta queda en `pendiente_autorizacion` y no puede vincularse ni activarse hasta que la acepte el responsable del ámbito. ORGANISMO y LIGA independiente conservan la creación directa de sus propias temporadas.
14. Los torneos solo admiten cambios mientras la liga, el vínculo de temporada y la temporada actual sigan vigentes. La sincronización de participantes no retira y vuelve a inscribir equipos que permanecen seleccionados; cada inscripción, retiro y reincorporación queda en `tb_torneo_equipo_historial`.
15. La pantalla de alta permite reintentar una solicitud rechazada usando la misma identidad del equipo y eligiendo otra liga disponible. Se conserva nombre, siglas y escudo; no se crea otro equipo. El reintento se limita al organismo que originó el rechazo o a ADMIN global. Los equipos sin propietario que ya tienen participaciones históricas ambiguas quedan bloqueados para revisión manual.
16. La activación final de afiliaciones sigue dependiendo de la comprobación manual de documentos; la carga, vigencia y validación documental automatizada es una fase posterior.
17. El módulo de afiliaciones está disponible para ORGANISMO, LIGA y EQUIPO. ADMIN todavía no tiene una bandeja global de auditoría en modo solo lectura; debe definirse si se habilita y qué información personal puede consultar.
18. Los movimientos de equipos en torneos quedan registrados en `tb_torneo_equipo_historial`, pero todavía no existe una pantalla específica para consultar esa bitácora.

## Criterios técnicos para los ajustes

- No borrar ni recrear equipos, personas, temporadas, participaciones o afiliaciones históricas.
- No cambiar la semántica de `tb_equipos.liga_id` ni de `tb_liga_equipos`.
- No dar por aceptada una solicitud por el solo hecho de crear el registro.
- No confiar en permisos ocultando botones: cada acción debe validar rol, alcance, estado y CSRF en servidor.
- Toda resolución de solicitud debe bloquear la fila pendiente, comprobar que sigue vigente y registrar usuario/fecha/decisión/motivo en una transacción.
- Las notificaciones deben apuntar a un usuario o destinatario identificable y conservar estado de lectura/atención; una notificación no sustituye la autorización.
- Las migraciones deben ser incrementales, compatibles con MariaDB 10.4 y acompañarse de consultas de preflight y postflight.
- No ejecutar migraciones ni modificar la base local como parte de esta fase.

## Orden de implementación

1. Formalizar el modelo de asignaciones de usuario y aceptación, sin cambiar todavía el modelo de roles ni borrar el `rol_id` legado.
2. Incorporar el flujo de designación/aceptación de responsables para organismos, ligas y equipos.
3. Ajustar altas de organismo, liga y equipo para que la autorización requerida se refleje en estados y solicitudes.
4. Unificar el centro de notificaciones para solicitudes ya existentes y nuevas.
5. Cerrar permisos de rutas y acciones, y revisar la matriz de consulta de equipos/plantillas.
6. Completar preafiliación hasta activación oficial.
7. Validar migraciones contra MariaDB 10.4, ejecutar pruebas funcionales y revisar las vistas en XAMPP antes de integrar a `main`.

## Decisión de compatibilidad

En esta etapa se conserva el rol principal de `tb_usuarios.rol_id` para no romper todos los controladores que actualmente lo consumen. La aceptación se modelará primero en las asignaciones de alcance; si más adelante se confirma que una misma cuenta debe ejercer simultáneamente roles de acceso distintos, se hará una migración y refactor transversal específicos, no un cambio parcial que deje sesiones y permisos inconsistentes.
