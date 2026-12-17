<?php

require_once __DIR__ . '/../services/AfiliadoIdentificadorService.php';

class Afiliado
{
    private PDO $pdo;
    private ?AfiliadoIdentificadorService $identificadores = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Las claves solo son necesarias para operaciones CURP/NUI.
     * La consulta de plantillas e historiales debe seguir disponible si aún
     * no se configuraron los secretos del entorno.
     */
    private function identificadores(): AfiliadoIdentificadorService
    {
        if ($this->identificadores === null) {
            $this->identificadores = new AfiliadoIdentificadorService();
        }
        return $this->identificadores;
    }

    /**
     * Busca por CURP/NUI sin almacenar ni comparar identificadores en texto plano.
     */
    public function buscarPorIdentificador(
        string $tipo,
        string $valor,
        array $ligasVisibles = [],
        array $equiposVisibles = []
    ): ?array {
        $tipo = strtoupper(trim($tipo));
        $ligasVisibles = array_values(array_unique(array_filter(
            array_map('intval', $ligasVisibles),
            static fn(int $id): bool => $id > 0
        )));
        $equiposVisibles = array_values(array_unique(array_filter(
            array_map('intval', $equiposVisibles),
            static fn(int $id): bool => $id > 0
        )));

        // La búsqueda exacta por CURP/NUI permite reutilizar una ficha ya
        // registrada en otra liga. El historial, en cambio, nunca sale del
        // ámbito autorizado del usuario.
        if (!$ligasVisibles) {
            return null;
        }

        $hash = $this->identificadores()->huella($tipo, $valor);
        $stmt = $this->pdo->prepare("
            SELECT a.id, a.nombres, a.apellido_paterno, a.apellido_materno,
                   a.estado, i.tipo, i.mascara AS identificador_mascara
            FROM tb_afiliado_identificadores i
            INNER JOIN tb_afiliados a ON a.id = i.afiliado_id
            WHERE i.tipo = :tipo AND i.hash_busqueda = :hash
            LIMIT 1
        ");
        $stmt->execute([':tipo' => $tipo, ':hash' => $hash]);
        $afiliado = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$afiliado) {
            return null;
        }

        $ligasPermitidas = array_fill_keys($ligasVisibles, true);
        $equiposPermitidos = array_fill_keys($equiposVisibles, true);
        $historial = $this->obtenerHistorialAfiliaciones((int) $afiliado['id']);
        $afiliado['afiliaciones'] = array_values(array_filter(
            $historial,
            static function (array $registro) use ($ligasPermitidas, $equiposPermitidos): bool {
                if (!isset($ligasPermitidas[(int) ($registro['liga_id'] ?? 0)])) {
                    return false;
                }
                return !$equiposPermitidos
                    || isset($equiposPermitidos[(int) ($registro['equipo_id'] ?? 0)]);
            }
        ));

        return $afiliado;
    }

    /**
     * Búsqueda nominal acotada; los resultados incluyen afiliaciones históricas.
     */
    public function buscarPorNombre(string $termino, int $limite = 20, array $ligasVisibles = [], array $equiposVisibles = []): array
    {
        $termino = trim(preg_replace('/\\s+/', ' ', $termino));
        $ligasVisibles = array_values(array_unique(array_filter(array_map('intval', $ligasVisibles), static fn(int $id): bool => $id > 0)));
        if (mb_strlen($termino) < 3 || !$ligasVisibles) {
            return [];
        }

        $equiposVisibles = array_values(array_unique(array_filter(array_map('intval', $equiposVisibles), static fn(int $id): bool => $id > 0)));
        $limite = max(1, min($limite, 50));
        $marcadores = implode(',', array_fill(0, count($ligasVisibles), '?'));
        $filtroEquipos = '';
        if ($equiposVisibles) {
            $filtroEquipos = ' AND le.equipo_id IN (' . implode(',', array_fill(0, count($equiposVisibles), '?')) . ')';
        }
        $stmt = $this->pdo->prepare("
            SELECT a.id, a.nombres, a.apellido_paterno, a.apellido_materno, a.estado
            FROM tb_afiliados a
            WHERE CONCAT_WS(' ', a.nombres, a.apellido_paterno, a.apellido_materno)
                  LIKE ?
              AND EXISTS (
                  SELECT 1
                  FROM tb_afiliaciones af
                  INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
                  INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
                  WHERE af.afiliado_id = a.id
                    AND lt.liga_id IN ($marcadores)
                    {$filtroEquipos}
              )
            ORDER BY a.apellido_paterno, a.apellido_materno, a.nombres
            LIMIT {$limite}
        ");
        $stmt->execute(array_merge(['%' . $termino . '%'], $ligasVisibles, $equiposVisibles));
        $resultados = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($resultados as &$afiliado) {
            $afiliado['afiliaciones'] = $this->obtenerHistorialAfiliaciones((int) $afiliado['id']);
        }
        unset($afiliado);

        return $resultados;
    }

    /**
     * Crea la ficha y sus identificadores dentro de una sola transacción.
     * Una huella ya existente provoca rechazo, nunca crea una persona duplicada.
     */
    public function crear(array $datos, array $identificadores): int
    {
        $nombres = trim((string) ($datos['nombres'] ?? ''));
        $paterno = trim((string) ($datos['apellido_paterno'] ?? ''));
        $materno = trim((string) ($datos['apellido_materno'] ?? ''));

        if ($nombres === '' || $paterno === '' || !$identificadores) {
            throw new InvalidArgumentException('Nombre, apellido paterno y al menos un identificador son obligatorios.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO tb_afiliados
                    (nombres, apellido_paterno, apellido_materno, fecha_nacimiento, sexo, nacionalidad, estado)
                VALUES
                    (:nombres, :paterno, :materno, :fecha_nacimiento, :sexo, :nacionalidad, 'activo')
            ");
            $stmt->execute([
                ':nombres' => $nombres,
                ':paterno' => $paterno,
                ':materno' => $materno !== '' ? $materno : null,
                ':fecha_nacimiento' => !empty($datos['fecha_nacimiento']) ? $datos['fecha_nacimiento'] : null,
                ':sexo' => !empty($datos['sexo']) ? $datos['sexo'] : null,
                ':nacionalidad' => !empty($datos['nacionalidad']) ? $datos['nacionalidad'] : null
            ]);

            $afiliadoId = (int) $this->pdo->lastInsertId();
            $insertar = $this->pdo->prepare("
                INSERT INTO tb_afiliado_identificadores
                    (afiliado_id, tipo, hash_busqueda, valor_cifrado, mascara)
                VALUES
                    (:afiliado_id, :tipo, :hash, :cifrado, :mascara)
            ");

            $tiposRegistrados = [];
            foreach ($identificadores as $identificador) {
                $tipo = strtoupper(trim((string) ($identificador['tipo'] ?? '')));
                $valor = (string) ($identificador['valor'] ?? '');
                if (isset($tiposRegistrados[$tipo])) {
                    throw new InvalidArgumentException('No puedes registrar dos identificadores del mismo tipo.');
                }
                $tiposRegistrados[$tipo] = true;

                $insertar->execute([
                    ':afiliado_id' => $afiliadoId,
                    ':tipo' => $tipo,
                    ':hash' => $this->identificadores()->huella($tipo, $valor),
                    ':cifrado' => $this->identificadores()->cifrar($tipo, $valor),
                    ':mascara' => $this->identificadores()->mascara($tipo, $valor)
                ]);
            }

            $this->pdo->commit();
            return $afiliadoId;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function obtenerHistorialAfiliaciones(int $afiliadoId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT af.id AS afiliacion_id, le.equipo_id, lt.liga_id, af.estado_afiliacion, af.estado_tramite,
                   af.numero_afiliacion, af.fecha_inicio, af.fecha_fin,
                   rf.nombre AS rol_funcional,
                   e.nombre AS equipo, l.nombre AS liga,
                   t.temporada, lt.estado AS autorizacion_liga_temporada,
                   le.estado_participacion
            FROM tb_afiliaciones af
            INNER JOIN tb_liga_equipos le ON le.id = af.liga_equipo_id
            INNER JOIN tb_liga_temporadas lt ON lt.id = le.liga_temporada_id
            INNER JOIN tb_temporadas t ON t.id = lt.temporada_id
            INNER JOIN tb_ligas l ON l.id = lt.liga_id
            INNER JOIN tb_equipos e ON e.id = le.equipo_id
            INNER JOIN tb_roles_funcionales rf ON rf.id = af.rol_id
            WHERE af.afiliado_id = :afiliado_id
            ORDER BY af.fecha_inicio DESC, af.id DESC
        ");
        $stmt->execute([':afiliado_id' => $afiliadoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
