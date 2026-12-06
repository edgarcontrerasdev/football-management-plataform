<?php

declare(strict_types=1);

// app/core/Auth.php

class Auth
{
    /**
     * Inicia la sesión si todavía no existe.
     */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax'
            ]);

            session_start();
        }
    }

    /**
     * Inicia una nueva sesión autenticada.
     */
    public static function login(array $user): void
    {
        self::start();

        /*
         * Regeneramos el ID únicamente al iniciar sesión.
         */
        session_regenerate_id(true);
        // El token preautenticación no debe reutilizarse en la sesión autenticada.
        unset($_SESSION['_csrf_token']);

        $_SESSION['user'] = [
            'id'          => (int) $user['id'],
            'afiliado_id' => isset($user['afiliado_id'])
                ? (int) $user['afiliado_id']
                : null,

            'usuario'     => $user['usuario'],

            'rol_id'      => (int) $user['rol_id'],
            'rol_clave'   => $user['rol_clave'],
            // Alias temporal para vistas/controladores que aún consultan la clave legacy.
            'rol'         => $user['rol_clave'],
            'rol_nombre'  => $user['rol_nombre'],

            'estado'      => $user['estado'],

            'avatar'      => $user['avatar'] ?? null
        ];
    }

    /**
     * Actualiza los datos actuales de la sesión
     * sin regenerar el ID de sesión.
     */
    public static function refreshUser(array $user): void
    {
        self::start();

        $_SESSION['user'] = [
            'id'          => (int) $user['id'],
            'afiliado_id' => isset($user['afiliado_id'])
                ? (int) $user['afiliado_id']
                : null,

            'usuario'     => $user['usuario'],

            'rol_id'      => (int) $user['rol_id'],
            'rol_clave'   => $user['rol_clave'],
            // Alias temporal para vistas/controladores que aún consultan la clave legacy.
            'rol'         => $user['rol_clave'],
            'rol_nombre'  => $user['rol_nombre'],

            'estado'      => $user['estado'],

            'avatar'      => $user['avatar'] ?? null
        ];
    }

    /**
     * Cierra completamente la sesión.
     */
    public static function logout(): void
    {
        self::start();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'] ?? '',
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

    /**
     * Devuelve un token CSRF ligado a la sesión actual.
     */
    public static function csrfToken(): string
    {
        self::start();
        if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }

    /**
     * Valida el token CSRF recibido en una operación de escritura.
     */
    public static function validateCsrfToken(?string $token): bool
    {
        self::start();
        $sessionToken = $_SESSION['_csrf_token'] ?? null;
        return is_string($sessionToken)
            && $sessionToken !== ''
            && is_string($token)
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }

    /**
     * Determina si existe una sesión autenticada.
     */
    public static function check(): bool
    {
        self::start();

        return isset($_SESSION['user']);
    }

    /**
     * Devuelve el usuario autenticado.
     */
    public static function user(): ?array
    {
        self::start();

        return $_SESSION['user'] ?? null;
    }

    /**
     * Devuelve el ID del usuario actual.
     */
    public static function id(): ?int
    {
        $user = self::user();

        return $user !== null
            ? (int) $user['id']
            : null;
    }

    /**
     * Devuelve la clave del rol actual.
     */
    public static function role(): ?string
    {
        $user = self::user();

        return $user['rol_clave'] ?? null;
    }

    /**
     * Exige una sesión autenticada.
     */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            header('Location: /afec/public/index.php?page=login');
            exit;
        }
    }

    /**
     * Exige alguno de los roles indicados.
     */
    public static function requireRole(array $roles): void
    {
        self::requireLogin();

        $role = self::role();

        if ($role === null || !in_array($role, $roles, true)) {
            header('Location: /afec/public/index.php?page=login&error=denied');
            exit;
        }
    }
}

?>