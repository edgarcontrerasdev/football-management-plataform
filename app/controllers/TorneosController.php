<?php

    require_once __DIR__ . '/../core/Auth.php';
    require_once __DIR__ . '/../models/Torneo.php';
    require_once __DIR__ . '/../models/Liga.php';
    require_once __DIR__ . '/../models/Temporada.php';
    require_once __DIR__ . '/../models/Equipo.php';
    require_once __DIR__ . '/../services/AuthorizationService.php';

class TorneosController{

    private PDO $db;
    private AuthorizationService $authorization;

    private function idsLigasAutorizadas(): ?array
    {
        $user = Auth::user();
        if (!$user) return [];
        if (($user['rol_clave'] ?? '') === 'ADMIN') return null;

        $ids = $this->authorization->getScopedEntityIds('liga') ?? [];
        $organismos = $this->authorization->getScopedEntityIds('organismo') ?? [];
        if ($organismos) {
            $holders = [];
            $params = [];
            foreach ($organismos as $i => $id) {
                $holders[] = ":org{$i}";
                $params[":org{$i}"] = (int) $id;
            }
            $stmt = $this->db->prepare("
                SELECT DISTINCT liga_id
                FROM tb_liga_organismos
                WHERE organismo_id IN (" . implode(',', $holders) . ")
                  AND estado = 'activo' AND es_gestor = 1
            ");
            $stmt->execute($params);
            $ids = array_merge($ids, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function puedeGestionarLiga(int $ligaId): bool
    {
        $user = Auth::user();
        // La administración de torneos corresponde exclusivamente al rol LIGA.
        // ADMIN y ORGANISMO conservan consulta, pero no pueden crear ni modificar.
        if (!$user || ($user['rol_clave'] ?? '') !== 'LIGA' || $ligaId <= 0) {
            return false;
        }
        return $this->authorization->hasScope('liga', $ligaId);


    }

    private function puedeGestionarTorneo(array $torneo): bool
    {
        return $this->puedeGestionarLiga((int) ($torneo['liga_id'] ?? 0));
    }

    private function puedeConsultarTorneo(array $torneo): bool
    {
        $ids = $this->idsLigasAutorizadas();
        return $ids === null || in_array((int) ($torneo['liga_id'] ?? 0), $ids, true);
    }

    private function obtenerLigaTemporadaActiva(int $temporadaId, int $ligaId): ?int
    {
        if ($temporadaId <= 0 || $ligaId <= 0) return null;
        $stmt = $this->db->prepare("
            SELECT lt.id
            FROM tb_liga_temporadas lt
            INNER JOIN tb_ligas l ON l.id = lt.liga_id
            INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
            WHERE lt.temporada_id = :temporada_id
              AND lt.liga_id = :liga_id
              AND lt.estado = 'activo'
              AND t.estado = 'activa'
              AND t.es_actual = 1
                  AND l.estado = 'activo'
            LIMIT 1
        ");
        $stmt->execute([
            ':temporada_id' => $temporadaId,
            ':liga_id' => $ligaId
        ]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    private function exigirTorneo(int $torneoId, bool $json = false): ?array
    {
        $torneo = $this->torneoModel->getById($torneoId);
        if (!$torneo || !$this->puedeGestionarTorneo($torneo)) {
            http_response_code(403);
            if ($json) {
                echo json_encode(['success' => false, 'message' => 'No tienes permisos para administrar este torneo.']);
                return null;
            }
            flashError('No tienes permisos para administrar este torneo.');
            redirectRoute('torneos');
            exit;
        }
        return $torneo;
    }
    /**
     * Impide modificar torneos cuyo ciclo ya terminó o fue cancelado.
     */
    private function exigirTorneoEditable(int $torneoId, bool $json = false): ?array
    {
        $torneo = $this->exigirTorneo($torneoId, $json);
        if (!$torneo) return null;

        $motivoBloqueo = null;
        if (in_array(strtolower((string) ($torneo['estado'] ?? '')), ['finalizado', 'cancelado'], true)) {
            $motivoBloqueo = 'El torneo está finalizado o cancelado y su historial ya no puede modificarse.';
        } else {
            $vigencia = $this->db->prepare("
                SELECT t.estado AS estado_temporada, t.es_actual, lt.estado AS estado_vinculacion, l.estado AS estado_liga
                FROM tb_torneos tor
                INNER JOIN tb_liga_temporadas lt ON lt.id = tor.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE tor.id = :id
                LIMIT 1
            ");
            $vigencia->execute([':id' => $torneoId]);
            $estado = $vigencia->fetch(PDO::FETCH_ASSOC);
            if (
                !$estado
                || $estado['estado_temporada'] !== 'activa'
                || (int) ($estado['es_actual'] ?? 0) !== 1
                || $estado['estado_vinculacion'] !== 'activo'
                || $estado['estado_liga'] !== 'activo'
            ) {
                $motivoBloqueo = 'La temporada o la vinculación de la liga ya no está activa. El torneo se conserva como histórico.';
            }
        }

        if ($motivoBloqueo !== null) {
            http_response_code(409);
            if ($json) {
                echo json_encode(['success' => false, 'message' => $motivoBloqueo]);
            } else {
                flashError($motivoBloqueo);
                redirectRoute('torneos');
            }
            return null;
        }

        return $torneo;
    }

    private $torneoModel;
    private $ligaModel;
    private $temporadaModel;
    private $equipoModel;

    public function __construct(PDO $db){
        $this->db = $db;
        $this->torneoModel = new Torneo($db);
        $this->ligaModel = new Liga($db);
        $this->temporadaModel = new Temporada($db);
        $this->equipoModel = new Equipo($db);
        $this->authorization = new AuthorizationService($db);
    }

    public function index()
    {
         //verificamos autenticacion
        if (!Auth::check()){
            header("Location: /afec/public/index.php?page=login");
            exit;
        }

        //configuramos estados
        $estados = [
            ''            => 'Todos',
            'planeada'    => 'Planeados',
            'activo'      => 'Activos',
            'finalizado'  => 'Finalizados',
            'cancelado'   => 'Cancelados'
        ];

        //configuramos filtros
        $filtros = [
            'estado'        =>  $_GET['estado'] ?? null,
            'buscar'        =>  $_GET['buscar'] ?? null,
            'liga_ids'      =>  $this->idsLigasAutorizadas()
        ];

        //configuramos paginacion
        $total          =   $this->torneoModel->contar($filtros);
        $pagination     =   Pagination::paginate($total,10);

        //configuramos toolbox
        $toolbox =[
            'create'    =>  (Auth::role() === 'LIGA' && !empty($this->idsLigasAutorizadas())) ? 'index.php?page=torneos&action=create' : null,
            'filters'   =>  [
                 [
                    'type'      =>  'select',
                    'name'      =>  'estado',
                    'label'     =>  null,
                    'options'   =>  $estados,
                    'default'   =>  1
                ],
                [
                    'type'          => 'search',
                    'name'          => 'buscar',
                    'placeholder'   => 'buscar torneo'
                ]
            ]
        ];

        $this->temporadaModel   =   new Temporada($this->db);
        $this->torneoModel      =   new Torneo($this->db);

        $tor = $this->torneoModel->listar($filtros, $pagination['limit'], $pagination['offset']);

        $temporadaActiva    =   $this->temporadaModel->getActiva();
        $torneos            =   $this->torneoModel->getAll($this->idsLigasAutorizadas());

        // Las métricas se calculan sobre el conjunto completo autorizado,
        // no sobre la página actual del listado.
        $metricas = [
            'total' => count($torneos),
            'activos' => count(array_filter(
                $torneos,
                static fn(array $torneo): bool => strtolower((string) ($torneo['estado'] ?? '')) === 'activo'
            )),
            'planeados' => count(array_filter(
                $torneos,
                static fn(array $torneo): bool => strtolower((string) ($torneo['estado'] ?? '')) === 'planeada'
            )),
            'finalizados' => count(array_filter(
                $torneos,
                static fn(array $torneo): bool => strtolower((string) ($torneo['estado'] ?? '')) === 'finalizado'
            ))
        ];

        //tabla final
        $tableData  =   TableService::make($tor,'torneos');
        $columns    =   $tableData['columns'];
        $rows       =   $tableData['rows'];

        //configuracion de kpis
        $kpis = [
            [
                'title' => 'Total',
                'value' => $metricas['total'] ?? 0,
                'icon'  => 'fas fa-trophy',
                'class' => 'info'
            ],
            [
                'title' => 'Activos',
                'value' => $metricas['activos'] ?? 0,
                'icon'  => 'fas fa-play-circle',
                'class' => 'success'
            ],
            [
                'title' => 'Planeados',
                'value' => $metricas['planeados'] ?? 0,
                'icon'  => 'fas fa-clock',
                'class' => 'warning'
            ],
            [
                'title' => 'Finalizados',
                'value' => $metricas['finalizados'] ?? 0,
                'icon'  => 'fas fa-flag-checkered',
                'class' => 'danger'
            ]
        ];

        //comprobar si se mando algo por AJAX y se muestra
        if(isset($_GET['ajax'])){
            include ROOT_PATH.'/admin/views/components/table-content.php';
            return;
        }   
 
        //construimos vista y enviamos datos
       view('pages.torneos.index.php',[
            'torneos'           =>  $tor,
            'temporadaActiva'   =>  $temporadaActiva,
            'columns'           =>  $columns,
            'rows'              =>  $rows,
            'toolbox'           => $toolbox,
            'pagination'        =>  $pagination,
            'kpis'              => $kpis
       ]);

    }

    public function create(){
        if (!Auth::check()) { redirectRoute('login'); }
        if (Auth::role() !== 'LIGA' || empty($this->authorization->getScopedEntityIds('liga'))) {
            http_response_code(403);
            view('403.php');
            return;
        }
        unset($_SESSION['wizard_torneo']);

        $this->ligaModel = new Liga($this->db);
        $this->temporadaModel = new Temporada($this->db);
        $this->torneoModel = new Torneo($this->db);

        $ligas = $this->ligaModel->all();
        $ligaIds = $this->idsLigasAutorizadas();
        if ($ligaIds !== null) {
            $ligas = array_values(array_filter($ligas, fn($liga) => in_array((int) $liga['id'], $ligaIds, true)));
        }
        $temporadasLiga = [];
        $idsPermitidos = array_values(array_unique(array_map('intval', $ligaIds ?? [])));
        if ($idsPermitidos) {
            $holders = [];
            $params = [];
            foreach ($idsPermitidos as $i => $id) {
                $holders[] = ':liga_' . $i;
                $params[':liga_' . $i] = $id;
            }
            $stmt = $this->db->prepare("
                SELECT lt.liga_id, lt.temporada_id, t.temporada
                FROM tb_liga_temporadas lt
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE lt.liga_id IN (" . implode(',', $holders) . ")
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
              AND t.es_actual = 1
                  AND l.estado = 'activo'
                ORDER BY t.fecha_inicio DESC
            ");
            $stmt->execute($params);
            $temporadasLiga = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        $temporadaActiva = null;
        $torneos = $this->torneoModel->getAll($this->idsLigasAutorizadas());

       view('pages.torneos.create.php',[
            'ligas' => $ligas,
            'temporadaActiva' => $temporadaActiva,
            'temporadasLiga' => $temporadasLiga,
            'torneos' => $torneos
       ]);

    }

    public function eliminar(){

        if(!Auth::check()){
            echo json_encode([
                'success' => false,
                'msj' => 'Usuario  no autorizado'
            ]);
            exit;
        }

        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST')
        {
            echo json_encode([
                'success' => false,
                'msj' => 'Metodo no permitido' 
            ]);
            exit;
        }
        
        $id = $_POST['id'] ?? null;
        if(!$id){
            echo json_encode([
                'success' => false,
                'msj' => 'No existe ID de torneo'
            ]);
            exit;
        }

        if (!$this->exigirTorneoEditable((int) $id, true)) return;
        $resultado = $this->torneoModel->eliminar((int) $id);
        if (!$resultado) {
            http_response_code(409);
            echo json_encode(['success' => false, 'msj' => 'El torneo ya no se puede cancelar o no existe.']);
            return;
        }

        echo json_encode([
            'success' => true,
            'msj' => $resultado
        ]);
        exit;
       
    }

    public function detalle() {
        $this->temporadaModel = new Temporada($this->db);
        $this->equipoModel = new Equipo($this->db);
        $this->torneoModel = new Torneo($this->db);

        $id = $_GET['id'] ?? null;

        if (!$id) {
            header('Location: index.php?page=torneos');
            exit;
        }

        $temporadaActiva = $this->temporadaModel->getActiva();
        $torneo = $this->torneoModel->getById((int) $id);
        if (!$torneo || !$this->puedeConsultarTorneo($torneo)) {
            http_response_code(403);
            view('403.php');
            return;
        }
        $idLigaTorneo = (int) $torneo['liga_id'];
        $vigenciaTorneo = $this->db->prepare("
            SELECT t.estado AS estado_temporada, t.es_actual, lt.estado AS estado_vinculacion, l.estado AS estado_liga
            FROM tb_torneos tor
            INNER JOIN tb_liga_temporadas lt ON lt.id = tor.liga_temporada_id
            INNER JOIN tb_ligas l ON l.id = lt.liga_id
            INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
            WHERE tor.id = :id
            LIMIT 1
        ");
        $vigenciaTorneo->execute([':id' => (int) $id]);
        $estadosVigencia = $vigenciaTorneo->fetch(PDO::FETCH_ASSOC) ?: [];
        $esHistorico = in_array(strtolower((string) ($torneo['estado'] ?? '')), ['finalizado', 'cancelado'], true)
            || ($estadosVigencia['estado_temporada'] ?? '') !== 'activa'
            || ($estadosVigencia['estado_vinculacion'] ?? '') !== 'activo'
            || ($estadosVigencia['estado_liga'] ?? '') !== 'activo'
            || (int) ($estadosVigencia['es_actual'] ?? 0) !== 1;
        $puedeGestionar = $this->puedeGestionarLiga($idLigaTorneo) && !$esHistorico;

         /**
         * CALCULAR PROGRESO DEL TORNEO
         */
        $progreso = [
            'datos' => (
                !empty($torneo['nombre']) &&
                !empty($torneo['tipo'])
            ),

            'costos' => 0,

            'equipos' => $this->torneoModel->tieneEquipos($id),

            'bloques' => $this->torneoModel->tieneBloques($id),

            'fixture' => $this->torneoModel->tieneFixture($id),

            'activado' => (strtolower((string) $torneo['estado']) === 'activo')
        ];

        $equipos = $this->equipoModel->getByLiga($idLigaTorneo, (int) $torneo['temporada_id']);
        $equiposInscritos = $this->equipoModel->getByTorneo($id);
        $totalEquiposInscritos = $this->torneoModel->totalEquiposInscritos($id);
        //solos IDs de inscritos
        $inscritosIds = array_column($equiposInscritos, 'equipo_id');

        //ruta de la vista detalle.php
        $viewPath = ROOT_PATH."/admin/views/pages/torneos/detalle.php";

        //si no existe la vista cargamos la vista de error 404
        if(!file_exists($viewPath)){
            $viewPath = ROOT_PATH.'/admin/views/404.php';
        }

        //incluimos el layout
        //el layout imprime la variable $viewPath
        //que es la que contiene la vista
        include ROOT_PATH.'/admin/views/layout.php';

    }

    public function asignarEquipos(){
        header('Content-Type: application/json');

        $this->torneoModel = new Torneo($this->db);
        $torneoId = $_POST['torneo_id'] ?? null;
        $equipos = $_POST['equipos'] ?? [];

        if(!$torneoId){
            echo json_encode([
                'success' => false,
                'msj' => 'No existe el torneo'
            ]);
            return;
        }
        $torneo = $this->exigirTorneoEditable((int) $torneoId, true);
        if (!$torneo) return;
        $equipoIds = array_values(array_unique(array_filter(array_map('intval', (array) $equipos), fn($id) => $id > 0)));
        if ($equipoIds) {
            $holders = [];
            $params = [':liga_temporada_id' => (int) $torneo['liga_temporada_id']];
            foreach ($equipoIds as $i => $equipoId) {
                $holders[] = ":equipo{$i}";
                $params[":equipo{$i}"] = $equipoId;
            }
            $stmt = $this->db->prepare("
                SELECT COUNT(DISTINCT le.equipo_id)
                FROM tb_liga_equipos le
                WHERE le.liga_temporada_id = :liga_temporada_id
                  AND le.estado_participacion = 'activo'
                  AND le.equipo_id IN (" . implode(',', $holders) . ")
            ");
            $stmt->execute($params);
            if ((int) $stmt->fetchColumn() !== count($equipoIds)) {
                http_response_code(422);
                echo json_encode(['success' => false, 'msj' => 'Uno o más equipos no pertenecen a la liga o no tienen participación activa.']);
                return;
            }
        }
        // La sustitución completa se ejecuta como una sola operación.
        try {
            $this->db->beginTransaction();

            $bloqueoTorneo = $this->db->prepare("
                SELECT tor.estado, t.estado AS estado_temporada, t.es_actual, lt.estado AS estado_vinculacion, l.estado AS estado_liga
                FROM tb_torneos tor
                INNER JOIN tb_liga_temporadas lt ON lt.id = tor.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE tor.id = :id
                FOR UPDATE
            ");
            $bloqueoTorneo->execute([':id' => (int) $torneoId]);
            $estadoTorneo = $bloqueoTorneo->fetch(PDO::FETCH_ASSOC);
            if (!$estadoTorneo
                || in_array(strtolower((string) $estadoTorneo['estado']), ['finalizado', 'cancelado'], true)
                || $estadoTorneo['estado_temporada'] !== 'activa'
                || (int) ($estadoTorneo['es_actual'] ?? 0) !== 1
                || $estadoTorneo['estado_vinculacion'] !== 'activo'
                || $estadoTorneo['estado_liga'] !== 'activo') {
                $this->db->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'msj' => 'El torneo ya no admite modificaciones.']);
                return;
            }

            if ($equipoIds) {
                // Revalida y bloquea las participaciones dentro de la misma
                // transacción para que no se asignen equipos dados de baja concurrentemente.
                $participaciones = $this->db->prepare("
                    SELECT le.id
                    FROM tb_liga_equipos le
                    WHERE le.liga_temporada_id = :liga_temporada_id
                      AND le.estado_participacion = 'activo'
                      AND le.equipo_id IN (" . implode(',', $holders) . ")
                    FOR UPDATE
                ");
                $participaciones->execute($params);
                if (count($participaciones->fetchAll(PDO::FETCH_COLUMN)) !== count($equipoIds)) {
                    $this->db->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'msj' => 'Uno o más equipos dejaron de tener participación activa.']);
                    return;
                }
            }

            $this->torneoModel->sincronizarEquipos(
                (int) $torneoId,
                $equipoIds,
                (int) Auth::id()
            );
            $this->db->commit();
            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Error al asignar equipos al torneo: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'msj' => 'No fue posible guardar los participantes. No se aplicaron cambios.']);
        }
    }

    public function equiposInscritos($torneoId, $ligaId){
        $this->torneoModel = new Torneo($this->db);
        $this->equipoModel = new Equipo($this->db);
        //solos los IDs

    }

    public function guardarStep1()
    {
        header('Content-Type: application/json');
        if (!Auth::check() || !$this->puedeGestionarLiga((int) ($_POST['liga_id'] ?? 0))) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No tienes permisos sobre la liga seleccionada.']);
            return;
        }

        $ligaId = (int) ($_POST['liga_id'] ?? 0);
        $temporadaId = (int) ($_POST['temporada_id'] ?? 0);
        $ligaTemporadaId = $this->obtenerLigaTemporadaActiva($temporadaId, $ligaId);
        if (!$ligaTemporadaId) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'La liga no tiene autorización activa para la temporada seleccionada.']);
            return;
        }

        $nombre = trim((string) ($_POST['nombre_torneo'] ?? ''));
        $tipo = trim((string) ($_POST['tipo_torneo'] ?? ''));
        if ($nombre === '' || $tipo === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'El nombre y tipo de torneo son obligatorios.']);
            return;
        }

        $data = [
            'liga_temporada_id' => $ligaTemporadaId,
            'liga_competencia_id' => null,
            'nombre' => $nombre,
            'tipo' => $tipo,
            'estado' => 'planeada'
        ];

        // 👉 SI NO EXISTE WIZARD ACTIVO
        if (empty($_SESSION['wizard_torneo']['torneo_id'])) {

            $data['estado'] = 'planeada';

            $torneoId = $this->torneoModel->crear($data);
            if (!$torneoId) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'message' => 'La temporada o la autorización de la liga dejó de estar activa. No se creó el torneo.'
                ]);
                return;
            }

            $_SESSION['wizard_torneo'] = [
            'torneo_id' => $torneoId,
            'step'      => 1
            ];

            echo json_encode([
                'success' => true,
                'modo' => 'creado',
                'torneo_id' => $torneoId
            ]);
            return;
        }

        // 👉 SI YA EXISTE, SOLO SE ACTUALIZA
        $torneoId = (int) $_SESSION['wizard_torneo']['torneo_id'];
        $torneoActual = $this->exigirTorneoEditable($torneoId, true);
        if (!$torneoActual) return;
        if ((int) $torneoActual['liga_temporada_id'] !== $ligaTemporadaId) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'La liga y temporada de un torneo creado no se pueden cambiar desde el asistente.']);
            return;
        }
        $data['estado'] = 'PLANEADO';

        if (!$this->torneoModel->actualizar($torneoId, $data)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'La temporada o la autorización de la liga dejó de estar activa.']);
            return;
        }

        echo json_encode([
            'success' => true,
            'modo' => 'actualizado',
            'torneo_id' => $torneoId
        ]);
    }

    public function guardarStep2()
    {
        header('Content-Type: application/json');

        if (!isset($_SESSION['wizard_torneo']['torneo_id'])) {
            echo json_encode([
                'success' => false,
                'message' => 'No hay torneo en sesión'
            ]);
            return;
        }

        $torneoId = $_SESSION['wizard_torneo']['torneo_id'];
        if (!$this->exigirTorneoEditable((int) $torneoId, true)) return;

        $data = [
            'inscripcion'       => $_POST['inscripcion'] ?? 0,
            'fianza'            => $_POST['fianza'] ?? 0,
            'moneda'            => $_POST['moneda'] ?? 'MXN',
            'requiere_pagos'     => isset($_POST['requiere_pagos']) ? 1 : 0,
            'permite_invitados' => isset($_POST['permite_invitados']) ? 1 : 0,
        ];

        if (!$this->torneoModel->actualizarStep2($torneoId, $data)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'La temporada o la autorización de la liga dejó de estar activa.']);
            return;
        }

        echo json_encode([
            'success' => true,
            'torneo_id' => $torneoId
        ]);
    }

    public function guardarStep3()
    {
        header('Content-Type: application/json');
        if(!isset($_SESSION['wizard_torneo']['torneo_id'])){
            echo json_encode([
                'success' => false,
                'message' => 'No hay torneo en sesion'
            ]);
            return;
        }

        $torneoId = $_SESSION['wizard_torneo']['torneo_id'];
        if (!$this->exigirTorneoEditable((int) $torneoId, true)) return;
        $data = [
            'modalidad' => $_POST['modalidad'] ?? 'todos contra todos',
            'tiene_liguilla' => $_POST['tiene_liguilla'] ?? 0,
            'segunda_vuelta_puntos' =>$_POST['segunda_vuelta_puntos'] ?? 0,
            'permite_inconcluso' => $_POST['permite_inconcluso'] ?? 0,
        ];

        if (!$this->torneoModel->actualizarStep3($torneoId, $data)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'La temporada o la autorización de la liga dejó de estar activa.']);
            return;
        }
        echo json_encode([
            'success' => true,
            'torneo_id' => $torneoId
        ]);
    }

    public function guardarStep4()
    {
        header('Content-Type: application/json');

        // Validar wizard activo
        if (empty($_SESSION['wizard_torneo']['torneo_id'])) {
            echo json_encode([
                'success' => false,
                'message' => 'No hay torneo activo en el wizard'
            ]);
            return;
        }

        $torneoId = $_SESSION['wizard_torneo']['torneo_id'];
        if (!$this->exigirTorneoEditable((int) $torneoId, true)) return;

        $data = [
            'tipo_bloques'     => $_POST['tipo_bloques'] ?? 'uno',
            'comparte_bloques' => isset($_POST['comparte_bloques']) ? 1 : 0,
        ];

        if (!$this->torneoModel->actualizarStep4($torneoId, $data)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'La temporada o la autorización de la liga dejó de estar activa.']);
            return;
        }

        // Actualizar step actual del wizard
        $_SESSION['wizard_torneo']['step'] = 4;

        echo json_encode([
            'success'   => true,
            'torneo_id'=> $torneoId
        ]);
    }

    public function bloques()
    {
        $this->temporadaModel = new Temporada($this->db);
        $this->torneoModel = new Torneo($this->db);

        $torneoId = $_GET['id'] ?? null;

        if (!$torneoId) {
            header('Location: index.php?page=torneos');
            exit;
        }

        $torneo = $this->exigirTorneo((int) $torneoId);

        if (!$torneo) {
            header('Location: index.php?page=torneos');
            exit;
        }

        $bloquesDisponibles = $this->torneoModel->getBloquesDisponibles(
            $torneo['liga_id'],
            $torneo['temporada_id']
        );

        $bloquesTorneo = $this->torneoModel->getBloquesPorTorneo($torneoId);

        $viewPath = ROOT_PATH . "/admin/views/pages/torneos/bloques.php";

        if (!file_exists($viewPath)) {
            $viewPath = ROOT_PATH . '/admin/views/404.php';
        }

        include ROOT_PATH . '/admin/views/layout.php';
    }
    public function guardarBloque()
    {
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode([
                'success' => false,
                'msg' => 'Método no permitido'
            ]);
            return;
        }

        $torneoId = $_POST['torneo_id'] ?? null;
        $nombre = trim($_POST['nombre'] ?? '');
        $formato = $_POST['formato'] ?? 'round_robin';
        $vueltas = $_POST['vueltas_planeadas'] ?? 1;

        if (!$torneoId || $nombre === '') {
            echo json_encode([
                'success' => false,
                'msg' => 'Faltan datos obligatorios'
            ]);
            return;
        }

        $torneo = $this->exigirTorneoEditable((int) $torneoId, true);

        if (!$torneo) {
            echo json_encode([
                'success' => false,
                'msg' => 'Torneo no encontrado'
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $bloqueoTorneo = $this->db->prepare("
                SELECT tor.estado,
                       temp.estado AS estado_temporada,
                       temp.es_actual,
                       lt.estado AS estado_vinculacion,
                       l.estado AS estado_liga
                FROM tb_torneos tor
                INNER JOIN tb_liga_temporadas lt ON lt.id = tor.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                WHERE tor.id = :id
                FOR UPDATE
            ");
            $bloqueoTorneo->execute([':id' => (int) $torneoId]);
            $vigenciaTorneo = $bloqueoTorneo->fetch(PDO::FETCH_ASSOC);
            $estadoTorneo = strtolower((string) ($vigenciaTorneo['estado'] ?? ''));
            if ($estadoTorneo === ''
                || in_array($estadoTorneo, ['finalizado', 'cancelado'], true)
                || ($vigenciaTorneo['estado_temporada'] ?? '') !== 'activa'
                || (int) ($vigenciaTorneo['es_actual'] ?? 0) !== 1
                || ($vigenciaTorneo['estado_vinculacion'] ?? '') !== 'activo'
                || ($vigenciaTorneo['estado_liga'] ?? '') !== 'activo') {
                $this->db->rollBack();
                http_response_code(409);
                echo json_encode(['success' => false, 'msg' => 'El torneo ya no admite modificaciones.']);
                return;
            }

            $orden = $this->torneoModel->siguienteOrdenBloque($torneoId);

            $bloqueId = $this->torneoModel->crearBloqueCompetencia([
                ':nombre' => $nombre,
                ':temporada_id' => $torneo['temporada_id'],
                ':liga_id' => $torneo['liga_id'],
                ':tipo_bloque' => $_POST['tipo_bloque'] ?? 'oficial',
                ':formato' => $formato,
                ':vueltas_planeadas' => $vueltas,
                ':impacta_estadisticas' => isset($_POST['impacta_estadisticas']) ? 1 : 0,
                ':impacta_suspensiones' => isset($_POST['impacta_suspensiones']) ? 1 : 0,
                ':estado' => 'planeado'
            ]);

            $this->torneoModel->asociarBloqueATorneo([
                ':torneo_id' => $torneoId,
                ':bloque_id' => $bloqueId,
                ':orden' => $orden,
                ':impacta_puntos' => isset($_POST['impacta_puntos']) ? 1 : 0,
                ':impacta_suspensiones' => isset($_POST['impacta_suspensiones']) ? 1 : 0,
            ]);

            $this->db->commit();

            echo json_encode([
                'success' => true,
                'msg' => 'Bloque creado correctamente'
            ]);

        } catch (Exception $e) {
            $this->db->rollBack();

            echo json_encode([
                'success' => false,
                'msg' => 'Error al guardar el bloque',
                'error' => $e->getMessage()
            ]);
        }
    }


}


?>