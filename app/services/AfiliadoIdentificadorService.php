<?php

declare(strict_types=1);

/**
 * Protege CURP y NUI: búsqueda por HMAC y conservación cifrada AES-256-GCM.
 * Las claves se proporcionan exclusivamente mediante variables de entorno.
 */
final class AfiliadoIdentificadorService
{
    private string $encryptionKey;
    private string $lookupKey;

    public function __construct()
    {
        $encryptionSecret = (string) getenv('AFEC_IDENTIFIER_ENCRYPTION_KEY');
        $lookupSecret = (string) getenv('AFEC_IDENTIFIER_HMAC_KEY');

        if (strlen($encryptionSecret) < 32 || strlen($lookupSecret) < 32) {
            throw new RuntimeException(
                'Configura AFEC_IDENTIFIER_ENCRYPTION_KEY y AFEC_IDENTIFIER_HMAC_KEY con secretos independientes de al menos 32 caracteres.'
            );
        }

        $this->encryptionKey = hash('sha256', $encryptionSecret, true);
        $this->lookupKey = hash('sha256', $lookupSecret, true);
    }

    public function normalizar(string $tipo, string $valor): string
    {
        $tipo = strtoupper(trim($tipo));
        $valor = strtoupper(preg_replace('/\\s+/', '', trim($valor)));

        if ($tipo === 'CURP') {
            if (!preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[A-Z0-9][0-9]$/', $valor)) {
                throw new InvalidArgumentException('La CURP no tiene un formato válido.');
            }
            return $valor;
        }

        if ($tipo === 'NUI') {
            if (!preg_match('/^[A-Z0-9-]{4,40}$/', $valor)) {
                throw new InvalidArgumentException('El NUI debe contener entre 4 y 40 caracteres alfanuméricos.');
            }
            return $valor;
        }

        throw new InvalidArgumentException('Tipo de identificador no permitido.');
    }

    public function huella(string $tipo, string $valor): string
    {
        $normalizado = $this->normalizar($tipo, $valor);
        return hash_hmac('sha256', strtoupper($tipo) . ':' . $normalizado, $this->lookupKey);
    }

    public function cifrar(string $tipo, string $valor): string
    {
        $normalizado = $this->normalizar($tipo, $valor);
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $normalizado,
            'aes-256-gcm',
            $this->encryptionKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            strtoupper($tipo),
            16
        );

        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('No fue posible proteger el identificador.');
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public function mascara(string $tipo, string $valor): string
    {
        $normalizado = $this->normalizar($tipo, $valor);
        return str_repeat('•', max(4, strlen($normalizado) - 4)) . substr($normalizado, -4);
    }
}
