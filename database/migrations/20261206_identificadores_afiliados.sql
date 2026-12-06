-- Identificadores personales con búsqueda HMAC y valor cifrado AES-256-GCM.
-- Requiere configurar AFEC_IDENTIFIER_ENCRYPTION_KEY y AFEC_IDENTIFIER_HMAC_KEY
-- como secretos independientes antes de habilitar altas o búsquedas por CURP/NUI.
CREATE TABLE IF NOT EXISTS tb_afiliado_identificadores (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    afiliado_id INT UNSIGNED NOT NULL,
    tipo VARCHAR(10) NOT NULL,
    hash_busqueda CHAR(64) NOT NULL,
    valor_cifrado TEXT NOT NULL,
    mascara VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_afiliado_identificadores_afiliado
        FOREIGN KEY (afiliado_id) REFERENCES tb_afiliados(id),
    CONSTRAINT uq_afiliado_identificador_hash UNIQUE (tipo, hash_busqueda),
    INDEX idx_afiliado_identificadores_persona (afiliado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
