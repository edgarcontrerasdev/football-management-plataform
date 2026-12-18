<?php

declare(strict_types=1);

require_once __DIR__ . '/../core/Auth.php';
require_once __DIR__ . '/../models/Afiliado.php';
require_once __DIR__ . '/../services/AuthorizationService.php';

final class AfiliacionesController
{
    private PDO $db;
    private AuthorizationService $authorization;
    private Afiliado $afiliadoModel;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->authorization = new AuthorizationService($db);
        $this->afiliadoModel = new Afiliado($db);
    }

    private function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function exigirMetodoPost(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'message' => 'Método no permitido.'], 405);
            return false;
        }
        $token = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!Auth::validateCsrfToken(is_string($token) ? $token : null)) {
            $this->json(['success' => false, 'message' => 'La sesión del formulario expiró. Actualiza la página e inténtalo nuevamente.'], 419);
            return false;
        }
        return true;
    }

    private function equiposDelUsuario(): array
    {
        $rol = Auth::role();
        if ($rol === 'EQUIPO') {
            return array_map('intval', $this->authorization->getScopedEntityIds('equipo') ?? []);
        }
        return [];
    }


    private function ligasVisibles(): array
    {
        $rol = Auth::role();
        if ($rol === 'ADMIN') {
            return array_map('intval', $this->db->query("
                SELECT id FROM tb_ligas WHERE estado = 'activo'
            ")->fetchAll(PDO::FETCH_COLUMN));
        }
        if ($rol === 'LIGA') {
            return array_map('intval', $this->authorization->getScopedEntityIds('liga') ?? []);
        }
        if (in_array($rol, ['ORGANISMO', 'SUPERVISOR'], true)) {
            $organismos = array_map('intval', $this->authorization->getScopedEntityIds('organismo') ?? []);
            if (!$organismos) return [];
            $marks = implode(',', array_fill(0, count($organismos), '?'));
            $stmt = $this->db->prepare("
                SELECT DISTINCT liga_id FROM tb_liga_organismos
                WHERE organismo_id IN ($marks) AND estado = 'activo' AND es_gestor = 1
            ");
            $stmt->execute($organismos);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        if ($rol === 'EQUIPO') {
            $equipos = $this->equiposDelUsuario();
            if (!$equipos) return [];
            $marks = implode(',', array_fill(0, count($equipos), '?'));
            $stmt = $this->db->prepare("
                SELECT DISTINCT lt.liga_id
                FROM tb_liga_equipos le
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE le.equipo_id IN ($marks)
                  AND le.estado_participacion = 'activo'
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
            ");
            $stmt->execute($equipos);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
        return [];
    }

    private function filtrarHistorial(array $afiliado): array
    {
        if (Auth::role() === 'EQUIPO') {
            $equipos = $this->equiposDelUsuario();
            $afiliado['afiliaciones'] = array_values(array_filter(
                $afiliado['afiliaciones'] ?? [],
                static fn(array $item): bool => in_array((int) ($item['equipo_id'] ?? 0), $equipos, true)
            ));
            return $afiliado;
        }

        $ligas = $this->ligasVisibles();
        $afiliado['afiliaciones'] = array_values(array_filter(
            $afiliado['afiliaciones'] ?? [],
            static fn(array $item): bool => in_array((int) ($item['liga_id'] ?? 0), $ligas, true)
        ));
        return $afiliado;
    }

    private function puedeGestionarLiga(int $ligaId): bool
    {
        $rol = Auth::role();
        if ($rol === 'LIGA') {
            return in_array($ligaId, array_map('intval', $this->authorization->getScopedEntityIds('liga') ?? []), true);
        }
        if ($rol === 'ORGANISMO') {
            $organismos = array_map('intval', $this->authorization->getScopedEntityIds('organismo') ?? []);
            if (!$organismos) return false;
            $marks = implode(',', array_fill(0, count($organismos), '?'));
            $stmt = $this->db->prepare("
                SELECT 1 FROM tb_liga_organismos
                WHERE liga_id = ? AND organismo_id IN ($marks)
                  AND estado = 'activo' AND es_gestor = 1 LIMIT 1
            ");
            $stmt->execute(array_merge([$ligaId], $organismos));
            return (bool) $stmt->fetchColumn();
        }
        return false;
    }


    private function organismoGestorId(int $ligaId): ?int
    {
        $stmt = $this->db->prepare("
            SELECT organismo_id
            FROM tb_liga_organismos
            WHERE liga_id = :liga_id AND estado = 'activo' AND es_gestor = 1
            ORDER BY id DESC LIMIT 1
        ");
        $stmt->execute([':liga_id' => $ligaId]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    /**
     * Reutiliza el centro institucional de comunicaciones para avisar a usuarios
     * asignados al equipo, liga u organismo implicados en una autorización.
     */
    private function notificarAutorizacionAfiliacion(
        int $solicitudId,
        int $ligaId,
        int $equipoId,
        array $rolesDestino,
        string $asunto,
        string $mensaje,
        int $usuarioEmisor,
        string $tipo = 'solicitud_preafiliacion'
    ): void {
        $organismoId = $this->organismoGestorId($ligaId);
        $comunicacion = $this->db->prepare("
            INSERT INTO tb_comunicaciones
                (organismo_id, tipo, origen_modulo, origen_entidad, origen_entidad_id,
                 asunto, mensaje, prioridad, requiere_atencion, estado, usuario_emisor_id)
            VALUES
                (:organismo_id, :tipo, 'afiliaciones', 'autorizacion_afiliacion_equipo',
                 :solicitud_id, :asunto, :mensaje, 'normal', 1, 'pendiente', :usuario_emisor_id)
        ");
        $comunicacion->execute([
            ':organismo_id' => $organismoId,
            ':tipo' => $tipo,
            ':solicitud_id' => $solicitudId,
            ':asunto' => $asunto,
            ':mensaje' => $mensaje,
            ':usuario_emisor_id' => $usuarioEmisor
        ]);
        $comunicacionId = (int) $this->db->lastInsertId();

        $conditions = [];
        $params = [];
        $destinos = [];
        $rolesDestino = array_values(array_unique($rolesDestino));
        foreach ($rolesDestino as $i => $rol) {
            if ($rol === 'LIGA') {
                $tipoEntidad = 'liga';
                $entidadId = $ligaId;
            } elseif ($rol === 'ORGANISMO' && $organismoId !== null) {
                $tipoEntidad = 'organismo';
                $entidadId = $organismoId;
            } elseif ($rol === 'EQUIPO') {
                $tipoEntidad = 'equipo';
                $entidadId = $equipoId;
            } else {
                continue;
            }

            $destinos[$rol] = ['tipo' => $tipoEntidad, 'id' => $entidadId];
            $conditions[] = "(ua.tipo_entidad = :tipo_entidad_{$i}
                AND ua.entidad_id = :entidad_id_{$i}
                AND r.clave = :rol_clave_{$i})";
            $params[":tipo_entidad_{$i}"] = $tipoEntidad;
            $params[":entidad_id_{$i}"] = $entidadId;
            $params[":rol_clave_{$i}"] = $rol;
        }

        $usuariosPorRol = [];
        if ($conditions) {
            $stmt = $this->db->prepare("
                SELECT DISTINCT ua.usuario_id, r.clave AS rol_clave
                FROM tb_usuario_alcances ua
                INNER JOIN tb_usuarios u ON u.id = ua.usuario_id AND u.estado = 'activo'
                INNER JOIN tb_roles r ON r.id = u.rol_id AND r.estado = 'activo'
                WHERE ua.estado = 'activo'
                  AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                  AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                  AND (" . implode(' OR ', $conditions) . ")
            ");
            $stmt->execute($params);
            $destinatarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $insertarUsuario = $this->db->prepare("
                INSERT INTO tb_comunicacion_destinatarios
                    (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
                VALUES (:comunicacion_id, 'usuario', :usuario_id, NOW(), 'pendiente')
            ");
            foreach ($destinatarios as $destinatario) {
                $rolDestino = (string) $destinatario['rol_clave'];
                $usuariosPorRol[$rolDestino] = true;
                $insertarUsuario->execute([
                    ':comunicacion_id' => $comunicacionId,
                    ':usuario_id' => (int) $destinatario['usuario_id']
                ]);
            }
        }

        // Si un ámbito no tiene cuentas activas asignadas, conserva el aviso
        // dirigido a la entidad aunque otro ámbito sí tenga usuarios.
        $insertarEntidad = $this->db->prepare("
            INSERT INTO tb_comunicacion_destinatarios
                (comunicacion_id, tipo_destinatario, entidad_id, fecha_envio, estado)
            VALUES (:comunicacion_id, 'entidad', :entidad_id, NOW(), 'pendiente')
        ");
        foreach ($destinos as $rol => $destino) {
            if (isset($usuariosPorRol[$rol])) {
                continue;
            }
            $insertarEntidad->execute([
                ':comunicacion_id' => $comunicacionId,
                ':entidad_id' => (int) $destino['id']
            ]);
        }
    }

    private function notificarUsuarioSolicitante(int $solicitudId, int $usuarioId): void
    {
        if ($usuarioId <= 0) return;
        $stmt = $this->db->prepare("
            INSERT INTO tb_comunicacion_destinatarios
                (comunicacion_id, tipo_destinatario, usuario_id, fecha_envio, estado)
            SELECT c.id, 'usuario', :usuario_insert, NOW(), 'pendiente'
            FROM tb_comunicaciones c
            WHERE c.origen_modulo = 'afiliaciones'
              AND c.origen_entidad = 'autorizacion_afiliacion_equipo'
              AND c.origen_entidad_id = :solicitud_id
              AND c.tipo IN ('respuesta_preafiliacion', 'resultado_afiliacion')
              AND NOT EXISTS (
                  SELECT 1 FROM tb_comunicacion_destinatarios cd
                  WHERE cd.comunicacion_id = c.id
                    AND cd.usuario_id = :usuario_check
              )
            ORDER BY c.id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':usuario_insert' => $usuarioId,
            ':solicitud_id' => $solicitudId,
            ':usuario_check' => $usuarioId
        ]);
    }

    private function cerrarAvisoAutorizacionAfiliacion(int $solicitudId, string $observaciones): void
    {
        $stmt = $this->db->prepare("
            UPDATE tb_comunicacion_destinatarios cd
            INNER JOIN tb_comunicaciones c ON c.id = cd.comunicacion_id
            SET cd.estado = 'atendida',
                cd.fecha_atencion = NOW(),
                cd.observaciones = :observaciones,
                c.estado = 'atendida'
            WHERE c.origen_modulo = 'afiliaciones'
              AND c.origen_entidad = 'autorizacion_afiliacion_equipo'
              AND c.origen_entidad_id = :solicitud_id
        ");
        $stmt->execute([
            ':observaciones' => $observaciones,
            ':solicitud_id' => $solicitudId
        ]);
    }

    /** Pantalla principal del módulo y datos para solicitudes/consentimientos. */
    public function index(): void
    {
        $rol = Auth::role();
        if (!in_array($rol, ['LIGA', 'ORGANISMO', 'EQUIPO', 'SUPERVISOR'], true)) {
            http_response_code(403);
            view('403.php');
            return;
        }

        $participaciones = [];
        $rolesFuncionales = [];
        $pendientes = [];
        $pendientesRevision = [];
        $solicitudesPropias = [];
        $tramitesPendientes = [];

        if (in_array($rol, ['LIGA', 'ORGANISMO', 'SUPERVISOR'], true)) {
            $ligas = $this->ligasVisibles();
            if ($ligas) {
                $marks = implode(',', array_fill(0, count($ligas), '?'));
                $stmt = $this->db->prepare("
                    SELECT le.id AS liga_equipo_id, le.equipo_id, e.nombre AS equipo,
                           l.nombre AS liga, t.temporada
                    FROM tb_liga_equipos le
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE lt.liga_id IN ($marks)
                      AND l.estado = 'activo'
                      AND lt.estado = 'activo' AND t.estado = 'activa' AND t.es_actual = 1
                      AND le.estado_participacion = 'activo'
                    ORDER BY l.nombre, e.nombre
                ");
                $stmt->execute($ligas);
                $participaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $stmtRevision = $this->db->prepare("
                    SELECT au.id, au.equipo_id, au.liga_equipo_id, au.afiliado_id,
                           au.created_at, a.nombres, a.apellido_paterno, a.apellido_materno,
                           rf.nombre AS rol_funcional, e.nombre AS equipo,
                           l.nombre AS liga, t.temporada, l.estado AS estado_liga,
                           le.estado_participacion, lt.estado AS estado_vinculo,
                           t.estado AS estado_temporada, t.es_actual
                    FROM tb_autorizaciones_afiliacion_equipo au
                    INNER JOIN tb_afiliados a ON a.id = au.afiliado_id
                    INNER JOIN tb_roles_funcionales rf ON rf.id = au.rol_id
                    INNER JOIN tb_liga_equipos le ON le.id = au.liga_equipo_id
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE au.estado = 'pendiente'
                      AND au.rol_solicitante = 'EQUIPO'
                      AND lt.liga_id IN ($marks)
                    ORDER BY au.created_at
                ");
                $stmtRevision->execute($ligas);
                $pendientesRevision = $stmtRevision->fetchAll(PDO::FETCH_ASSOC);

                $stmtTramites = $this->db->prepare("
                    SELECT af.id AS afiliacion_id, af.liga_equipo_id, af.afiliado_id,
                           af.estado_afiliacion, af.estado_tramite,
                           a.nombres, a.apellido_paterno, a.apellido_materno,
                           rf.nombre AS rol_funcional, e.nombre AS equipo,
                           l.nombre AS liga, t.temporada, tr.id AS tramite_id, l.estado AS estado_liga,
                           le.estado_participacion, lt.estado AS estado_vinculo,
                           t.estado AS estado_temporada, t.es_actual
                    FROM tb_afiliaciones af
                    INNER JOIN (
                        SELECT afiliacion_id, MAX(id) AS tramite_id
                        FROM tb_tramites_afiliacion
                        WHERE estado = 'en_proceso'
                        GROUP BY afiliacion_id
                    ) ult ON ult.afiliacion_id = af.id
                    INNER JOIN tb_tramites_afiliacion tr ON tr.id = ult.tramite_id
                    INNER JOIN tb_afiliados a ON a.id = af.afiliado_id
                    INNER JOIN tb_roles_funcionales rf ON rf.id = af.rol_id
                    INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE af.estado_afiliacion = 'inactiva'
                      AND af.estado_tramite = 'en_proceso'
                      AND lt.liga_id IN ($marks)
                    ORDER BY tr.fecha_inicio, af.id
                ");
                $stmtTramites->execute($ligas);
                $tramitesPendientes = $stmtTramites->fetchAll(PDO::FETCH_ASSOC);
            }

            $rolesFuncionales = $this->db->query("
                SELECT id, nombre FROM tb_roles_funcionales
                WHERE estado = 'activo' ORDER BY nombre
            ")->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $ids = $this->equiposDelUsuario();
            if ($ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $stmtParticipaciones = $this->db->prepare("
                    SELECT le.id AS liga_equipo_id, le.equipo_id, e.nombre AS equipo,
                           l.nombre AS liga, t.temporada
                    FROM tb_liga_equipos le
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE le.equipo_id IN ($marks)
                      AND le.estado_participacion = 'activo'
                      AND lt.estado = 'activo'
                      AND t.estado = 'activa'
                      AND t.es_actual = 1
                    ORDER BY l.nombre, t.temporada
                ");
                $stmtParticipaciones->execute($ids);
                $participaciones = $stmtParticipaciones->fetchAll(PDO::FETCH_ASSOC);
                $rolesFuncionales = $this->db->query("
                    SELECT id, nombre FROM tb_roles_funcionales
                    WHERE estado = 'activo' ORDER BY nombre
                ")->fetchAll(PDO::FETCH_ASSOC);
                $stmt = $this->db->prepare("
                    SELECT au.id, au.rol_solicitante, au.created_at,
                           a.nombres, a.apellido_paterno, a.apellido_materno,
                           rf.nombre AS rol_funcional, l.nombre AS liga,
                           t.temporada, au.afiliado_id, l.estado AS estado_liga,
                           le.estado_participacion, lt.estado AS estado_vinculo,
                           t.estado AS estado_temporada, t.es_actual
                    FROM tb_autorizaciones_afiliacion_equipo au
                    INNER JOIN tb_afiliados a ON a.id = au.afiliado_id
                    INNER JOIN tb_roles_funcionales rf ON rf.id = au.rol_id
                    INNER JOIN tb_liga_equipos le ON le.id = au.liga_equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE au.estado = 'pendiente'
                      AND au.rol_solicitante IN ('LIGA', 'ORGANISMO', 'SUPERVISOR')
                      AND au.equipo_id IN ($marks)
                    ORDER BY au.created_at
                ");
                $stmt->execute($ids);
                $pendientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $stmtPropias = $this->db->prepare("
                    SELECT au.id, au.estado, au.rol_solicitante, au.motivo_respuesta, au.created_at,
                           a.nombres, a.apellido_paterno, a.apellido_materno,
                           rf.nombre AS rol_funcional, l.nombre AS liga,
                           t.temporada, e.nombre AS equipo,
                           af.estado_afiliacion, af.estado_tramite
                    FROM tb_autorizaciones_afiliacion_equipo au
                    INNER JOIN tb_afiliados a ON a.id = au.afiliado_id
                    INNER JOIN tb_roles_funcionales rf ON rf.id = au.rol_id
                    LEFT JOIN tb_afiliaciones af ON af.id = au.afiliacion_id
                    INNER JOIN tb_liga_equipos le ON le.id = au.liga_equipo_id
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE au.equipo_id IN ($marks)
                      AND (au.estado <> 'pendiente' OR au.rol_solicitante = 'EQUIPO')
                    ORDER BY au.created_at DESC
                ");
                $stmtPropias->execute($ids);
                $solicitudesPropias = $stmtPropias->fetchAll(PDO::FETCH_ASSOC);

                $stmtTramites = $this->db->prepare("
                    SELECT af.id AS afiliacion_id, af.estado_afiliacion, af.estado_tramite,
                           a.nombres, a.apellido_paterno, a.apellido_materno,
                           rf.nombre AS rol_funcional, e.nombre AS equipo,
                           l.nombre AS liga, t.temporada, tr.id AS tramite_id, l.estado AS estado_liga
                    FROM tb_afiliaciones af
                    INNER JOIN (
                        SELECT afiliacion_id, MAX(id) AS tramite_id
                        FROM tb_tramites_afiliacion
                        WHERE estado = 'en_proceso'
                        GROUP BY afiliacion_id
                    ) ult ON ult.afiliacion_id = af.id
                    INNER JOIN tb_tramites_afiliacion tr ON tr.id = ult.tramite_id
                    INNER JOIN tb_afiliados a ON a.id = af.afiliado_id
                    INNER JOIN tb_roles_funcionales rf ON rf.id = af.rol_id
                    INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
                    INNER JOIN tb_equipos e ON e.id = le.equipo_id
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE le.equipo_id IN ($marks)
                      AND af.estado_tramite = 'en_proceso'
                    ORDER BY tr.fecha_inicio, af.id
                ");
                $stmtTramites->execute($ids);
                $tramitesPendientes = $stmtTramites->fetchAll(PDO::FETCH_ASSOC);
            }
        }

        if ($rol === 'SUPERVISOR') {
            $stmtPropias = $this->db->prepare("
                SELECT au.id, au.estado, au.rol_solicitante, au.motivo_respuesta, au.created_at,
                       a.nombres, a.apellido_paterno, a.apellido_materno,
                       rf.nombre AS rol_funcional, l.nombre AS liga,
                       t.temporada, e.nombre AS equipo,
                       af.estado_afiliacion, af.estado_tramite
                FROM tb_autorizaciones_afiliacion_equipo au
                INNER JOIN tb_afiliados a ON a.id = au.afiliado_id
                INNER JOIN tb_roles_funcionales rf ON rf.id = au.rol_id
                LEFT JOIN tb_afiliaciones af ON af.id = au.afiliacion_id
                INNER JOIN tb_liga_equipos le ON le.id = au.liga_equipo_id
                INNER JOIN tb_equipos e ON e.id = le.equipo_id
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE au.usuario_solicitante_id = :usuario_id
                  AND au.rol_solicitante = 'SUPERVISOR'
                ORDER BY au.created_at DESC
            ");
            $stmtPropias->execute([':usuario_id' => (int) Auth::id()]);
            $solicitudesPropias = $stmtPropias->fetchAll(PDO::FETCH_ASSOC);
        }

        view('pages.afiliaciones.index.php', [
            'participaciones' => $participaciones,
            'rolesFuncionales' => $rolesFuncionales,
            'pendientes' => $pendientes,
            'pendientesRevision' => $pendientesRevision,
            'solicitudesPropias' => $solicitudesPropias,
            'tramitesPendientes' => $tramitesPendientes,
            'rolActual' => $rol
        ]);
    }

    /** Limita consultas repetitivas por usuario y sesión. */
    private function limitarBusquedas(): bool
    {
        $usuarioId = Auth::id();
        $clave = 'afec_busquedas_afiliados_' . (int) $usuarioId;
        $ahora = time();
        $intentos = $_SESSION[$clave] ?? [];
        if (!is_array($intentos)) $intentos = [];

        $intentos = array_values(array_filter(
            $intentos,
            static fn($marca): bool => is_int($marca) && $marca > ($ahora - 60)
        ));

        if (count($intentos) >= 20) {
            header('Retry-After: 60');
            header('Cache-Control: no-store');
            $this->json(['success' => false, 'message' => 'Has realizado demasiadas búsquedas. Espera un minuto e inténtalo de nuevo.'], 429);
            return false;
        }

        $intentos[] = $ahora;
        $_SESSION[$clave] = $intentos;
        return true;
    }

    /** Búsqueda protegida por CURP/NUI o nombre. */
    public function buscar(): void
    {
        header('Cache-Control: no-store');
        if (!in_array(Auth::role(), ['LIGA', 'ORGANISMO', 'EQUIPO', 'SUPERVISOR'], true) || !$this->ligasVisibles()) {
            $this->json(['success' => false, 'message' => 'No tienes un ámbito de equipo o liga autorizado para consultar el padrón de afiliados.'], 403);
            return;
        }
        if (!$this->limitarBusquedas()) return;

        try {
            $tipo = strtoupper(trim((string) ($_GET['tipo'] ?? '')));
            $valor = trim((string) ($_GET['valor'] ?? ''));
            if ($valor === '' || mb_strlen($valor) > 100) {
                $this->json(['success' => false, 'message' => 'El dato de búsqueda está vacío o supera la longitud permitida.'], 422);
                return;
            }

            if (in_array($tipo, ['CURP', 'NUI'], true)) {
                $resultado = $this->afiliadoModel->buscarPorIdentificador(
                    $tipo,
                    $valor,
                    $this->ligasVisibles(),
                    Auth::role() === 'EQUIPO' ? $this->equiposDelUsuario() : []
                );
                $this->json(['success' => true, 'resultados' => $resultado ? [$this->filtrarHistorial($resultado)] : []]);
                return;
            }
            if ($tipo !== 'NOMBRE') {
                $this->json(['success' => false, 'message' => 'Tipo de búsqueda no válido.'], 422);
                return;
            }

            if (mb_strlen(trim(preg_replace('/\\s+/', ' ', $valor))) < 3) {
                $this->json(['success' => false, 'message' => 'Escribe al menos tres caracteres para buscar por nombre.'], 422);
                return;
            }

            $resultados = array_map([$this, 'filtrarHistorial'], $this->afiliadoModel->buscarPorNombre(
                $valor,
                20,
                $this->ligasVisibles(),
                Auth::role() === 'EQUIPO' ? $this->equiposDelUsuario() : []
            ));
            $this->json(['success' => true, 'resultados' => $resultados]);
        } catch (InvalidArgumentException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (PDOException $e) {
            error_log('AfiliacionesController::buscar: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible completar la búsqueda.'], 500);
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Configura AFEC_IDENTIFIER_ENCRYPTION_KEY') === 0) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 503);
                return;
            }
            error_log('AfiliacionesController::buscar: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible completar la búsqueda.'], 500);
        } catch (Throwable $e) {
            error_log('AfiliacionesController::buscar: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible completar la búsqueda.'], 500);
        }
    }

    /** Solicita consentimiento del equipo antes de crear la afiliación. */
    /** Solicita una preafiliación; el equipo la inicia o autoriza la propuesta del gestor. */
    public function solicitar(): void
    {
        if (!$this->exigirMetodoPost()) return;

        $rolSolicitante = Auth::role();
        if (!in_array($rolSolicitante, ['LIGA', 'ORGANISMO', 'EQUIPO', 'SUPERVISOR'], true)) {
            $this->json(['success' => false, 'message' => 'Tu rol no puede iniciar este trámite.'], 403);
            return;
        }

        $ligaEquipoId = (int) ($_POST['liga_equipo_id'] ?? 0);
        $afiliadoId = (int) ($_POST['afiliado_id'] ?? 0);
        $rolId = (int) ($_POST['rol_id'] ?? 0);
        if ($ligaEquipoId <= 0 || $afiliadoId <= 0 || $rolId <= 0) {
            $this->json(['success' => false, 'message' => 'Faltan datos para generar la solicitud.'], 422);
            return;
        }

        try {
            $this->db->beginTransaction();

            $bloqueoAfiliado = $this->db->prepare("
                SELECT id FROM tb_afiliados
                WHERE id = :id AND estado = 'activo'
                FOR UPDATE
            ");
            $bloqueoAfiliado->execute([':id' => $afiliadoId]);
            if (!$bloqueoAfiliado->fetchColumn()) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'El afiliado no existe o ya no está disponible.'], 422);
                return;
            }

            $stmt = $this->db->prepare("
                SELECT le.id, le.equipo_id, lt.liga_id,
                       lt.estado AS estado_temporada, t.estado AS estado_general
                FROM tb_liga_equipos le
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE le.id = :id
                  AND le.estado_participacion = 'activo'
                  AND lt.estado = 'activo'
                  AND t.estado = 'activa'
                  AND t.es_actual = 1
                  AND l.estado = 'activo'
                LIMIT 1 FOR UPDATE
            ");
            $stmt->execute([':id' => $ligaEquipoId]);
            $participacion = $stmt->fetch(PDO::FETCH_ASSOC);

            $autorizado = false;
            if ($participacion) {
                $autorizado = match ($rolSolicitante) {
                    'EQUIPO' => in_array((int) $participacion['equipo_id'], $this->equiposDelUsuario(), true),
                    'SUPERVISOR' => $this->authorization->hasScope('liga', (int) $participacion['liga_id']),
                    default => $this->puedeGestionarLiga((int) $participacion['liga_id'])
                };
            }
            if (!$participacion || !$autorizado) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'No puedes tramitar afiliaciones para esta participación o temporada.'], 403);
                return;
            }

            $rol = $this->db->prepare("
                SELECT id FROM tb_roles_funcionales
                WHERE id = :id AND estado = 'activo'
                FOR UPDATE
            ");
            $rol->execute([':id' => $rolId]);
            if (!$rol->fetchColumn()) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'El rol funcional no está disponible.'], 422);
                return;
            }

            $existente = $this->db->prepare("
                SELECT id
                FROM tb_afiliaciones
                WHERE afiliado_id = :afiliado
                  AND liga_equipo_id = :participacion
                  AND rol_id = :rol
                  AND (estado_afiliacion = 'activa' OR estado_tramite = 'en_proceso')
                LIMIT 1
            ");
            $existente->execute([
                ':afiliado' => $afiliadoId,
                ':participacion' => $ligaEquipoId,
                ':rol' => $rolId
            ]);
            if ($existente->fetchColumn()) {
                $this->db->rollBack();
                $this->json([
                    'success' => false,
                    'message' => 'Esta persona ya tiene una afiliación activa o un trámite en proceso para ese rol y participación.'
                ], 409);
                return;
            }

            $insert = $this->db->prepare("
                INSERT INTO tb_autorizaciones_afiliacion_equipo
                    (equipo_id, liga_equipo_id, afiliado_id, rol_id,
                     usuario_solicitante_id, rol_solicitante, estado)
                VALUES (:equipo, :participacion, :afiliado, :rol,
                        :usuario, :rol_usuario, 'pendiente')
            ");
            $insert->execute([
                ':equipo' => (int) $participacion['equipo_id'],
                ':participacion' => $ligaEquipoId,
                ':afiliado' => $afiliadoId,
                ':rol' => $rolId,
                ':usuario' => (int) Auth::id(),
                ':rol_usuario' => $rolSolicitante
            ]);
            $solicitudId = (int) $this->db->lastInsertId();

            if ($rolSolicitante === 'EQUIPO') {
                $this->notificarAutorizacionAfiliacion(
                    $solicitudId,
                    (int) $participacion['liga_id'],
                    (int) $participacion['equipo_id'],
                    ['LIGA', 'ORGANISMO'],
                    'Solicitud de preafiliación de equipo',
                    'El equipo solicita iniciar la preafiliación de un jugador. Revisa los datos y aprueba o rechaza el trámite.',
                    (int) Auth::id()
                );
            } else {
                $this->notificarAutorizacionAfiliacion(
                    $solicitudId,
                    (int) $participacion['liga_id'],
                    (int) $participacion['equipo_id'],
                    ['EQUIPO'],
                    'Solicitud de autorización de preafiliación',
                    'La liga, el organismo o su supervisor solicita tu autorización para iniciar el trámite de preafiliación de una persona a tu equipo.',
                    (int) Auth::id()
                );
            }

            $this->db->commit();
            $mensaje = $rolSolicitante === 'EQUIPO'
                ? 'La solicitud de preafiliación fue enviada a la liga y al organismo gestor para su revisión.'
                : 'La solicitud fue enviada al equipo para que autorice el inicio del trámite.';
            $this->json(['success' => true, 'message' => $mensaje, 'solicitud_id' => $solicitudId], 201);
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if ($e->getCode() === '23000') {
                $this->json(['success' => false, 'message' => 'Ya existe una solicitud pendiente para esta persona, participación y rol.'], 409);
                return;
            }
            error_log('AfiliacionesController::solicitar: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible registrar la solicitud.'], 500);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('AfiliacionesController::solicitar: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible registrar la solicitud.'], 500);
        }
    }

    /** Liga u organismo resuelve una preafiliación iniciada por el equipo. */
    public function resolverSolicitudEquipo(): void
    {
        if (!$this->exigirMetodoPost()) return;
        if (!in_array(Auth::role(), ['LIGA', 'ORGANISMO'], true)) {
            $this->json(['success' => false, 'message' => 'Solo la liga o el organismo gestor puede revisar esta solicitud.'], 403);
            return;
        }

        $solicitudId = (int) ($_POST['solicitud_id'] ?? 0);
        $decision = trim((string) ($_POST['decision'] ?? ''));
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if ($solicitudId <= 0 || !in_array($decision, ['aprobar', 'rechazar'], true)) {
            $this->json(['success' => false, 'message' => 'Solicitud o decisión inválida.'], 422);
            return;
        }
        if ($decision === 'rechazar' && $motivo === '') {
            $this->json(['success' => false, 'message' => 'Indica el motivo del rechazo.'], 422);
            return;
        }
        if (mb_strlen($motivo) > 255) {
            $this->json(['success' => false, 'message' => 'El motivo no puede superar 255 caracteres.'], 422);
            return;
        }

        $this->db->beginTransaction();
        try {
            $referencia = $this->db->prepare("
                SELECT afiliado_id
                FROM tb_autorizaciones_afiliacion_equipo
                WHERE id = :id AND rol_solicitante = 'EQUIPO'
            ");
            $referencia->execute([':id' => $solicitudId]);
            $afiliadoId = (int) $referencia->fetchColumn();
            if ($afiliadoId <= 0) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La solicitud no existe o no fue iniciada por un equipo.'], 404);
                return;
            }

            $bloqueo = $this->db->prepare("SELECT id FROM tb_afiliados WHERE id = :id FOR UPDATE");
            $bloqueo->execute([':id' => $afiliadoId]);
            if (!$bloqueo->fetchColumn()) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La persona asociada ya no existe.'], 409);
                return;
            }

            $stmt = $this->db->prepare("
                SELECT au.*, le.estado_participacion,
                       lt.liga_id, lt.estado AS estado_vinculo,
                       t.estado AS estado_temporada, t.es_actual, l.estado AS estado_liga
                FROM tb_autorizaciones_afiliacion_equipo au
                INNER JOIN tb_liga_equipos le ON le.id = au.liga_equipo_id
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                WHERE au.id = :id AND au.rol_solicitante = 'EQUIPO'
                FOR UPDATE
            ");
            $stmt->execute([':id' => $solicitudId]);
            $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
            if (
                !$solicitud
                || $solicitud['estado'] !== 'pendiente'
                || !$this->puedeGestionarLiga((int) $solicitud['liga_id'])
            ) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La solicitud no existe, ya fue atendida o está fuera de tu ámbito.'], 403);
                return;
            }

            $participacionVigente = $solicitud['estado_participacion'] === 'activo'
                && $solicitud['estado_vinculo'] === 'activo'
                && $solicitud['estado_temporada'] === 'activa'
                && $solicitud['estado_liga'] === 'activo'
                && (int) $solicitud['es_actual'] === 1;
            if ($decision === 'aprobar' && !$participacionVigente) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La participación o temporada dejó de estar vigente. Solo puedes cerrar la solicitud con rechazo.'], 409);
                return;
            }

            $afiliacionId = null;
            if ($decision === 'aprobar') {
                $duplicada = $this->db->prepare("
                    SELECT id FROM tb_afiliaciones
                    WHERE afiliado_id = :afiliado AND liga_equipo_id = :participacion
                      AND rol_id = :rol
                      AND (estado_afiliacion = 'activa' OR estado_tramite = 'en_proceso')
                    LIMIT 1 FOR UPDATE
                ");
                $duplicada->execute([
                    ':afiliado' => $afiliadoId,
                    ':participacion' => (int) $solicitud['liga_equipo_id'],
                    ':rol' => (int) $solicitud['rol_id']
                ]);
                $existente = $duplicada->fetchColumn();
                if ($existente) {
                    $afiliacionId = (int) $existente;
                } else {
                    $crear = $this->db->prepare("
                        INSERT INTO tb_afiliaciones
                            (afiliado_id, liga_equipo_id, rol_id, estado_afiliacion, estado_tramite, fecha_inicio)
                        VALUES (:afiliado, :participacion, :rol, 'inactiva', 'en_proceso', CURDATE())
                    ");
                    $crear->execute([
                        ':afiliado' => $afiliadoId,
                        ':participacion' => (int) $solicitud['liga_equipo_id'],
                        ':rol' => (int) $solicitud['rol_id']
                    ]);
                    $afiliacionId = (int) $this->db->lastInsertId();

                    $tramite = $this->db->prepare("
                        INSERT INTO tb_tramites_afiliacion
                            (afiliacion_id, tipo, estado, fecha_inicio, usuario_recepcion_id)
                        VALUES (:afiliacion, 'alta', 'en_proceso', NOW(), :usuario)
                    ");
                    $tramite->execute([
                        ':afiliacion' => $afiliacionId,
                        ':usuario' => (int) Auth::id()
                    ]);
                    $tramiteId = (int) $this->db->lastInsertId();
                    $historial = $this->db->prepare("
                        INSERT INTO tb_tramite_afiliacion_historial
                            (tramite_id, estado_anterior, estado_nuevo, fecha, usuario_id, motivo)
                        VALUES (:tramite, NULL, 'en_proceso', NOW(), :usuario, 'Solicitud de preafiliación aprobada por el responsable institucional')
                    ");
                    $historial->execute([
                        ':tramite' => $tramiteId,
                        ':usuario' => (int) Auth::id()
                    ]);
                }
            }

            $estado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
            $actualizar = $this->db->prepare("
                UPDATE tb_autorizaciones_afiliacion_equipo
                SET estado = :estado, usuario_respuesta_id = :usuario,
                    fecha_respuesta = NOW(), motivo_respuesta = :motivo,
                    afiliacion_id = :afiliacion
                WHERE id = :id AND estado = 'pendiente'
            ");
            $actualizar->execute([
                ':estado' => $estado,
                ':usuario' => (int) Auth::id(),
                ':motivo' => $motivo !== '' ? $motivo : null,
                ':afiliacion' => $afiliacionId,
                ':id' => $solicitudId
            ]);

            $mensaje = $decision === 'aprobar'
                ? 'La solicitud de preafiliación fue aprobada. La afiliación quedó inactiva y pendiente de revisión institucional.'
                : 'La solicitud de preafiliación fue rechazada.' . ($motivo !== '' ? ' Motivo: ' . $motivo : '');
            $this->cerrarAvisoAutorizacionAfiliacion($solicitudId, $mensaje);
            $this->notificarAutorizacionAfiliacion(
                $solicitudId,
                (int) $solicitud['liga_id'],
                (int) $solicitud['equipo_id'],
                ['EQUIPO'],
                'Respuesta a la solicitud de preafiliación',
                $mensaje,
                (int) Auth::id(),
                'respuesta_preafiliacion'
            );
            $this->notificarUsuarioSolicitante(
                $solicitudId,
                (int) $solicitud['usuario_solicitante_id']
            );

            $this->db->commit();
            $this->json([
                'success' => true,
                'message' => $decision === 'aprobar'
                    ? 'Preafiliación aprobada. La afiliación quedó pendiente de revisión final.'
                    : 'Preafiliación rechazada y notificada al equipo.'
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('AfiliacionesController::resolverSolicitudEquipo: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible resolver la solicitud.'], 500);
        }
    }

    public function responder(): void
    {
        if (!$this->exigirMetodoPost()) return;
        if (Auth::role() !== 'EQUIPO') {
            $this->json(['success' => false, 'message' => 'Solo el equipo puede responder esta solicitud.'], 403);
            return;
        }
        $solicitudId = (int) ($_POST['solicitud_id'] ?? 0);
        $decision = (string) ($_POST['decision'] ?? '');
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if ($solicitudId <= 0 || !in_array($decision, ['aprobar', 'rechazar'], true)) {
            $this->json(['success' => false, 'message' => 'Solicitud o decisión inválida.'], 422);
            return;
        }

        $this->db->beginTransaction();
        try {
            // Leer primero la persona para tomar los bloqueos siempre en el
            // mismo orden que solicitar(): afiliado y después autorización.
            $referencia = $this->db->prepare("
                SELECT afiliado_id
                FROM tb_autorizaciones_afiliacion_equipo
                WHERE id = :id
            ");
            $referencia->execute([':id' => $solicitudId]);
            $afiliadoBloqueoId = (int) $referencia->fetchColumn();
            if ($afiliadoBloqueoId <= 0) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La solicitud no existe.'], 404);
                return;
            }

            $bloqueoAfiliado = $this->db->prepare("
                SELECT id FROM tb_afiliados WHERE id = :id FOR UPDATE
            ");
            $bloqueoAfiliado->execute([':id' => $afiliadoBloqueoId]);
            if (!$bloqueoAfiliado->fetchColumn()) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La persona asociada a la solicitud ya no existe.'], 409);
                return;
            }

            $stmt = $this->db->prepare("
                SELECT au.*
                FROM tb_autorizaciones_afiliacion_equipo au
                WHERE au.id = :id
                  AND au.rol_solicitante IN ('LIGA', 'ORGANISMO', 'SUPERVISOR')
                FOR UPDATE
            ");
            $stmt->execute([':id' => $solicitudId]);
            $solicitud = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$solicitud || $solicitud['estado'] !== 'pendiente'
                || !in_array((int) $solicitud['equipo_id'], $this->equiposDelUsuario(), true)) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La solicitud no existe, ya fue atendida o no pertenece a tu equipo.'], 403);
                return;
            }

            if ($decision === 'rechazar' && $motivo === '') {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'Indica el motivo del rechazo.'], 422);
                return;
            }
            if (mb_strlen($motivo) > 255) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'El motivo no puede superar 255 caracteres.'], 422);
                return;
            }

            $nuevoEstado = $decision === 'aprobar' ? 'aprobada' : 'rechazada';
            $afiliacionId = null;
            if ($decision === 'aprobar') {
                $vigencia = $this->db->prepare("
                    SELECT 1 FROM tb_liga_equipos le
                    INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                    INNER JOIN tb_ligas l ON l.id = lt.liga_id
                    INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                    WHERE le.id = :participacion AND le.equipo_id = :equipo
                      AND le.estado_participacion = 'activo'
                      AND lt.estado = 'activo' AND t.estado = 'activa' AND t.es_actual = 1
                      AND l.estado = 'activo'
                    LIMIT 1
                    FOR UPDATE
                ");
                $vigencia->execute([':participacion' => $solicitud['liga_equipo_id'], ':equipo' => $solicitud['equipo_id']]);
                if (!$vigencia->fetchColumn()) {
                    $this->db->rollBack();
                    $this->json(['success' => false, 'message' => 'La participación o temporada ya no está activa.'], 409);
                    return;
                }

                $duplicada = $this->db->prepare("
                    SELECT id FROM tb_afiliaciones
                    WHERE afiliado_id = :afiliado AND liga_equipo_id = :participacion
                      AND rol_id = :rol
                      AND (estado_afiliacion = 'activa' OR estado_tramite = 'en_proceso')
                    LIMIT 1
                ");
                $duplicada->execute([':afiliado' => $solicitud['afiliado_id'], ':participacion' => $solicitud['liga_equipo_id'], ':rol' => $solicitud['rol_id']]);
                $existente = $duplicada->fetchColumn();
                if ($existente) {
                    $afiliacionId = (int) $existente;
                } else {
                    $crear = $this->db->prepare("
                        INSERT INTO tb_afiliaciones
                            (afiliado_id, liga_equipo_id, rol_id, estado_afiliacion, estado_tramite, fecha_inicio)
                        VALUES (:afiliado, :participacion, :rol, 'inactiva', 'en_proceso', CURDATE())
                    ");
                    $crear->execute([
                        ':afiliado' => $solicitud['afiliado_id'],
                        ':participacion' => $solicitud['liga_equipo_id'],
                        ':rol' => $solicitud['rol_id']
                    ]);
                    $afiliacionId = (int) $this->db->lastInsertId();
                    $tramite = $this->db->prepare("
                        INSERT INTO tb_tramites_afiliacion (afiliacion_id, tipo, estado, fecha_inicio, usuario_recepcion_id)
                        VALUES (:afiliacion, 'alta', 'en_proceso', NOW(), :usuario)
                    ");
                    $tramite->execute([':afiliacion' => $afiliacionId, ':usuario' => Auth::id()]);
                    $tramiteId = (int) $this->db->lastInsertId();
                    $historial = $this->db->prepare("
                        INSERT INTO tb_tramite_afiliacion_historial
                            (tramite_id, estado_anterior, estado_nuevo, fecha, usuario_id, motivo)
                        VALUES (:tramite, NULL, 'en_proceso', NOW(), :usuario, 'Autorizado por el equipo titular')
                    ");
                    $historial->execute([':tramite' => $tramiteId, ':usuario' => Auth::id()]);
                }
            }

            $actualizar = $this->db->prepare("
                UPDATE tb_autorizaciones_afiliacion_equipo
                SET estado = :estado, usuario_respuesta_id = :usuario,
                    fecha_respuesta = NOW(), motivo_respuesta = :motivo,
                    afiliacion_id = :afiliacion
                WHERE id = :id AND estado = 'pendiente'
            ");
            $actualizar->execute([
                ':estado' => $nuevoEstado,
                ':usuario' => Auth::id(),
                ':motivo' => $motivo !== '' ? $motivo : null,
                ':afiliacion' => $afiliacionId,
                ':id' => $solicitudId
            ]);

            $ligaStmt = $this->db->prepare("
                SELECT lt.liga_id FROM tb_liga_equipos le
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                WHERE le.id = :id
            ");
            $ligaStmt->execute([':id' => (int) $solicitud['liga_equipo_id']]);
            $ligaId = (int) $ligaStmt->fetchColumn();
            $rolDestino = (string) $solicitud['rol_solicitante'];
            $mensajeRespuesta = $decision === 'aprobar'
                ? 'El equipo autorizó el inicio del trámite. La afiliación quedó inactiva y pendiente de revisión institucional.'
                : 'El equipo rechazó la solicitud de preafiliación.' . ($motivo !== '' ? ' Motivo: ' . $motivo : '');
            $this->cerrarAvisoAutorizacionAfiliacion($solicitudId, $mensajeRespuesta);
            $this->notificarAutorizacionAfiliacion(
                $solicitudId,
                $ligaId,
                (int) $solicitud['equipo_id'],
                [$rolDestino],
                'Respuesta del equipo a la preafiliación',
                $mensajeRespuesta,
                (int) Auth::id(),
                'respuesta_preafiliacion'
            );
            $this->notificarUsuarioSolicitante(
                $solicitudId,
                (int) $solicitud['usuario_solicitante_id']
            );

            $this->db->commit();
            $this->json([
                'success' => true,
                'message' => $decision === 'aprobar'
                    ? 'Autorización registrada. El trámite quedó pendiente de revisión institucional.'
                    : 'Solicitud rechazada y notificada al solicitante.'
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('AfiliacionesController::responder: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible procesar la respuesta.'], 500);
        }
    }

    /** Revisión final de una preafiliación: activa oficialmente o rechaza el trámite. */
    public function resolverTramiteAfiliacion(): void
    {
        if (!$this->exigirMetodoPost()) return;
        if (!in_array(Auth::role(), ['LIGA', 'ORGANISMO'], true)) {
            $this->json(['success' => false, 'message' => 'Solo la liga o el organismo gestor puede resolver la afiliación.'], 403);
            return;
        }

        $afiliacionId = (int) ($_POST['afiliacion_id'] ?? 0);
        $decision = trim((string) ($_POST['decision'] ?? ''));
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if ($afiliacionId <= 0 || !in_array($decision, ['activar', 'rechazar'], true)) {
            $this->json(['success' => false, 'message' => 'Afiliación o decisión inválida.'], 422);
            return;
        }
        if ($decision === 'rechazar' && $motivo === '') {
            $this->json(['success' => false, 'message' => 'Indica el motivo del rechazo.'], 422);
            return;
        }
        // tb_tramite_afiliacion_historial.motivo admite 255 caracteres.
        if (mb_strlen($motivo) > 255) {
            $this->json(['success' => false, 'message' => 'El motivo no puede superar 255 caracteres.'], 422);
            return;
        }

        $this->db->beginTransaction();
        try {
            $referencia = $this->db->prepare("
                SELECT afiliado_id FROM tb_afiliaciones WHERE id = :id
            ");
            $referencia->execute([':id' => $afiliacionId]);
            $afiliadoId = (int) $referencia->fetchColumn();
            if ($afiliadoId <= 0) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La afiliación no existe.'], 404);
                return;
            }

            $bloqueo = $this->db->prepare("SELECT id FROM tb_afiliados WHERE id = :id FOR UPDATE");
            $bloqueo->execute([':id' => $afiliadoId]);
            if (!$bloqueo->fetchColumn()) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La persona asociada ya no existe.'], 409);
                return;
            }

            $stmt = $this->db->prepare("
                SELECT af.*, le.equipo_id, le.estado_participacion,
                       lt.liga_id, lt.estado AS estado_vinculo,
                       l.estado AS estado_liga,
                       t.estado AS estado_temporada, t.es_actual,
                       tr.id AS tramite_id, tr.estado AS tramite_estado,
                       e.nombre AS equipo
                FROM tb_afiliaciones af
                INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
                INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                INNER JOIN tb_ligas l ON l.id = lt.liga_id
                INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
                INNER JOIN tb_equipos e ON e.id = le.equipo_id
                INNER JOIN (
                    SELECT afiliacion_id, MAX(id) AS tramite_id
                    FROM tb_tramites_afiliacion
                    WHERE estado = 'en_proceso'
                    GROUP BY afiliacion_id
                ) ult ON ult.afiliacion_id = af.id
                INNER JOIN tb_tramites_afiliacion tr ON tr.id = ult.tramite_id
                WHERE af.id = :id
                FOR UPDATE
            ");
            $stmt->execute([':id' => $afiliacionId]);
            $afiliacion = $stmt->fetch(PDO::FETCH_ASSOC);
            if (
                !$afiliacion
                || $afiliacion['estado_afiliacion'] !== 'inactiva'
                || $afiliacion['estado_tramite'] !== 'en_proceso'
                || $afiliacion['tramite_estado'] !== 'en_proceso'
                || !$this->puedeGestionarLiga((int) $afiliacion['liga_id'])
            ) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La afiliación no está pendiente o está fuera de tu ámbito.'], 403);
                return;
            }

            $participacionVigente = $afiliacion['estado_participacion'] === 'activo'
                && $afiliacion['estado_vinculo'] === 'activo'
                && $afiliacion['estado_temporada'] === 'activa'
                && $afiliacion['estado_liga'] === 'activo'
                && (int) $afiliacion['es_actual'] === 1;
            if ($decision === 'activar' && !$participacionVigente) {
                $this->db->rollBack();
                $this->json(['success' => false, 'message' => 'La participación o temporada ya no está vigente. Solo puedes cerrar el trámite con rechazo.'], 409);
                return;
            }

            $activar = $decision === 'activar';
            $nuevoEstadoAfiliacion = $activar ? 'activa' : 'inactiva';
            $nuevoEstadoTramite = $activar ? 'finalizado' : 'rechazado';
            $actualizarAfiliacion = $this->db->prepare("
                UPDATE tb_afiliaciones
                SET estado_afiliacion = :estado_afiliacion,
                    estado_tramite = :estado_tramite,
                    fecha_inicio = CASE WHEN :activar = 1 THEN CURDATE() ELSE fecha_inicio END,
                    observaciones = CASE
                        WHEN :motivo_condition IS NULL THEN observaciones
                        ELSE CONCAT(COALESCE(observaciones, ''), '\\n', :motivo_append)
                    END
                WHERE id = :id
                  AND estado_afiliacion = 'inactiva'
                  AND estado_tramite = 'en_proceso'
            ");
            $actualizarAfiliacion->execute([
                ':estado_afiliacion' => $nuevoEstadoAfiliacion,
                ':estado_tramite' => $nuevoEstadoTramite,
                ':activar' => $activar ? 1 : 0,
                ':motivo_condition' => $motivo !== '' ? $motivo : null,
                ':motivo_append' => $motivo !== '' ? $motivo : null,
                ':id' => $afiliacionId
            ]);

            $actualizarTramite = $this->db->prepare("
                UPDATE tb_tramites_afiliacion
                SET estado = :estado, fecha_revision = NOW(),
                    fecha_resolucion = NOW(), usuario_revision_id = :usuario_revision,
                    usuario_resolucion_id = :usuario_resolucion,
                    observaciones = :observaciones
                WHERE id = :id AND estado = 'en_proceso'
            ");
            $actualizarTramite->execute([
                ':estado' => $nuevoEstadoTramite,
                ':usuario_revision' => (int) Auth::id(),
                ':usuario_resolucion' => (int) Auth::id(),
                ':observaciones' => $motivo !== '' ? $motivo : ($activar ? 'Afiliación validada por el responsable institucional.' : null),
                ':id' => (int) $afiliacion['tramite_id']
            ]);

            $historial = $this->db->prepare("
                INSERT INTO tb_tramite_afiliacion_historial
                    (tramite_id, estado_anterior, estado_nuevo, fecha, usuario_id, motivo, observaciones)
                VALUES (:tramite, 'en_proceso', :nuevo, NOW(), :usuario, :motivo, :observaciones)
            ");
            $historial->execute([
                ':tramite' => (int) $afiliacion['tramite_id'],
                ':nuevo' => $nuevoEstadoTramite,
                ':usuario' => (int) Auth::id(),
                ':motivo' => $activar ? 'Afiliación activada oficialmente' : 'Afiliación rechazada',
                ':observaciones' => $motivo !== '' ? $motivo : null
            ]);

            $solicitudStmt = $this->db->prepare("
                SELECT id, usuario_solicitante_id, rol_solicitante
                FROM tb_autorizaciones_afiliacion_equipo
                WHERE afiliacion_id = :afiliacion_id
                ORDER BY id DESC LIMIT 1
            ");
            $solicitudStmt->execute([':afiliacion_id' => $afiliacionId]);
            $solicitud = $solicitudStmt->fetch(PDO::FETCH_ASSOC);
            $solicitudId = (int) ($solicitud['id'] ?? 0);
            if ($solicitudId > 0) {
                $mensaje = $activar
                    ? 'La afiliación de ' . $afiliacion['equipo'] . ' fue validada y activada oficialmente.'
                    : 'La afiliación de ' . $afiliacion['equipo'] . ' fue rechazada en la revisión institucional.' . ($motivo !== '' ? ' Motivo: ' . $motivo : '');
                $this->notificarAutorizacionAfiliacion(
                    $solicitudId,
                    (int) $afiliacion['liga_id'],
                    (int) $afiliacion['equipo_id'],
                    ['EQUIPO'],
                    'Resultado de revisión de afiliación',
                    $mensaje,
                    (int) Auth::id(),
                    'resultado_afiliacion'
                );
                if (in_array(($solicitud['rol_solicitante'] ?? ''), ['EQUIPO', 'SUPERVISOR'], true)) {
                    $this->notificarUsuarioSolicitante(
                        $solicitudId,
                        (int) $solicitud['usuario_solicitante_id']
                    );
                }
            }

            $this->db->commit();
            $this->json([
                'success' => true,
                'message' => $activar
                    ? 'La afiliación quedó activa oficialmente.'
                    : 'La afiliación fue rechazada y se notificó al equipo.'
            ]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('AfiliacionesController::resolverTramiteAfiliacion: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible resolver la afiliación.'], 500);
        }
    }

    /** Alta de ficha personal; todavía no crea afiliación ni concede derechos deportivos. */
    public function crear(): void
    {
        if (!$this->exigirMetodoPost()) return;
        if (!in_array(Auth::role(), ['LIGA', 'ORGANISMO', 'EQUIPO', 'SUPERVISOR'], true) || !$this->ligasVisibles()) {
            $this->json(['success' => false, 'message' => 'No tienes un ámbito de equipo o liga autorizado para registrar personas en el padrón.'], 403);
            return;
        }

        $identificadores = [];
        foreach (['CURP', 'NUI'] as $tipo) {
            $valor = trim((string) ($_POST[strtolower($tipo)] ?? ''));
            if ($valor !== '') $identificadores[] = ['tipo' => $tipo, 'valor' => $valor];
        }
        if (!$identificadores) {
            $this->json(['success' => false, 'message' => 'Registra al menos una CURP o NUI.'], 422);
            return;
        }

        try {
            foreach ($identificadores as $identificador) {
                if ($this->afiliadoModel->buscarPorIdentificador(
                    $identificador['tipo'],
                    $identificador['valor'],
                    $this->ligasVisibles(),
                    Auth::role() === 'EQUIPO' ? $this->equiposDelUsuario() : []
                )) {
                    $this->json([
                        'success' => false,
                        'message' => 'El identificador ya está registrado. Busca a la persona y revisa su historial antes de continuar.'
                    ], 409);
                    return;
                }
            }

            $afiliadoId = $this->afiliadoModel->crear([
                'nombres' => $_POST['nombres'] ?? '',
                'apellido_paterno' => $_POST['apellido_paterno'] ?? '',
                'apellido_materno' => $_POST['apellido_materno'] ?? '',
                'fecha_nacimiento' => $_POST['fecha_nacimiento'] ?? null,
                'sexo' => $_POST['sexo'] ?? null,
                'nacionalidad' => $_POST['nacionalidad'] ?? 'Mexicana'
            ], $identificadores);

            $this->json([
                'success' => true,
                'message' => 'Ficha creada. Para iniciar una afiliación será necesaria la autorización del equipo.',
                'afiliado_id' => $afiliadoId
            ], 201);
        } catch (InvalidArgumentException $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $this->json(['success' => false, 'message' => 'El identificador ya fue registrado por otro usuario. Busca a la persona antes de intentar nuevamente.'], 409);
                return;
            }
            error_log('AfiliacionesController::crear: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible crear la ficha.'], 500);
        } catch (RuntimeException $e) {
            if (strpos($e->getMessage(), 'Configura AFEC_IDENTIFIER_ENCRYPTION_KEY') === 0) {
                $this->json(['success' => false, 'message' => $e->getMessage()], 503);
                return;
            }
            error_log('AfiliacionesController::crear: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible crear la ficha.'], 500);
        } catch (Throwable $e) {
            error_log('AfiliacionesController::crear: ' . $e->getMessage());
            $this->json(['success' => false, 'message' => 'No fue posible crear la ficha.'], 500);
        }
    }
}
