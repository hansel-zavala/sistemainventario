<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use App\Models\Auditoria;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

final class DisenoExportaciones
{
    public function __construct(private readonly OpcionesDisenoExportaciones $opciones) {}

    /** @return array<string, array<string, mixed>> */
    public function leer(): array
    {
        return $this->desdeRegistro(DB::table(EncabezadoExportacion::TABLA)->find(1));
    }

    /** @return array<string, array<string, mixed>> */
    private function desdeRegistro(stdClass $registro): array
    {
        $guardado = json_decode($registro->diseno ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $diseno = OpcionesDisenoExportaciones::INICIALES;
        $guardado['titulos']['personalizados'] = array_diff_key(
            $guardado['titulos']['personalizados'] ?? [], $this->titulosDeTaller($guardado)
        );
        foreach ($diseno as $seccion => $iniciales) {
            $diseno[$seccion] = array_replace($iniciales, $guardado[$seccion] ?? []);
        }
        $diseno['encabezado']['lineas'] = json_decode($registro->lineas, true, flags: JSON_THROW_ON_ERROR);

        return $diseno;
    }

    /**
     * @param  array<string, mixed>  $guardado
     * @return array<string, string>
     */
    private function titulosDeTaller(array $guardado): array
    {
        return array_filter($guardado['titulos']['personalizados'] ?? [], CatalogoExportaciones::tituloDeTaller(...), ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string, mixed> $diseno */
    public function guardar(array $diseno, ?UploadedFile $logo = null, bool $eliminarLogo = false): void
    {
        Gate::authorize(EncabezadoExportacion::PERMISO);
        $this->persistir($this->opciones->validar($diseno), $logo, $eliminarLogo);
    }

    public function restablecer(): void
    {
        Gate::authorize(EncabezadoExportacion::PERMISO);
        $this->persistir(OpcionesDisenoExportaciones::INICIALES, null, true, restablecer: true);
    }

    /** @param list<string> $lineas */
    public function guardarEncabezado(array $lineas, ?UploadedFile $logo): void
    {
        Gate::authorize(EncabezadoExportacion::PERMISO);
        $this->persistir(null, $logo, false, $lineas);
    }

    /**
     * @param  array<string, array<string, mixed>>|null  $diseno
     * @param  list<string>|null  $lineas
     */
    private function persistir(?array $diseno, ?UploadedFile $logo, bool $eliminarLogo, ?array $lineas = null, bool $restablecer = false): void
    {
        if ($logo !== null && $eliminarLogo) {
            throw ValidationException::withMessages(['logo' => 'No puedes reemplazar y eliminar el logo a la vez.']);
        }

        if ($logo !== null) {
            Validator::make(['logo' => $logo], ['logo' => EncabezadoExportacion::REGLAS_LOGO])->validate();
        }

        DB::transaction(function () use ($diseno, $logo, $eliminarLogo, $lineas, $restablecer): void {
            $consulta = DB::table(EncabezadoExportacion::TABLA)->where('id', 1);
            $registro = $consulta->lockForUpdate()->firstOrFail();
            $anterior = $this->desdeRegistro($registro);
            if ($diseno === null) {
                $diseno = $anterior;
                $diseno['encabezado']['lineas'] = $lineas;
                $diseno = $this->opciones->validar($diseno);
            }

            $nuevoLogo = $eliminarLogo ? null : $registro->logo;
            $mime = $eliminarLogo ? null : $registro->logo_mime;
            if ($logo !== null) {
                $nuevoLogo = base64_encode($logo->get());
                $mime = $logo->getMimeType();
            }

            $cambios = [];
            foreach ($diseno as $seccion => $valores) {
                if ($this->ordenarClaves($anterior[$seccion]) !== $this->ordenarClaves($valores)) {
                    $cambios[$seccion] = $valores;
                }
            }

            if ($cambios === [] && $registro->logo === $nuevoLogo) {
                return;
            }

            $opciones = $diseno;
            // Conservar los títulos de Taller anteriores incluso al restablecer el diseño general.
            $opciones['titulos']['personalizados'] += $this->titulosDeTaller(json_decode($registro->diseno ?? '{}', true, flags: JSON_THROW_ON_ERROR));
            unset($opciones['encabezado']['lineas']);
            $consulta->update([
                'lineas' => json_encode($diseno['encabezado']['lineas'], JSON_THROW_ON_ERROR),
                'diseno' => json_encode($opciones, JSON_THROW_ON_ERROR),
                'logo' => $nuevoLogo,
                'logo_mime' => $mime,
                'updated_at' => now(),
            ]);

            foreach ($cambios as $seccion => $valores) {
                $this->auditar($restablecer ? 'restablecer_diseno' : 'actualizacion', $seccion, $anterior[$seccion], $valores);
            }

            if ($registro->logo !== $nuevoLogo) {
                if ($restablecer && $cambios === []) {
                    $this->auditar('restablecer_diseno', 'logo', ['personalizado' => true], ['personalizado' => false]);
                }

                $accionLogo = match (true) {
                    $nuevoLogo === null => 'eliminar_logo',
                    $registro->logo === null => 'cargar_logo',
                    default => 'reemplazar_logo',
                };
                $this->auditar($accionLogo, 'logo', $this->metadatos($registro->logo, $registro->logo_mime), $this->metadatos($nuevoLogo, $mime));
            }
        });
    }

    /**
     * MySQL puede reordenar las claves JSON. El orden de las líneas y firmas sí importa.
     *
     * @param  array<array-key, mixed>  $valores
     * @return array<array-key, mixed>
     */
    private function ordenarClaves(array $valores): array
    {
        ksort($valores);
        foreach ($valores as $clave => $valor) {
            if (is_array($valor)) {
                $valores[$clave] = $this->ordenarClaves($valor);
            }
        }

        return $valores;
    }

    /** @return array{mime: ?string, huella: ?string} */
    private function metadatos(?string $logo, ?string $mime): array
    {
        return ['mime' => $mime, 'huella' => $logo === null ? null : hash('sha256', base64_decode($logo))];
    }

    /**
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     */
    private function auditar(string $accion, string $seccion, array $antes, array $despues): void
    {
        Auditoria::create([
            'modelo' => 'diseno_exportaciones',
            'registro_id' => 1,
            'accion' => $accion,
            'valores_anteriores' => ['apartado' => $seccion, ...$antes],
            'valores_nuevos' => ['apartado' => $seccion, ...$despues],
            'usuario_id' => auth()->id(),
            'ip_address' => request()->ip(),
        ]);
    }
}
