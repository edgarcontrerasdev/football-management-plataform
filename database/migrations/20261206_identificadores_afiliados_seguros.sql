-- Identificadores personales protegidos para búsqueda sin texto plano.
-- Configurar AFEC_IDENTIFIER_ENCRYPTION_KEY y AFEC_IDENTIFIER_HMAC_KEY
-- como secretos independientes en el entorno antes de habilitar búsquedas.
CREATE TABLE IF NOT EXISTS tb_afiliado_identificadores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    afiliado_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(10) NOT NULL,
    hash_busqueda CHAR(64) NOT NULL,
    valor_cifrado TEXT NOT NULL,
    mascara VARCHAR(50) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_afiliado_identificadores_afiliado
        FOREIGN KEY (afiliado_id) REFERENCES tb_afiliados(id),
    CONSTRAINT uq_afiliado_identificador_tipo UNIQUE (afiliado_id, tipo),
    CONSTRAINT uq_afiliado_identificador_hash UNIQUE (tipo, hash_busqueda),
    INDEX idx_afiliado_identificadores_afiliado (afiliado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
