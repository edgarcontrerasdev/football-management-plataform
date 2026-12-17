<?php

class Equipo{
    private $pdo;

    public function __construct($pdo){
        $this->pdo = $pdo;
    }

    public function all() {
        $sql = "SELECT e.id,e.nombre AS equipo,e.estado,e.created_at,e.escudo,l.id AS liga_id,l.nombre AS liga 
        FROM tb_equipos e LEFT JOIN tb_ligas l ON e.liga_id = l.id ORDER BY e.nombre ASC";
        $stmt = $this->pdo->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id)
    {
        $sql = "
            SELECT
                e.id,
                e.liga_id,
                e.nombre AS equipo,
                e.siglas,
                e.escudo,
                e.observaciones,
                e.created_at,
                e.updated_at
            FROM tb_equipos e
            WHERE e.id = :id
            LIMIT 1
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getByEstado($estado){
        $sql = "SELECT e.id,e.nombre AS equipo,e.estado,e.created_at,e.escudo,l.id AS liga_id,l.nombre AS liga  
        FROM tb_equipos e INNER JOIN tb_ligas l ON e.liga_id = l.id AND e.estado = :estado ORDER BY e.nombre ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':estado' => $estado]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getByLiga($ligaId, ?int $temporadaId = null){
        $sql = "SELECT DISTINCT e.id, e.nombre, e.siglas, e.escudo
                FROM tb_equipos e
                INNER JOIN tb_liga_equipos le ON le.equipo_id = e.id
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                WHERE lt.liga_id = :ligaId
                  AND lt.estado = 'activo'
                  AND le.estado_participacion = 'activo'";
        $params = [':ligaId' => (int) $ligaId];
        if ($temporadaId !== null) {
            $sql .= " AND lt.temporada_id = :temporadaId";
            $params[':temporadaId'] = $temporadaId;
        }
        $sql .= " ORDER BY e.nombre";
        $stm = $this->pdo->prepare($sql);
        $stm->execute($params);
        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

   public function contarPorLiga(int $ligaId, int $temporadaId): int
    {
        $sql = "
            SELECT COUNT(*) AS total
            FROM tb_liga_equipos le
            INNER JOIN tb_liga_temporadas lt
                ON lt.id = le.liga_temporada_id
            WHERE lt.liga_id = :ligaId
            AND lt.temporada_id = :temporadaId
            AND le.estado_participacion = 'activo'
        ";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':ligaId'      => $ligaId,
            ':temporadaId' => $temporadaId
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function getByTorneo($torneoId){
        $sql = "SELECT *
                FROM tb_torneo_equipos te
                WHERE te.torneo_id = :torneoId
                  AND te.estado_inscripcion <> 'retirado'";
        $stm = $this->pdo->prepare($sql);
        $stm->execute([':torneoId' => $torneoId]);
        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

    public function actualizarEscudo($equipo_id, $escudo){
        $sql = "UPDATE tb_equipos e SET e.escudo = :escudo WHERE e.id= :equipo_id";
        $stm = $this->pdo->prepare($sql);
        return $stm->execute([
            ':equipo_id' => $equipo_id,
            ':escudo' => $escudo
        ]);
    }

    public function guardarDireccion($equipo_id, $data)
    {
        $sql = "UPDATE tb_equipos SET
                calle = :calle,
                colonia = :colonia,
                codigo_postal = :codigo_postal,
                ciudad = :ciudad,
                estado_direccion = :estado_direccion,
                pais = :pais
                WHERE id = :equipo_id";

        $stmt = $this->pdo->prepare($sql);

        $stmt->execute([
            ':calle' => $data['calle'] ?? null,
            ':colonia' => $data['colonia'] ?? null,
            ':codigo_postal' => $data['codigo_postal'] ?? null,
            ':ciudad' => $data['ciudad'] ?? null,
            ':estado_direccion' => $data['estado_direccion'] ?? null,
            ':pais' => $data['pais'] ?? null,
            ':equipo_id' => $equipo_id
        ]);

        return $stmt->rowCount();
    }

    public function guardarGenerales($equipo_id, $data){
        $sql = "UPDATE tb_equipos SET 
            nombre    = :nombre,
            siglas    = :siglas,
            observaciones = :observaciones 
            WHERE id = :equipo_id";

        $stm = $this->pdo->prepare($sql);
        return $stm->execute([
            ':nombre'           => $data['nombreEquipo'] ?: null,
            ':siglas'           => $data['siglas'] ?: null,
            ':observaciones'    => $data['observaciones'] ?: null,
            ':equipo_id'        => $equipo_id      
        ]);
    }

    public function guardarContacto($equipo_id, $data){
        $sql = "UPDATE tb_equipos SET 
                contacto_email = :email,
                contacto_telefono = :telefono,
                redes_sociales = :redes 
                WHERE id = :equipo_id";
        $stm = $this->pdo->prepare($sql);
         return $stm->execute([
            ':email'        => $data['email'] ?? null,
            ':telefono'     => $data['telefono'] ?? null,
            ':redes'        => $data['redes'] ?? null,
            ':equipo_id'    => $equipo_id
        ]);
    }


    /**
     * Historial de clubes relacionados con el equipo.
     */
    public function obtenerClubes(int $equipoId): array
    {
        $sql = "
            SELECT
                c.id,
                c.nombre,
                ce.fecha_inicio,
                ce.fecha_fin,
                ce.estado,
                ce.observaciones
            FROM tb_club_equipos ce
            INNER JOIN tb_clubes c ON c.id = ce.club_id
            WHERE ce.equipo_id = :equipo_id
            ORDER BY ce.fecha_inicio DESC, ce.id DESC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':equipo_id' => $equipoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Participaciones del equipo por liga y temporada.
     */
    public function obtenerParticipacionesLigas(int $equipoId): array
    {
        $sql = "
            SELECT
                le.id AS liga_equipo_id,
                l.id AS liga_id,
                l.nombre AS liga,
                l.estado AS estado_liga,
                t.id AS temporada_id,
                t.temporada,
                t.estado AS estado_temporada,
                t.es_actual,
                lt.estado AS estado_liga_temporada,
                le.estado_participacion,
                le.estado_documentacion,
                le.numero_registro,
                le.fecha_solicitud,
                le.fecha_alta,
                le.fecha_baja,
                le.motivo_baja
            FROM tb_liga_equipos le
            INNER JOIN tb_liga_temporadas lt
                ON lt.id = le.liga_temporada_id
            INNER JOIN tb_ligas l
                ON l.id = lt.liga_id
            INNER JOIN tb_temporadas t
                ON t.id = lt.temporada_id
            WHERE le.equipo_id = :equipo_id
            ORDER BY t.fecha_inicio DESC, l.nombre ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':equipo_id' => $equipoId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Listado de entidades equipo. La participación en ligas y temporadas
    // se consulta desde sus relaciones, no desde tb_equipos.
    public function listar($filtros = [], $limit = 10, $offset = 0)
    {
        $sql = "
            SELECT
                e.id,
                e.nombre AS equipo,
                e.siglas,
                e.escudo,
                e.created_at AS fecha_alta,
                l.nombre AS liga
            FROM tb_equipos e
            LEFT JOIN tb_ligas l ON l.id = e.liga_id
            WHERE 1 = 1
        ";

        $params = [];

        if (!empty($filtros['buscar'])) {
            $sql .= " AND (e.nombre LIKE :buscar_nombre OR e.siglas LIKE :buscar_siglas)";
            $termino = '%' . trim($filtros['buscar']) . '%';
            $params[':buscar_nombre'] = $termino;
            $params[':buscar_siglas'] = $termino;
        }

        if (!empty($filtros['liga_id'])) {
            $sql .= " AND (
                e.liga_id = :liga_id_propietaria
                OR EXISTS (
                    SELECT 1
                    FROM tb_liga_equipos le
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    WHERE le.equipo_id = e.id
                      AND lt.liga_id = :liga_id_participacion
                )
                OR EXISTS (
                    SELECT 1
                    FROM tb_solicitudes_alta_equipos sa
                    INNER JOIN tb_liga_temporadas slt ON slt.id = sa.liga_temporada_id
                    WHERE sa.equipo_id = e.id
                      AND slt.liga_id = :liga_id_solicitud
                )
            )";
            $params[':liga_id_propietaria'] = (int) $filtros['liga_id'];
            $params[':liga_id_participacion'] = (int) $filtros['liga_id'];
            $params[':liga_id_solicitud'] = (int) $filtros['liga_id'];
        }

        if (array_key_exists('ids', $filtros)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $sql .= " AND 1 = 0";
            } else {
                $placeholders = [];
                foreach ($ids as $i => $id) {
                    $key = ':equipo_scope_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = $id;
                }
                $sql .= " AND e.id IN (" . implode(',', $placeholders) . ")";
            }
        }

        $sql .= " ORDER BY e.nombre ASC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }

        $stmt->bindValue(':limit', (int) $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar($filtros = [])
    {
        $sql = "SELECT COUNT(*) FROM tb_equipos e WHERE 1 = 1";
        $params = [];

        if (!empty($filtros['buscar'])) {
            $sql .= " AND (e.nombre LIKE :buscar_nombre OR e.siglas LIKE :buscar_siglas)";
            $termino = '%' . trim($filtros['buscar']) . '%';
            $params[':buscar_nombre'] = $termino;
            $params[':buscar_siglas'] = $termino;
        }

        if (!empty($filtros['liga_id'])) {
            $sql .= " AND (
                e.liga_id = :liga_id_propietaria
                OR EXISTS (
                    SELECT 1
                    FROM tb_liga_equipos le
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    WHERE le.equipo_id = e.id
                      AND lt.liga_id = :liga_id_participacion
                )
                OR EXISTS (
                    SELECT 1
                    FROM tb_solicitudes_alta_equipos sa
                    INNER JOIN tb_liga_temporadas slt ON slt.id = sa.liga_temporada_id
                    WHERE sa.equipo_id = e.id
                      AND slt.liga_id = :liga_id_solicitud
                )
            )";
            $params[':liga_id_propietaria'] = (int) $filtros['liga_id'];
            $params[':liga_id_participacion'] = (int) $filtros['liga_id'];
            $params[':liga_id_solicitud'] = (int) $filtros['liga_id'];
        }

        if (array_key_exists('ids', $filtros)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $sql .= " AND 1 = 0";
            } else {
                $placeholders = [];
                foreach ($ids as $i => $id) {
                    $key = ':equipo_scope_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = $id;
                }
                $sql .= " AND e.id IN (" . implode(',', $placeholders) . ")";
            }
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }
  
    // Crear nueva liga
    public function crear($data)
    {
        $sql = "INSERT INTO tb_equipos(
                    nombre, liga_id, estado, escudo
                ) VALUES(
                    :nombre, :ligaId, :estado, :escudo
                )";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nombre' => $data['nombre'],
            ':estado' => $data['estado'] ?? 'activa',
            ':escudo' => $data['escudo'] ?? 'default.png',
            ':ligaId' =>$data['liga']
        ]);

        return $this->pdo->lastInsertId(); 
    }




    /**
     * Actualiza los datos permanentes de una entidad equipo.
     */
    public function actualizarEntidad(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE tb_equipos
            SET nombre = :nombre,
                siglas = :siglas,
                escudo = :escudo,
                observaciones = :observaciones
            WHERE id = :id
            LIMIT 1
        ");

        return $stmt->execute([
            ':nombre' => trim((string) $data['nombre']),
            ':siglas' => ($data['siglas'] ?? '') !== '' ? trim((string) $data['siglas']) : null,
            ':escudo' => $data['escudo'] ?? null,
            ':observaciones' => ($data['observaciones'] ?? '') !== ''
                ? trim((string) $data['observaciones'])
                : null,
            ':id' => $id
        ]);
    }

    /**
     * Plantilla oficial vigente: solo afiliaciones activas de participaciones
     * vinculadas a una temporada y liga actualmente activas.
     */
    public function listarPlantillaOficial(int $equipoId, ?array $ligaIds = null): array
    {
        $sql = "
            SELECT af.id AS afiliacion_id, af.afiliado_id,
                   TRIM(CONCAT_WS(' ', a.nombres, a.apellido_paterno, a.apellido_materno)) AS nombre_completo,
                   rf.nombre AS rol_funcional, af.numero_afiliacion,
                   af.fecha_inicio, af.fecha_fin, af.estado_tramite,
                   l.nombre AS liga, t.temporada
            FROM tb_afiliaciones af
            INNER JOIN tb_afiliados a ON a.id = af.afiliado_id
            INNER JOIN tb_roles_funcionales rf ON rf.id = af.rol_id
            INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
            INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
            INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
            INNER JOIN tb_ligas l ON l.id = lt.liga_id
            WHERE le.equipo_id = :equipo_id
              AND le.estado_participacion = 'activo'
              AND lt.estado = 'activo'
              AND t.estado = 'activa'
              AND t.es_actual = 1
              AND l.estado = 'activo'
              AND af.estado_afiliacion = 'activa'
              AND (af.fecha_fin IS NULL OR af.fecha_fin >= CURDATE())
              AND a.estado = 'activo'
        ";
        $params = [':equipo_id' => $equipoId];

        if ($ligaIds !== null) {
            $ligaIds = array_values(array_unique(array_filter(array_map('intval', $ligaIds), static fn(int $id): bool => $id > 0)));
            if (!$ligaIds) {
                return [];
            }
            $marks = [];
            foreach ($ligaIds as $i => $ligaId) {
                $key = ':liga_roster_' . $i;
                $marks[] = $key;
                $params[$key] = $ligaId;
            }
            $sql .= " AND lt.liga_id IN (" . implode(',', $marks) . ")";
        }

        $sql .= " ORDER BY rf.nombre, a.apellido_paterno, a.apellido_materno, a.nombres";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /**
     * Registra la entidad base de un equipo.
     * La afiliación a clubes y la participación en ligas se gestionan
     * por separado y no forman parte de este registro.
     */
    public function crearEntidad(array $data): int
    {
        $ligaId = !empty($data['liga_id']) ? (int) $data['liga_id'] : null;

        $sql = "
            INSERT INTO tb_equipos (nombre, liga_id, siglas, escudo, observaciones)
            VALUES (:nombre, :liga_id, :siglas, :escudo, :observaciones)
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nombre' => trim($data['nombre']),
            ':liga_id' => $ligaId,
            ':siglas' => ($data['siglas'] ?? '') !== '' ? trim((string) $data['siglas']) : null,
            ':escudo' => $data['escudo'] ?? null,
            ':observaciones' => ($data['observaciones'] ?? '') !== ''
                ? trim((string) $data['observaciones'])
                : null
        ]);

        return (int) $this->pdo->lastInsertId();
    }


    /**
     * Equipos sin propietario cuya última solicitud fue rechazada.
     * Permite volver a solicitar el alta sin duplicar la identidad del equipo.
     */
    public function listarEquiposReintentables(?array $organismoIds = null): array
    {
        $sql = "
            SELECT e.id, e.nombre, e.siglas,
                   MAX(s.fecha_respuesta) AS fecha_ultimo_rechazo
            FROM tb_equipos e
            INNER JOIN tb_solicitudes_alta_equipos s ON s.equipo_id = e.id
            WHERE e.liga_id IS NULL
              AND s.estado = 'rechazada'
              AND NOT EXISTS (
                  SELECT 1
                  FROM tb_liga_equipos historial
                  WHERE historial.equipo_id = e.id
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM tb_solicitudes_alta_equipos pendiente
                  WHERE pendiente.equipo_id = e.id
                    AND pendiente.estado = 'pendiente'
              )
        ";
        $params = [];
        if ($organismoIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $organismoIds), static fn(int $id): bool => $id > 0)));
            if (!$ids) return [];
            $marks = [];
            foreach ($ids as $i => $id) {
                $key = ':org_' . $i;
                $marks[] = $key;
                $params[$key] = $id;
            }
            $sql .= " AND s.organismo_id IN (" . implode(',', $marks) . ")";
        }
        $sql .= "
            GROUP BY e.id, e.nombre, e.siglas
            ORDER BY MAX(s.fecha_respuesta) DESC, e.nombre
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registra una solicitud de alta iniciada por ADMIN u ORGANISMO.
     * El equipo queda sin liga propietaria hasta la aprobación de la liga.
     */
    public function crearSolicitudAlta(
        int $equipoId,
        int $ligaTemporadaId,
        ?int $organismoId,
        int $usuarioId,
        bool $reintento = false,
        bool $esAdmin = false
    ): int {
        $propia = !$this->pdo->inTransaction();
        if ($propia) {
            $this->pdo->beginTransaction();
        }

        try {
            $temporadaStmt = $this->pdo->prepare("
                SELECT lt.liga_id, lt.temporada_id, t.temporada
                FROM tb_liga_temporadas lt
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE lt.id = :liga_temporada_id
                  AND lt.estado = 'activo'
                  AND l.estado = 'activo'
                  AND t.estado = 'activa'
                  AND t.es_actual = 1
                FOR UPDATE
            ");
            $temporadaStmt->execute([':liga_temporada_id' => $ligaTemporadaId]);
            $temporada = $temporadaStmt->fetch(PDO::FETCH_ASSOC);
            if (!$temporada) {
                throw new RuntimeException('La liga no tiene una temporada actual activa para recibir equipos.');
            }

            $ligaId = (int) $temporada['liga_id'];
            if ($organismoId !== null) {
                $vinculo = $this->pdo->prepare("
                    SELECT id FROM tb_liga_organismos
                    WHERE liga_id = :liga_id
                      AND organismo_id = :organismo_id
                      AND estado = 'activo' AND es_gestor = 1
                    LIMIT 1 FOR UPDATE
                ");
                $vinculo->execute([':liga_id' => $ligaId, ':organismo_id' => $organismoId]);
                if (!$vinculo->fetchColumn()) {
                    throw new RuntimeException('No tienes autorización para solicitar equipos en esta liga.');
                }
            }

            $equipoStmt = $this->pdo->prepare("
                SELECT liga_id FROM tb_equipos WHERE id = :id FOR UPDATE
            ");
            $equipoStmt->execute([':id' => $equipoId]);
            $propietario = $equipoStmt->fetchColumn();
            if ($propietario === false || $propietario !== null) {
                throw new RuntimeException('El equipo no existe o ya tiene una liga propietaria.');
            }

            // No asignar por una solicitud nueva un equipo sin propietario que
            // ya tenga participaciones históricas ambiguas en otras ligas.
            $historialParticipaciones = $this->pdo->prepare("
                SELECT id
                FROM tb_liga_equipos
                WHERE equipo_id = :equipo_id
                LIMIT 1
                FOR UPDATE
            ");
            $historialParticipaciones->execute([':equipo_id' => $equipoId]);
            if ($historialParticipaciones->fetchColumn()) {
                throw new RuntimeException('El equipo conserva participaciones históricas sin liga propietaria. Debe revisarse su titularidad antes de solicitar un nuevo alta.');
            }

            if ($reintento) {
                $sqlAnterior = "
                    SELECT id
                    FROM tb_solicitudes_alta_equipos
                    WHERE equipo_id = :equipo_id
                      AND estado = 'rechazada'
                ";
                $paramsAnterior = [':equipo_id' => $equipoId];
                if (!$esAdmin) {
                    $sqlAnterior .= " AND organismo_id = :organismo_id";
                    $paramsAnterior[':organismo_id'] = (int) ($organismoId ?? 0);
                }
                $sqlAnterior .= " ORDER BY id DESC LIMIT 1 FOR UPDATE";
                $anterior = $this->pdo->prepare($sqlAnterior);
                $anterior->execute($paramsAnterior);
                if (!$anterior->fetchColumn()) {
                    throw new RuntimeException('No puedes reutilizar este equipo. Solo se permite reintentar una solicitud rechazada dentro de tu ámbito.');
                }
            }

            $insert = $this->pdo->prepare("
                INSERT INTO tb_solicitudes_alta_equipos
                    (equipo_id, liga_temporada_id, organismo_id, usuario_solicitante_id, estado)
                VALUES (:equipo_id, :liga_temporada_id, :organismo_id, :usuario_id, 'pendiente')
            ");
            $insert->execute([
                ':equipo_id' => $equipoId,
                ':liga_temporada_id' => $ligaTemporadaId,
                ':organismo_id' => $organismoId,
                ':usuario_id' => $usuarioId
            ]);
            $solicitudId = (int) $this->pdo->lastInsertId();

            $nombreStmt = $this->pdo->prepare("SELECT nombre FROM tb_equipos WHERE id = :id");
            $nombreStmt->execute([':id' => $equipoId]);
            $nombreEquipo = (string) $nombreStmt->fetchColumn();

            $comunicacion = $this->pdo->prepare("
                INSERT INTO tb_comunicaciones
                    (organismo_id, tipo, origen_modulo, origen_entidad, origen_entidad_id,
                     asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
                VALUES
                    (:organismo_id, 'solicitud_alta_equipo', 'equipos', 'solicitud_alta_equipo',
                     :solicitud_id, :asunto, :mensaje, 'normal', 1, 'pendiente', :usuario_id)
            ");
            $comunicacion->execute([
                ':organismo_id' => $organismoId,
                ':solicitud_id' => $solicitudId,
                ':asunto' => 'Solicitud de alta de equipo',
                ':mensaje' => 'Se solicita a la liga revisar y resolver el alta del equipo ' . $nombreEquipo . '.',
                ':usuario_id' => $usuarioId
            ]);
            $comunicacionId = (int) $this->pdo->lastInsertId();

            $destinatarios = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_destinatarios
                    (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
                SELECT DISTINCT :comunicacion_id, 'usuario', ua.usuario_id, NOW(), 'pendiente'
                FROM tb_usuario_alcances ua
                INNER JOIN tb_usuarios u ON u.id = ua.usuario_id AND u.estado = 'activo'
                INNER JOIN tb_roles r ON r.id = u.rol_id AND r.clave = 'LIGA' AND r.estado = 'activo'
                WHERE ua.tipo_entidad = 'liga'
                  AND ua.entidad_id = :liga_id
                  AND ua.estado = 'activo'
                  AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                  AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
            ");
            $destinatarios->execute([
                ':comunicacion_id' => $comunicacionId,
                ':liga_id' => $ligaId
            ]);

            if ($destinatarios->rowCount() === 0) {
                $entidadDestino = $this->pdo->prepare("
                    INSERT INTO tb_comunicacion_destinatarios
                        (comunicacion_id, tipo_destinatario, entidad_id, fecha_envio, estado)
                    VALUES (:comunicacion_id, 'entidad', :liga_id, NOW(), 'pendiente')
                ");
                $entidadDestino->execute([
                    ':comunicacion_id' => $comunicacionId,
                    ':liga_id' => $ligaId
                ]);
            }

            if ($propia) {
                $this->pdo->commit();
            }
            return $solicitudId;
        } catch (Throwable $e) {
            if ($propia && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function listarSolicitudesAltaParaLiga(int $ligaId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT s.id, s.estado, s.created_at, s.fecha_respuesta,
                   s.motivo_respuesta, s.organismo_id,
                   e.id AS equipo_id, e.nombre AS equipo, e.siglas, e.escudo,
                   e.liga_id AS equipo_liga_id,
                   CASE WHEN EXISTS (
                       SELECT 1 FROM tb_liga_equipos historial
                       WHERE historial.equipo_id = e.id
                   ) THEN 1 ELSE 0 END AS tiene_historial_participaciones,
                   lt.temporada_id, lt.estado AS liga_temporada_estado,
                   l.estado AS liga_estado, t.temporada,
                   t.estado AS temporada_estado, t.es_actual,
                   o.nombre AS organismo,
                   u.usuario AS usuario_solicitante,
                   ur.usuario AS usuario_respuesta
            FROM tb_solicitudes_alta_equipos s
            INNER JOIN tb_equipos e ON e.id = s.equipo_id
            INNER JOIN tb_liga_temporadas lt ON lt.id = s.liga_temporada_id
            INNER JOIN tb_ligas l ON l.id = lt.liga_id
            INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
            LEFT JOIN tb_organismos o ON o.id = s.organismo_id
            INNER JOIN tb_usuarios u ON u.id = s.usuario_solicitante_id
            LEFT JOIN tb_usuarios ur ON ur.id = s.usuario_respuesta_id
            WHERE lt.liga_id = :liga_id
            ORDER BY CASE s.estado WHEN 'pendiente' THEN 0 ELSE 1 END,
                     s.created_at DESC, s.id DESC
        ");
        $stmt->execute([':liga_id' => $ligaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function resolverSolicitudAlta(
        int $solicitudId,
        int $ligaId,
        int $usuarioId,
        string $decision,
        ?string $motivo = null
    ): void {
        if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
            throw new InvalidArgumentException('La decisión seleccionada no es válida.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                SELECT s.*, e.nombre AS equipo_nombre, e.liga_id AS equipo_liga_id,
                       lt.liga_id, lt.temporada_id, lt.estado AS liga_temporada_estado,
                       l.estado AS liga_estado,
                       t.temporada, t.estado AS temporada_estado, t.es_actual,
                       o.nombre AS organismo
                FROM tb_solicitudes_alta_equipos s
                INNER JOIN tb_equipos e ON e.id = s.equipo_id
                INNER JOIN tb_liga_temporadas lt ON lt.id = s.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                LEFT JOIN tb_organismos o ON o.id = s.organismo_id
                WHERE s.id = :id
                FOR UPDATE
            ");
            $stmt->execute([':id' => $solicitudId]);
            $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$solicitud || (int) $solicitud['liga_id'] !== $ligaId) {
                throw new RuntimeException('La solicitud no existe o no corresponde a esta liga.');
            }
            if ($solicitud['estado'] !== 'pendiente') {
                throw new RuntimeException('Esta solicitud ya fue atendida.');
            }

            if ($decision === 'aprobar') {
                if (
                    $solicitud['liga_temporada_estado'] !== 'activo'
                    || $solicitud['liga_estado'] !== 'activo'
                    || $solicitud['temporada_estado'] !== 'activa'
                    || (int) $solicitud['es_actual'] !== 1
                ) {
                    throw new RuntimeException('La temporada dejó de estar activa. No es posible aprobar esta solicitud.');
                }
                if ($solicitud['equipo_liga_id'] !== null) {
                    throw new RuntimeException('El equipo ya tiene una liga propietaria asignada.');
                }

                $historialParticipaciones = $this->pdo->prepare("
                    SELECT id
                    FROM tb_liga_equipos
                    WHERE equipo_id = :equipo_id
                    LIMIT 1
                    FOR UPDATE
                ");
                $historialParticipaciones->execute([':equipo_id' => (int) $solicitud['equipo_id']]);
                if ($historialParticipaciones->fetchColumn()) {
                    throw new RuntimeException('El equipo conserva participaciones históricas sin liga propietaria. Debe revisarse su titularidad antes de aprobar.');
                }

                $propietario = $this->pdo->prepare("
                    UPDATE tb_equipos
                    SET liga_id = :liga_id
                    WHERE id = :equipo_id AND liga_id IS NULL
                ");
                $propietario->execute([
                    ':liga_id' => $ligaId,
                    ':equipo_id' => (int) $solicitud['equipo_id']
                ]);
                if ($propietario->rowCount() !== 1) {
                    throw new RuntimeException('No fue posible asignar la liga propietaria al equipo.');
                }

                $participacion = $this->pdo->prepare("
                    INSERT INTO tb_liga_equipos
                        (liga_temporada_id, equipo_id, estado_participacion,
                         estado_documentacion, fecha_solicitud, fecha_alta,
                         usuario_solicitante_id, usuario_respuesta_id, fecha_respuesta)
                    VALUES
                        (:liga_temporada_id, :equipo_id, 'activo', 'pendiente',
                         :fecha_solicitud, NOW(), :usuario_solicitante_id, :usuario_respuesta_id, NOW())
                ");
                $participacion->execute([
                    ':liga_temporada_id' => (int) $solicitud['liga_temporada_id'],
                    ':equipo_id' => (int) $solicitud['equipo_id'],
                    ':fecha_solicitud' => $solicitud['created_at'],
                    ':usuario_solicitante_id' => (int) $solicitud['usuario_solicitante_id'],
                    ':usuario_respuesta_id' => $usuarioId
                ]);
            }

            $nuevoEstado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
            $update = $this->pdo->prepare("
                UPDATE tb_solicitudes_alta_equipos
                SET estado = :estado, usuario_respuesta_id = :usuario_id,
                    fecha_respuesta = NOW(), motivo_respuesta = :motivo
                WHERE id = :id AND estado = 'pendiente'
            ");
            $update->execute([
                ':estado' => $nuevoEstado,
                ':usuario_id' => $usuarioId,
                ':motivo' => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
                ':id' => $solicitudId
            ]);

            $historial = $this->pdo->prepare("
                INSERT INTO tb_liga_historial
                    (liga_id, usuario_id, accion, campo, valor_anterior, valor_nuevo, descripcion)
                VALUES (:liga_id, :usuario_id, :accion, 'solicitud_alta_equipo',
                        'Pendiente', :nuevo, :descripcion)
            ");
            $historial->execute([
                ':liga_id' => $ligaId,
                ':usuario_id' => $usuarioId,
                ':accion' => $decision === 'aprobar' ? 'alta_equipo_aprobada' : 'alta_equipo_rechazada',
                ':nuevo' => $solicitud['equipo_nombre'] . ' (' . $nuevoEstado . ')',
                ':descripcion' => $decision === 'aprobar'
                    ? 'La liga aprobó el alta del equipo solicitado por ' . ($solicitud['organismo'] ?: 'el administrador de plataforma') . '.'
                    : 'La liga rechazó el alta del equipo solicitado por ' . ($solicitud['organismo'] ?: 'el administrador de plataforma') . '.'
            ]);

            $comunicacionUpdate = $this->pdo->prepare("
                UPDATE tb_comunicacion_destinatarios cd
                INNER JOIN tb_comunicaciones c ON c.id = cd.comunicacion_id
                SET cd.estado = 'atendida',
                    cd.fecha_atencion = NOW(),
                    cd.observaciones = :observaciones,
                    c.estado = 'atendida'
                WHERE c.origen_modulo = 'equipos'
                  AND c.origen_entidad = 'solicitud_alta_equipo'
                  AND c.origen_entidad_id = :solicitud_id
            ");
            $comunicacionUpdate->execute([
                ':observaciones' => $decision === 'aprobar'
                    ? 'La liga aprobó la solicitud de alta.'
                    : ('La liga rechazó la solicitud de alta.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':solicitud_id' => $solicitudId
            ]);

            $respuesta = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_respuestas
                    (comunicacion_id, usuario_id, tipo_respuesta, mensaje, estado)
                SELECT c.id, :usuario_id, :tipo_respuesta, :mensaje, 'registrada'
                FROM tb_comunicaciones c
                WHERE c.origen_modulo = 'equipos'
                  AND c.origen_entidad = 'solicitud_alta_equipo'
                  AND c.origen_entidad_id = :solicitud_id
                LIMIT 1
            ");
            $respuesta->execute([
                ':usuario_id' => $usuarioId,
                ':tipo_respuesta' => $decision === 'aprobar' ? 'aprobacion_alta_equipo' : 'rechazo_alta_equipo',
                ':mensaje' => $decision === 'aprobar'
                    ? 'La liga aprobó el alta del equipo.'
                    : ('La liga rechazó el alta del equipo.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':solicitud_id' => $solicitudId
            ]);

            // Notifica también al usuario que inició la solicitud con el resultado.
            $avisoSolicitante = $this->pdo->prepare("
                INSERT INTO tb_comunicaciones
                    (organismo_id, tipo, origen_modulo, origen_entidad, origen_entidad_id,
                     asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
                VALUES
                    (:organismo_id, 'respuesta_alta_equipo', 'equipos',
                     'solicitud_alta_equipo_respuesta', :solicitud_id,
                     'Resultado de solicitud de alta de equipo', :mensaje,
                     'normal', 0, 'pendiente', :usuario_emisor_id)
            ");
            $mensajeSolicitante = $decision === 'aprobar'
                ? 'La liga aprobó el alta de ' . $solicitud['equipo_nombre'] . '. El equipo ya pertenece a la liga y quedó activo en la temporada ' . $solicitud['temporada'] . '.'
                : 'La liga rechazó el alta de ' . $solicitud['equipo_nombre'] . '.' . ($motivo ? ' Motivo: ' . trim($motivo) : '');
            $avisoSolicitante->execute([
                ':organismo_id' => $solicitud['organismo_id'] !== null ? (int) $solicitud['organismo_id'] : null,
                ':solicitud_id' => $solicitudId,
                ':mensaje' => $mensajeSolicitante,
                ':usuario_emisor_id' => $usuarioId
            ]);
            $avisoId = (int) $this->pdo->lastInsertId();

            $destinatarioSolicitante = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_destinatarios
                    (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
                VALUES (:comunicacion_id, 'usuario', :usuario_id, NOW(), 'pendiente')
            ");
            $destinatarioSolicitante->execute([
                ':comunicacion_id' => $avisoId,
                ':usuario_id' => (int) $solicitud['usuario_solicitante_id']
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * El equipo titular aprueba o rechaza su solicitud de participación.
     * La fila se conserva siempre para mantener el historial por temporada.
     */
    public function resolverSolicitudParticipacion(
        int $ligaEquipoId,
        int $equipoId,
        string $decision,
        int $usuarioId
    ): bool {
        if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
            throw new InvalidArgumentException('La decisión indicada no es válida.');
        }
        if ($ligaEquipoId <= 0 || $equipoId <= 0 || $usuarioId <= 0) {
            throw new InvalidArgumentException('Faltan datos para resolver la solicitud.');
        }

        $this->pdo->beginTransaction();
        try {
            $consulta = $this->pdo->prepare("
                SELECT le.estado_participacion, lt.liga_id, lt.temporada_id,
                       lt.estado AS estado_vinculo, l.estado AS estado_liga,
                       t.estado AS estado_temporada, t.es_actual,
                       e.nombre AS equipo, l.nombre AS liga, t.temporada
                FROM tb_liga_equipos le
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_equipos e ON e.id = le.equipo_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE le.id = :liga_equipo_id
                  AND le.equipo_id = :equipo_id
                  AND le.estado_participacion = 'pendiente'
                FOR UPDATE
            ");
            $consulta->execute([
                ':liga_equipo_id' => $ligaEquipoId,
                ':equipo_id' => $equipoId
            ]);
            $registro = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$registro) {
                $this->pdo->rollBack();
                return false;
            }
            if ($decision === 'aprobar') {
                $gestor = $this->pdo->prepare("
                    SELECT id
                    FROM tb_liga_organismos
                    WHERE liga_id = :liga_id
                      AND estado = 'activo'
                      AND es_gestor = 1
                    LIMIT 1
                    FOR UPDATE
                ");
                $gestor->execute([':liga_id' => (int) $registro['liga_id']]);
                if (!$gestor->fetchColumn()) {
                    $this->pdo->rollBack();
                    return false;
                }
            }

            if (
                $decision === 'aprobar'
                && (
                    $registro['estado_vinculo'] !== 'activo'
                    || $registro['estado_liga'] !== 'activo'
                    || $registro['estado_temporada'] !== 'activa'
                    || (int) $registro['es_actual'] !== 1
                )
            ) {
                $this->pdo->rollBack();
                return false;
            }

            $estado = $decision === 'aprobar' ? 'activo' : 'rechazado';
            $actualizar = $this->pdo->prepare("
                UPDATE tb_liga_equipos
                SET estado_participacion = :estado,
                    fecha_alta = CASE WHEN :estado_fecha = 'activo' THEN NOW() ELSE fecha_alta END,
                    fecha_respuesta = NOW(),
                    usuario_respuesta_id = :usuario_id
                WHERE id = :id
                  AND equipo_id = :equipo_id
                  AND estado_participacion = 'pendiente'
            ");
            $actualizar->execute([
                ':estado' => $estado,
                ':estado_fecha' => $estado,
                ':usuario_id' => $usuarioId,
                ':id' => $ligaEquipoId,
                ':equipo_id' => $equipoId
            ]);

            if ($actualizar->rowCount() !== 1) {
                $this->pdo->rollBack();
                return false;
            }

            $historial = $this->pdo->prepare("
                INSERT INTO tb_liga_historial
                    (liga_id, usuario_id, accion, campo, valor_anterior, valor_nuevo, descripcion)
                VALUES (:liga_id, :usuario_id, :accion, 'consentimiento_equipo', 'pendiente', :nuevo, :descripcion)
            ");
            $historial->execute([
                ':liga_id' => (int) $registro['liga_id'],
                ':usuario_id' => $usuarioId,
                ':accion' => $decision === 'aprobar' ? 'equipo_aprueba_participacion' : 'equipo_rechaza_participacion',
                ':nuevo' => $estado . ' · ' . $registro['equipo'] . ' / ' . $registro['temporada'],
                ':descripcion' => $decision === 'aprobar'
                    ? 'El equipo titular otorgó su consentimiento para participar en la liga durante esta temporada.'
                    : 'El equipo titular rechazó la solicitud de participación en esta temporada.'
            ]);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

}

?>