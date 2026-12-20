<?php

namespace App\Services\Administracion\Respaldos;

use RuntimeException;

final class CifradoRespaldo
{
    private const BLOQUE = 1048576;

    private function rutaClave(): string
    {
        $directorio = config('database.inventario_claves');
        $ruta = $directorio ? realpath($directorio) : false;
        if (! $ruta || ! is_dir($ruta) || str_starts_with(strtolower($ruta.DIRECTORY_SEPARATOR), strtolower(base_path().DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Configure DB_INVENTARIO_CLAVES fuera del proyecto.');
        }

        return $ruta.'/inventario_cifrado.key';
    }

    public function inicializar(): void
    {
        $ruta = $this->rutaClave();
        $clave = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        if (file_exists($ruta) || ! ($archivo = fopen($ruta, 'xb'))) {
            throw new RuntimeException('No se puede crear o reemplazar la clave de respaldo.');
        }
        try {
            if (! chmod($ruta, 0600)) {
                throw new RuntimeException('No se pudo proteger la clave.');
            }
            $this->escribir($archivo, $clave);
        } finally {
            fclose($archivo);
        }
    }

    private function clave(): string
    {
        $ruta = $this->rutaClave();
        if (! is_readable($ruta) || strlen($clave = file_get_contents($ruta)) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Se requiere una clave válida de respaldo.');
        }

        return $clave;
    }

    /** La cabecera y la huella SHA-256 preceden a los bloques autenticados. El último exige TAG_FINAL. */
    public function cifrar(string $sql, string $destino, string $huella): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $huella)) {
            throw new RuntimeException('Huella de inventario inválida.');
        }
        [$estado, $cabecera] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->clave());
        $entrada = fopen($sql, 'rb');
        try {
            $salida = fopen($destino, 'xb');
            try {
                $this->escribir($salida, $cabecera.$huella);
                do {
                    $bloque = fread($entrada, self::BLOQUE);
                    if ($bloque === false || ($bloque === '' && ! feof($entrada))) {
                        throw new RuntimeException('Error de lectura del respaldo.');
                    }
                    $tag = feof($entrada) ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
                    $this->escribir($salida, sodium_crypto_secretstream_xchacha20poly1305_push($estado, $bloque, $huella, $tag));
                } while (! feof($entrada));
            } finally {
                fclose($salida);
            }
        } finally {
            fclose($entrada);
        }
    }

    /** @param resource|null $salida */
    public function verificar(string $archivo, mixed $salida = null): string
    {
        $entrada = fopen($archivo, 'rb');
        try {
            $cabecera = fread($entrada, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            $huella = fread($entrada, 64);
            if (strlen($huella) !== 64) {
                throw new RuntimeException('Cabecera de respaldo incompleta.');
            }
            $estado = sodium_crypto_secretstream_xchacha20poly1305_init_pull($cabecera, $this->clave());
            do {
                $bloque = fread($entrada, self::BLOQUE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
                if (! $bloque || ! ($datos = sodium_crypto_secretstream_xchacha20poly1305_pull($estado, $bloque, $huella))) {
                    throw new RuntimeException('Respaldo incompleto, alterado o clave incorrecta.');
                }
                if ($salida !== null) {
                    $this->escribir($salida, $datos[0]);
                }
            } while ($datos[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            if (fread($entrada, 1) !== '' || ! feof($entrada)) {
                throw new RuntimeException('Contenido adicional en el respaldo.');
            }

            return $huella;
        } finally {
            fclose($entrada);
        }
    }

    /** @param resource $archivo */
    private function escribir(mixed $archivo, string $contenido): void
    {
        if (fwrite($archivo, $contenido) !== strlen($contenido)) {
            throw new RuntimeException('Escritura incompleta del respaldo.');
        }
    }
}
