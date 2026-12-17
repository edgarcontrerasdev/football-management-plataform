<?php

declare(strict_types=1);

class Temporada
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function listarPropietarios(): array
    {
        $organismos = $this->pdo->query("
            SELECT id, nombre, siglas
            FROM tb_organismos
            WHERE estado = 'activo'
            ORDER BY nombre
        ")->fetchAll(PDO::FETCH_ASSOC);

        $ligas = $this->pdo->query("
            SELECT l.id, l.nombre, l.siglas
            FROM tb_ligas l
            WHERE l.estado = 'activo'
              AND NOT EXISTS (
                  SELECT 1 FROM tb_liga_organismos lo
                  WHERE lo.liga_id = l.id
                    AND lo.es_gestor = 1
                    AND lo.estado = 'activo'
              )
            ORDER BY l.nombre
        ")->fetchAll(PDO::FETCH_ASSOC);

        return ['organismos' => $organismos, 'ligas' => $ligas];
    }

    public function getAll(): array
    {
        return $this->listar([], 1000, 0);
    }

    public function listarPorAmbito(string $tipo, int $propietarioId): array
    {
        if (!in_array($tipo, ['organismo', 'liga'], true) || $propietarioId <= 0) {
            return [];
        }
        $columna = $tipo === 'organismo' ? 'organismo_id' : 'liga_propietaria_id';
        $stmt = $this->pdo->prepare("
            SELECT id, temporada, fecha_inicio, fecha_fin, estado, es_actual
            FROM tb_temporadas
            WHERE ambito_tipo = :ambito_tipo AND {$columna} = :propietario_id
            ORDER BY fecha_inicio DESC, id DESC
        ");
        $stmt->execute([':ambito_tipo' => $tipo, ':propietario_id' => $propietarioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }


    /** Temporadas elegibles para vincular a una liga, excluyendo vínculos existentes. */
    public function listarDisponiblesParaLiga(int $ligaId, ?int $organismoGestorId): array
    {
        if ($ligaId <= 0) {
            return [];
        }

        $sql = $organismoGestorId !== null
            ? "SELECT t.id, t.temporada, t.fecha_inicio, t.fecha_fin, t.estado, t.es_actual
               FROM tb_temporadas t
               WHERE t.ambito_tipo = 'organismo' AND t.organismo_id = :propietario"
            : "SELECT t.id, t.temporada, t.fecha_inicio, t.fecha_fin, t.estado, t.es_actual
               FROM tb_temporadas t
               WHERE t.ambito_tipo = 'liga' AND t.liga_propietaria_id = :propietario";
        $sql = str_replace(
            "SELECT t.id, t.temporada, t.fecha_inicio, t.fecha_fin, t.estado, t.es_actual",
            "SELECT t.id, t.temporada, t.fecha_inicio, t.fecha_fin, t.estado, t.es_actual,
                    (SELECT lt.estado FROM tb_liga_temporadas lt
                     WHERE lt.liga_id = :liga_id_estado AND lt.temporada_id = t.id LIMIT 1) AS estado_vinculacion_anterior",
            $sql
        );
        $sql .= " AND t.estado IN ('borrador', 'planeada', 'activa')
                 AND (t.estado <> 'activa' OR t.es_actual = 1)
                 AND NOT EXISTS (
                    SELECT 1 FROM tb_liga_temporadas lt
                    WHERE lt.liga_id = :liga_id AND lt.temporada_id = t.id
                      AND lt.estado NOT IN ('revocado', 'rechazado')
                 )
                 ORDER BY t.fecha_inicio DESC, t.id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':propietario' => $organismoGestorId ?? $ligaId, ':liga_id_estado' => $ligaId, ':liga_id' => $ligaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ligas gestionadas por el organismo y su estado de participación en la temporada.
     */
    public function listarLigasParticipantes(int $temporadaId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT l.id AS liga_id, l.nombre AS liga_nombre, l.siglas,
                   l.estado AS estado_liga,
                   t.estado AS estado_temporada, t.es_actual,
                   lt.id AS liga_temporada_id,
                   COALESCE(lt.estado, 'no_vinculada') AS estado_participacion,
                   lt.fecha_solicitud, lt.fecha_alta,
                   CASE WHEN EXISTS (
                       SELECT 1 FROM tb_liga_organismos lo
                       WHERE lo.organismo_id = t.organismo_id
                         AND lo.liga_id = l.id
                         AND lo.es_gestor = 1
                         AND lo.estado = 'activo'
                   ) THEN 1 ELSE 0 END AS puede_gestionar
            FROM tb_temporadas t
            INNER JOIN tb_ligas l ON (
                EXISTS (
                    SELECT 1 FROM tb_liga_organismos lo
                    WHERE lo.organismo_id = t.organismo_id
                      AND lo.liga_id = l.id
                      AND lo.es_gestor = 1
                      AND lo.estado = 'activo'
                )
                OR EXISTS (
                    SELECT 1 FROM tb_liga_temporadas lth
                    WHERE lth.temporada_id = t.id
                      AND lth.liga_id = l.id
                )
            )
            LEFT JOIN tb_liga_temporadas lt
                ON lt.liga_id = l.id AND lt.temporada_id = t.id
            WHERE t.id = :temporada_id
              AND t.ambito_tipo = 'organismo'
            ORDER BY l.nombre
        ");
        $stmt->execute([':temporada_id' => $temporadaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * El organismo propietario autoriza, rechaza o retira la participación de una liga.
     * También permite autorizar una liga aunque todavía no haya enviado solicitud.
     */
    public function actualizarParticipacionLiga(int $temporadaId, int $ligaId, string $estado, int $usuarioId): bool
    {
        if (!in_array($estado, ['activo', 'rechazado', 'revocado'], true)) {
            throw new InvalidArgumentException('Estado de participación no válido.');
        }

        $this->pdo->beginTransaction();
        try {
            $temporada = $this->pdo->prepare("
                SELECT t.organismo_id, t.temporada, t.estado, t.es_actual
                FROM tb_temporadas t
                WHERE t.id = :temporada_id
                  AND t.ambito_tipo = 'organismo'
                FOR UPDATE
            ");
            $temporada->execute([':temporada_id' => $temporadaId]);
            $datosTemporada = $temporada->fetch(PDO::FETCH_ASSOC);
            if (!$datosTemporada) {
                $this->pdo->rollBack();
                return false;
            }

            $liga = $this->pdo->prepare("
                SELECT l.nombre, l.estado AS estado_liga
                FROM tb_ligas l
                INNER JOIN tb_liga_organismos lo ON lo.liga_id = l.id
                WHERE l.id = :liga_id
                  AND lo.organismo_id = :organismo_id
                  AND lo.es_gestor = 1
                  AND lo.estado = 'activo'
                LIMIT 1
                FOR UPDATE
            ");
            $liga->execute([
                ':liga_id' => $ligaId,
                ':organismo_id' => (int) $datosTemporada['organismo_id']
            ]);
            $datosLiga = $liga->fetch(PDO::FETCH_ASSOC);
            $ligaNombre = $datosLiga['nombre'] ?? null;
            if (!$ligaNombre || ($estado === 'activo' && ($datosLiga['estado_liga'] ?? '') !== 'activo')) {
                $this->pdo->rollBack();
                return false;
            }

            $existente = $this->pdo->prepare("
                SELECT id, estado FROM tb_liga_temporadas
                WHERE liga_id = :liga_id AND temporada_id = :temporada_id
                FOR UPDATE
            ");
            $existente->execute([':liga_id' => $ligaId, ':temporada_id' => $temporadaId]);
            $vinculo = $existente->fetch(PDO::FETCH_ASSOC);
            $estadoAnteriorVinculo = $vinculo ? (string) $vinculo['estado'] : null;

            if ($estadoAnteriorVinculo === $estado) {
                $this->pdo->commit();
                return true;
            }

            $temporadaOperable = in_array($datosTemporada['estado'], ['borrador', 'planeada', 'activa'], true);
            $temporadaActualValida = $datosTemporada['estado'] !== 'activa'
                || (int) ($datosTemporada['es_actual'] ?? 0) === 1;
            if (
                ($estado === 'activo' && (!$temporadaOperable || !$temporadaActualValida || ($datosLiga['estado_liga'] ?? '') !== 'activo'))
                || ($estado === 'rechazado' && in_array($datosTemporada['estado'], ['pendiente_autorizacion', 'rechazada'], true))
                || ($estado === 'rechazado' && $vinculo && $estadoAnteriorVinculo !== 'pendiente')
                || ($estado === 'revocado' && (!$temporadaOperable || !$vinculo || $estadoAnteriorVinculo !== 'activo'))
            ) {
                $this->pdo->rollBack();
                return false;
            }

            if ($vinculo) {
                $anterior = (string) $vinculo['estado'];
                $actualizar = $this->pdo->prepare("
                    UPDATE tb_liga_temporadas
                    SET estado = :estado,
                        fecha_solicitud = COALESCE(fecha_solicitud, NOW()),
                        fecha_alta = CASE
                            WHEN :estado_alta = 'activo' THEN COALESCE(fecha_alta, NOW())
                            ELSE fecha_alta
                        END,
                        fecha_baja = CASE
                            WHEN :estado_baja = 'revocado' THEN NOW()
                            WHEN :estado_reactivar = 'activo' THEN NULL
                            ELSE fecha_baja
                        END
                    WHERE id = :id
                ");
                $actualizar->execute([
                    ':estado' => $estado,
                    ':estado_alta' => $estado,
                    ':estado_baja' => $estado,
                    ':estado_reactivar' => $estado,
                    ':id' => (int) $vinculo['id']
                ]);
                $anterior = $anterior === 'pendiente' ? 'pendiente' : $anterior;
            } else {
                $anterior = 'sin_vinculo';
                $insertar = $this->pdo->prepare("
                    INSERT INTO tb_liga_temporadas
                        (liga_id, temporada_id, estado, fecha_solicitud, fecha_alta)
                    VALUES
                        (:liga_id, :temporada_id, :estado, NOW(),
                         CASE WHEN :estado_fecha = 'activo' THEN NOW() ELSE NULL END)
                ");
                $insertar->execute([
                    ':liga_id' => $ligaId,
                    ':temporada_id' => $temporadaId,
                    ':estado' => $estado,
                    ':estado_fecha' => $estado
                ]);
            }

            $historial = $this->pdo->prepare("
                INSERT INTO tb_liga_historial
                    (liga_id, usuario_id, accion, campo, valor_anterior, valor_nuevo, descripcion)
                VALUES
                    (:liga_id, :usuario_id, :accion, 'temporada', :anterior, :nuevo, :descripcion)
            ");
            $historial->execute([
                ':liga_id' => $ligaId,
                ':usuario_id' => $usuarioId,
                // La columna accion admite 30 caracteres; usamos el mismo
                // identificador de aprobación que el flujo de la propia liga.
                ':accion' => $estado === 'activo'
                    ? 'aprobacion_temporada'
                    : ($estado === 'revocado' ? 'retiro_autorizacion_temporada' : 'rechazo_temporada_organismo'),
                ':anterior' => $anterior . ' · ' . $datosTemporada['temporada'],
                ':nuevo' => $estado . ' · ' . $datosTemporada['temporada'],
                ':descripcion' => $estado === 'revocado'
                    ? 'El organismo retiró la autorización de la liga para la temporada ' . $datosTemporada['temporada'] . '.'
                    : 'El organismo ' . $estado . ' la participación de la liga en la temporada ' . $datosTemporada['temporada'] . '.'
            ]);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function getById($id): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT t.*,
                   o.nombre AS organismo_nombre,
                   l.nombre AS liga_propietaria_nombre
            FROM tb_temporadas t
            LEFT JOIN tb_organismos o ON o.id = t.organismo_id
            LEFT JOIN tb_ligas l ON l.id = t.liga_propietaria_id
            WHERE t.id = :id
        ");
        $stmt->execute([':id' => (int) $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getActiva(?string $tipo = null, ?int $propietarioId = null): ?array
    {
        $sql = "SELECT * FROM tb_temporadas WHERE es_actual = 1";
        $params = [];

        if ($tipo !== null && $propietarioId !== null) {
            $sql .= $tipo === 'organismo'
                ? " AND ambito_tipo = 'organismo' AND organismo_id = :propietario"
                : " AND ambito_tipo = 'liga' AND liga_propietaria_id = :propietario";
            $params[':propietario'] = $propietarioId;
        }

        $sql .= " ORDER BY id DESC LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getByEstado($estado): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM tb_temporadas WHERE estado = :estado");
        $stmt->execute([':estado' => $estado]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function crear(array $data): int
    {
        $tipo = $data['ambito_tipo'] ?? 'organismo';
        $organismoId = $tipo === 'organismo' ? (int) ($data['organismo_id'] ?? 0) : null;
        $ligaId = $tipo === 'liga' ? (int) ($data['liga_propietaria_id'] ?? 0) : null;
        $estado = (string) ($data['estado'] ?? 'borrador');
        $usuarioSolicitanteId = !empty($data['usuario_solicitante_id'])
            ? (int) $data['usuario_solicitante_id']
            : null;

        if (!in_array($tipo, ['organismo', 'liga'], true)
            || ($tipo === 'organismo' && $organismoId <= 0)
            || ($tipo === 'liga' && $ligaId <= 0)
            || !in_array($estado, ['borrador', 'pendiente_autorizacion'], true)) {
            throw new InvalidArgumentException('Selecciona un propietario y estado válidos para la temporada.');
        }
        if ($estado === 'pendiente_autorizacion' && !$usuarioSolicitanteId) {
            throw new InvalidArgumentException('No se identificó al administrador que propone la temporada.');
        }

        $propia = !$this->pdo->inTransaction();
        if ($propia) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO tb_temporadas (
                    ambito_tipo, organismo_id, liga_propietaria_id,
                    temporada, fecha_inicio, fecha_fin, estado, es_actual,
                    flexibilidad_fin, observaciones, usuario_solicitante_id
                ) VALUES (
                    :ambito_tipo, :organismo_id, :liga_propietaria_id,
                    :temporada, :fecha_inicio, :fecha_fin, :estado, 0,
                    :flexibilidad_fin, :observaciones, :usuario_solicitante_id
                )
            ");
            $stmt->execute([
                ':ambito_tipo' => $tipo,
                ':organismo_id' => $organismoId ?: null,
                ':liga_propietaria_id' => $ligaId ?: null,
                ':temporada' => trim((string) $data['temporada']),
                ':fecha_inicio' => $data['fecha_inicio'],
                ':fecha_fin' => $data['fecha_fin'],
                ':estado' => $estado,
                ':flexibilidad_fin' => (int) ($data['flexibilidad_fin'] ?? 0),
                ':observaciones' => $data['observaciones'] ?? null,
                ':usuario_solicitante_id' => $usuarioSolicitanteId
            ]);

            $temporadaId = (int) $this->pdo->lastInsertId();
            if ($estado === 'pendiente_autorizacion') {
                $this->crearNotificacionSolicitudTemporada(
                    $temporadaId,
                    $tipo,
                    (int) ($organismoId ?: $ligaId),
                    $organismoId,
                    $usuarioSolicitanteId
                );
            }

            if ($propia) {
                $this->pdo->commit();
            }
            return $temporadaId;
        } catch (Throwable $e) {
            if ($propia && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function crearNotificacionSolicitudTemporada(
        int $temporadaId,
        string $tipo,
        int $propietarioId,
        ?int $organismoId,
        int $usuarioEmisor
    ): void {
        $temporadaStmt = $this->pdo->prepare("SELECT temporada FROM tb_temporadas WHERE id = :id");
        $temporadaStmt->execute([':id' => $temporadaId]);
        $nombreTemporada = (string) $temporadaStmt->fetchColumn();

        $comunicacion = $this->pdo->prepare("
            INSERT INTO tb_comunicaciones
                (organismo_id, tipo, origen_modulo, origen_entidad, origen_entidad_id,
                 asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
            VALUES
                (:organismo_id, 'solicitud_temporada', 'temporadas', 'temporada',
                 :temporada_id, 'Solicitud de creación de temporada',
                 :mensaje, 'normal', 1, 'pendiente', :usuario_emisor_id)
        ");
        $comunicacion->execute([
            ':organismo_id' => $organismoId,
            ':temporada_id' => $temporadaId,
            ':mensaje' => 'El administrador de plataforma propone crear la temporada ' . $nombreTemporada . '. Debes aprobarla o rechazarla para que pueda configurarse.',
            ':usuario_emisor_id' => $usuarioEmisor
        ]);
        $comunicacionId = (int) $this->pdo->lastInsertId();

        $rolClave = $tipo === 'organismo' ? 'ORGANISMO' : 'LIGA';
        $tipoEntidad = $tipo;
        $destinatarios = $this->pdo->prepare("
            INSERT INTO tb_comunicacion_destinatarios
                (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
            SELECT DISTINCT :comunicacion_id, 'usuario', ua.usuario_id, NOW(), 'pendiente'
            FROM tb_usuario_alcances ua
            INNER JOIN tb_usuarios u ON u.id = ua.usuario_id AND u.estado = 'activo'
            INNER JOIN tb_roles r ON r.id = u.rol_id AND r.clave = :rol_clave AND r.estado = 'activo'
            WHERE ua.tipo_entidad = :tipo_entidad
              AND ua.entidad_id = :entidad_id
              AND ua.estado = 'activo'
              AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
              AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
        ");
        $destinatarios->execute([
            ':comunicacion_id' => $comunicacionId,
            ':rol_clave' => $rolClave,
            ':tipo_entidad' => $tipoEntidad,
            ':entidad_id' => $propietarioId
        ]);

        if ($destinatarios->rowCount() === 0) {
            $entidadDestino = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_destinatarios
                    (comunicacion_id, tipo_destinatario, entidad_id, fecha_envio, estado)
                VALUES (:comunicacion_id, 'entidad', :entidad_id, NOW(), 'pendiente')
            ");
            $entidadDestino->execute([
                ':comunicacion_id' => $comunicacionId,
                ':entidad_id' => $propietarioId
            ]);
        }
    }

    public function listarSolicitudesPendientes(string $tipo, int $propietarioId): array
    {
        if (!in_array($tipo, ['organismo', 'liga'], true) || $propietarioId <= 0) {
            return [];
        }
        $columna = $tipo === 'organismo' ? 'organismo_id' : 'liga_propietaria_id';
        $stmt = $this->pdo->prepare("
            SELECT t.id, t.temporada, t.fecha_inicio, t.fecha_fin, t.observaciones,
                   t.ambito_tipo, t.created_at, t.usuario_solicitante_id,
                   u.usuario AS solicitante,
                   COALESCE(o.nombre, l.nombre) AS propietario_nombre,
                   o.estado AS organismo_estado, l.estado AS liga_estado
            FROM tb_temporadas t
            LEFT JOIN tb_usuarios u ON u.id = t.usuario_solicitante_id
            LEFT JOIN tb_organismos o ON t.ambito_tipo = 'organismo' AND o.id = t.organismo_id
            LEFT JOIN tb_ligas l ON t.ambito_tipo = 'liga' AND l.id = t.liga_propietaria_id
            WHERE t.ambito_tipo = :tipo
              AND t.{$columna} = :propietario_id
              AND t.estado = 'pendiente_autorizacion'
            ORDER BY t.created_at DESC, t.id DESC
        ");
        $stmt->execute([':tipo' => $tipo, ':propietario_id' => $propietarioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function resolverSolicitudAlta(
        int $temporadaId,
        string $tipo,
        int $propietarioId,
        int $usuarioId,
        string $decision,
        ?string $motivo = null
    ): void {
        if (!in_array($decision, ['aprobar', 'rechazar'], true)) {
            throw new InvalidArgumentException('La decisión de temporada no es válida.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, temporada, estado, ambito_tipo, organismo_id,
                       liga_propietaria_id, usuario_solicitante_id
                FROM tb_temporadas
                WHERE id = :id
                FOR UPDATE
            ");
            $stmt->execute([':id' => $temporadaId]);
            $temporada = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$temporada) {
                throw new RuntimeException('La solicitud de temporada no existe.');
            }

            $propietarioActual = $tipo === 'organismo'
                ? (int) ($temporada['organismo_id'] ?? 0)
                : (int) ($temporada['liga_propietaria_id'] ?? 0);
            if (
                $temporada['ambito_tipo'] !== $tipo
                || $propietarioActual !== $propietarioId
            ) {
                throw new RuntimeException('La solicitud no existe o no corresponde a tu ámbito.');
            }
            if ($temporada['estado'] !== 'pendiente_autorizacion') {
                throw new RuntimeException('Esta solicitud de temporada ya fue atendida.');
            }

            if ($decision === 'aprobar') {
                if ($tipo === 'organismo') {
                    $owner = $this->pdo->prepare("SELECT id FROM tb_organismos WHERE id = :id AND estado = 'activo' FOR UPDATE");
                    $owner->execute([':id' => $propietarioId]);
                } else {
                    $owner = $this->pdo->prepare("
                        SELECT l.id
                        FROM tb_ligas l
                        WHERE l.id = :id AND l.estado = 'activo'
                          AND NOT EXISTS (
                              SELECT 1 FROM tb_liga_organismos lo
                              WHERE lo.liga_id = l.id AND lo.estado = 'activo' AND lo.es_gestor = 1
                          )
                        FOR UPDATE
                    ");
                    $owner->execute([':id' => $propietarioId]);
                }
                if (!$owner->fetchColumn()) {
                    throw new RuntimeException('El propietario de la temporada ya no está habilitado para administrarla.');
                }
            }

            $nuevoEstado = $decision === 'aprobar' ? 'borrador' : 'rechazada';
            $update = $this->pdo->prepare("
                UPDATE tb_temporadas
                SET estado = :estado, usuario_respuesta_id = :usuario_id,
                    fecha_respuesta = NOW(), motivo_respuesta = :motivo
                WHERE id = :id AND estado = 'pendiente_autorizacion'
            ");
            $update->execute([
                ':estado' => $nuevoEstado,
                ':usuario_id' => $usuarioId,
                ':motivo' => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
                ':id' => $temporadaId
            ]);

            $aviso = $this->pdo->prepare("
                UPDATE tb_comunicacion_destinatarios cd
                INNER JOIN tb_comunicaciones c ON c.id = cd.comunicacion_id
                SET cd.estado = 'atendida',
                    cd.fecha_atencion = NOW(),
                    cd.observaciones = :observaciones,
                    c.estado = 'atendida'
                WHERE c.origen_modulo = 'temporadas'
                  AND c.origen_entidad = 'temporada'
                  AND c.origen_entidad_id = :temporada_id
            ");
            $aviso->execute([
                ':observaciones' => $decision === 'aprobar'
                    ? 'La temporada fue aprobada por el responsable del ámbito.'
                    : ('La temporada fue rechazada.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':temporada_id' => $temporadaId
            ]);

            $respuesta = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_respuestas
                    (comunicacion_id, usuario_id, tipo_respuesta, mensaje, estado)
                SELECT c.id, :usuario_id, :tipo_respuesta, :mensaje, 'registrada'
                FROM tb_comunicaciones c
                WHERE c.origen_modulo = 'temporadas'
                  AND c.origen_entidad = 'temporada'
                  AND c.origen_entidad_id = :temporada_id
                LIMIT 1
            ");
            $respuesta->execute([
                ':usuario_id' => $usuarioId,
                ':tipo_respuesta' => $decision === 'aprobar' ? 'aprobacion_temporada' : 'rechazo_temporada',
                ':mensaje' => $decision === 'aprobar'
                    ? 'El responsable aprobó la creación de la temporada.'
                    : ('El responsable rechazó la creación de la temporada.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':temporada_id' => $temporadaId
            ]);

            $notificarSolicitante = $this->pdo->prepare("
                INSERT INTO tb_comunicaciones
                    (organismo_id, tipo, origen_modulo, origen_entidad, origen_entidad_id,
                     asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
                VALUES
                    (:organismo_id, 'respuesta_temporada', 'temporadas',
                     'respuesta_temporada', :temporada_id, 'Resultado de solicitud de temporada',
                     :mensaje, 'normal', 0, 'pendiente', :usuario_emisor_id)
            ");
            $notificarSolicitante->execute([
                ':organismo_id' => $tipo === 'organismo' ? $propietarioId : null,
                ':temporada_id' => $temporadaId,
                ':mensaje' => $decision === 'aprobar'
                    ? 'Se aprobó la creación de la temporada ' . $temporada['temporada'] . '. Ya puedes consultarla y dar seguimiento.'
                    : ('Se rechazó la creación de la temporada ' . $temporada['temporada'] . '.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':usuario_emisor_id' => $usuarioId
            ]);
            $comunicacionId = (int) $this->pdo->lastInsertId();
            $destinatario = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_destinatarios
                    (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
                VALUES (:comunicacion_id, 'usuario', :usuario_id, NOW(), 'pendiente')
            ");
            $destinatario->execute([
                ':comunicacion_id' => $comunicacionId,
                ':usuario_id' => (int) $temporada['usuario_solicitante_id']
            ]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function actualizar($id, array $data): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE tb_temporadas
            SET temporada = :temporada,
                fecha_inicio = :fecha_inicio,
                fecha_fin = :fecha_fin,
                observaciones = :observaciones
            WHERE id = :id
              AND estado IN ('borrador', 'planeada')
        ");

        return $stmt->execute([
            ':temporada' => trim((string) $data['temporada']),
            ':fecha_inicio' => $data['fecha_inicio'],
            ':fecha_fin' => $data['fecha_fin'],
            ':observaciones' => $data['observaciones'] ?? null,
            ':id' => (int) $id
        ]);
    }

    public function eliminar($id): bool
    {
        // Solo se elimina una temporada preliminar sin relaciones históricas.
        // Si ya fue vinculada a ligas o equipos, debe conservarse el registro.
        $stmt = $this->pdo->prepare("
            DELETE FROM tb_temporadas
            WHERE id = :id
              AND estado = 'borrador'
              AND NOT EXISTS (
                  SELECT 1
                  FROM tb_liga_temporadas lt
                  WHERE lt.temporada_id = tb_temporadas.id
              )
              AND NOT EXISTS (
                  SELECT 1
                  FROM tb_equipo_temporadas et
                  WHERE et.temporada_id = tb_temporadas.id
              )
        ");
        $stmt->execute([':id' => (int) $id]);
        return $stmt->rowCount() === 1;
    }

    public function activar($id): bool
    {
        $this->pdo->beginTransaction();

        try {
            // Primero identificamos al propietario sin bloquear una temporada aislada.
            $consulta = $this->pdo->prepare("
                SELECT ambito_tipo, organismo_id, liga_propietaria_id
                FROM tb_temporadas
                WHERE id = :id
            ");
            $consulta->execute([':id' => (int) $id]);
            $propiedad = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$propiedad || !in_array($propiedad['ambito_tipo'], ['organismo', 'liga'], true)) {
                throw new InvalidArgumentException('La temporada no tiene un propietario válido.');
            }

            $where = $propiedad['ambito_tipo'] === 'organismo'
                ? "ambito_tipo = 'organismo' AND organismo_id = :propietario"
                : "ambito_tipo = 'liga' AND liga_propietaria_id = :propietario";
            $propietarioId = $propiedad['ambito_tipo'] === 'organismo'
                ? (int) $propiedad['organismo_id']
                : (int) $propiedad['liga_propietaria_id'];

            // Serializa todas las activaciones del mismo propietario, incluso si
            // dos solicitudes intentan activar temporadas diferentes al mismo tiempo.
            $bloqueoPropietario = $this->pdo->prepare("
                SELECT id
                FROM tb_temporadas
                WHERE {$where}
                ORDER BY id
                FOR UPDATE
            ");
            $bloqueoPropietario->execute([':propietario' => $propietarioId]);
            $idsPropietario = array_map('intval', $bloqueoPropietario->fetchAll(PDO::FETCH_COLUMN));

            if (!in_array((int) $id, $idsPropietario, true)) {
                throw new RuntimeException('La temporada dejó de pertenecer al propietario esperado.');
            }

            $lock = $this->pdo->prepare("
                SELECT estado
                FROM tb_temporadas
                WHERE id = :id
                FOR UPDATE
            ");
            $lock->execute([':id' => (int) $id]);
            $estadoActual = $lock->fetchColumn();

            if (!in_array($estadoActual, ['borrador', 'planeada'], true)) {
                throw new InvalidArgumentException('Solo se pueden activar temporadas planeadas.');
            }

            $finalizar = $this->pdo->prepare("
                UPDATE tb_temporadas
                SET estado = 'finalizada', es_actual = 0
                WHERE {$where} AND estado = 'activa' AND id <> :id_actual
            ");
            $finalizar->execute([
                ':propietario' => $propietarioId,
                ':id_actual' => (int) $id
            ]);

            $activar = $this->pdo->prepare("
                UPDATE tb_temporadas
                SET estado = 'activa', es_actual = 1
                WHERE id = :id AND estado IN ('borrador', 'planeada')
            ");
            $activar->execute([':id' => (int) $id]);
            if ($activar->rowCount() !== 1) {
                throw new RuntimeException('No fue posible activar la temporada.');
            }

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function cerrar($id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE tb_temporadas
            SET estado = 'cerrada', es_actual = 0
            WHERE id = :id AND estado = 'finalizada'
        ");
        $stmt->execute([':id' => (int) $id]);
        return $stmt->rowCount() > 0;
    }

    public function finalizarTemporada($id): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE tb_temporadas
            SET estado = 'finalizada', es_actual = 0
            WHERE id = :id AND estado = 'activa'
        ");
        $stmt->execute([':id' => (int) $id]);
        return $stmt->rowCount() > 0;
    }

    public function existeNombre($nombre, $ignoredId = null, ?string $tipo = null, ?int $propietarioId = null): bool
    {
        $sql = "SELECT COUNT(*) FROM tb_temporadas WHERE temporada = :temporada AND estado <> 'rechazada'";
        $params = [':temporada' => trim((string) $nombre)];

        if ($ignoredId !== null) {
            $sql .= " AND id <> :id";
            $params[':id'] = (int) $ignoredId;
        }

        if ($tipo === 'organismo' && $propietarioId !== null) {
            $sql .= " AND ambito_tipo = 'organismo' AND organismo_id = :propietario";
            $params[':propietario'] = $propietarioId;
        } elseif ($tipo === 'liga' && $propietarioId !== null) {
            $sql .= " AND ambito_tipo = 'liga' AND liga_propietaria_id = :propietario";
            $params[':propietario'] = $propietarioId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function listar(array $filtros = [], int $limit = 10, int $offset = 0): array
    {
        $where = ['1 = 1'];
        $params = [];

        if (isset($filtros['ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $where[] = '1 = 0';
            } else {
                $placeholders = [];
                foreach ($ids as $i => $id) {
                    $key = ':scope_temporada_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = $id;
                }
                $where[] = 't.id IN (' . implode(',', $placeholders) . ')';
            }
        }

        if (!empty($filtros['estado'])) {
            $where[] = 't.estado = :estado';
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['buscar'])) {
            $where[] = 't.temporada LIKE :buscar';
            $params[':buscar'] = '%' . $filtros['buscar'] . '%';
        }
        if (!empty($filtros['ambito_tipo'])) {
            $where[] = 't.ambito_tipo = :ambito_tipo';
            $params[':ambito_tipo'] = $filtros['ambito_tipo'];
        }
        if (!empty($filtros['propietario_id'])) {
            $column = ($filtros['ambito_tipo'] ?? '') === 'liga' ? 't.liga_propietaria_id' : 't.organismo_id';
            $where[] = $column . ' = :propietario_id';
            $params[':propietario_id'] = (int) $filtros['propietario_id'];
        }

        $sql = "
            SELECT t.*,
                   COALESCE(o.nombre, l.nombre) AS propietario_nombre
            FROM tb_temporadas t
            LEFT JOIN tb_organismos o ON o.id = t.organismo_id
            LEFT JOIN tb_ligas l ON l.id = t.liga_propietaria_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY t.fecha_inicio DESC, t.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contar(array $filtros = []): int
    {
        $where = ['1 = 1'];
        $params = [];

        if (isset($filtros['ids'])) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $filtros['ids']), fn($id) => $id > 0)));
            if (!$ids) {
                $where[] = '1 = 0';
            } else {
                $placeholders = [];
                foreach ($ids as $i => $id) {
                    $key = ':scope_temporada_' . $i;
                    $placeholders[] = $key;
                    $params[$key] = $id;
                }
                $where[] = 'id IN (' . implode(',', $placeholders) . ')';
            }
        }

        if (!empty($filtros['estado'])) {
            $where[] = 'estado = :estado';
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['buscar'])) {
            $where[] = 'temporada LIKE :buscar';
            $params[':buscar'] = '%' . $filtros['buscar'] . '%';
        }
        if (!empty($filtros['ambito_tipo'])) {
            $where[] = 'ambito_tipo = :ambito_tipo';
            $params[':ambito_tipo'] = $filtros['ambito_tipo'];
        }
        if (!empty($filtros['propietario_id'])) {
            $column = ($filtros['ambito_tipo'] ?? '') === 'liga' ? 'liga_propietaria_id' : 'organismo_id';
            $where[] = $column . ' = :propietario_id';
            $params[':propietario_id'] = (int) $filtros['propietario_id'];
        }

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tb_temporadas WHERE " . implode(' AND ', $where));
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
