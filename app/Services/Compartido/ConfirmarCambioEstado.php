<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ConfirmarCambioEstado
{
    public static function verificar(string $modulo, bool $activo, bool $activoEsperado): void
    {
        Gate::authorize($modulo.($activoEsperado ? '.desactivar' : '.activar'));

        if ($activo !== $activoEsperado) {
            throw ValidationException::withMessages([
                'estadoRegistro' => 'El estado de este registro cambió. Revisa su estado actual antes de volver a intentarlo.',
            ]);
        }
    }
}
