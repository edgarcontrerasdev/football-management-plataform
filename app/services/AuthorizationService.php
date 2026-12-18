<?php
declare(strict_types=1);

class AuthorizationService
{
    private PDO $db;

    public function __construct(PDO $pdo)
    {
        $this->db = $pdo;
    }

    public function hasPermission(string $permission): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }

        $stmt = $this->db->prepare("
            SELECT 1
            FROM tb_rol_permisos rp
            INNER JOIN tb_permisos p ON p.id = rp.permiso_id
            WHERE rp.rol_id = :rol_id
              AND p.clave = :permiso
              AND p.estado = 'activo'
            LIMIT 1
        ");
        $stmt->execute([
            ':rol_id' => (int) $user['rol_id'],
            ':permiso' => $permission
        ]);
        return (bool) $stmt->fetchColumn();
    }

    private function tieneAlcanceOrganismoSupervisor(int $organismoId): bool
    {
        $user = Auth::user();
        if (!$user || ($user['rol_clave'] ?? null) !== 'SUPERVISOR' || $organismoId <= 0) {
            return false;
        }

        $stmt = $this->db->prepare("
            SELECT 1
            FROM tb_usuario_alcances ua
            WHERE ua.usuario_id = :usuario_id
              AND ua.tipo_entidad = 'organismo'
              AND ua.entidad_id = :organismo_id
              AND ua.organismo_id = :organismo_id_scope
              AND ua.estado = 'activo'
              AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
              AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
            LIMIT 1
        ");
        $stmt->execute([
            ':usuario_id' => (int) $user['id'],
            ':organismo_id' => $organismoId,
            ':organismo_id_scope' => $organismoId
        ]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Verifica un alcance directo. SUPERVISOR hereda únicamente las ligas
     * gestoras activas de su organismo y los equipos descendientes.
     */
    public function hasScope(string $tipoEntidad, int $entidadId, ?int $organismoId = null): bool
    {
        $user = Auth::user();
        if (!$user || $entidadId <= 0) {
            return false;
        }

        if (($user['rol_clave'] ?? null) === 'ADMIN') {
            return true;
        }

        if (($user['rol_clave'] ?? null) === 'SUPERVISOR' && in_array($tipoEntidad, ['liga', 'equipo'], true)) {
            return in_array($entidadId, $this->getScopedEntityIds($tipoEntidad, $organismoId) ?? [], true);
        }

        $sql = "
            SELECT 1
            FROM tb_usuario_alcances ua
            WHERE ua.usuario_id = :usuario_id
              AND ua.tipo_entidad = :tipo_entidad
              AND ua.entidad_id = :entidad_id
              AND ua.estado = 'activo'
              AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
              AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
        ";
        $params = [
            ':usuario_id' => (int) $user['id'],
            ':tipo_entidad' => $tipoEntidad,
            ':entidad_id' => $entidadId
        ];
        if ($organismoId !== null) {
            $sql .= " AND ua.organismo_id = :organismo_id";
            $params[':organismo_id'] = $organismoId;
        }

        $stmt = $this->db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * IDs efectivos:
     * null = alcance global ADMIN; [] = sin alcance; [IDs] = ámbito autorizado.
     * Supervisor hereda ligas y equipos únicamente desde su organismo aceptado.
     */
    public function getScopedEntityIds(string $tipoEntidad, ?int $organismoId = null): ?array
    {
        $user = Auth::user();
        if (!$user) {
            return [];
        }
        if (($user['rol_clave'] ?? null) === 'ADMIN') {
            return null;
        }

        if (($user['rol_clave'] ?? null) === 'SUPERVISOR'
            && in_array($tipoEntidad, ['liga', 'equipo'], true)) {
            $orgParams = [':usuario_id' => (int) $user['id']];
            $orgFilter = '';
            if ($organismoId !== null) {
                $orgFilter = ' AND ua.entidad_id = :organismo_id AND ua.organismo_id = :organismo_id_scope';
                $orgParams[':organismo_id'] = $organismoId;
                $orgParams[':organismo_id_scope'] = $organismoId;
            }

            $orgSql = "
                SELECT DISTINCT ua.entidad_id
                FROM tb_usuario_alcances ua
                WHERE ua.usuario_id = :usuario_id
                  AND ua.tipo_entidad = 'organismo'
                  AND ua.estado = 'activo'
                  AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
                  AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
                  {$orgFilter}
            ";
            $orgStmt = $this->db->prepare($orgSql);
            $orgStmt->execute($orgParams);
            $orgIds = array_map('intval', $orgStmt->fetchAll(PDO::FETCH_COLUMN));
            if (!$orgIds) {
                return [];
            }

            $marks = [];
            $params = [];
            foreach ($orgIds as $i => $id) {
                $key = ':org_' . $i;
                $marks[] = $key;
                $params[$key] = $id;
            }
            $orgList = implode(',', $marks);

            if ($tipoEntidad === 'liga') {
                $sql = "
                    SELECT DISTINCT lo.liga_id
                    FROM tb_liga_organismos lo
                    INNER JOIN tb_ligas l ON l.id = lo.liga_id AND l.estado = 'activo'
                    WHERE lo.organismo_id IN ({$orgList})
                      AND lo.estado = 'activo'
                      AND lo.es_gestor = 1
                    ORDER BY lo.liga_id
                ";
            } else {
                $ownerMarks = $participationMarks = $requestMarks = [];
                $teamParams = [];
                foreach ($orgIds as $i => $id) {
                    $ownerKey = ':owner_org_' . $i;
                    $participationKey = ':participation_org_' . $i;
                    $requestKey = ':request_org_' . $i;
                    $ownerMarks[] = $ownerKey;
                    $participationMarks[] = $participationKey;
                    $requestMarks[] = $requestKey;
                    $teamParams[$ownerKey] = $id;
                    $teamParams[$participationKey] = $id;
                    $teamParams[$requestKey] = $id;
                }
                $sql = "
                    SELECT DISTINCT e.id
                    FROM tb_equipos e
                    WHERE e.liga_id IN (
                        SELECT lo.liga_id
                        FROM tb_liga_organismos lo
                        INNER JOIN tb_ligas l ON l.id = lo.liga_id AND l.estado = 'activo'
                        WHERE lo.organismo_id IN (" . implode(',', $ownerMarks) . ")
                          AND lo.estado = 'activo' AND lo.es_gestor = 1
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM tb_liga_equipos le
                        INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                        INNER JOIN tb_liga_organismos lo ON lo.liga_id = lt.liga_id
                        WHERE le.equipo_id = e.id
                          AND lo.organismo_id IN (" . implode(',', $participationMarks) . ")
                          AND lo.estado = 'activo' AND lo.es_gestor = 1
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM tb_solicitudes_alta_equipos sa
                        INNER JOIN tb_liga_temporadas slt ON slt.id = sa.liga_temporada_id
                        INNER JOIN tb_liga_organismos slo ON slo.liga_id = slt.liga_id
                        WHERE sa.equipo_id = e.id
                          AND slo.organismo_id IN (" . implode(',', $requestMarks) . ")
                          AND slo.estado = 'activo' AND slo.es_gestor = 1
                    )
                    ORDER BY e.id
                ";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($teamParams);
                return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            }
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        $sql = "
            SELECT ua.entidad_id
            FROM tb_usuario_alcances ua
            WHERE ua.usuario_id = :usuario_id
              AND ua.tipo_entidad = :tipo_entidad
              AND ua.estado = 'activo'
              AND (ua.fecha_inicio IS NULL OR ua.fecha_inicio <= CURDATE())
              AND (ua.fecha_fin IS NULL OR ua.fecha_fin >= CURDATE())
        ";
        $params = [
            ':usuario_id' => (int) $user['id'],
            ':tipo_entidad' => $tipoEntidad
        ];
        if ($organismoId !== null) {
            $sql .= " AND ua.organismo_id = :organismo_id";
            $params[':organismo_id'] = $organismoId;
        }
        $stmt = $this->db->prepare($sql . " ORDER BY ua.entidad_id ASC");
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function can(
        string $permission,
        ?string $tipoEntidad = null,
        ?int $entidadId = null,
        ?int $organismoId = null
    ): bool {
        if (!$this->hasPermission($permission)) {
            return false;
        }
        if ($tipoEntidad === null || $entidadId === null) {
            return true;
        }
        return $this->hasScope($tipoEntidad, $entidadId, $organismoId);
    }
}
