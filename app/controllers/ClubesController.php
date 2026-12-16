<?php

declare(strict_types=1);

require_once ROOT_PATH . '/app/models/Club.php';

class ClubesController
{
    private Club $clubModel;

    public function __construct(PDO $db)
    {
        $this->clubModel = new Club($db);
    }

    public function index(): void
    {
        if (!in_array(Auth::role(), ['ADMIN', 'SUPERVISOR'], true)) {
            http_response_code(403);
            view('403.php');
            exit;
        }

        $filtros = [
            'estado' => trim((string) ($_GET['estado'] ?? '')),
            'buscar' => trim((string) ($_GET['buscar'] ?? ''))
        ];

        $pagina = max(1, (int) ($_GET['p'] ?? 1));
        $limite = 10;
        $total = $this->clubModel->contar($filtros);
        $pagination = Pagination::paginate($total, $limite);
        $offset = $pagination['offset'] ?? (($pagina - 1) * $limite);

        $clubes = $this->clubModel->listar($filtros, $limite, $offset);
        $metricas = $this->clubModel->metricas();

        $kpis = [
            [
                'title' => 'Clubes registrados',
                'value' => $metricas['total'],
                'icon' => 'fas fa-shield-alt',
                'class' => 'info'
            ],
            [
                'title' => 'Clubes activos',
                'value' => $metricas['activos'],
                'icon' => 'fas fa-check-circle',
                'class' => 'success'
            ],
            [
                'title' => 'Clubes inactivos',
                'value' => $metricas['inactivos'],
                'icon' => 'fas fa-ban',
                'class' => 'danger'
            ]
        ];

        $toolbox = [
            'create' => Auth::role() === 'ADMIN' ? 'index.php?page=clubes&action=crear' : null,
            'filters' => [
                [
                    'type' => 'select',
                    'name' => 'estado',
                    'label' => 'Todos los estados',
                    'default' => '',
                    'options' => [
                        'activo' => 'Activos',
                        'inactivo' => 'Inactivos'
                    ]
                ],
                [
                    'type' => 'search',
                    'name' => 'buscar',
                    'placeholder' => 'Buscar club por nombre o siglas...'
                ]
            ]
        ];

        $tableData = TableService::make($clubes, 'clubes');
        $columns = $tableData['columns'];
        $rows = $tableData['rows'];
        $tableTitle = 'Catálogo de clubes';

        if (isset($_GET['ajax'])) {
            include ROOT_PATH . '/admin/views/components/table-content.php';
            return;
        }

        view('pages.clubes.index.php', [
            'clubes' => $clubes,
            'filtros' => $filtros,
            'columns' => $columns,
            'rows' => $rows,
            'toolbox' => $toolbox,
            'pagination' => $pagination,
            'kpis' => $kpis,
            'metricas' => $metricas,
            'tableTitle' => $tableTitle
        ]);
    }

    public function detalles($id): void
    {
        $this->verificarAcceso(true);

        $club = $this->clubModel->obtenerPorId((int) $id);
        $equipos = $club
            ? $this->clubModel->obtenerEquipos((int) $id)
            : [];
        $equiposDisponibles = $club && strtolower((string) $club['estado']) === 'activo'
            ? $this->clubModel->listarEquiposDisponibles()
            : [];

        $errorAsignacion = $_SESSION['club_asignar_error'] ?? null;
        unset($_SESSION['club_asignar_error']);

        view('pages.clubes.detalle.php', [
            'club' => $club,
            'equipos' => $equipos,
            'equiposDisponibles' => $equiposDisponibles,
            'errorAsignacion' => $errorAsignacion,
            'soloLectura' => Auth::role() === 'SUPERVISOR'
        ]);
    }

    public function asignarEquipo($id): void
    {
        $this->verificarAcceso();

        $clubId = (int) $id;
        $urlDetalle = 'index.php?page=clubes&action=detalles&id=' . $clubId;

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . $urlDetalle);
            exit;
        }

        $equipoId = (int) ($_POST['equipo_id'] ?? 0);
        $fechaInicio = trim((string) ($_POST['fecha_inicio'] ?? ''));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        if ($clubId <= 0 || $equipoId <= 0 || $fechaInicio === '') {
            $_SESSION['club_asignar_error'] = 'Selecciona un equipo y una fecha de inicio válida.';
            header('Location: ' . $urlDetalle);
            exit;
        }

        try {
            $this->clubModel->asignarEquipo(
                $clubId,
                $equipoId,
                $fechaInicio,
                $observaciones
            );

            $_SESSION['success'] = 'El equipo se vinculó correctamente al club.';
        } catch (Throwable $e) {
            error_log('Error al asignar equipo a club: ' . $e->getMessage());
            $_SESSION['club_asignar_error'] = $e instanceof RuntimeException
                || $e instanceof InvalidArgumentException
                ? $e->getMessage()
                : 'No fue posible asignar el equipo. Intenta nuevamente.';
        }

        header('Location: ' . $urlDetalle);
        exit;
    }

    private function verificarAcceso(bool $soloLectura = false): void
    {
        $rol = Auth::role();
        if (
            !in_array($rol, ['ADMIN', 'SUPERVISOR'], true)
            || ($rol === 'SUPERVISOR' && !$soloLectura)
        ) {
            http_response_code(403);
            view('403.php');
            exit;
        }
    }

    public function crear(): void
    {
        $this->verificarAcceso();

        $error = $_SESSION['club_error'] ?? null;
        unset($_SESSION['club_error']);

        view('pages.clubes.create.php', ['error' => $error]);
    }

    public function store(): void
    {
        $this->verificarAcceso();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=clubes&action=crear');
            exit;
        }

        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $siglas = trim((string) ($_POST['siglas'] ?? ''));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        $_SESSION['club_old'] = [
            'nombre' => $nombre,
            'siglas' => $siglas,
            'observaciones' => $observaciones
        ];

        if ($nombre === '') {
            $_SESSION['club_error'] = 'El nombre del club es obligatorio.';
            header('Location: index.php?page=clubes&action=crear');
            exit;
        }

        $archivo = $_FILES['logo'] ?? null;
        $nombreLogo = null;
        $rutaLogo = null;

        if ($archivo && $archivo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($archivo['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['club_error'] = 'No se pudo recibir el archivo del logo.';
                header('Location: index.php?page=clubes&action=crear');
                exit;
            }

            if ($archivo['size'] > 2 * 1024 * 1024) {
                $_SESSION['club_error'] = 'El logo no debe superar los 2 MB.';
                header('Location: index.php?page=clubes&action=crear');
                exit;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($archivo['tmp_name']);
            $formatos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($formatos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
                $_SESSION['club_error'] = 'El archivo debe ser una imagen JPG, PNG o WEBP válida.';
                header('Location: index.php?page=clubes&action=crear');
                exit;
            }

            $directorio = ROOT_PATH . '/public/assets/img/clubes/';
            if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                $_SESSION['club_error'] = 'No está disponible la carpeta para guardar logos.';
                header('Location: index.php?page=clubes&action=crear');
                exit;
            }

            $nombreLogo = bin2hex(random_bytes(16)) . '.' . $formatos[$mime];
            $rutaLogo = $directorio . $nombreLogo;

            if (!move_uploaded_file($archivo['tmp_name'], $rutaLogo)) {
                $_SESSION['club_error'] = 'No fue posible guardar el archivo del logo.';
                header('Location: index.php?page=clubes&action=crear');
                exit;
            }
        }

        try {
            $this->clubModel->crear([
                'nombre' => $nombre,
                'siglas' => $siglas,
                'logo' => $nombreLogo,
                'observaciones' => $observaciones
            ]);

            unset($_SESSION['club_old']);
            $_SESSION['success'] = 'El club se registró correctamente.';
            header('Location: index.php?page=clubes');
            exit;
        } catch (Throwable $e) {
            if ($rutaLogo && is_file($rutaLogo)) {
                @unlink($rutaLogo);
            }

            error_log('Error al registrar club: ' . $e->getMessage());
            $_SESSION['club_error'] = 'No fue posible registrar el club. Intenta nuevamente.';
            header('Location: index.php?page=clubes&action=crear');
            exit;
        }
    }


    public function editar($id): void
    {
        $this->verificarAcceso();

        $id = (int) $id;
        $club = $this->clubModel->obtenerPorId($id);

        if (!$club) {
            http_response_code(404);
            view('pages.clubes.detalle.php', ['club' => null]);
            return;
        }

        $old = $_SESSION['club_edit_old'] ?? [];
        unset($_SESSION['club_edit_old']);

        $error = $_SESSION['club_edit_error'] ?? null;
        unset($_SESSION['club_edit_error']);

        view('pages.clubes.edit.php', [
            'club' => $club,
            'old' => $old,
            'error' => $error
        ]);
    }

    public function actualizar($id): void
    {
        $this->verificarAcceso();

        $id = (int) $id;
        $club = $this->clubModel->obtenerPorId($id);

        if (!$club) {
            http_response_code(404);
            header('Location: index.php?page=clubes');
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: index.php?page=clubes&action=editar&id=' . $id);
            exit;
        }

        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $siglas = trim((string) ($_POST['siglas'] ?? ''));
        $estado = strtolower(trim((string) ($_POST['estado'] ?? '')));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

        $_SESSION['club_edit_old'] = [
            'nombre' => $nombre,
            'siglas' => $siglas,
            'estado' => $estado,
            'observaciones' => $observaciones
        ];

        $volver = 'index.php?page=clubes&action=editar&id=' . $id;

        if ($nombre === '' || !in_array($estado, ['activo', 'inactivo'], true)) {
            $_SESSION['club_edit_error'] = $nombre === ''
                ? 'El nombre del club es obligatorio.'
                : 'Selecciona un estado válido para el club.';
            header('Location: ' . $volver);
            exit;
        }

        $nombreLogo = $club['logo'] ?? null;
        $rutaNuevoLogo = null;
        $archivo = $_FILES['logo'] ?? null;

        if ($archivo && $archivo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($archivo['error'] !== UPLOAD_ERR_OK) {
                $_SESSION['club_edit_error'] = 'No se pudo recibir el archivo del logo.';
                header('Location: ' . $volver);
                exit;
            }

            if ($archivo['size'] > 2 * 1024 * 1024) {
                $_SESSION['club_edit_error'] = 'El logo no debe superar los 2 MB.';
                header('Location: ' . $volver);
                exit;
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($archivo['tmp_name']);
            $formatos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($formatos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
                $_SESSION['club_edit_error'] = 'El archivo debe ser una imagen JPG, PNG o WEBP válida.';
                header('Location: ' . $volver);
                exit;
            }

            $directorio = ROOT_PATH . '/public/assets/img/clubes/';
            if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                $_SESSION['club_edit_error'] = 'No está disponible la carpeta para guardar logos.';
                header('Location: ' . $volver);
                exit;
            }

            $nombreLogo = bin2hex(random_bytes(16)) . '.' . $formatos[$mime];
            $rutaNuevoLogo = $directorio . $nombreLogo;

            if (!move_uploaded_file($archivo['tmp_name'], $rutaNuevoLogo)) {
                $_SESSION['club_edit_error'] = 'No fue posible guardar el archivo del logo.';
                header('Location: ' . $volver);
                exit;
            }
        }

        try {
            $this->clubModel->actualizar($id, [
                'nombre' => $nombre,
                'siglas' => $siglas,
                'logo' => $nombreLogo,
                'estado' => $estado,
                'observaciones' => $observaciones
            ]);

            unset($_SESSION['club_edit_old']);

            if ($rutaNuevoLogo && !empty($club['logo'])) {
                $logoAnterior = ROOT_PATH . '/public/assets/img/clubes/' . basename($club['logo']);
                if (is_file($logoAnterior)) {
                    @unlink($logoAnterior);
                }
            }

            $_SESSION['success'] = 'La información del club se actualizó correctamente.';
            header('Location: index.php?page=clubes&action=detalles&id=' . $id);
            exit;
        } catch (Throwable $e) {
            if ($rutaNuevoLogo && is_file($rutaNuevoLogo)) {
                @unlink($rutaNuevoLogo);
            }

            error_log('Error al actualizar club: ' . $e->getMessage());
            $_SESSION['club_edit_error'] = 'No fue posible actualizar el club. Intenta nuevamente.';
            header('Location: ' . $volver);
            exit;
        }
    }

}
