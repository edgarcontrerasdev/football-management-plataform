<?php

declare(strict_types=1);

class Router
{
    private ?AuthorizationService $authorization = null;
    private ?array $user;
    private ?string $rol;
    private ?string $page;
    private string $action;
    private ?PDO $db = null;

    /**
     * Rutas administrativas disponibles.
     *
     * permission = null
     * significa que cualquier usuario autenticado puede entrar.
     */
    private array $routes = [

        'dashboard' => [
            'controller' => 'DashboardController',
            'permission' => null,
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA', 'EQUIPO', 'SUPERVISOR']
        ],

        'temporadas' => [
            'controller' => 'TemporadasController',
            'permission' => 'temporadas.ver',
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA', 'SUPERVISOR']
        ],

        'ligas' => [
            'controller' => 'LigasController',
            'permission' => 'ligas.ver',
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA']
        ],

        'equipos' => [
            'controller' => 'EquiposController',
            'permission' => 'equipos.ver',
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA', 'EQUIPO', 'SUPERVISOR']
        ],

        'clubes' => [
            'controller' => 'ClubesController',
            'permission' => null,
            'roles' => ['ADMIN', 'SUPERVISOR']
        ],

        'organismos' => [
            'controller' => 'OrganismosController',
            'permission' => null,
            'roles' => ['ADMIN', 'ORGANISMO', 'SUPERVISOR']
        ],


        'users' => [
            'controller' => 'UsersController',
            'permission' => null,
            'roles' => ['ADMIN', 'ORGANISMO']
        ],

        'asignaciones' => [
            'controller' => 'UsersController',
            'permission' => null,
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA', 'EQUIPO', 'SUPERVISOR']
        ],

        'afiliaciones' => [
            'controller' => 'AfiliacionesController',
            'permission' => null,
            'roles' => ['ORGANISMO', 'LIGA', 'EQUIPO']
        ],

        'torneos' => [
            'controller' => 'TorneosController',
            'permission' => 'torneos.ver',
            'roles' => ['ADMIN', 'ORGANISMO', 'LIGA', 'SUPERVISOR']
        ],

        'liga' => [
            'controller' => 'LigasController',
            'permission' => 'liga.ver',
            'roles' => ['LIGA']
        ],

        'equipo' => [
            'controller' => 'EquiposController',
            'permission' => 'equipos.ver',
            'roles' => ['EQUIPO']
        ],

        /*
         * AJAX queda accesible a usuarios autenticados.
         * Cada acción valida su rol y alcance antes de consultar o modificar datos.
         */
        'ajax' => [
            'controller' => 'AjaxController',
            'permission' => null
        ]
    ];

    public function __construct()
    {
        $this->user = Auth::user();
        $this->rol  = $this->user['rol_clave'] ?? null;

        $this->page = $_GET['page'] ?? null;

        if (isset($_GET['action'])) {
            $this->action = $_GET['action'];
        } elseif ($this->page === 'liga') {
            $this->action = 'miLiga';
        } elseif ($this->page === 'equipo') {
            $this->action = 'miEquipo';
        } else {
            $this->action = 'index';
        }
    }

    /**
     * Ejecuta el enrutamiento principal.
     */
    public function route(): void
    {
        /*
         * ---------------------------------------------------------
         * LOGOUT
         * ---------------------------------------------------------
         */
        if ($this->page === 'logout') {
            Auth::start();

            if ($_SERVER['REQUEST_METHOD'] !== 'POST'
                || !Auth::validateCsrfToken(
                    $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null
                )
            ) {
                http_response_code(403);
                exit('Solicitud no válida. Actualiza la página e inténtalo nuevamente.');
            }

            require_once ROOT_PATH . '/app/controllers/LoginController.php';
            (new LoginController())->logout();
            exit;
        }

        /*
         * ---------------------------------------------------------
         * AUTENTICACIÓN
         * ---------------------------------------------------------
         */
        Auth::requireLogin();

        /*
         * Protección CSRF global para todas las operaciones de escritura
         * de los módulos administrativos.
         */
        if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $csrfToken = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

            if (!Auth::validateCsrfToken(is_string($csrfToken) ? $csrfToken : null)) {
                http_response_code(403);
                $message = 'La sesión de seguridad expiró o la solicitud no es válida. Actualiza la página e inténtalo nuevamente.';
                $expectsJson = (
                    stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
                    || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
                );

                if ($expectsJson) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => false,
                        'message' => $message
                    ], JSON_UNESCAPED_UNICODE);
                } else {
                    header('Content-Type: text/html; charset=utf-8');
                    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Solicitud no válida</title>';
                    echo '<body style="font-family:Arial,sans-serif;max-width:640px;margin:10vh auto;padding:24px">';
                    echo '<h1>Sesión expirada</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
                    echo '<p><a href="">Volver a cargar la página</a></p></body></html>';
                }
                exit;
            }
        }

        /*
         * ---------------------------------------------------------
         * BASE DE DATOS
         * ---------------------------------------------------------
         */
        require_once ROOT_PATH . '/config/database.php';

        $this->db = $pdo;

        require_once ROOT_PATH . '/app/services/AuthorizationService.php';

        $this->authorization = new AuthorizationService($this->db);

        /*
         * ---------------------------------------------------------
         * ACTUALIZAR DATOS DEL USUARIO
         * ---------------------------------------------------------
         */

        require_once ROOT_PATH . '/app/models/User.php';

        $userModel = new User($this->db);

        $freshUser = $userModel->findById(
            Auth::id()
        );

        /*
         * Usuario eliminado o inexistente.
         */
        if (!$freshUser) {

            Auth::logout();

            header(
                'Location: /afec/public/index.php?page=login&error=inactivo'
            );

            exit;
        }

        /*
         * Usuario inactivo.
         */
        if (strtolower((string) $freshUser['estado']) !== 'activo') {

            Auth::logout();

            header(
                'Location: /afec/public/index.php?page=login&error=inactivo'
            );

            exit;
        }

        /*
         * Rol inexistente o inactivo.
         */
        if (empty($freshUser['rol_clave']) || strtolower((string) $freshUser['rol_estado']) !== 'activo'
        ) {

            Auth::logout();
            header('Location: /afec/public/index.php?page=login&error=rol');
            exit;
        }

        /*
         * Actualizamos la sesión sin regenerar su ID.
         */
        Auth::refreshUser($freshUser);

        $this->user = Auth::user();

        $this->rol = Auth::role();
       
        /*
         * ---------------------------------------------------------
         * PÁGINA POR DEFECTO
         * ---------------------------------------------------------
         */

        if (!$this->page) {
            // Las asignaciones pendientes tienen prioridad para que el usuario
            // pueda aceptar o rechazar su acceso antes de entrar al ámbito.
            $pendientes = $userModel->contarAsignacionesPendientes((int) Auth::id());
            if ($pendientes > 0) {
                $this->page = 'asignaciones';
                $this->action = 'misAsignaciones';
            } else {
                $this->page = $this->defaultPageByRole();
                if (!isset($_GET['action']) && $this->page === 'liga') {
                    $this->action = 'miLiga';
                }
            }
        }

        // Una cuenta institucional sin ningún alcance aceptado no puede
        // entrar al panel general ni consultar datos fuera de su asignación.
        // Se permite únicamente revisar y responder sus propias propuestas.
        $tipoAlcanceRequerido = match ($this->rol) {
            'ORGANISMO' => 'organismo',
            'LIGA' => 'liga',
            'EQUIPO' => 'equipo',
            default => null
        };
        $alcancesActivos = $userModel->contarAlcancesActivos(
            (int) Auth::id(),
            $tipoAlcanceRequerido
        );
        if ($this->rol !== 'ADMIN' && $alcancesActivos === 0) {
            if ($this->page !== 'asignaciones') {
                $this->page = 'asignaciones';
                $this->action = 'misAsignaciones';
            } elseif ($this->action === 'index' || $this->action === '') {
                $this->action = 'misAsignaciones';
            }
        }

        /*
         * ---------------------------------------------------------
         * VALIDAR QUE LA RUTA EXISTA
         * ---------------------------------------------------------
         */

        if (!isset($this->routes[$this->page])) {

            $this->errorPage(
                "Página '{$this->page}' no encontrada.",
                404
            );

            return;
        }

        $route = $this->routes[$this->page];

        // Restricción explícita por rol antes de evaluar permisos de módulo.
        // El permiso de ruta no sustituye la validación de alcance en el controlador.
        if (
            isset($route['roles'])
            && !in_array($this->rol, $route['roles'], true)
        ) {
            $this->forbiddenPage();
            return;
        }

        /*
         * ---------------------------------------------------------
         * VALIDAR PERMISO
         * ---------------------------------------------------------
         */

       if (
            $route['permission'] !== null
            && !($this->rol === 'ORGANISMO' && in_array($this->page, ['ligas', 'equipos', 'torneos', 'temporadas'], true))
            && !$this->authorization->hasPermission($route['permission'])
        ) 
        {
            $this->forbiddenPage();
            return;
        }

        /*
         * ---------------------------------------------------------
         * RESOLVER CONTROLADOR
         * ---------------------------------------------------------
         */

        $controllerName = $route['controller'];

        $controllerPath =
            ROOT_PATH .
            '/app/controllers/' .
            $controllerName .
            '.php';

        if (!file_exists($controllerPath)) {

            $this->errorPage(
                "Controlador '{$controllerName}' no encontrado.",
                404
            );

            return;
        }

        require_once $controllerPath;

        /*
         * ---------------------------------------------------------
         * INSTANCIAR CONTROLADOR
         * ---------------------------------------------------------
         */

        $controller = new $controllerName($this->db);

        /*
         * ---------------------------------------------------------
         * VALIDAR ACCIÓN
         * ---------------------------------------------------------
         */

        if (
            $this->action === '' ||
            !method_exists($controller, $this->action)
        ) {

            if (method_exists($controller, 'index')) {

                $method = 'index';

            } else {

                $this->errorPage(
                    "Método '{$this->action}' no encontrado en '{$controllerName}'.",
                    404
                );

                return;
            }

        } else {

            $method = $this->action;
        }

        /*
         * ---------------------------------------------------------
         * MÉTODOS DE ESCRITURA: SOLO POST
         * ---------------------------------------------------------
         *
         * El middleware CSRF valida el origen de las peticiones de
         * escritura, pero no sustituye la restricción del método HTTP.
         * Esta lista impide que una acción mutante pueda ejecutarse por GET.
         */
        $postOnlyActions = [
            'store',
            'save',
            'update',
            'actualizar',
            'asignarEquipo',
            'cambiarEstado',
            'changePassword',
            'solicitar',
            'responder',
            'resolverSolicitudEquipo',
            'resolverTramiteAfiliacion',
            'resolverSolicitudParticipacion',
            'resolverSolicitudAltaEquipo',
            'resolverSolicitudAltaTemporada',
            'toggleState',
            'disable',
            'delete',
            'eliminar',
            'activar',
            'resolverParticipacionLiga',
            'cerrar',
            'finalizar',
            'resolverSolicitudVinculacion',
            'finalizarRelacion',
            'vincularLiga',
            'solicitarVinculacionOrganismo',
            'vincularTemporada',
            'resolverVinculacionTemporada',
            'inscribirEquipo',
            'cambiarParticipacionEquipo',
            'asignarEquipos',
            'guardarStep1',
            'guardarStep2',
            'guardarStep3',
            'guardarStep4',
            'guardarBloque',
            'guardarEscudo',
            'guardarGenerales',
            'guardarDireccion',
            'guardarContacto',
            'aceptarAsignacion',
            'rechazarAsignacion'
        ];

        if (
            in_array($method, $postOnlyActions, true)
            && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
        ) {
            http_response_code(405);
            header('Allow: POST');
            $expectsJson = (
                stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
                || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest'
            );
            if ($expectsJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'Método no permitido. Esta operación requiere POST.'
                ], JSON_UNESCAPED_UNICODE);
            } else {
                header('Content-Type: text/plain; charset=utf-8');
                echo 'Método no permitido.';
            }
            exit;
        }

        /*
         * ---------------------------------------------------------
         * RESOLVER PARÁMETROS
         * ---------------------------------------------------------
         */

        $reflection = new ReflectionMethod(
            $controller,
            $method
        );

        if (!$reflection->isPublic()) {

            $this->errorPage(
                "El método '{$method}' no es accesible.",
                404
            );

            return;
        }

        $params = [];

        foreach ($reflection->getParameters() as $param) {

            $name = $param->getName();

            if (isset($_GET[$name])) {

                $params[] = $_GET[$name];

            } elseif ($param->isDefaultValueAvailable()) {

                $params[] = $param->getDefaultValue();

            } else {

                $this->errorPage(
                    "Parámetro '{$name}' requerido para {$controllerName}::{$method}().",
                    400
                );

                return;
            }
        }

        /*
         * ---------------------------------------------------------
         * EJECUTAR ACCIÓN
         * ---------------------------------------------------------
         */

        call_user_func_array(
            [$controller, $method],
            $params
        );
    }

    /**
     * Determina la página inicial según el rol.
     */
    private function defaultPageByRole(): string
    {
        return match ($this->rol) {

            'LIGA' => 'liga',

            'EQUIPO' => 'equipo',

            'ADMIN' => 'dashboard',

            'ORGANISMO' => 'organismos',

            'SUPERVISOR' => 'dashboard',

            default => 'dashboard'
        };
    }

    /**
     * Página 403.
     */
    private function forbiddenPage(): void
    {
        http_response_code(403);

        view('403.php');

        exit;
    }

    /**
     * Página de error.
     */
    private function errorPage(
        string $mensaje,
        int $status = 404
    ): void {

        http_response_code($status);

        $errorFile = ROOT_PATH . '/admin/views/403.php';

        if (file_exists($errorFile)) {

            include_once $errorFile;

        } else {

            echo '<h2>ERROR ' . $status . '</h2>';
            echo '<p>' .
                htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') .
                '</p>';
        }

        exit;
    }
}