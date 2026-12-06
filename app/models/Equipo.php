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
                t.id AS temporada_id,
                t.temporada,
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
            $sql .= " AND e.liga_id = :liga_id";
            $params[':liga_id'] = (int) $filtros['liga_id'];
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
            $sql .= " AND e.liga_id = :liga_id";
            $params[':liga_id'] = (int) $filtros['liga_id'];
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
     * Registra la entidad base de un equipo.
     * La afiliación a clubes y la participación en ligas se gestionan
     * por separado y no forman parte de este registro.
     */
    public function crearEntidad(array $data): int
    {
        $ligaId = (int) ($data['liga_id'] ?? 0);
        if ($ligaId <= 0) {
            throw new InvalidArgumentException('Cada equipo debe tener una liga propietaria.');
        }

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
                       e.nombre AS equipo, l.nombre AS liga, t.temporada
                FROM tb_liga_equipos le
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_equipos e ON e.id = le.equipo_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE le.id = :liga_equipo_id
                  AND le.equipo_id = :equipo_id
                  AND le.estado_participacion = 'pendiente'
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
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