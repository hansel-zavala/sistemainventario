<?php

declare(strict_types=1);

namespace App\Livewire\Administracion\Configuracion;

use App\Livewire\NotificaOperaciones;
use App\Services\Administracion\Permisos\AdministrarPermisos;
use App\Services\Administracion\Permisos\CatalogoPermisos;
use App\Services\Administracion\Usuarios\ProtegerSuperadministrador;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

abstract class EditorPermisos extends Component
{
    use NotificaOperaciones;

    public string $buscar = '';

    public string $filtro = '';

    public string $modulo = '';

    /** @var array<string, bool> */
    #[Locked]
    public array $cambios = [];

    /** @var array{solicitados: list<string>, dependientes: list<string>}|null */
    #[Locked]
    public ?array $retiro = null;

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
    abstract protected function guardar(array $agregar, array $retirar): string;

    public function alternar(string $clave): void
    {
        $estado = $this->estado();
        abort_unless(in_array($clave, $estado['editables'], true), 403);
        $this->cambiarSeleccion([$clave], ! $this->habilitado($clave, $estado), $estado);
    }

    public function alternarGrupo(string $prefijo): void
    {
        $estado = $this->estado();
        $grupo = $this->grupos($estado)[$prefijo] ?? null;
        abort_unless($grupo && $grupo['editables'] !== [], 403);

        $this->cambiarSeleccion($grupo['editables'], ! $grupo['activo'], $estado);
    }

    /**
     * @param  list<string>  $claves
     * @param  array<string, mixed>  $estado
     */
    private function cambiarSeleccion(array $claves, bool $activar, array $estado): void
    {
        $this->cerrarConfirmacion();
        $this->resetValidation();
        if (! $activar && $this->revisarDependencias($claves, $estado)) {
            return;
        }

        foreach ($claves as $clave) {
            $this->marcar($clave, $activar, $estado);
        }
    }

    /**
     * @param  list<string>  $solicitados
     * @param  array<string, mixed>  $estado
     */
    private function revisarDependencias(array $solicitados, array $estado): bool
    {
        $afectados = $solicitados;
        $catalogo = CatalogoPermisos::todos();
        do {
            $cantidad = count($afectados);
            foreach ($catalogo as $clave => $permiso) {
                if (! in_array($clave, $afectados, true) && $this->habilitado($clave, $estado)
                    && array_intersect($permiso['requiere'], $afectados) !== []) {
                    $afectados[] = $clave;
                }
            }
        } while (count($afectados) > $cantidad);

        $dependientes = array_values(array_diff($afectados, $solicitados));
        if ($dependientes === []) {
            return false;
        }
        if (array_diff($afectados, $estado['editables']) !== []) {
            $this->notificarResultado('No se puede desactivar', 'Hay permisos dependientes que no puedes modificar desde este editor.', 'warning');

            return true;
        }

        $this->retiro = compact('solicitados', 'dependientes');
        $this->version = $this->huella($estado);
        $this->confirmacion = 'dependencias';

        return true;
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
        if ($this->cambios !== []) {
            $this->notificarResultado('Cambios descartados', 'Se conservaron los permisos guardados.', 'info');
        }
        $this->reset('cambios');
        $this->cerrarConfirmacion();
        $this->resetValidation();
    }

    public function cerrarConfirmacion(): void
    {
        $this->reset('confirmacion', 'version', 'retiro');
    }

    public function revisar(): void
    {
        abort_if($this->cambios === [], 422);
        $estado = $this->estado();
        abort_if(array_diff(array_keys($this->cambios), $estado['editables']) !== [], 403);
        $this->resetValidation();
        $retiros = array_keys($this->cambios, false, true);
        if ($retiros !== [] && $this->revisarDependencias($retiros, $estado)) {
            return;
        }
        $this->version = $this->huella($estado);
        $this->confirmacion = 'guardar';
    }

    public function confirmar(): void
    {
        abort_if($this->confirmacion === '', 403);
        try {
            if ($this->confirmacion === 'dependencias') {
                $estado = $this->estado();
                if ($this->version !== $this->huella($estado)) {
                    $this->notificarResultado('Los accesos cambiaron', 'Revisa los permisos actuales antes de volver a desactivarlos.', 'warning');

                    return;
                }

                $claves = [...$this->retiro['solicitados'], ...$this->retiro['dependientes']];
                abort_if(array_diff($claves, $estado['editables']) !== [], 403);
                foreach ($claves as $clave) {
                    $this->marcar($clave, false, $estado);
                }
                if ($this->cambios !== []) {
                    $this->notificarResultado('Selección actualizada', 'Revisa y guarda los cambios para aplicar la nueva selección de permisos.', 'info');
                }

                return;
            }

            $mensaje = DB::transaction(function (): string {
                ProtegerSuperadministrador::bloquearRol();
                if ($this->version !== $this->huella($this->estado())) {
                    throw ValidationException::withMessages(['permisos' => 'Los accesos cambiaron. Revisa la selección antes de confirmar de nuevo.']);
                }

                return $this->guardar(array_keys(array_filter($this->cambios)), array_keys(array_filter($this->cambios, fn (bool $valor): bool => ! $valor)));
            }, 3);
        } catch (ValidationException $error) {
            $etiquetas = [];
            foreach (CatalogoPermisos::todos() as $clave => $permiso) {
                $etiquetas[$clave] = '«'.$permiso['nombre'].'» en '.$permiso['modulo'];
            }
            $mensaje = strtr($error->errors()['permisos'][0] ?? 'Revisa la selección de permisos.', $etiquetas);
            $this->addError('permisos', $mensaje);
            $this->notificarResultado('Revisa los permisos', $mensaje, 'warning');

            return;
        } catch (QueryException $error) {
            report($error);
            $this->notificarResultado('No se guardaron los permisos', 'Revisa la selección e inténtalo de nuevo.', 'error');

            return;
        } finally {
            $this->cerrarConfirmacion();
        }

        $this->reset('cambios');
        $this->resetValidation();
        $this->notificarExito('Cambios guardados', $mensaje);
    }

    /** @param array<string, mixed> $estado */
    protected function huella(array $estado): string
    {
        return hash('sha256', json_encode($estado, JSON_THROW_ON_ERROR));
    }

    /** @param array<string, mixed> $estado */
    private function marcar(string $clave, bool $activo, array $estado): void
    {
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
