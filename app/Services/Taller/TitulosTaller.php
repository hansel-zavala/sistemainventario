<?php

declare(strict_types=1);

namespace App\Services\Taller;

use App\Models\Auditoria;
use App\Services\Compartido\CatalogoExportaciones;
use App\Services\Compartido\OpcionesDisenoExportaciones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Titulos array{personalizados: array<string, string>, tamano: int, alineacion: string, negrita: bool, color: string}
 */
final readonly class TitulosTaller
{
    public const TABLA = 'configuracion_titulos_taller';

    public const INICIALES = OpcionesDisenoExportaciones::INICIALES['titulos'];

    public function __construct(private CatalogoExportaciones $catalogo) {}

    /** @return Titulos */
    public function leer(): array
    {
        return $this->decodificar(DB::table(self::TABLA)->where('id', 1)->firstOrFail()->titulos);
    }

    /** @param array<string, mixed> $titulos */
    public function guardar(array $titulos): void
    {
        Gate::authorize(ConfiguracionTaller::PERMISO);
        $permitidos = array_merge(...array_values($this->catalogo->titulosInicialesTaller()));
        Validator::make(['titulos' => $titulos], [
            'titulos' => 'required|array:personalizados,tamano,alineacion,negrita,color',
            'titulos.personalizados' => 'present|array|max:'.count($permitidos),
            'titulos.personalizados.*' => ['nullable', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'titulos.tamano' => 'required|integer:strict|between:8,36',
            'titulos.alineacion' => 'required|string|in:izquierda,centro,derecha',
            'titulos.negrita' => 'required|boolean:strict',
            'titulos.color' => 'required|string|regex:/^#[0-9a-fA-F]{6}$/D',
        ])->validate();

        if (array_diff_key($titulos['personalizados'], $permitidos) !== []) {
            throw ValidationException::withMessages(['titulos.personalizados' => 'El título no pertenece a Taller.']);
        }

        $titulos['personalizados'] = array_filter(
            array_map(static fn (?string $texto): string => trim($texto ?? ''), $titulos['personalizados']),
            static fn (string $texto): bool => $texto !== '',
        );
        $this->persistir($this->normalizar($titulos));
    }

    public function restablecer(): void
    {
        Gate::authorize(ConfiguracionTaller::PERMISO);
        $this->persistir(self::INICIALES, restablecer: true);
    }

    /** @return Titulos */
    private function decodificar(?string $json): array
    {
        return $json === null ? self::INICIALES : $this->normalizar(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * MySQL puede devolver las claves JSON en otro orden.
     *
     * @param  Titulos  $titulos
     * @return Titulos
     */
    private function normalizar(array $titulos): array
    {
        ksort($titulos['personalizados']);

        return array_replace(self::INICIALES, $titulos);
    }

    /** @param Titulos $titulos */
    private function persistir(array $titulos, bool $restablecer = false): void
    {
        DB::transaction(function () use ($titulos, $restablecer): void {
            $consulta = DB::table(self::TABLA)->where('id', 1);
            $anterior = $this->decodificar($consulta->lockForUpdate()->firstOrFail()->titulos);
            if ($anterior === $titulos) {
                return;
            }

            $consulta->update([
                'titulos' => $restablecer ? null : json_encode($titulos, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
            Auditoria::create([
                'modelo' => 'titulos_taller',
                'registro_id' => 1,
                'accion' => $restablecer ? 'restablecer_titulos' : 'actualizacion',
                'valores_anteriores' => $anterior,
                'valores_nuevos' => $titulos,
                'usuario_id' => auth()->id(),
                'ip_address' => request()->ip(),
            ]);
        });
    }
}
