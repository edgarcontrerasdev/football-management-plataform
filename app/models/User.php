<?php

class User
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function selectBase(): string
    {
        return "
            SELECT
                u.id, u.afiliado_id, u.usuario, u.password, u.rol_id,
                u.estado, u.avatar, u.created_at,
                COALESCE(
                    NULLIF(TRIM(CONCAT_WS(' ', a.nombres, a.apellido_paterno, a.apellido_materno)), ''),
                    u.usuario
                ) AS nombre,
                r.clave AS rol_clave,
                r.nombre AS rol_nombre,
                (
                    SELECT COUNT(*)
                    FROM tb_usuario_alcances uap
                    WHERE uap.usuario_id = u.id
                      AND uap.estado = 'pendiente'
                ) AS asignaciones_pendientes,
                (
                    SELECT COALESCE(ua.organismo_id, CASE WHEN ua.tipo_entidad = 'organismo' THEN ua.entidad_id END)
                    FROM tb_usuario_alcances ua
                    WHERE ua.usuario_id = u.id
                      AND ua.estado IN ('activo', 'pendiente')
                      AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                      AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                    ORDER BY CASE ua.tipo_entidad WHEN 'organismo' THEN 0 WHEN 'liga' THEN 1 ELSE 2 END, ua.id DESC
                    LIMIT 1
                ) AS organismo_id,
                (
                    SELECT o.nombre
                    FROM tb_usuario_alcances ua
                    INNER JOIN tb_organismos o
                        ON o.id = COALESCE(ua.organismo_id, CASE WHEN ua.tipo_entidad = 'organismo' THEN ua.entidad_id END)
                    WHERE ua.usuario_id = u.id
                      AND ua.estado IN ('activo', 'pendiente')
                      AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                      AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                    ORDER BY CASE ua.tipo_entidad WHEN 'organismo' THEN 0 WHEN 'liga' THEN 1 ELSE 2 END, ua.id DESC
                    LIMIT 1
                ) AS organismo,
                COALESCE(
                    (
                        SELECT ua.entidad_id
                        FROM tb_usuario_alcances ua
                        WHERE ua.usuario_id = u.id
                          AND ua.tipo_entidad = 'liga'
                          AND ua.estado IN ('activo', 'pendiente')
                          AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                          AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                        ORDER BY ua.id DESC LIMIT 1
                    ),
                    (
                        SELECT e.liga_id
                        FROM tb_usuario_alcances ua
                        INNER JOIN tb_equipos e ON e.id = ua.entidad_id
                        WHERE ua.usuario_id = u.id
                          AND ua.tipo_entidad = 'equipo'
                          AND ua.estado IN ('activo', 'pendiente')
                          AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                          AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                        ORDER BY ua.id DESC LIMIT 1
                    )
                ) AS liga_id,
                (
                    SELECT ua.entidad_id
                    FROM tb_usuario_alcances ua
                    WHERE ua.usuario_id = u.id
                      AND ua.tipo_entidad = 'equipo'
                      AND ua.estado IN ('activo', 'pendiente')
                      AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                      AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                    ORDER BY ua.id DESC LIMIT 1
                ) AS equipo_id,
                (
                    SELECT l.nombre
                    FROM tb_usuario_alcances ua
                    INNER JOIN tb_ligas l ON l.id = ua.entidad_id
                    WHERE ua.usuario_id = u.id
                      AND ua.tipo_entidad = 'liga'
                      AND ua.estado IN ('activo', 'pendiente')
                      AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                      AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                    ORDER BY ua.id DESC LIMIT 1
                ) AS liga,
                (
                    SELECT e.nombre
                    FROM tb_usuario_alcances ua
                    INNER JOIN tb_equipos e ON e.id = ua.entidad_id
                    WHERE ua.usuario_id = u.id
                      AND ua.tipo_entidad = 'equipo'
                      AND ua.estado IN ('activo', 'pendiente')
                      AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                      AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                    ORDER BY ua.id DESC LIMIT 1
                ) AS equipo
            FROM tb_usuarios u
            INNER JOIN tb_roles r ON r.id = u.rol_id
            LEFT JOIN tb_afiliados a ON a.id = u.afiliado_id
        ";
    }

    public function findByUsername($usuario)
    {
        $sql = "
            SELECT u.*, r.clave AS rol_clave, r.nombre AS rol_nombre,
                   r.estado AS rol_estado
            FROM tb_usuarios u
            INNER JOIN tb_roles r ON r.id = u.rol_id
            WHERE u.usuario = :usuario AND u.estado = 'activo'
            LIMIT 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':usuario' => trim((string) $usuario)]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function usuarioExiste($usuario, $ignoredId = null)
    {
        $sql = "
            SELECT u.*, r.clave AS rol_clave, r.nombre AS rol_nombre,
                   r.estado AS rol_estado
            FROM tb_usuarios u
            INNER JOIN tb_roles r ON r.id = u.rol_id
            WHERE u.usuario = :usuario
        ";
        $params = [':usuario' => trim((string) $usuario)];
        if ($ignoredId !== null) {
            $sql .= " AND u.id <> :ignored_id";
            $params[':ignored_id'] = (int) $ignoredId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById($id)
    {
        $stmt = $this->pdo->prepare($this->selectBase() . " WHERE u.id = :id LIMIT 1");
        $stmt->execute([':id' => (int) $id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return null;
        }

        $role = $this->pdo->prepare("SELECT estado AS rol_estado FROM tb_roles WHERE id = :id");
        $role->execute([':id' => (int) $user['rol_id']]);
        $user['rol_estado'] = $role->fetchColumn() ?: null;
        return $user;
    }

    public function all($estado = null)
    {
        $sql = $this->selectBase();
        $params = [];
        if ($estado !== null && $estado !== 'all') {
            $sql .= " WHERE u.estado = :estado";
            $params[':estado'] = $estado;
        }
        $sql .= " ORDER BY u.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function filtrar(array $filtros)
    {
        $filtros = array_merge(['estado' => 'all', 'rol' => null, 'filtro' => ''], $filtros);
        $rolesPermitidos = $filtros['roles_permitidos'] ?? null;
        $sql = $this->selectBase() . " WHERE 1=1";
        $params = [];

        if ($filtros['estado'] === 'active' || $filtros['estado'] === '1') {
            $sql .= " AND u.estado = 'activo'";
        } elseif ($filtros['estado'] === 'inactive' || $filtros['estado'] === '0') {
            $sql .= " AND u.estado <> 'activo'";
        }

        if ($filtros['rol'] !== null && $filtros['rol'] !== '') {
            $sql .= " AND u.rol_id = :rol";
            $params[':rol'] = (int) $filtros['rol'];
        }

        if (is_array($rolesPermitidos) && $rolesPermitidos) {
            $placeholders = [];
            foreach (array_values($rolesPermitidos) as $index => $roleKey) {
                $placeholder = ':rol_permitido_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = strtoupper((string) $roleKey);
            }
            $sql .= " AND r.clave IN (" . implode(', ', $placeholders) . ")";
        }

        if (!empty($filtros['liga'])) {
            $sql .= " AND EXISTS (
                SELECT 1
                FROM tb_usuario_alcances ula
                LEFT JOIN tb_equipos e
                    ON ula.tipo_entidad = 'equipo' AND e.id = ula.entidad_id
                WHERE ula.usuario_id = u.id
                  AND (
                      (ula.tipo_entidad = 'liga' AND ula.entidad_id = :liga_scope_id)
                      OR (ula.tipo_entidad = 'equipo' AND e.liga_id = :equipo_liga_id)
                  )
                  AND ula.estado IN ('activo', 'pendiente')
                  AND (ula.fecha_inicio IS NULL OR ula.fecha_inicio <= CURDATE())
                  AND (ula.fecha_fin IS NULL OR ula.fecha_fin >= CURDATE())
            )";
            $params[':liga_scope_id'] = (int) $filtros['liga'];
            $params[':equipo_liga_id'] = (int) $filtros['liga'];
        }

        if (array_key_exists('organismo', $filtros) && $filtros['organismo'] !== null && $filtros['organismo'] !== '') {
            $sql .= " AND EXISTS (
                SELECT 1 FROM tb_usuario_alcances uoa
                WHERE uoa.usuario_id = u.id
                  AND uoa.organismo_id = :organismo_id
                  AND uoa.estado IN ('activo', 'pendiente')
                  AND (uoa.fecha_inicio IS NULL OR uoa.fecha_inicio <= CURDATE())
                  AND (uoa.fecha_fin IS NULL OR uoa.fecha_fin >= CURDATE())
            )";
            $params[':organismo_id'] = (int) $filtros['organismo'];
        }

        if ($filtros['filtro'] !== '') {
            $sql .= " AND (
                u.usuario LIKE :filtro_usuario
                OR a.nombres LIKE :filtro_nombres
                OR a.apellido_paterno LIKE :filtro_paterno
                OR a.apellido_materno LIKE :filtro_materno
            )";
            $like = '%' . $filtros['filtro'] . '%';
            $params[':filtro_usuario'] = $like;
            $params[':filtro_nombres'] = $like;
            $params[':filtro_paterno'] = $like;
            $params[':filtro_materno'] = $like;
        }

        $sql .= " ORDER BY u.id DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function create($data)
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO tb_usuarios (afiliado_id, usuario, password, rol_id, estado, avatar)
                VALUES (:afiliado_id, :usuario, :password, :rol_id, :estado, :avatar)
            ");
            $stmt->execute([
                ':afiliado_id' => !empty($data['afiliado_id']) ? (int) $data['afiliado_id'] : null,
                ':usuario' => trim((string) $data['usuario']),
                ':password' => $data['password'],
                ':rol_id' => (int) $data['rol_id'],
                ':estado' => $data['estado'] ?? 'activo',
                ':avatar' => $data['avatar'] ?? null
            ]);

            $userId = (int) $this->pdo->lastInsertId();
            $this->replaceScopes($userId, $data);
            $this->pdo->commit();
            return $userId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update($id, $data)
    {
        $id = (int) $id;
        $fields = [];
        $params = [':id' => $id];
        $columns = [
            'usuario' => 'usuario',
            'rol_id' => 'rol_id',
            'estado' => 'estado',
            'avatar' => 'avatar',
            'password' => 'password',
            'afiliado_id' => 'afiliado_id'
        ];

        foreach ($columns as $key => $column) {
            if (array_key_exists($key, $data)) {
                $fields[] = $column . ' = :' . $key;
                $params[':' . $key] = $data[$key];
            }
        }

        $this->pdo->beginTransaction();
        try {
            if ($fields) {
                $stmt = $this->pdo->prepare(
                    'UPDATE tb_usuarios SET ' . implode(', ', $fields) . ' WHERE id = :id'
                );
                $stmt->execute($params);
            }

            if (
                array_key_exists('organismo_id', $data)
                || array_key_exists('organismo_scope', $data)
                || array_key_exists('liga_id', $data)
                || array_key_exists('equipo_id', $data)
            ) {
                $this->replaceScopes($id, $data);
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

    private function replaceScopes(int $userId, array $data): void
    {
        $actorId = !empty($data['usuario_asignador_id']) ? (int) $data['usuario_asignador_id'] : null;

        // Una reasignacion no borra el historial ni conserva permisos anteriores
        // mientras el nuevo responsable no acepte el alcance propuesto.
        $this->pdo->prepare("
            UPDATE tb_usuario_alcances
            SET estado = 'inactivo',
                fecha_fin = COALESCE(fecha_fin, CURDATE())
            WHERE usuario_id = :usuario_id
              AND tipo_entidad IN ('organismo', 'liga', 'equipo')
              AND estado = 'activo'
        ")->execute([':usuario_id' => $userId]);

        $this->pdo->prepare("
            UPDATE tb_usuario_alcances
            SET estado = 'revocado',
                fecha_respuesta = COALESCE(fecha_respuesta, NOW()),
                motivo_respuesta = COALESCE(motivo_respuesta, 'Asignacion sustituida por una nueva propuesta.')
            WHERE usuario_id = :usuario_id
              AND tipo_entidad IN ('organismo', 'liga', 'equipo')
              AND estado = 'pendiente'
        ")->execute([':usuario_id' => $userId]);

        $insert = $this->pdo->prepare("
            INSERT INTO tb_usuario_alcances
                (usuario_id, usuario_asignador_id, organismo_id, tipo_entidad,
                 entidad_id, estado, fecha_inicio)
            VALUES (:usuario_id, :asignador_id, :organismo_id, :tipo_entidad,
                    :entidad_id, 'pendiente', NULL)
        ");

        $organismoId = !empty($data['organismo_id']) ? (int) $data['organismo_id'] : null;
        $asignaciones = [];

        if ($organismoId && !empty($data['organismo_scope'])) {
            $asignaciones[] = ['organismo', $organismoId, $organismoId];
        }
        // Una cuenta tiene un solo alcance operativo según su rol:
        // LIGA administra la liga; EQUIPO administra únicamente su equipo.
        // La liga propietaria de un equipo se conserva como contexto, no como
        // un segundo permiso que el usuario pueda aceptar por separado.
        if (!empty($data['equipo_id'])) {
            $asignaciones[] = ['equipo', (int) $data['equipo_id'], $organismoId];
        } elseif (!empty($data['liga_id'])) {
            $asignaciones[] = ['liga', (int) $data['liga_id'], $organismoId];
        }

        foreach ($asignaciones as [$tipo, $entidadId, $orgId]) {
            $insert->execute([
                ':usuario_id' => $userId,
                ':asignador_id' => $actorId,
                ':organismo_id' => $orgId,
                ':tipo_entidad' => $tipo,
                ':entidad_id' => $entidadId
            ]);
            $alcanceId = (int) $this->pdo->lastInsertId();
            $this->crearNotificacionAsignacion($userId, $alcanceId, $tipo, $entidadId, $actorId);
        }
    }

    private function crearNotificacionAsignacion(
        int $usuarioDestino,
        int $alcanceId,
        string $tipoEntidad,
        int $entidadId,
        ?int $usuarioEmisor
    ): void {
        $entidad = match ($tipoEntidad) {
            'organismo' => 'organismo',
            'liga' => 'liga',
            'equipo' => 'equipo',
            default => 'entidad'
        };

        $stmtNombre = match ($tipoEntidad) {
            'organismo' => $this->pdo->prepare("SELECT nombre FROM tb_organismos WHERE id = :id"),
            'liga' => $this->pdo->prepare("SELECT nombre FROM tb_ligas WHERE id = :id"),
            'equipo' => $this->pdo->prepare("SELECT nombre FROM tb_equipos WHERE id = :id"),
            default => null
        };
        $nombre = $entidad;
        if ($stmtNombre) {
            $stmtNombre->execute([':id' => $entidadId]);
            $nombre = (string) ($stmtNombre->fetchColumn() ?: $entidad);
        }

        $comunicacion = $this->pdo->prepare("
            INSERT INTO tb_comunicaciones
                (tipo, origen_modulo, origen_entidad, origen_entidad_id,
                 asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
            VALUES
                ('asignacion_usuario', 'usuarios', 'usuario_alcance', :alcance_id,
                 :asunto, :mensaje, 'normal', 1, 'pendiente', :emisor_id)
        ");
        $comunicacion->execute([
            ':alcance_id' => $alcanceId,
            ':asunto' => 'Nueva asignación de acceso',
            ':mensaje' => 'Se te ha propuesto una asignación para administrar el ' . $entidad . ' ' . $nombre . '. Debes aceptarla o rechazarla para definir el acceso.',
            ':emisor_id' => $usuarioEmisor
        ]);
        $comunicacionId = (int) $this->pdo->lastInsertId();

        $destinatario = $this->pdo->prepare("
            INSERT INTO tb_comunicacion_destinatarios
                (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
            VALUES (:comunicacion_id, 'usuario', :usuario_id, NOW(), 'pendiente')
        ");
        $destinatario->execute([
            ':comunicacion_id' => $comunicacionId,
            ':usuario_id' => $usuarioDestino
        ]);
    }

    public function listarAsignacionesPendientes(int $usuarioId): array
    {
        $sql = "
            SELECT ua.id, ua.tipo_entidad, ua.entidad_id, ua.organismo_id,
                   ua.created_at, ua.usuario_asignador_id,
                   em.usuario AS usuario_asignador,
                   CASE ua.tipo_entidad
                       WHEN 'organismo' THEN o.nombre
                       WHEN 'liga' THEN l.nombre
                       WHEN 'equipo' THEN e.nombre
                       ELSE 'Entidad'
                   END AS entidad_nombre,
                   org.nombre AS organismo_nombre,
                   c.asunto, c.mensaje
            FROM tb_usuario_alcances ua
            LEFT JOIN tb_usuarios em ON em.id = ua.usuario_asignador_id
            LEFT JOIN tb_organismos o
                ON ua.tipo_entidad = 'organismo' AND o.id = ua.entidad_id
            LEFT JOIN tb_ligas l
                ON ua.tipo_entidad = 'liga' AND l.id = ua.entidad_id
            LEFT JOIN tb_equipos e
                ON ua.tipo_entidad = 'equipo' AND e.id = ua.entidad_id
            LEFT JOIN tb_organismos org ON org.id = ua.organismo_id
            LEFT JOIN tb_comunicaciones c
                ON c.origen_modulo = 'usuarios'
               AND c.origen_entidad = 'usuario_alcance'
               AND c.origen_entidad_id = ua.id
            WHERE ua.usuario_id = :usuario_id
              AND ua.estado = 'pendiente'
            ORDER BY ua.created_at DESC, ua.id DESC
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':usuario_id' => $usuarioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarAsignacionesPendientes(int $usuarioId): int
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM tb_usuario_alcances
            WHERE usuario_id = :usuario_id AND estado = 'pendiente'
        ");
        $stmt->execute([':usuario_id' => $usuarioId]);
        return (int) $stmt->fetchColumn();
    }

    public function contarAlcancesActivos(int $usuarioId, ?string $tipoEntidad = null): int
    {
        $sql = "
            SELECT COUNT(*)
            FROM tb_usuario_alcances
            WHERE usuario_id = :usuario_id
              AND estado = 'activo'
              AND (fecha_inicio IS NULL OR fecha_inicio <= CURDATE())
              AND (fecha_fin IS NULL OR fecha_fin >= CURDATE())
        ";
        $params = [':usuario_id' => $usuarioId];
        if ($tipoEntidad !== null) {
            $sql .= " AND tipo_entidad = :tipo_entidad";
            $params[':tipo_entidad'] = $tipoEntidad;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function resolverAsignacion(
        int $alcanceId,
        int $usuarioId,
        string $decision,
        ?string $motivo = null
    ): bool {
        if (!in_array($decision, ['aceptar', 'rechazar'], true)) {
            throw new InvalidArgumentException('La decisión de asignación no es válida.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                SELECT id, usuario_id, organismo_id, tipo_entidad, entidad_id, estado
                FROM tb_usuario_alcances
                WHERE id = :id
                FOR UPDATE
            ");
            $stmt->execute([':id' => $alcanceId]);
            $alcance = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$alcance || (int) $alcance['usuario_id'] !== $usuarioId) {
                throw new RuntimeException('La asignación no existe o no te corresponde.');
            }
            if ($alcance['estado'] !== 'pendiente') {
                throw new RuntimeException('Esta asignación ya fue atendida.');
            }

            if ($decision === 'aceptar') {
                $usuarioStmt = $this->pdo->prepare("SELECT estado FROM tb_usuarios WHERE id = :id FOR UPDATE");
                $usuarioStmt->execute([':id' => $usuarioId]);
                if ($usuarioStmt->fetchColumn() !== 'activo') {
                    throw new RuntimeException('La cuenta está inactiva y no puede aceptar asignaciones.');
                }

                $tipo = (string) $alcance['tipo_entidad'];
                $entidadId = (int) $alcance['entidad_id'];
                $organismoId = !empty($alcance['organismo_id']) ? (int) $alcance['organismo_id'] : null;

                if ($tipo === 'organismo') {
                    $entidadStmt = $this->pdo->prepare("SELECT id FROM tb_organismos WHERE id = :id AND estado = 'activo' FOR UPDATE");
                    $entidadStmt->execute([':id' => $entidadId]);
                    if (!$entidadStmt->fetchColumn()) {
                        throw new RuntimeException('El organismo ya no está activo; solicita una nueva asignación al administrador.');
                    }
                } elseif ($tipo === 'liga') {
                    $entidadStmt = $this->pdo->prepare("SELECT id FROM tb_ligas WHERE id = :id AND estado = 'activo' FOR UPDATE");
                    $entidadStmt->execute([':id' => $entidadId]);
                    if (!$entidadStmt->fetchColumn()) {
                        throw new RuntimeException('La liga ya no está activa; solicita una nueva asignación al administrador.');
                    }

                    if ($organismoId !== null) {
                        $vinculoStmt = $this->pdo->prepare("
                            SELECT id FROM tb_liga_organismos
                            WHERE liga_id = :liga_id AND organismo_id = :organismo_id
                              AND estado = 'activo' AND es_gestor = 1
                            LIMIT 1 FOR UPDATE
                        ");
                        $vinculoStmt->execute([':liga_id' => $entidadId, ':organismo_id' => $organismoId]);
                        if (!$vinculoStmt->fetchColumn()) {
                            throw new RuntimeException('El vínculo gestor de la liga ya no está vigente.');
                        }
                    } else {
                        $vinculoStmt = $this->pdo->prepare("
                            SELECT id FROM tb_liga_organismos
                            WHERE liga_id = :liga_id
                              AND estado = 'activo' AND es_gestor = 1
                            LIMIT 1 FOR UPDATE
                        ");
                        $vinculoStmt->execute([':liga_id' => $entidadId]);
                        if ($vinculoStmt->fetchColumn()) {
                            throw new RuntimeException('La liga ya no es independiente; solicita una nueva asignación dentro del organismo gestor.');
                        }
                    }
                } elseif ($tipo === 'equipo') {
                    $participacionStmt = $this->pdo->prepare("
                        SELECT le.id
                        FROM tb_liga_equipos le
                        INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                        INNER JOIN tb_equipos e ON e.id = le.equipo_id
                        INNER JOIN tb_ligas l ON l.id = lt.liga_id
                        INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                        WHERE le.equipo_id = :equipo_id
                          AND lt.liga_id = e.liga_id
                          AND l.estado = 'activo'
                          AND le.estado_participacion = 'activo'
                          AND lt.estado = 'activo'
                          AND t.estado = 'activa'
                          AND t.es_actual = 1
                          AND (
                              (
                                  :organismo_id_nullcheck IS NULL
                                  AND NOT EXISTS (
                                      SELECT 1 FROM tb_liga_organismos lo_ind
                                      WHERE lo_ind.liga_id = lt.liga_id
                                        AND lo_ind.estado = 'activo'
                                        AND lo_ind.es_gestor = 1
                                  )
                              )
                              OR (
                                  :organismo_id_notnull IS NOT NULL
                                  AND EXISTS (
                                      SELECT 1 FROM tb_liga_organismos lo
                                      WHERE lo.liga_id = lt.liga_id
                                        AND lo.organismo_id = :organismo_id_vinculo
                                        AND lo.estado = 'activo' AND lo.es_gestor = 1
                                  )
                              )
                          )
                        LIMIT 1 FOR UPDATE
                    ");
                    $participacionStmt->execute([
                        ':equipo_id' => $entidadId,
                        ':organismo_id_nullcheck' => $organismoId,
                        ':organismo_id_notnull' => $organismoId,
                        ':organismo_id_vinculo' => $organismoId
                    ]);
                    if (!$participacionStmt->fetchColumn()) {
                        throw new RuntimeException('El equipo ya no tiene una participación vigente para esta asignación.');
                    }
                } else {
                    throw new RuntimeException('El tipo de asignación no está permitido.');
                }
            }

            $nuevoEstado = $decision === 'aceptar' ? 'activo' : 'rechazado';
            $update = $this->pdo->prepare("
                UPDATE tb_usuario_alcances
                SET estado = :estado,
                    fecha_inicio = CASE WHEN :aceptada = 1 THEN COALESCE(fecha_inicio, CURDATE()) ELSE fecha_inicio END,
                    fecha_respuesta = NOW(),
                    usuario_respuesta_id = :usuario_respuesta_id,
                    motivo_respuesta = :motivo
                WHERE id = :id AND estado = 'pendiente'
            ");
            $update->execute([
                ':estado' => $nuevoEstado,
                ':aceptada' => $decision === 'aceptar' ? 1 : 0,
                ':usuario_respuesta_id' => $usuarioId,
                ':motivo' => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
                ':id' => $alcanceId
            ]);

            $respuesta = $this->pdo->prepare("
                UPDATE tb_comunicacion_destinatarios cd
                INNER JOIN tb_comunicaciones c ON c.id = cd.comunicacion_id
                SET cd.estado = 'atendida',
                    cd.fecha_atencion = NOW(),
                    cd.observaciones = :observaciones,
                    c.estado = 'atendida'
                WHERE c.origen_modulo = 'usuarios'
                  AND c.origen_entidad = 'usuario_alcance'
                  AND c.origen_entidad_id = :alcance_id
                  AND cd.usuario_id = :usuario_id
            ");
            $respuesta->execute([
                ':observaciones' => $decision === 'aceptar'
                    ? 'Asignación aceptada por el usuario designado.'
                    : ('Asignación rechazada por el usuario designado.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':alcance_id' => $alcanceId,
                ':usuario_id' => $usuarioId
            ]);

            $historial = $this->pdo->prepare("
                INSERT INTO tb_comunicacion_respuestas
                    (comunicacion_id, usuario_id, tipo_respuesta, mensaje, estado)
                SELECT c.id, :usuario_id, :tipo_respuesta, :mensaje, 'registrada'
                FROM tb_comunicaciones c
                WHERE c.origen_modulo = 'usuarios'
                  AND c.origen_entidad = 'usuario_alcance'
                  AND c.origen_entidad_id = :alcance_id
                LIMIT 1
            ");
            $historial->execute([
                ':usuario_id' => $usuarioId,
                ':tipo_respuesta' => $decision === 'aceptar' ? 'aceptacion_asignacion' : 'rechazo_asignacion',
                ':mensaje' => $decision === 'aceptar'
                    ? 'El usuario aceptó la asignación propuesta.'
                    : ('El usuario rechazó la asignación propuesta.' . ($motivo ? ' Motivo: ' . trim($motivo) : '')),
                ':alcance_id' => $alcanceId
            ]);

            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function disable($id)
    {
        return $this->update($id, ['estado' => 'inactivo']);
    }

    public function changePassword($id, $hashedPassword)
    {
        return $this->update($id, ['password' => $hashedPassword]);
    }

    public function filter($search = '', $estado = 'all', $rol = null)
    {
        return $this->filtrar([
            'filtro' => $search,
            'estado' => $estado,
            'rol' => $rol
        ]);
    }

    public function filterUsers($params)
    {
        $filtros = [
            'filtro' => trim((string) ($params['filtro'] ?? '')),
            'estado' => $params['estado'] ?? 'all',
            'rol' => $params['rol'] ?? null,
            'liga' => $params['liga'] ?? null,
            'organismo' => $params['organismo'] ?? null,
            'roles_permitidos' => $params['roles_permitidos'] ?? null
        ];
        $todos = $this->filtrar($filtros);
        $total = count($todos);
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $limite = min(100, max(1, (int) ($params['limite'] ?? 10)));
        return [
            'total' => $total,
            'usuarios' => array_slice($todos, ($pagina - 1) * $limite, $limite)
        ];
    }

    public function countUsers($params)
    {
        $filtros = [
            'filtro' => trim((string) ($params['filtro'] ?? '')),
            'estado' => $params['estado'] ?? 'all',
            'rol' => $params['rol'] ?? null,
            'liga' => $params['liga'] ?? null
        ];
        return count($this->filtrar($filtros));
    }
}
