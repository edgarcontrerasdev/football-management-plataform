<?php 

    require_once __DIR__ . '/../core/Auth.php';

    require_once __DIR__ . '/../models/Equipo.php';
    require_once __DIR__ . '/../models/Liga.php';


    class EquiposController
    {
        private PDO $db;
        private $equipoModel;
        private AuthorizationService $authorization;

        public function __construct(PDO $db){
            $this->db = $db;
            $this->equipoModel = new Equipo($db);
            $this->authorization = new AuthorizationService($db);
        }

        /**
         * IDs de equipos visibles según los alcances efectivos del usuario.
         * ADMIN es global; ORGANISMO y LIGA heredan equipos de sus ligas;
         * EQUIPO recibe únicamente el equipo asignado directamente.
         */
        private function equiposAutorizados(): ?array
        {
            $rol = Auth::role();

            if ($rol === 'ADMIN') {
                return null;
            }

            if ($rol === 'EQUIPO') {
                return $this->authorization->getScopedEntityIds('equipo') ?? [];
            }

            if (in_array($rol, ['ORGANISMO', 'LIGA', 'SUPERVISOR'], true)) {
                $equiposDirectos = $rol === 'SUPERVISOR'
                    ? ($this->authorization->getScopedEntityIds('equipo') ?? [])
                    : [];

                if ($rol === 'ORGANISMO') {
                    $organismoIds = $this->authorization->getScopedEntityIds('organismo') ?? [];
                    if (!$organismoIds) {
                        return [];
                    }
                    $marks = [];
                    $params = [];
                    foreach (array_values($organismoIds) as $i => $id) {
                        $key = ':org_' . $i;
                        $marks[] = $key;
                        $params[$key] = (int) $id;
                    }
                    $stmt = $this->db->prepare("
                        SELECT DISTINCT liga_id
                        FROM tb_liga_organismos
                        WHERE organismo_id IN (" . implode(',', $marks) . ")
                          AND estado = 'activo' AND es_gestor = 1
                    ");
                    $stmt->execute($params);
                    $ligaIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                } elseif ($rol === 'SUPERVISOR') {
                    $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                    $organismoIds = $this->authorization->getScopedEntityIds('organismo') ?? [];
                    if ($organismoIds) {
                        $marks = [];
                        $params = [];
                        foreach (array_values($organismoIds) as $i => $id) {
                            $key = ':supervisor_org_' . $i;
                            $marks[] = $key;
                            $params[$key] = (int) $id;
                        }
                        $stmt = $this->db->prepare("
                            SELECT DISTINCT liga_id
                            FROM tb_liga_organismos
                            WHERE organismo_id IN (" . implode(',', $marks) . ")
                              AND estado = 'activo' AND es_gestor = 1
                        ");
                        $stmt->execute($params);
                        $ligaIds = array_merge($ligaIds, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
                    }
                    $ligaIds = array_values(array_unique(array_map('intval', $ligaIds)));
                } else {
                    $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                }

                if (!$ligaIds) {
                    return array_values(array_unique(array_map('intval', $equiposDirectos)));
                }

                $ownerMarks = $participationMarks = $requestMarks = [];
                $params = [];
                foreach (array_values($ligaIds) as $i => $id) {
                    $ownerKey = ':owner_liga_' . $i;
                    $participationKey = ':participation_liga_' . $i;
                    $requestKey = ':request_liga_' . $i;
                    $ownerMarks[] = $ownerKey;
                    $participationMarks[] = $participationKey;
                    $requestMarks[] = $requestKey;
                    $params[$ownerKey] = (int) $id;
                    $params[$participationKey] = (int) $id;
                    $params[$requestKey] = (int) $id;
                }

                $sql = "
                    SELECT DISTINCT e.id
                    FROM tb_equipos e
                    WHERE e.liga_id IN (" . implode(',', $ownerMarks) . ")
                       OR EXISTS (
                            SELECT 1
                            FROM tb_liga_equipos le
                            INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                            WHERE le.equipo_id = e.id
                              AND lt.liga_id IN (" . implode(',', $participationMarks) . ")
                       )
                       OR EXISTS (
                            SELECT 1
                            FROM tb_solicitudes_alta_equipos sa
                            INNER JOIN tb_liga_temporadas slt ON slt.id = sa.liga_temporada_id
                            WHERE sa.equipo_id = e.id
                              AND slt.liga_id IN (" . implode(',', $requestMarks) . ")
                       )
                    ORDER BY e.id
                ";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $visibles = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                return array_values(array_unique(array_merge($visibles, array_map('intval', $equiposDirectos))));
            }

            return $this->authorization->getScopedEntityIds('equipo') ?? [];
        }

        private function exigirAccesoEquipo(int $equipoId, bool $json = false): void
        {
            $ids = $this->equiposAutorizados();
            if ($ids === null || in_array($equipoId, $ids, true)) {
                return;
            }

            http_response_code(403);
            if ($json) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'No tienes autorización para administrar este equipo.'
                ]);
            } else {
                view('403.php');
            }
            exit;
        }

        /**
         * Solo la liga propietaria puede modificar los datos permanentes
         * de sus equipos. ADMIN y ORGANISMO conservan acceso de consulta.
         */
        private function exigirAdministracionEquipo(int $equipoId, bool $json = false): void
        {
            $ligas = Auth::role() === 'LIGA'
                ? ($this->authorization->getScopedEntityIds('liga') ?? [])
                : [];

            $stmt = $this->db->prepare("SELECT liga_id FROM tb_equipos WHERE id = :id");
            $stmt->execute([':id' => $equipoId]);
            $ligaPropietaria = $stmt->fetchColumn();

            if (
                Auth::role() !== 'LIGA'
                || !$ligaPropietaria
                || !in_array((int) $ligaPropietaria, $ligas, true)
            ) {
                http_response_code(403);
                if ($json) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'success' => false,
                        'message' => 'Solo la liga propietaria puede modificar los datos permanentes de este equipo.'
                    ]);
                } else {
                    view('403.php');
                }
                exit;
            }

            $this->exigirAccesoEquipo($equipoId, $json);
        }

        private function exigirCreacionEquipo(): ?int
        {
            $rol = Auth::role();
            if ($rol === 'LIGA') {
                $ligas = $this->authorization->getScopedEntityIds('liga') ?? [];
                if (count($ligas) === 1) {
                    return (int) $ligas[0];
                }
            }

            http_response_code(403);
            view('403.php');
            exit;
        }

        private function ligasParaSolicitudAlta(): array
        {
            if (Auth::role() === 'ADMIN') {
                return $this->db->query("
                    SELECT id, nombre
                    FROM tb_ligas
                    WHERE estado = 'activo'
                    ORDER BY nombre
                ")->fetchAll(PDO::FETCH_ASSOC);
            }

            if (!in_array(Auth::role(), ['ORGANISMO', 'SUPERVISOR'], true)) {
                return [];
            }

            $organismoIds = $this->authorization->getScopedEntityIds('organismo') ?? [];
            if (!$organismoIds) {
                return [];
            }
            $marks = [];
            $params = [];
            foreach (array_values($organismoIds) as $i => $id) {
                $key = ':organismo_' . $i;
                $marks[] = $key;
                $params[$key] = (int) $id;
            }
            $stmt = $this->db->prepare("
                SELECT DISTINCT l.id, l.nombre
                FROM tb_ligas l
                INNER JOIN tb_liga_organismos lo ON lo.liga_id = l.id
                WHERE lo.organismo_id IN (" . implode(',', $marks) . ")
                  AND lo.estado = 'activo' AND lo.es_gestor = 1
                  AND l.estado = 'activo'
                ORDER BY l.nombre
            ");
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        private function ligaTemporadaActivaParaLiga(int $ligaId): ?array
        {
            $stmt = $this->db->prepare("
                SELECT lt.id AS liga_temporada_id, t.id AS temporada_id,
                       t.temporada, t.fecha_inicio, t.fecha_fin
                FROM tb_liga_temporadas lt
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE lt.liga_id = :liga_id
                  AND l.estado = 'activo'
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
                  AND t.es_actual = 1
                ORDER BY t.id DESC
                LIMIT 1
            ");
            $stmt->execute([':liga_id' => $ligaId]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }

        private function temporadaActivaParaLiga(int $ligaId): ?int
        {
            $stmt = $this->db->prepare("
                SELECT t.id
                FROM tb_liga_temporadas lt
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE lt.liga_id = :liga_id
                  AND l.estado = 'activo'
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
                  AND t.es_actual = 1
                ORDER BY t.id DESC
                LIMIT 1
            ");
            $stmt->execute([':liga_id' => $ligaId]);
            $id = $stmt->fetchColumn();
            return $id ? (int) $id : null;
        }

        /**
         * Ligas que el usuario puede seleccionar en el listado de equipos.
         * ADMIN tiene alcance global; ORGANISMO solo sus ligas gestoras;
         * LIGA únicamente su propia liga.
         */
        private function organismosDisponiblesParaFiltro(): array
        {
            if (Auth::role() !== 'ADMIN') {
                return [];
            }

            $stmt = $this->db->query("
                SELECT id, nombre
                FROM tb_organismos
                ORDER BY nombre ASC
            ");
            $organismos = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            // ADMIN también debe poder consultar equipos de ligas independientes.
            $organismos[-1] = 'Ligas independientes';
            return $organismos;
        }

        /**
         * Devuelve las ligas gestoras de un organismo para el selector dinámico.
         */
        public function ligasPorOrganismo(): void
        {
            header('Content-Type: application/json; charset=utf-8');

            if (Auth::role() !== 'ADMIN') {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'No tienes autorización para consultar estas ligas.'
                ]);
                return;
            }

            $organismoId = (int) ($_GET['organismo_id'] ?? 0);
            if ($organismoId === -1) {
                $stmt = $this->db->query("
                    SELECT l.id, l.nombre
                    FROM tb_ligas l
                    WHERE l.estado = 'activo'
                      AND NOT EXISTS (
                          SELECT 1
                          FROM tb_liga_organismos lo
                          WHERE lo.liga_id = l.id
                            AND lo.estado = 'activo'
                            AND lo.es_gestor = 1
                      )
                    ORDER BY l.nombre ASC
                ");
            } elseif ($organismoId > 0) {
                $stmt = $this->db->prepare("
                    SELECT DISTINCT l.id, l.nombre
                    FROM tb_ligas l
                    INNER JOIN tb_liga_organismos lo ON lo.liga_id = l.id
                    WHERE lo.organismo_id = :organismo_id
                      AND lo.estado = 'activo'
                      AND lo.es_gestor = 1
                    ORDER BY l.nombre ASC
                ");
                $stmt->execute([':organismo_id' => $organismoId]);
            } else {
                echo json_encode(['success' => true, 'options' => []]);
                return;
            }

            echo json_encode([
                'success' => true,
                'options' => $stmt->fetchAll(PDO::FETCH_ASSOC)
            ]);
        }

        private function ligasDisponiblesParaFiltro(?int $organismoId = null): array
        {
            $rol = Auth::role();

            if ($rol === 'ADMIN') {
                // El selector contempla organismos y ligas independientes.
                if ($organismoId === -1) {
                    $stmt = $this->db->query("
                        SELECT l.id, l.nombre
                        FROM tb_ligas l
                        WHERE l.estado = 'activo'
                          AND NOT EXISTS (
                              SELECT 1
                              FROM tb_liga_organismos lo
                              WHERE lo.liga_id = l.id
                                AND lo.estado = 'activo'
                                AND lo.es_gestor = 1
                          )
                        ORDER BY l.nombre ASC
                    ");
                    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
                }
                if (!$organismoId || $organismoId <= 0) {
                    return [];
                }

                $stmt = $this->db->prepare("
                    SELECT DISTINCT l.id, l.nombre
                    FROM tb_ligas l
                    INNER JOIN tb_liga_organismos lo ON lo.liga_id = l.id
                    WHERE lo.organismo_id = :organismo_id
                      AND lo.estado = 'activo'
                      AND lo.es_gestor = 1
                    ORDER BY l.nombre ASC
                ");
                $stmt->execute([':organismo_id' => $organismoId]);
                return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            }

            if (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true)) {
                $organismoIds = $this->authorization->getScopedEntityIds('organismo') ?? [];
                if (!$organismoIds) {
                    return [];
                }

                $placeholders = [];
                $params = [];
                foreach (array_values($organismoIds) as $i => $organismoId) {
                    $key = ':organismo_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = (int) $organismoId;
                }

                $sql = "
                    SELECT DISTINCT l.id, l.nombre
                    FROM tb_ligas l
                    INNER JOIN tb_liga_organismos lo ON lo.liga_id = l.id
                    WHERE lo.organismo_id IN (" . implode(',', $placeholders) . ")
                      AND lo.estado = 'activo'
                      AND lo.es_gestor = 1
                    ORDER BY l.nombre ASC
                ";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            }

            if ($rol === 'LIGA') {
                $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                if (!$ligaIds) {
                    return [];
                }

                $placeholders = [];
                $params = [];
                foreach (array_values($ligaIds) as $i => $ligaId) {
                    $key = ':liga_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = (int) $ligaId;
                }

                $stmt = $this->db->prepare("
                    SELECT id, nombre
                    FROM tb_ligas
                    WHERE id IN (" . implode(',', $placeholders) . ")
                    ORDER BY nombre ASC
                ");
                $stmt->execute($params);
                return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            }

            return [];
        }

        //listar equipos
        public function index(){
            //verificamos autenticacion
            if(!Auth::check()){
                header("Location: /afec/public/index.php?page=login");
                exit;
            }

            $rol = Auth::role();
            $idsAutorizados = $this->equiposAutorizados();
            $organismosDisponibles = $this->organismosDisponiblesParaFiltro();
            $organismoIdSeleccionado = (int) ($_GET['organismo_id'] ?? 0);
            $organismoValido = $rol === 'ADMIN'
                && $organismoIdSeleccionado > 0
                && array_key_exists($organismoIdSeleccionado, $organismosDisponibles);

            $ligasDisponibles = $this->ligasDisponiblesParaFiltro(
                $rol === 'ADMIN' && $organismoValido ? $organismoIdSeleccionado : null
            );
            $ligaIdSeleccionada = (int) ($_GET['liga_id'] ?? 0);

            $filtros = [
                'buscar' => trim((string) ($_GET['buscar'] ?? ''))
            ];

            if ($rol === 'ADMIN') {
                // El administrador debe elegir organismo y después una liga gestora.
                if (
                    $organismoValido
                    && $ligaIdSeleccionada > 0
                    && array_key_exists($ligaIdSeleccionada, $ligasDisponibles)
                ) {
                    $filtros['liga_id'] = $ligaIdSeleccionada;
                } else {
                    $filtros['ids'] = [];
                }
            } elseif (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true)) {
                // El organismo o supervisor puede consultar todas sus ligas o acotar a una de ellas.
                $filtros['ids'] = $idsAutorizados ?? [];
                if ($ligaIdSeleccionada > 0) {
                    if (array_key_exists($ligaIdSeleccionada, $ligasDisponibles)) {
                        $filtros['liga_id'] = $ligaIdSeleccionada;
                    } else {
                        $filtros['ids'] = [];
                    }
                }
            } elseif ($idsAutorizados !== null) {
                $filtros['ids'] = $idsAutorizados;
            }

            // Paginación y consulta respetan exactamente los mismos filtros.
            $total = $this->equipoModel->contar($filtros);
            $pagination = Pagination::paginate($total, 10);
            $equipos = $this->equipoModel->listar(
                $filtros,
                $pagination['limit'],
                $pagination['offset']
            );

            $filtrosToolbox = [];
            if ($rol === 'ADMIN') {
                $filtrosToolbox[] = [
                    'type' => 'select',
                    'name' => 'organismo_id',
                    'label' => 'Selecciona un organismo o ligas independientes',
                    'options' => $organismosDisponibles,
                    'dynamic_options_url' => BASE_URL . '/admin/index.php?page=equipos&action=ligasPorOrganismo',
                    'target_select' => 'liga_id'
                ];
                $filtrosToolbox[] = [
                    'type' => 'select',
                    'name' => 'liga_id',
                    'label' => $organismoValido ? 'Selecciona una liga' : 'Primero selecciona un organismo',
                    'options' => $ligasDisponibles,
                    'disabled' => !$organismoValido
                ];
            } elseif (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true)) {
                $filtrosToolbox[] = [
                    'type' => 'select',
                    'name' => 'liga_id',
                    'label' => 'Todas mis ligas',
                    'options' => $ligasDisponibles
                ];
            }
            $filtrosToolbox[] = [
                'type' => 'search',
                'name' => 'buscar',
                'placeholder' => 'Buscar equipo'
            ];

            $toolbox = [
                'create' => in_array($rol, ['ADMIN', 'ORGANISMO', 'LIGA', 'SUPERVISOR'], true)
                    ? 'index.php?page=equipos&action=create'
                    : null,
                'filters' => $filtrosToolbox
            ];

            $solicitudesAltaUrl = null;
            $solicitudesAltaPendientes = 0;
            if ($rol === 'LIGA') {
                $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                if (count($ligaIds) === 1) {
                    $ligaId = (int) $ligaIds[0];
                    $stmtSolicitudes = $this->db->prepare("
                        SELECT COUNT(*)
                        FROM tb_solicitudes_alta_equipos s
                        INNER JOIN tb_liga_temporadas lt ON lt.id = s.liga_temporada_id
                        WHERE lt.liga_id = :liga_id AND s.estado = 'pendiente'
                    ");
                    $stmtSolicitudes->execute([':liga_id' => $ligaId]);
                    $solicitudesAltaPendientes = (int) $stmtSolicitudes->fetchColumn();
                    $solicitudesAltaUrl = 'index.php?page=equipos&action=solicitudesAlta';
                }
            }

            // 🔥 TABLA FINAL
            $tableData = TableService::make($equipos, 'equipos', [
                'read_only' => $rol !== 'LIGA'
            ]);
            $columns = $tableData['columns'];
            $rows = $tableData['rows'];

            //comprobamos si se mando algo por ajax y lo mostramos
            if(isset($_GET['ajax'])){
                include ROOT_PATH.'/admin/views/components/table-content.php';
                return; 
            }

            // 🔥 VISTA
            view('pages.equipos.index.php',[
                'equipos'   => $equipos,
                'columns'   => $columns,
                'rows'      => $rows,
                'toolbox'   => $toolbox,
                'pagination'=> $pagination,
                'solicitudesAltaUrl' => $solicitudesAltaUrl,
                'solicitudesAltaPendientes' => $solicitudesAltaPendientes
            ]);
        }

        /** Panel inicial del administrador de equipo. */
        public function miEquipo(): void
        {
            $ids = $this->equiposAutorizados();
            if (empty($ids) || count($ids) !== 1) {
                http_response_code(403);
                view('403.php');
                exit;
            }
            $this->detalles((int) $ids[0]);
        }

        // Ver detalle de equipo
        public function detalles($id) {

            $id = (int) $id;
            $this->exigirAccesoEquipo($id);
            $equipo = $this->equipoModel->getById($id);

            if (!$equipo) {
                view('pages.equipos.detalle.php', [
                    'equipo' => null,
                    'clubes' => [],
                    'participaciones' => []
                ]);
                return;
            }

            $clubes = $this->equipoModel->obtenerClubes((int) $id);
            $participaciones = $this->equipoModel->obtenerParticipacionesLigas((int) $id);
            $ligasPlantilla = in_array(Auth::role(), ['ORGANISMO', 'LIGA'], true)
                ? array_map('intval', array_keys($this->ligasDisponiblesParaFiltro()))
                : null;
            $plantilla = $this->equipoModel->listarPlantillaOficial((int) $id, $ligasPlantilla);

            $ligasUsuario = Auth::role() === 'LIGA'
                ? ($this->authorization->getScopedEntityIds('liga') ?? [])
                : [];
            $puedeEditar = Auth::role() === 'LIGA'
                && !empty($equipo['liga_id'])
                && in_array((int) $equipo['liga_id'], $ligasUsuario, true);
            $puedeAsignarUsuario = in_array(Auth::role(), ['ADMIN', 'ORGANISMO'], true)
                && !empty($equipo['liga_id']);
            if ($puedeAsignarUsuario && Auth::role() === 'ORGANISMO') {
                $ligasGestionadas = array_map('intval', array_keys($this->ligasDisponiblesParaFiltro()));
                $puedeAsignarUsuario = in_array((int) $equipo['liga_id'], $ligasGestionadas, true);
            }

            view('pages.equipos.detalle.php', [
                'equipo' => $equipo,
                'clubes' => $clubes,
                'participaciones' => $participaciones,
                'plantilla' => $plantilla,
                'puedeEditar' => $puedeEditar,
                'puedeAsignarUsuario' => $puedeAsignarUsuario
            ]);
           
        }

        /**
         * Formulario para editar los datos permanentes de un equipo.
         */
        public function editar($id)
        {
            $id = (int) $id;
            $this->exigirAdministracionEquipo($id);
            $equipo = $this->equipoModel->getById($id);

            if (!$equipo) {
                http_response_code(404);
                view('404.php');
                return;
            }

            $error = $_SESSION['equipo_error'] ?? null;
            $old = $_SESSION['equipo_old'] ?? [];
            unset($_SESSION['equipo_error'], $_SESSION['equipo_old']);

            view('pages.equipos.edit.php', [
                'equipo' => $equipo,
                'error' => $error,
                'old' => $old
            ]);
        }

        /**
         * Guarda cambios de identidad y escudo de un equipo.
         */
        public function actualizar($id)
        {
            $id = (int) $id;
            $this->exigirAdministracionEquipo($id);
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                header('Location: index.php?page=equipos');
                exit;
            }

            $equipo = $this->equipoModel->getById($id);
            if (!$equipo) {
                http_response_code(404);
                view('404.php');
                return;
            }

            $data = [
                'nombre' => trim((string) ($_POST['nombre'] ?? '')),
                'siglas' => trim((string) ($_POST['siglas'] ?? '')),
                'observaciones' => trim((string) ($_POST['observaciones'] ?? '')),
                'escudo' => $equipo['escudo'] ?? null
            ];

            $_SESSION['equipo_old'] = $data;
            if ($data['nombre'] === '') {
                $_SESSION['equipo_error'] = 'El nombre del equipo es obligatorio.';
                header('Location: index.php?page=equipos&action=editar&id=' . $id);
                exit;
            }
            if (mb_strlen($data['nombre']) > 150 || mb_strlen($data['siglas']) > 30) {
                $_SESSION['equipo_error'] = 'Revisa la longitud del nombre (máximo 150) y las siglas (máximo 30).';
                header('Location: index.php?page=equipos&action=editar&id=' . $id);
                exit;
            }

            $rutaNueva = null;
            $nombreAnterior = $equipo['escudo'] ?? null;
            $archivo = $_FILES['escudo'] ?? null;

            if ($archivo && $archivo['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 2 * 1024 * 1024) {
                    $_SESSION['equipo_error'] = 'El escudo debe cargarse correctamente y no superar 2 MB.';
                    header('Location: index.php?page=equipos&action=editar&id=' . $id);
                    exit;
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($archivo['tmp_name']);
                $formatos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($formatos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
                    $_SESSION['equipo_error'] = 'El escudo debe ser una imagen JPG, PNG o WEBP válida.';
                    header('Location: index.php?page=equipos&action=editar&id=' . $id);
                    exit;
                }

                $directorio = ROOT_PATH . '/public/assets/img/equipos/';
                if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                    $_SESSION['equipo_error'] = 'No está disponible la carpeta de escudos.';
                    header('Location: index.php?page=equipos&action=editar&id=' . $id);
                    exit;
                }

                $data['escudo'] = bin2hex(random_bytes(16)) . '.' . $formatos[$mime];
                $rutaNueva = $directorio . $data['escudo'];
                if (!move_uploaded_file($archivo['tmp_name'], $rutaNueva)) {
                    $_SESSION['equipo_error'] = 'No fue posible guardar el nuevo escudo.';
                    header('Location: index.php?page=equipos&action=editar&id=' . $id);
                    exit;
                }
            }

            try {
                if (!$this->equipoModel->actualizarEntidad($id, $data)) {
                    throw new RuntimeException('La actualización del equipo no se completó.');
                }
                unset($_SESSION['equipo_old']);
                if ($rutaNueva && $nombreAnterior && $nombreAnterior !== 'default.png') {
                    $rutaAnterior = ROOT_PATH . '/public/assets/img/equipos/' . $nombreAnterior;
                    if (is_file($rutaAnterior)) {
                        @unlink($rutaAnterior);
                    }
                }
                $_SESSION['success'] = 'Los datos del equipo se actualizaron correctamente.';
                header('Location: index.php?page=equipos&action=detalles&id=' . $id);
                exit;
            } catch (Throwable $e) {
                if ($rutaNueva && is_file($rutaNueva)) {
                    @unlink($rutaNueva);
                }
                error_log('Error al actualizar equipo ' . $id . ': ' . $e->getMessage());
                $_SESSION['equipo_error'] = 'No fue posible actualizar el equipo. Intenta nuevamente.';
                header('Location: index.php?page=equipos&action=editar&id=' . $id);
                exit;
            }
        }

        public function dashboard(){
            $ids = $this->equiposAutorizados();

            // El panel individual requiere exactamente un equipo autorizado.
            // Un alcance global no debe seleccionar un equipo arbitrariamente.
            if ($ids === null || count($ids) !== 1) {
                http_response_code(403);
                view('403.php');
                return;
            }

            $equipoId = (int) $ids[0];
            $this->exigirAccesoEquipo($equipoId);
            $equipo = $this->equipoModel->getById($equipoId);
            $plantilla = $equipo ? $this->equipoModel->listarPlantillaOficial($equipoId) : [];

            if (!$equipo) {
                http_response_code(404);
                view('404.php');
                return;
            }

            $viewPath = ROOT_PATH.'/admin/views/pages/equipos/dashboard.php';
            if(!file_exists($viewPath)){
                $viewPath = ROOT_PATH.'/admin/views/404.php';
            }
            include ROOT_PATH.'/admin/views/layout.php';
        }

        public function guardarEscudo(): void
        {
            header('Content-Type: application/json; charset=utf-8');

            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                echo json_encode(['success' => false, 'message' => 'Método no permitido.']);
                return;
            }

            $equipoId = (int) ($_POST['equipo_id'] ?? 0);
            if ($equipoId <= 0 || !isset($_FILES['escudo'])) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Datos incompletos.']);
                return;
            }

            $this->exigirAdministracionEquipo($equipoId, true);
            $archivo = $_FILES['escudo'];

            if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'No se recibió correctamente el archivo.']);
                return;
            }

            if (($archivo['size'] ?? 0) <= 0 || $archivo['size'] > 2 * 1024 * 1024) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'El escudo no debe superar los 2 MB.']);
                return;
            }

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
            $formatos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];
            if (!isset($formatos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'El escudo debe ser una imagen JPG, PNG o WEBP válida.']);
                return;
            }

            $equipo = $this->equipoModel->getById($equipoId);
            if (!$equipo) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Equipo no encontrado.']);
                return;
            }

            $carpeta = ROOT_PATH . '/public/assets/img/equipos/';
            if (!is_dir($carpeta) && !mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'No está disponible la carpeta de escudos.']);
                return;
            }

            $nuevoNombre = bin2hex(random_bytes(16)) . '.' . $formatos[$mime];
            $rutaNueva = $carpeta . $nuevoNombre;

            if (!move_uploaded_file($archivo['tmp_name'], $rutaNueva)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'No se pudo guardar el escudo.']);
                return;
            }

            try {
                if (!$this->equipoModel->actualizarEscudo($equipoId, $nuevoNombre)) {
                    throw new RuntimeException('No fue posible actualizar el escudo del equipo.');
                }
            } catch (Throwable $e) {
                @unlink($rutaNueva);
                error_log('EquiposController::guardarEscudo: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'No fue posible actualizar el escudo.']);
                return;
            }

            $anterior = (string) ($equipo['escudo'] ?? '');
            if ($anterior !== '' && $anterior !== 'default.png' && $anterior !== $nuevoNombre) {
                $rutaAnterior = $carpeta . basename($anterior);
                if (is_file($rutaAnterior)) {
                    @unlink($rutaAnterior);
                }
            }

            echo json_encode(['success' => true, 'escudo' => $nuevoNombre]);
        }

        //funcion para guardar generales
        public function guardarGenerales(){
            header('Content-Type: application/json');
            if($_SERVER['REQUEST_METHOD'] === 'POST'){
                $equipoId = (int) ($_POST['equipo_id'] ?? 0);
                if ($equipoId > 0) {
                    $this->exigirAdministracionEquipo($equipoId, true);
                }

                if(!$equipoId){
                    echo json_encode([
                        'success'   => false,
                        'message'   => 'ID de equipo no recibido'
                    ]);
                    exit;
                }

                //armamos array con generales
                $generales = [
                    'nombreEquipo'      => $_POST['nombreEquipo'] ?? null,
                    'siglas'            => $_POST['siglas'] ?? null,
                    'observaciones'     => $_POST['observaciones'] ?? null
                ];

                //validar que el campo nombre no venga vacio
                if (empty($generales['nombreEquipo'])){
                    echo json_encode([
                        'success'   => false,
                        'type'      => 'validation',
                        'message'   => 'El nombre del equipo no debe venir vacio'
                    ]);
                    exit;
                }
                    
                //si todo en orden ejecutamos update
                $affected = $this->equipoModel->guardarGenerales($equipoId, $generales);

                if ($affected > 0) {
                    $type = 'updated';
                    $message = 'Datos generales actualizados correctamente';
                } else {
                   $type ='no changes';
                   $message = 'No hubo cambios en los generales';
                }
                echo json_encode([
                    'success'   => true,
                    'type'      => $type,
                    'mesage'    => $message,
                    'data'      =>[
                        'nombre'            =>      $generales['nombreEquipo'],
                        'siglas'            =>      $generales['siglas'],
                        'observaciones'     =>      $generales['observaciones']
                    ] 
                ]);
                exit;
            }
        }

        //funcion para guardar direccion
        public function guardarDireccion(){
            header('Content-Type: application/json');

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {

                $equipoId = (int) ($_POST['equipo_id'] ?? 0);
                if ($equipoId > 0) {
                    $this->exigirAdministracionEquipo($equipoId, true);
                }

                if (!$equipoId) {
                    echo json_encode([
                        'success' => false,
                        'message' => 'ID de equipo no recibido'
                    ]);
                    exit;
                }

                //armamos la direccion
                $direccion = [
                    'calle' => $_POST['calle'] ?? null,
                    'colonia' => $_POST['colonia'] ?? null,
                    'codigo_postal' => $_POST['codigo_postal'] ?? null,
                    'ciudad' => $_POST['ciudad'] ?? null,
                    'estado_direccion' => $_POST['estado_direccion'] ?? null,
                    'pais' => $_POST['pais'] ?? null,
                ];

                //validamos si viene completamente vacia
                $direccionFiltrada = array_filter($direccion, fn($v)=> !empty(trim($v)));

                if(empty($direccionFiltrada)){
                    echo json_encode([
                        'success'   => false,
                        'type'      => 'validation',
                        'message'   => 'Debes ingresar al menos un dato de la direccion'
                    ]);
                    exit;
                }

                //si no viene vacia ejecutamos el update
                $affected = $this->equipoModel->guardarDireccion($equipoId, $direccion);
                // construir texto
                $direccionTexto = trim(implode(', ', $direccionFiltrada));

                if ($affected > 0) {
                    $type = 'updated';
                    $message = 'Direccion actualizada correctamente';
                } else {
                   $type ='no changes';
                   $message = 'No hubo cambios en la direccion';
                }
                echo json_encode([
                    'success'   => true,
                    'type'      => $type,
                    'mesage'    => $message,
                    'direccion' => $direccionTexto
                ]);
                exit;
            }
        }

        //funcion para guardar Contacto
        public function guardarContacto(){
            header('Content-Type: application/json');
            if($_SERVER['REQUEST_METHOD'] === 'POST'){
                $equipoId = (int) ($_POST['equipo_id'] ?? 0);
                if ($equipoId > 0) {
                    $this->exigirAdministracionEquipo($equipoId, true);
                }

                if (!$equipoId){
                    echo json_encode([
                        'success'   => false,
                        'message'   => 'Id del equipo no proporcionado'   
                    ]);
                    exit;
                }
                $contacto = [
                    'email'     => $_POST['email'],
                    'telefono'  => $_POST['telefono'],
                    'redes'     => $_POST['redes']
                ];
                $success = $this->equipoModel->guardarContacto($equipoId, $contacto);

                if ($success){
                    echo json_encode([
                        'success'       => true,
                        'contacto'       => $contacto
                    ]);
                }else{
                    echo json_encode([
                        'success'       => false,
                        'message'       => 'No se pudo guardar el contacto'
                    ]);
                }
                exit;
            }
        }
     
        // Vista para crear equipo como entidad independiente.
        public function create()
        {
            $rol = Auth::role();
            $ligaId = null;
            $ligasDisponibles = [];

            if ($rol === 'LIGA') {
                $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                if (count($ligaIds) !== 1) {
                    http_response_code(403);
                    view('403.php');
                    return;
                }
                $ligaId = (int) $ligaIds[0];
                if ($this->ligaTemporadaActivaParaLiga($ligaId) === null) {
                    http_response_code(409);
                    view('pages.equipos.create.php', [
                        'error' => 'Tu liga todavía no tiene una temporada actual activa. Solicita al organismo que la habilite antes de registrar equipos.',
                        'success' => false,
                        'requiereLiga' => false,
                        'ligasDisponibles' => []
                    ]);
                    return;
                }
            } elseif (in_array($rol, ['ADMIN', 'ORGANISMO', 'SUPERVISOR'], true)) {
                $ligasDisponibles = $this->ligasParaSolicitudAlta();
                if (!$ligasDisponibles) {
                    http_response_code(409);
                    view('pages.equipos.create.php', [
                        'error' => 'No hay ligas activas disponibles dentro de tu ámbito para solicitar el alta de un equipo.',
                        'success' => false,
                        'requiereLiga' => true,
                        'ligasDisponibles' => []
                    ]);
                    return;
                }
            } else {
                http_response_code(403);
                view('403.php');
                return;
            }

            $organismoIdsReintento = $rol === 'ADMIN'
                ? null
                : (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true) ? ($this->authorization->getScopedEntityIds('organismo') ?? []) : []);
            $equiposReintentables = $rol === 'LIGA'
                ? []
                : $this->equipoModel->listarEquiposReintentables($organismoIdsReintento);

            $error = $_SESSION['equipo_error'] ?? null;
            $old = $_SESSION['equipo_old'] ?? [];
            unset($_SESSION['equipo_error'], $_SESSION['equipo_old']);
            $success = isset($_GET['created']) && $_GET['created'] === '1';

            view('pages.equipos.create.php', [
                'error' => $error,
                'old' => $old,
                'success' => $success,
                'requiereLiga' => $rol !== 'LIGA',
                'ligasDisponibles' => $ligasDisponibles,
                'equiposReintentables' => $equiposReintentables,
                'ligaId' => $ligaId
            ]);
        }

        // LIGA registra directamente sus equipos; ADMIN y ORGANISMO solicitan
        // el alta a una liga, que debe aprobarla antes de convertirse en propietaria.
        public function store()
        {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                exit('Método no permitido.');
            }

            $rol = Auth::role();
            $ligaId = null;
            $organismoId = null;
            $esSolicitud = in_array($rol, ['ADMIN', 'ORGANISMO', 'SUPERVISOR'], true);

            if ($rol === 'LIGA') {
                $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
                if (count($ligaIds) !== 1) {
                    http_response_code(403);
                    view('403.php');
                    return;
                }
                $ligaId = (int) $ligaIds[0];
            } elseif ($esSolicitud) {
                $ligaId = (int) ($_POST['liga_id'] ?? 0);
                $disponibles = $this->ligasParaSolicitudAlta();
                $permitidas = array_map(static fn($liga) => (int) $liga['id'], $disponibles);
                if ($ligaId <= 0 || !in_array($ligaId, $permitidas, true)) {
                    $_SESSION['equipo_error'] = 'Selecciona una liga válida dentro de tu ámbito.';
                    header('Location: index.php?page=equipos&action=create');
                    exit;
                }

                if (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true)) {
                    $orgStmt = $this->db->prepare("
                        SELECT lo.organismo_id
                        FROM tb_liga_organismos lo
                        INNER JOIN tb_usuario_alcances ua
                            ON ua.organismo_id = lo.organismo_id
                           AND ua.tipo_entidad = 'organismo'
                           AND ua.entidad_id = lo.organismo_id
                           AND ua.usuario_id = :usuario_id
                           AND ua.estado = 'activo'
                           AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                           AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                        WHERE lo.liga_id = :liga_id
                          AND lo.estado = 'activo' AND lo.es_gestor = 1
                        ORDER BY ua.id DESC
                        LIMIT 1
                    ");
                    $orgStmt->execute([
                        ':usuario_id' => (int) Auth::id(),
                        ':liga_id' => $ligaId
                    ]);
                    $orgValue = $orgStmt->fetchColumn();
                    if (!$orgValue) {
                        http_response_code(403);
                        view('403.php');
                        return;
                    }
                    $organismoId = (int) $orgValue;
                } else {
                    $orgStmt = $this->db->prepare("
                        SELECT organismo_id
                        FROM tb_liga_organismos
                        WHERE liga_id = :liga_id AND estado = 'activo' AND es_gestor = 1
                        ORDER BY id DESC LIMIT 1
                    ");
                    $orgStmt->execute([':liga_id' => $ligaId]);
                    $orgValue = $orgStmt->fetchColumn();
                    $organismoId = $orgValue ? (int) $orgValue : null;
                }
            } else {
                http_response_code(403);
                view('403.php');
                return;
            }

            $ligaTemporada = $this->ligaTemporadaActivaParaLiga($ligaId);
            if (!$ligaTemporada) {
                $_SESSION['equipo_error'] = 'La liga seleccionada no tiene una temporada actual activa para recibir equipos.';
                header('Location: index.php?page=equipos&action=create');
                exit;
            }

            $equipoExistenteId = (int) ($_POST['equipo_existente_id'] ?? 0);
            $nombre = trim((string) ($_POST['nombre'] ?? ''));
            $siglas = trim((string) ($_POST['siglas'] ?? ''));
            $observaciones = trim((string) ($_POST['observaciones'] ?? ''));

            $organismoIdsReintento = $rol === 'ADMIN'
                ? null
                : ($this->authorization->getScopedEntityIds('organismo') ?? []);
            $equiposReintentables = $this->equipoModel->listarEquiposReintentables($organismoIdsReintento);
            $idsReintentables = array_map(static fn(array $item): int => (int) $item['id'], $equiposReintentables);
            if ($equipoExistenteId > 0 && !in_array($equipoExistenteId, $idsReintentables, true)) {
                $_SESSION['equipo_error'] = 'El equipo seleccionado ya no puede reutilizarse o está fuera de tu ámbito.';
                header('Location: index.php?page=equipos&action=create');
                exit;
            }

            $_SESSION['equipo_old'] = [
                'equipo_existente_id' => $equipoExistenteId,
                'nombre' => $nombre,
                'siglas' => $siglas,
                'observaciones' => $observaciones,
                'liga_id' => $ligaId
            ];

            if (
                ($equipoExistenteId === 0 && $nombre === '')
                || mb_strlen($nombre) > 150
                || mb_strlen($siglas) > 30
            ) {
                $_SESSION['equipo_error'] = 'Para un equipo nuevo, el nombre es obligatorio (máximo 150 caracteres); las siglas no pueden superar 30 caracteres.';
                header('Location: index.php?page=equipos&action=create');
                exit;
            }

            $archivo = $_FILES['escudo'] ?? null;
            $nombreEscudo = null;
            $rutaEscudo = null;

            if ($equipoExistenteId === 0 && $archivo && ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ($archivo['size'] ?? 0) > 2 * 1024 * 1024) {
                    $_SESSION['equipo_error'] = 'El escudo debe recibirse correctamente y no superar 2 MB.';
                    header('Location: index.php?page=equipos&action=create');
                    exit;
                }

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($archivo['tmp_name']);
                $formatos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!isset($formatos[$mime]) || @getimagesize($archivo['tmp_name']) === false) {
                    $_SESSION['equipo_error'] = 'El escudo debe ser una imagen JPG, PNG o WEBP válida.';
                    header('Location: index.php?page=equipos&action=create');
                    exit;
                }

                $directorio = ROOT_PATH . '/public/assets/img/equipos/';
                if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
                    $_SESSION['equipo_error'] = 'No está disponible la carpeta para guardar escudos.';
                    header('Location: index.php?page=equipos&action=create');
                    exit;
                }

                $nombreEscudo = bin2hex(random_bytes(16)) . '.' . $formatos[$mime];
                $rutaEscudo = $directorio . $nombreEscudo;
                if (!move_uploaded_file($archivo['tmp_name'], $rutaEscudo)) {
                    $_SESSION['equipo_error'] = 'No fue posible guardar el archivo del escudo.';
                    header('Location: index.php?page=equipos&action=create');
                    exit;
                }
            }

            try {
                $this->db->beginTransaction();

                $equipoId = $equipoExistenteId > 0
                    ? $equipoExistenteId
                    : $this->equipoModel->crearEntidad([
                        'nombre' => $nombre,
                        'siglas' => $siglas,
                        'observaciones' => $observaciones,
                        'escudo' => $nombreEscudo,
                        'liga_id' => $esSolicitud ? null : $ligaId
                    ]);

                if ($esSolicitud) {
                    $this->equipoModel->crearSolicitudAlta(
                        $equipoId,
                        (int) $ligaTemporada['liga_temporada_id'],
                        $organismoId,
                        (int) Auth::id(),
                        $equipoExistenteId > 0,
                        $rol === 'ADMIN'
                    );
                    $mensaje = 'El equipo se registró como solicitud. La liga recibirá un aviso y deberá aprobarlo para asignarse como propietaria.';
                } else {
                    $vigencia = $this->db->prepare("
                        SELECT lt.id
                        FROM tb_liga_temporadas lt
                        INNER JOIN tb_ligas l ON l.id = lt.liga_id
                        INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                        WHERE lt.id = :liga_temporada_id
                          AND lt.liga_id = :liga_id
                          AND l.estado = 'activo'
                          AND lt.estado = 'activo'
                          AND t.estado = 'activa'
                          AND t.es_actual = 1
                        FOR UPDATE
                    ");
                    $vigencia->execute([
                        ':liga_temporada_id' => (int) $ligaTemporada['liga_temporada_id'],
                        ':liga_id' => $ligaId
                    ]);
                    if (!$vigencia->fetchColumn()) {
                        throw new RuntimeException('La temporada o su autorización dejó de estar activa.');
                    }

                    $stmtInscripcion = $this->db->prepare("
                        INSERT INTO tb_liga_equipos
                            (liga_temporada_id, equipo_id, estado_participacion,
                             estado_documentacion, fecha_solicitud, fecha_alta, usuario_solicitante_id)
                        VALUES (:liga_temporada_id, :equipo_id, 'activo',
                                'pendiente', NOW(), NOW(), :usuario_id)
                    ");
                    $stmtInscripcion->execute([
                        ':liga_temporada_id' => (int) $ligaTemporada['liga_temporada_id'],
                        ':equipo_id' => $equipoId,
                        ':usuario_id' => (int) Auth::id()
                    ]);

                    $historial = $this->db->prepare("
                        INSERT INTO tb_liga_historial
                            (liga_id, usuario_id, accion, campo, valor_anterior, valor_nuevo, descripcion)
                        VALUES
                            (:liga_id, :usuario_id, 'alta_equipo_liga', 'equipo_temporada',
                             NULL, :valor_nuevo, 'La liga registró un equipo propio y lo incorporó directamente a la temporada activa.')
                    ");
                    $historial->execute([
                        ':liga_id' => $ligaId,
                        ':usuario_id' => (int) Auth::id(),
                        ':valor_nuevo' => $nombre . ' / ' . $ligaTemporada['temporada']
                    ]);

                    $mensaje = 'El equipo se registró y quedó incorporado a la temporada activa de tu liga.';
                }

                $this->db->commit();
                unset($_SESSION['equipo_old']);
                $_SESSION['success'] = $mensaje;
                header('Location: index.php?page=equipos');
                exit;
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                if ($rutaEscudo && is_file($rutaEscudo)) {
                    @unlink($rutaEscudo);
                }
                error_log('Error al registrar equipo: ' . $e->getMessage());
                $_SESSION['equipo_error'] = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'No fue posible registrar el equipo. Intenta nuevamente.';
                header('Location: index.php?page=equipos&action=create');
                exit;
            }
        }

        /**
         * Bandeja de solicitudes de alta de equipos dirigidas a la liga.
         */
        public function solicitudesAlta(): void
        {
            if (Auth::role() !== 'LIGA') {
                http_response_code(403);
                view('403.php');
                return;
            }

            $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
            if (count($ligaIds) !== 1) {
                http_response_code(403);
                view('403.php');
                return;
            }

            $solicitudes = $this->equipoModel->listarSolicitudesAltaParaLiga((int) $ligaIds[0]);
            view('pages.equipos.solicitudes-alta.php', compact('solicitudes'));
        }

        public function resolverSolicitudAltaEquipo(): void
        {
            if (Auth::role() !== 'LIGA' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                http_response_code(403);
                view('403.php');
                return;
            }

            $ligaIds = $this->authorization->getScopedEntityIds('liga') ?? [];
            if (count($ligaIds) !== 1) {
                http_response_code(403);
                view('403.php');
                return;
            }

            $solicitudId = (int) ($_POST['solicitud_id'] ?? 0);
            $decision = trim((string) ($_POST['decision'] ?? ''));
            $motivo = trim((string) ($_POST['motivo'] ?? ''));

            try {
                if ($solicitudId <= 0 || !in_array($decision, ['aprobar', 'rechazar'], true)) {
                    throw new RuntimeException('La solicitud o decisión no es válida.');
                }
                if ($decision === 'rechazar' && $motivo === '') {
                    throw new RuntimeException('Indica el motivo del rechazo.');
                }
                if (mb_strlen($motivo) > 500) {
                    throw new RuntimeException('El motivo no puede superar 500 caracteres.');
                }

                $this->equipoModel->resolverSolicitudAlta(
                    $solicitudId,
                    (int) $ligaIds[0],
                    (int) Auth::id(),
                    $decision,
                    $motivo !== '' ? $motivo : null
                );
                $_SESSION['success'] = $decision === 'aprobar'
                    ? 'La solicitud fue aprobada. El equipo quedó registrado como propiedad de tu liga y activo en la temporada.'
                    : 'La solicitud fue rechazada. El equipo y la decisión se conservaron en el historial.';
            } catch (Throwable $e) {
                error_log('Error al resolver solicitud de alta de equipo: ' . $e->getMessage());
                $_SESSION['error'] = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'No fue posible resolver la solicitud.';
            }

            header('Location: index.php?page=equipos&action=solicitudesAlta');
            exit;
        }

        public function resolverSolicitudParticipacion(): void
        {
            if (Auth::role() !== 'EQUIPO' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(403);
                view('403.php');
                return;
            }

            $equipoId = (int) ($_POST['equipo_id'] ?? 0);
            $ligaEquipoId = (int) ($_POST['liga_equipo_id'] ?? 0);
            $decision = trim((string) ($_POST['decision'] ?? ''));

            $ids = $this->equiposAutorizados();
            if ($equipoId <= 0 || $ligaEquipoId <= 0 || !is_array($ids) || !in_array($equipoId, $ids, true)) {
                http_response_code(403);
                view('403.php');
                return;
            }

            try {
                $resuelto = $this->equipoModel->resolverSolicitudParticipacion(
                    $ligaEquipoId,
                    $equipoId,
                    $decision,
                    (int) Auth::id()
                );

                $_SESSION[$resuelto ? 'success' : 'error'] = $resuelto
                    ? ($decision === 'aprobar'
                        ? 'Autorizaste la participación del equipo en esta temporada.'
                        : 'Rechazaste la solicitud de participación.')
                    : 'La solicitud ya fue resuelta o no corresponde a este equipo.';
            } catch (Throwable $e) {
                error_log('Error al resolver solicitud de participación: ' . $e->getMessage());
                $_SESSION['error'] = 'No fue posible resolver la solicitud. Intenta nuevamente.';
            }

            header('Location: index.php?page=equipo');
            exit;
        }

    }
    
    
?>