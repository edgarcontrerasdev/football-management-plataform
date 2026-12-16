# Modelo operativo y de autorizaciones AFEC-LAP

## Objetivo

Alinear AFEC-LAP con el proceso institucional real sin reemplazar las entidades e historiales que ya existen. Este documento es la referencia funcional para los ajustes de código y migraciones de la rama `feature/gobernanza-historicos-afec`.

## Roles de acceso

- **ADMIN**: administra la plataforma y puede iniciar altas de organismos, ligas, equipos, temporadas y cuentas. No sustituye la aceptación del responsable designado cuando el proceso la requiera.
- **ORGANISMO**: administra los organismos que tiene asignados; crea ligas y temporadas propias; consulta las ligas gestionadas, sus equipos y plantillas; puede solicitar la incorporación de equipos a una liga.
- **LIGA**: administra su liga; registra equipos propios; inscribe equipos en temporadas activas; consulta sus plantillas y atiende solicitudes de incorporación de equipos.
- **EQUIPO**: administra su equipo y solicita la preafiliación de jugadores; consulta sus solicitudes y plantilla.
- **SUPERVISOR**: rol de consulta y supervisión únicamente cuando tenga alcances explícitos. No debe recibir permisos implícitos por el solo hecho de tener el rol.

## Separación de conceptos

1. La cuenta de usuario identifica a una persona que inicia sesión.
2. El rol determina las operaciones permitidas.
3. El alcance determina sobre qué organismo, liga o equipo se pueden ejercer esos permisos.
4. La solicitud/aceptación determina si una relación o asignación propuesta ya puede producir efectos.
5. La participación en temporada y la afiliación de una persona son registros históricos separados de la identidad permanente.

Un usuario no debe obtener acceso a una entidad solo porque alguien haya escrito su ID en un formulario. Todo alcance debe validarse en servidor y conservar su historial.

## Flujos institucionales

### Organismos
- ADMIN captura el organismo y designa al responsable.
- El registro y la asignación del responsable deben quedar trazables.
- El responsable designado recibe una notificación y acepta o rechaza su asignación.
- Mientras la asignación no esté aceptada, no debe habilitar administración efectiva del organismo.
- Si la persona aún no tiene cuenta, se debe crear una invitación/alta de cuenta vinculada al correo confirmado; no se deben inventar credenciales ni activar un usuario sin que el titular complete la aceptación.

### Ligas
- ORGANISMO puede crear una liga dentro de su ámbito y queda como organismo gestor.
- ADMIN puede crear una liga independiente o iniciar su asignación a un organismo.
- Si el alta o asignación necesita un responsable de liga, se crea una asignación pendiente y el responsable debe aceptarla.
- Las relaciones organismo-liga existentes y su historial se conservan.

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

- La cuenta y sus asignaciones deben administrarse por separado.
- Una asignación se compone de usuario + rol de acceso + tipo de entidad + entidad.
- ADMIN puede crear cuentas y proponer asignaciones.
- ORGANISMO solo puede proponer/administrar cuentas dentro de su organismo y para ligas/equipos de su ámbito, sin crear ADMIN ni ORGANISMO globales.
- Una asignación propuesta queda pendiente hasta la aceptación del usuario designado. El usuario puede tener una cuenta activa y una asignación pendiente; no recibe acceso al ámbito pendiente hasta aceptar.
- Rechazar o revocar una asignación no elimina la cuenta ni borra el historial.
- La asignación aceptada se activa con fecha, actor y evidencia de aceptación.
- La cuenta no debe quedar bloqueada por el rechazo de una asignación si conserva otra asignación válida.

## Matriz resumida de autorización

| Operación | ADMIN | ORGANISMO | LIGA | EQUIPO |
|---|---|---|---|---|
| Crear organismo | Sí, con responsable designado | No | No | No |
| Crear liga | Sí | Sí, dentro de su ámbito | No | No |
| Crear temporada de organismo | Sí | Sí, dentro de su ámbito | No | No |
| Crear equipo propio | Sí, sujeto a autorización cuando aplique | Solicita incorporación | Sí | No |
| Solicitar incorporación de equipo a liga | Sí | Sí | No | No |
| Resolver solicitud de incorporación | Consulta/administración excepcional trazable | No, salvo que también sea la liga resolutora | Sí, liga propietaria | No |
| Consultar equipos y plantillas | Global | Ligas gestionadas | Su liga | Su equipo |
| Solicitar preafiliación | Solo en representación autorizada | Solo con autorización del equipo | Solo con autorización del equipo | Sí |
| Crear y asignar usuarios | Global | Dentro de su ámbito | Según política delegada | No |

## Hallazgos confirmados en el código actual

1. `tb_usuarios` contiene un solo `rol_id`; `tb_usuario_alcances` permite varios alcances, pero el sistema no implementa una asignación formal pendiente/aceptada por el usuario.
2. `Auth` guarda un solo rol en sesión y `AuthorizationService` resuelve permisos usando ese rol.
3. `UsersController` crea cuentas directamente como activas y `User::replaceScopes()` activa inmediatamente los alcances. No existe aceptación de la asignación por el usuario.
4. `OrganismosController::store()` crea el organismo inmediatamente y no exige seleccionar ni confirmar un responsable.
5. `LigasController::store()` crea la liga y, cuando la crea un organismo, activa directamente la relación gestora. No existe aceptación de responsable de liga en ese flujo.
6. Ya existen mecanismos específicos e históricos para solicitudes de vinculación liga-organismo, consentimiento de participación de equipos y autorización de preafiliación. Deben conservarse y conectarse, no reemplazarse por una segunda implementación genérica.
7. El esquema ya incluye `tb_comunicaciones` y `tb_comunicacion_destinatarios`, que pueden aprovecharse para avisos internos dirigidos a usuarios. No se necesita crear otra tabla de notificaciones paralela; falta conectar estos registros con una bandeja de entrada y con las solicitudes que requieren acción.
8. El enrutador deja sin permiso de ruta explícito a módulos sensibles como usuarios, organismos, afiliaciones y AJAX; su seguridad depende de controles internos de cada controlador. Es necesario cerrar rutas y acciones con permisos explícitos y validación de alcance en servidor.
9. El flujo de autorización de preafiliación crea un trámite pendiente; la activación oficial posterior y la revisión documental aún requieren un flujo funcional completo.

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
