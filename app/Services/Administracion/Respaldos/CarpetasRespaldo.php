<?php

namespace App\Services\Administracion\Respaldos;

use FilesystemIterator;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

final class CarpetasRespaldo
{
    private function dentro(string $ruta, string $base): bool
    {
        $ruta = rtrim($ruta, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $base = rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;

        return PHP_OS_FAMILY === 'Windows' ? str_starts_with(strtolower($ruta), strtolower($base)) : str_starts_with($ruta, $base);
    }

    public function validar(string $ruta): string
    {
        $real = $ruta !== '' && ! str_contains($ruta, "\0") ? realpath($ruta) : false;
        $claves = config('database.inventario_claves');
        if ($real && is_dir($real) && is_readable($real) && ! is_link($ruta)
            && ! $this->dentro($real, base_path()) && ! ($claves && realpath($claves) && $this->dentro($real, realpath($claves)))) {
            foreach (config('database.carpetas_respaldos') as $base) {
                if (realpath($base) && $this->dentro($real, realpath($base))) {
                    return $real;
                }
            }
        }

        throw ValidationException::withMessages(['carpeta' => 'Carpeta no autorizada o desconectada. Revise las unidades del servidor.']);
    }

    /** @return list<string> */
    public function listar(string $actual): array
    {
        $rutas = config('database.carpetas_respaldos');
        if ($actual !== '') {
            $rutas = [];
            try {
                foreach (new FilesystemIterator($this->validar($actual)) as $entrada) {
                    if (! $entrada->isLink() && $entrada->isDir()) {
                        $rutas[] = $entrada->getPathname();
                    }
                }
            } catch (UnexpectedValueException) {
                throw ValidationException::withMessages(['carpeta' => 'No se pudo leer la carpeta del servidor.']);
            }
        }
        $validas = [];
        foreach ($rutas as $ruta) {
            try {
                $validas[] = $this->validar($ruta);
            } catch (ValidationException) {
                continue;
            }
        }
        natcasesort($validas);

        return array_values($validas);
    }

    public function probar(string $ruta): string
    {
        $real = $this->validar($ruta);
        $prueba = $real.DIRECTORY_SEPARATOR.'.prueba-'.bin2hex(random_bytes(12));
        $archivo = @fopen($prueba, 'xb');
        if ($archivo) {
            $escrito = fwrite($archivo, 'ok') === 2;
            fclose($archivo);
            if (@unlink($prueba) && $escrito) {
                return $real;
            }
        }

        throw ValidationException::withMessages(['carpeta' => 'No se pudo escribir y eliminar un archivo de prueba en la carpeta.']);
    }
}
