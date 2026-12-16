<?php

declare(strict_types=1);

namespace App\Livewire\Administracion\Configuracion;

use App\Services\AdministrarPermisos;
use App\Services\CatalogoPermisos;
use App\Services\ProtegerSuperadministrador;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class EditorPermisos extends Component
{
    public string $buscar = '';

    public string $filtro = '';

    public string $modulo = '';

    /** @var array<string, bool> */
    #[Locked]
    public array $cambios = [];

    #[Locked]
    public string $confirmacion = '';

    #[Locked]
    public string $version = '';

    /** @var list<string> */
    #[Locked]
    public array $abiertos = ['inventario.equipos'];

    protected AdministrarPermisos $servicio;

    /** @return array<string, mixed> */
    abstract protected function estado(): array;

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $retirar
     */
    abstract protected function guardar(array $agregar, array $retirar): void;

    public function alternar(string $clave): void
    {
        $estado = $this->estado();
        abort_unless(in_array($clave, $estado['editables'], true), 403);
        $this->marcar($clave, ! $this->habilitado($clave, $estado), $estado);
    }

    public function alternarGrupo(string $prefijo): void
    {
        $estado = $this->estado();
        $grupo = $this->grupos($estado)[$prefijo] ?? null;
        abort_unless($grupo && $grupo['editables'] !== [], 403);

        foreach ($grupo['editables'] as $clave) {
            $this->marcar($clave, ! $grupo['activo'], $estado);
        }
    }

    public function desplegar(string $prefijo): void
    {
        abort_unless(isset($this->modulos()[$prefijo]), 422);
        $this->abiertos = in_array($prefijo, $this->abiertos, true)
            ? array_values(array_diff($this->abiertos, [$prefijo]))
            : [...$this->abiertos, $prefijo];
    }

    public function expandir(bool $todos): void
    {
        $this->abiertos = $todos ? array_keys($this->modulos()) : [];
    }

    public function updatedBuscar(): void
    {
        $this->expandir(trim($this->buscar) !== '');
    }

    public function updatedFiltro(): void
    {
        $this->expandir(true);
    }

    public function updatedModulo(): void
    {
        $this->expandir(true);
    }

    public function limpiarFiltros(): void
    {
        $this->reset('buscar', 'filtro', 'modulo', 'abiertos');
    }

    public function cancelar(): void
    {
        $this->reset('cambios');
        $this->cerrarConfirmacion();
        $this->resetValidation();
    }

    public function cerrarConfirmacion(): void
    {
        $this->reset('confirmacion', 'version');
    }

    public function revisar(): void
    {
        abort_if($this->cambios === [], 422);
        $estado = $this->estado();
        abort_if(array_diff(array_keys($this->cambios), $estado['editables']) !== [], 403);
        $this->resetValidation();
        $this->version = $this->huella($estado);
        $this->confirmacion = 'guardar';
    }

    public function confirmar(): void
    {
        abort_if($this->confirmacion === '', 403);
        try {
            DB::transaction(function (): void {
                ProtegerSuperadministrador::bloquearRol();
                if ($this->version !== $this->huella($this->estado())) {
                    throw ValidationException::withMessages(['permisos' => 'Los accesos cambiaron. Revisa la selección antes de confirmar de nuevo.']);
                }

                $this->guardar(array_keys(array_filter($this->cambios)), array_keys(array_filter($this->cambios, fn (bool $valor): bool => ! $valor)));
            }, 3);
        } catch (ValidationException $error) {
            $etiquetas = [];
            foreach (CatalogoPermisos::todos() as $clave => $permiso) {
                $etiquetas[$clave] = '«'.$permiso['nombre'].'» en '.$permiso['modulo'];
            }
            $this->addError('permisos', strtr($error->errors()['permisos'][0], $etiquetas));

            return;
        } catch (QueryException $error) {
            report($error);
            $this->addError('permisos', 'No se pudieron guardar los permisos. Inténtalo de nuevo.');

            return;
        } finally {
            $this->cerrarConfirmacion();
        }

        $this->cancelar();
        $this->dispatch('toast', type: 'success', title: 'Cambios guardados', message: 'Los permisos se actualizaron correctamente.');
    }

    /** @param array<string, mixed> $estado */
    protected function huella(array $estado): string
    {
        return hash('sha256', json_encode($estado, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $estado */
    private function marcar(string $clave, bool $activo, array $estado): void
    {
        $this->cerrarConfirmacion();
        $this->resetValidation();
        if (in_array($clave, $estado['directos'] ?? $estado['habilitados'], true) === $activo) {
            unset($this->cambios[$clave]);

            return;
        }

        $this->cambios[$clave] = $activo;
    }

    /** @param array<string, mixed> $estado */
    private function habilitado(string $clave, array $estado): bool
    {
        return $this->cambios[$clave] ?? in_array($clave, $estado['habilitados'], true);
    }

    /** @return array<string, string> */
    protected function modulos(): array
    {
        $modulos = [];
        foreach (CatalogoPermisos::todos() as $clave => $permiso) {
            $modulos[Str::beforeLast($clave, '.')] = $permiso['modulo'];
        }

        return $modulos;
    }

    /**
     * @param  array<string, mixed>  $estado
     * @return array<string, array<string, mixed>>
     */
    protected function grupos(array $estado): array
    {
        $grupos = [];
        $texto = Str::lower(Str::ascii(trim($this->buscar)));
        foreach (CatalogoPermisos::todos() as $clave => $permiso) {
            $modulo = Str::beforeLast($clave, '.');
            if ($this->modulo !== '' && $this->modulo !== $modulo) {
                continue;
            }

            $activo = $this->habilitado($clave, $estado);
            $heredado = in_array($clave, $estado['heredados'] ?? [], true);
            $editable = in_array($clave, $estado['editables'], true);
            $individual = isset($estado['directos']) && ($this->cambios[$clave] ?? in_array($clave, $estado['directos'], true));
            $coincide = match ($this->filtro) {
                'habilitados' => $activo,
                'deshabilitados' => ! $activo,
                'heredados' => $heredado,
                'individuales' => $individual,
                'libres' => ! $individual && ! $heredado && $editable,
                'protegidos' => ! $editable && ! $heredado,
                default => true,
            };
            $contenido = $permiso['modulo'].' '.$permiso['nombre'].' '.$permiso['descripcion'].' '.$clave;
            $visible = $coincide && ($texto === '' || str_contains(Str::lower(Str::ascii($contenido)), $texto));

            $grupos[$modulo] ??= ['nombre' => $permiso['modulo'], 'total' => 0, 'habilitados' => 0, 'editables' => [], 'permisos' => [], 'activo' => true];
            $grupos[$modulo]['total']++;
            $grupos[$modulo]['habilitados'] += (int) $activo;
            if (! $visible) {
                continue;
            }
            if ($editable) {
                $grupos[$modulo]['editables'][] = $clave;
                $grupos[$modulo]['activo'] = $grupos[$modulo]['activo'] && $activo;
            }
            $grupos[$modulo]['permisos'][$clave] = $permiso + compact('activo', 'heredado', 'editable', 'individual');
        }

        return array_filter($grupos, fn (array $grupo): bool => $grupo['permisos'] !== []);
    }
}
