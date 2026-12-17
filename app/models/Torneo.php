<?php

class Torneo{
    
    private $pdo;

    public function __construct($pdo){
        $this->pdo = $pdo;
    }

    /**
     * Serializa las escrituras con la finalización o revocación de la temporada.
     * La fila del torneo, su vínculo de liga y la temporada quedan bloqueados
     * hasta que termina la actualización.
     */
    private function ejecutarActualizacionEditable(int $id, string $sql, array $params): bool
    {
        $iniciarTransaccion = !$this->pdo->inTransaction();
        if ($iniciarTransaccion) {
            $this->pdo->beginTransaction();
        }

        try {
            $bloqueo = $this->pdo->prepare("
                SELECT tor.estado, lt.estado AS estado_vinculacion,
                       temp.estado AS estado_temporada, temp.es_actual,
                       l.estado AS estado_liga
                FROM tb_torneos tor
                INNER JOIN tb_liga_temporadas lt ON lt.id = tor.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                WHERE tor.id = :id
                FOR UPDATE
            ");
            $bloqueo->execute([':id' => $id]);
            $vigencia = $bloqueo->fetch(PDO::FETCH_ASSOC);

            if (
                !$vigencia
                || in_array(strtolower((string) $vigencia['estado']), ['finalizado', 'cancelado'], true)
                || ($vigencia['estado_vinculacion'] ?? '') !== 'activo'
                || ($vigencia['estado_liga'] ?? '') !== 'activo'
                || ($vigencia['estado_temporada'] ?? '') !== 'activa'
                || (int) ($vigencia['es_actual'] ?? 0) !== 1
            ) {
                if ($iniciarTransaccion) $this->pdo->rollBack();
                return false;
            }

            $parametros = [];
            foreach ($params as $nombre => $valor) {
                $parametros[':' . ltrim((string) $nombre, ':')] = $valor;
            }
            $parametros[':id'] = $id;

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($parametros);

            if ($iniciarTransaccion) $this->pdo->commit();
            // Cero filas modificadas también es válido si los datos enviados
            // ya eran idénticos: la vigencia quedó comprobada bajo bloqueo.
            return true;
        } catch (Throwable $e) {
            if ($iniciarTransaccion && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getAll(?array $ligaIds = null){
        $sql = "SELECT t.id, t.nombre, t.fecha_inicio, t.fecha_fin, t.estado, t.tipo,
                       l.id AS liga_id, l.nombre AS liga,
                       lt.temporada_id, temp.temporada,
                       t.liga_temporada_id, t.liga_competencia_id
                FROM tb_torneos t
                INNER JOIN tb_liga_temporadas lt ON lt.id = t.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id";
        $params = [];
        if ($ligaIds !== null) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ligaIds), fn($id) => $id > 0)));
            if (!$ids) {
                $sql .= " WHERE 1 = 0";
            } else {
                $holders = [];
                foreach ($ids as $i => $id) {
                    $key = ':liga_' . $i;
                    $holders[] = $key;
                    $params[$key] = $id;
                }
                $sql .= " WHERE l.id IN (" . implode(',', $holders) . ")";
            }
        }
        $sql .= " ORDER BY t.id DESC";
        $stm = $this->pdo->prepare($sql);
        $stm->execute($params);
        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getById($id){
        $sql = "SELECT t.*, l.id AS liga_id, l.nombre AS liga,
                       lt.temporada_id, temp.temporada
                FROM tb_torneos t
                INNER JOIN tb_liga_temporadas lt ON lt.id = t.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                WHERE t.id = :id";
        $stm = $this->pdo->prepare($sql);
        $stm->execute([':id' => $id]);
        return $stm->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Retira participantes sin eliminar su rastro histórico.
     * Los partidos y reportes históricos pueden seguir referenciando estas filas.
     */
    public function sincronizarEquipos(
        int $torneoId,
        array $equipoIds,
        int $usuarioId,
        string $motivoRetiro = 'Retiro por actualización de participantes'
    ): void {
        $propia = !$this->pdo->inTransaction();
        if ($propia) {
            $this->pdo->beginTransaction();
        }

        try {
            $idsSeleccionados = array_values(array_unique(array_filter(
                array_map('intval', $equipoIds),
                static fn (int $id): bool => $id > 0
            )));
            $seleccionados = array_fill_keys($idsSeleccionados, true);

            $consulta = $this->pdo->prepare("
                SELECT id, equipo_id, estado_inscripcion
                FROM tb_torneo_equipos
                WHERE torneo_id = :torneo_id
                FOR UPDATE
            ");
            $consulta->execute([':torneo_id' => $torneoId]);
            $existentes = $consulta->fetchAll(PDO::FETCH_ASSOC);
            $porEquipo = [];
            foreach ($existentes as $fila) {
                $porEquipo[(int) $fila['equipo_id']] = $fila;
            }

            $historial = $this->pdo->prepare("
                INSERT INTO tb_torneo_equipo_historial
                    (torneo_id, equipo_id, usuario_id, accion,
                     estado_anterior, estado_nuevo, motivo)
                VALUES
                    (:torneo_id, :equipo_id, :usuario_id, :accion,
                     :estado_anterior, :estado_nuevo, :motivo)
            ");

            $retirar = $this->pdo->prepare("
                UPDATE tb_torneo_equipos
                SET estado_inscripcion = 'retirado',
                    fecha_retiro = NOW(),
                    motivo_retiro = :motivo,
                    updated_at = NOW()
                WHERE id = :id AND estado_inscripcion <> 'retirado'
            ");

            $reincorporar = $this->pdo->prepare("
                UPDATE tb_torneo_equipos
                SET estado_inscripcion = 'activo',
                    fecha_inscripcion = NOW(),
                    fecha_autorizacion = NOW(),
                    fecha_retiro = NULL,
                    motivo_retiro = NULL,
                    updated_at = NOW()
                WHERE id = :id AND estado_inscripcion <> 'activo'
            ");

            $insertar = $this->pdo->prepare("
                INSERT INTO tb_torneo_equipos
                    (torneo_id, equipo_id, tipo_inscripcion, estado_inscripcion,
                     fecha_inscripcion, fecha_autorizacion)
                VALUES
                    (:torneo_id, :equipo_id, 'normal', 'activo', NOW(), NOW())
            ");

            foreach ($porEquipo as $equipoId => $fila) {
                $estadoAnterior = (string) $fila['estado_inscripcion'];
                $estaSeleccionado = isset($seleccionados[$equipoId]);

                if (!$estaSeleccionado && $estadoAnterior !== 'retirado') {
                    $retirar->execute([
                        ':motivo' => trim($motivoRetiro),
                        ':id' => (int) $fila['id']
                    ]);
                    if ($retirar->rowCount() === 1) {
                        $historial->execute([
                            ':torneo_id' => $torneoId,
                            ':equipo_id' => $equipoId,
                            ':usuario_id' => $usuarioId,
                            ':accion' => 'retiro',
                            ':estado_anterior' => $estadoAnterior,
                            ':estado_nuevo' => 'retirado',
                            ':motivo' => trim($motivoRetiro)
                        ]);
                    }
                    continue;
                }

                if ($estaSeleccionado && $estadoAnterior !== 'activo') {
                    $reincorporar->execute([':id' => (int) $fila['id']]);
                    if ($reincorporar->rowCount() === 1) {
                        $historial->execute([
                            ':torneo_id' => $torneoId,
                            ':equipo_id' => $equipoId,
                            ':usuario_id' => $usuarioId,
                            ':accion' => $estadoAnterior === 'retirado' ? 'reincorporacion' : 'activacion',
                            ':estado_anterior' => $estadoAnterior,
                            ':estado_nuevo' => 'activo',
                            ':motivo' => null
                        ]);
                    }
                }
            }

            foreach ($idsSeleccionados as $equipoId) {
                if (isset($porEquipo[$equipoId])) {
                    continue;
                }
                $insertar->execute([
                    ':torneo_id' => $torneoId,
                    ':equipo_id' => $equipoId
                ]);
                $historial->execute([
                    ':torneo_id' => $torneoId,
                    ':equipo_id' => $equipoId,
                    ':usuario_id' => $usuarioId,
                    ':accion' => 'inscripcion',
                    ':estado_anterior' => null,
                    ':estado_nuevo' => 'activo',
                    ':motivo' => null
                ]);
            }

            if ($propia) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($propia && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function limpiarEquipos($torneoId){
        $sql = "UPDATE tb_torneo_equipos
                SET estado_inscripcion = 'retirado',
                    fecha_retiro = COALESCE(fecha_retiro, NOW()),
                    motivo_retiro = COALESCE(motivo_retiro, 'Retiro por actualización de participantes'),
                    updated_at = NOW()
                WHERE torneo_id = :torneoId
                  AND estado_inscripcion <> 'retirado'";
        $stm = $this->pdo->prepare($sql);
        $stm->execute([':torneoId' => $torneoId]);
    }

    public function asignarEquipo($torneoId, $equipoId){
        $sql = "INSERT INTO tb_torneo_equipos
                    (torneo_id, equipo_id, tipo_inscripcion, estado_inscripcion, fecha_inscripcion)
                VALUES
                    (:torneoId, :equipoId, 'normal', 'activo', NOW())
                ON DUPLICATE KEY UPDATE
                    estado_inscripcion = 'activo',
                    fecha_inscripcion = NOW(),
                    fecha_autorizacion = NOW(),
                    fecha_retiro = NULL,
                    motivo_retiro = NULL,
                    updated_at = NOW()";
        $stm = $this->pdo->prepare($sql);
        $stm->execute([
            ':torneoId' => $torneoId,
            ':equipoId' => $equipoId
        ]);
    }

    public function totalEquiposInscritos($torneoId){
        $sql = "SELECT COUNT(*) AS totalEquiposInscritos
                FROM tb_torneo_equipos te
                WHERE te.torneo_id = :torneoId
                  AND te.estado_inscripcion <> 'retirado'";
        $stm = $this->pdo->prepare($sql);
        $stm->execute([
            ':torneoId' => $torneoId
        ]);
        return $stm->fetch(PDO::FETCH_ASSOC);
    }
    

    public function crear($data)
    {
        $iniciarTransaccion = !$this->pdo->inTransaction();
        if ($iniciarTransaccion) {
            $this->pdo->beginTransaction();
        }

        try {
            $vigencia = $this->pdo->prepare("
                SELECT lt.id
                FROM tb_liga_temporadas lt
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                WHERE lt.id = :liga_temporada_id
                  AND lt.estado = 'activo'
                  AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                FOR UPDATE
            ");
            $vigencia->execute([':liga_temporada_id' => (int) $data['liga_temporada_id']]);
            if (!$vigencia->fetchColumn()) {
                if ($iniciarTransaccion) $this->pdo->rollBack();
                return false;
            }

            $sql = "INSERT INTO tb_torneos
                        (liga_temporada_id, liga_competencia_id, nombre, tipo, estado, created_at)
                    SELECT :liga_temporada_id, :liga_competencia_id, :nombre, :tipo, :estado, NOW()
                    FROM tb_liga_temporadas lt
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                    WHERE lt.id = :liga_temporada_filter
                      AND lt.estado = 'activo'
                      AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                    LIMIT 1";

            $stmt = $this->pdo->prepare($sql);
            $data['liga_temporada_filter'] = (int) $data['liga_temporada_id'];
            $stmt->execute($data);

            if ($stmt->rowCount() !== 1) {
                if ($iniciarTransaccion) $this->pdo->rollBack();
                return false;
            }

            $torneoId = (int) $this->pdo->lastInsertId();
            if ($iniciarTransaccion) $this->pdo->commit();
            return $torneoId;
        } catch (Throwable $e) {
            if ($iniciarTransaccion && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function contar($filtros = []){
        $sql = "SELECT COUNT(*) total
                FROM tb_torneos t
                INNER JOIN tb_liga_temporadas lt ON lt.id = t.liga_temporada_id
                WHERE 1=1";
        $params = [];
        if (isset($filtros['liga_ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['liga_ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $sql .= " AND 1 = 0";
            } else {
                $holders = [];
                foreach ($ids as $i => $id) {
                    $key = ':scope_liga_' . $i;
                    $holders[] = $key;
                    $params[$key] = $id;
                }
                $sql .= " AND lt.liga_id IN (" . implode(',', $holders) . ")";
            }
        }

        if(!empty($filtros['estado'])){
            $sql.= " AND t.estado = :estado";
            $params['estado'] = $filtros['estado'];
        }
        $stm = $this->pdo->prepare($sql);
        $stm->execute($params);
        return $stm->fetch(PDO::FETCH_ASSOC)['total'];
    }

    //LISTA DE TORNEOS CON FILTROS
    public function listar($filtros = [], $limit = 10, $offset = 0)
    {
         $sql = "SELECT t.*, lt.liga_id, lt.temporada_id, l.nombre AS liga, temp.temporada
                 FROM tb_torneos t
                 INNER JOIN tb_liga_temporadas lt ON lt.id = t.liga_temporada_id
                 INNER JOIN tb_ligas l ON l.id = lt.liga_id
                 INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                 WHERE 1=1";

        $params = [];

        if (isset($filtros['liga_ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['liga_ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $sql .= " AND 1 = 0";
            } else {
                $holders = [];
                foreach ($ids as $i => $id) {
                    $key = ':scope_liga_' . $i;
                    $holders[] = $key;
                    $params[$key] = $id;
                }
                $sql .= " AND lt.liga_id IN (" . implode(',', $holders) . ")";
            }
        }

        if(!empty($filtros['estado'])){
            $sql .= " AND t.estado = :estado";
            $params[':estado'] = $filtros['estado'];
        }

        if(!empty($filtros['buscar'])){
            $sql .= " AND t.nombre LIKE :buscar";
            $params[':buscar'] = "%".$filtros['buscar']."%";
        }

        $sql .= " ORDER BY t.nombre ASC LIMIT :limit OFFSET :offset";

        $stmt = $this->pdo->prepare($sql);

        foreach($params as $k=>$v){
            $stmt->bindValue($k,$v);
        }

        $stmt->bindValue(':limit',(int)$limit,PDO::PARAM_INT);
        $stmt->bindValue(':offset',(int)$offset,PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Un torneo con historial no se elimina físicamente.
     * Se marca cancelado para conservar equipos, partidos y resultados vinculados.
     */
    public function eliminar($id){
        $sql = "UPDATE tb_torneos
                SET estado = 'cancelado', updated_at = NOW()
                WHERE id = :id
                  AND LOWER(estado) NOT IN ('finalizado', 'cancelado')
                  AND EXISTS (
                      SELECT 1
                      FROM tb_liga_temporadas lt
                      INNER JOIN tb_ligas l ON l.id = lt.liga_id
                      INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                      WHERE lt.id = tb_torneos.liga_temporada_id
                        AND lt.estado = 'activo'
                        AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                  )";
        return $this->ejecutarActualizacionEditable((int) $id, $sql, []);
    }

    public function actualizar($id, $data)
    {
        $sql = "UPDATE tb_torneos
                SET nombre = :nombre,
                    tipo = :tipo,
                    updated_at = NOW()
                WHERE id = :id
                  AND LOWER(estado) NOT IN ('cancelado', 'finalizado')
                  AND EXISTS (
                      SELECT 1
                      FROM tb_liga_temporadas lt
                      INNER JOIN tb_ligas l ON l.id = lt.liga_id
                      INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                      WHERE lt.id = tb_torneos.liga_temporada_id
                        AND lt.estado = 'activo'
                        AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                  )";
        return $this->ejecutarActualizacionEditable((int) $id, $sql, [
            ':nombre' => $data['nombre'],
            ':tipo' => $data['tipo']
        ]);
    }

    public function actualizarStep2($id, $data)
    {
        $sql = "UPDATE tb_torneos SET
                    inscripcion = :inscripcion,
                    fianza = :fianza,
                    moneda = :moneda,
                    requiere_pagos = :requiere_pagos,
                    permite_invitados = :permite_invitados,
                    updated_at = NOW()
                WHERE id = :id
                  AND LOWER(estado) NOT IN ('finalizado', 'cancelado')
                  AND EXISTS (
                      SELECT 1
                      FROM tb_liga_temporadas lt
                      INNER JOIN tb_ligas l ON l.id = lt.liga_id
                      INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                      WHERE lt.id = tb_torneos.liga_temporada_id
                        AND lt.estado = 'activo'
                        AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                  )";

        return $this->ejecutarActualizacionEditable((int) $id, $sql, $data);
    }

    public function actualizarStep3($id, $data){
        $sql = "UPDATE tb_torneos SET
            modalidad = :modalidad,
            tiene_liguilla = :tiene_liguilla,
            segunda_vuelta_puntos = :segunda_vuelta_puntos,
            permite_inconcluso = :permite_inconcluso,
            updated_at = NOW()
        WHERE id = :id
          AND LOWER(estado) NOT IN ('finalizado', 'cancelado')
          AND EXISTS (
              SELECT 1
              FROM tb_liga_temporadas lt
              INNER JOIN tb_ligas l ON l.id = lt.liga_id
              INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
              WHERE lt.id = tb_torneos.liga_temporada_id
                AND lt.estado = 'activo'
                AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
          )";
        return $this->ejecutarActualizacionEditable((int) $id, $sql, $data);
    }

    public function actualizarStep4($id, $data)
    {
        $sql = "UPDATE tb_torneos SET
                    tipo_bloques = :tipo_bloques,
                    comparte_bloques = :comparte_bloques,
                    updated_at = NOW()
                WHERE id = :id
                  AND LOWER(estado) NOT IN ('finalizado', 'cancelado')
                  AND EXISTS (
                      SELECT 1
                      FROM tb_liga_temporadas lt
                      INNER JOIN tb_ligas l ON l.id = lt.liga_id
                      INNER JOIN tb_temporadas temp ON temp.id = lt.temporada_id
                      WHERE lt.id = tb_torneos.liga_temporada_id
                        AND lt.estado = 'activo'
                        AND temp.estado = 'activa'
                  AND temp.es_actual = 1
                  AND l.estado = 'activo'
                  )";

        return $this->ejecutarActualizacionEditable((int) $id, $sql, $data);
    }

    public function getBloquesDisponibles($ligaId, $temporadaId)
    {
        $sql = "SELECT *
                FROM tb_bloques_competencia
                WHERE liga_id = :liga_id
                AND temporada_id = :temporada_id
                ORDER BY id DESC";

        $stm = $this->pdo->prepare($sql);
        $stm->execute([
            ':liga_id' => $ligaId,
            ':temporada_id' => $temporadaId
        ]);

        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getBloquesPorTorneo($torneoId)
    {
        $sql = "SELECT 
                    tb.id AS torneo_bloque_id,
                    tb.orden,
                    tb.impacta_puntos,
                    tb.impacta_suspensiones,
                    bc.id AS bloque_id,
                    bc.nombre,
                    bc.tipo_bloque,
                    bc.formato,
                    bc.vueltas_planeadas,
                    bc.estado
                FROM tb_torneo_bloques tb
                INNER JOIN tb_bloques_competencia bc 
                    ON bc.id = tb.bloque_id
                WHERE tb.torneo_id = :torneo_id
                ORDER BY tb.orden ASC";

        $stm = $this->pdo->prepare($sql);
        $stm->execute([':torneo_id' => $torneoId]);

        return $stm->fetchAll(PDO::FETCH_ASSOC);
    }

    public function torneoTieneBloques($torneoId)
    {
        $sql = "SELECT COUNT(*) 
                FROM tb_torneo_bloques
                WHERE torneo_id = :torneo_id";

        $stm = $this->pdo->prepare($sql);
        $stm->execute([':torneo_id' => $torneoId]);

        return $stm->fetchColumn() > 0;
    }
    

    public function tieneEquipos($torneoId)
    {
        $sql = "SELECT COUNT(*)
                FROM tb_torneo_equipos
                WHERE torneo_id = ?
                  AND estado_inscripcion <> 'retirado'";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId]);
        return $stmt->fetchColumn() > 0;
    }

    public function tieneBloques($torneoId)
    {
        $sql = "SELECT COUNT(*) FROM tb_torneo_bloques WHERE torneo_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId]);
        return $stmt->fetchColumn() > 0;
    }

    public function tieneFixture($torneoId)
    {
        $sql = "SELECT COUNT(*) FROM tb_partidos WHERE torneo_id = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId]);
        return (int) $stmt->fetchColumn() > 0;
    }
    public function siguienteOrdenBloque($torneoId)
    {
        $sql = "SELECT COALESCE(MAX(orden), 0) + 1
                FROM tb_torneo_bloques
                WHERE torneo_id = :torneo_id";

        $stm = $this->pdo->prepare($sql);
        $stm->execute([
            ':torneo_id' => $torneoId
        ]);

        return (int) $stm->fetchColumn();
    }

    public function crearBloqueCompetencia($data)
    {
        $sql = "INSERT INTO tb_bloques_competencia
                (
                    nombre,
                    temporada_id,
                    liga_id,
                    tipo_bloque,
                    formato,
                    vueltas_planeadas,
                    impacta_estadisticas,
                    impacta_suspensiones,
                    estado
                )
                VALUES
                (
                    :nombre,
                    :temporada_id,
                    :liga_id,
                    :tipo_bloque,
                    :formato,
                    :vueltas_planeadas,
                    :impacta_estadisticas,
                    :impacta_suspensiones,
                    :estado
                )";

        $stm = $this->pdo->prepare($sql);
        $stm->execute($data);

        return $this->pdo->lastInsertId();
    }

    public function asociarBloqueATorneo($data)
    {
        $sql = "INSERT INTO tb_torneo_bloques
                (
                    torneo_id,
                    bloque_id,
                    orden,
                    impacta_puntos,
                    impacta_suspensiones
                )
                VALUES
                (
                    :torneo_id,
                    :bloque_id,
                    :orden,
                    :impacta_puntos,
                    :impacta_suspensiones
                )";

        $stm = $this->pdo->prepare($sql);
        return $stm->execute($data);
    }

}


?>