@php
    $iconos = [
        'dashboard' => 'dashboard', 'inventario.equipos' => 'monitor', 'inventario.herramientas' => 'tools',
        'inventario.insumos' => 'box', 'inventario.tintas' => 'drop', 'inventario.recargas' => 'refill',
        'movimientos.entradas' => 'entry', 'movimientos.salidas' => 'exit', 'movimientos.prestamos' => 'loan',
        'movimientos.devoluciones' => 'return', 'catalogos.categorias' => 'tag', 'catalogos.tipos-equipo' => 'devices',
        'catalogos.marcas' => 'brand', 'catalogos.departamentos' => 'building', 'catalogos.unidades-medida' => 'ruler',
        'historial.movimientos' => 'history', 'taller.ingresos' => 'box-in', 'taller.servicio' => 'tools',
        'taller.diagnostico' => 'audit', 'taller.pases' => 'box-out', 'usuarios' => 'users', 'auditoria' => 'audit',
        'roles' => 'shield', 'permisos.individuales' => 'key',
    ];
    $estados = $individual
        ? ['heredados' => 'Heredados del rol', 'individuales' => 'Permisos individuales', 'libres' => 'Sin asignar']
        : ['habilitados' => 'Habilitados', 'deshabilitados' => 'Deshabilitados'];
    $opcionesPermisos = [
        'filtro' => ['Permisos', ['' => 'Todos los permisos', ...$estados, 'protegidos' => 'Protegidos']],
        'modulo' => ['Módulo', ['' => 'Todos los módulos', ...$modulos]],
    ];
    $agregados = count(array_filter($cambios));
    $retirados = count($cambios) - $agregados;
@endphp

<div class="rounded-2xl border border-line bg-surface p-3 @lg:p-5">
    <h3 class="mb-3 text-base font-semibold">Permisos por módulo</h3>
    @include('livewire.administracion.configuracion.buscador', [
        'campoBusqueda' => 'buscar', 'etiquetaBusqueda' => 'Buscar por permiso, descripción o módulo',
        'ejemplo' => 'Buscar permisos', 'objeto' => 'permisos', 'opciones' => $opcionesPermisos, 'limpiar' => 'limpiarFiltros',
    ])
    <div class="my-1 flex flex-wrap items-center justify-between gap-x-3 text-xs">
        <span role="status" class="text-muted">{{ count($grupos) }} {{ count($grupos) === 1 ? 'módulo' : 'módulos' }}</span>
        <div class="flex flex-wrap gap-x-3 font-semibold text-accent-ink">
            <button type="button" wire:click="expandir(true)" class="min-h-11 cursor-pointer hover:underline">Expandir todo</button>
            <button type="button" wire:click="expandir(false)" class="min-h-11 cursor-pointer hover:underline">Contraer todo</button>
        </div>
    </div>
    @if ($buscar || $filtro || $modulo)
        <p class="mb-3 text-xs text-muted">El interruptor de cada módulo solo cambia los permisos editables visibles.</p>
    @endif
    <div class="space-y-3">
        @forelse ($grupos as $prefijo => $grupo)
            @php
                $abierto = in_array($prefijo, $abiertos, true);
                $parcial = $grupo['habilitados'] > 0 && $grupo['habilitados'] < $grupo['total'];
                $editable = $grupo['editables'] !== [];
            @endphp
            <section wire:key="grupo-{{ $prefijo }}" class="rounded-xl border border-line">
                <div class="flex items-center gap-2 rounded-xl bg-canvas px-2 py-1.5 @lg:px-4">
                    <h4 class="min-w-0 flex-1">
                        <button type="button" wire:click="desplegar('{{ $prefijo }}')" aria-expanded="{{ $abierto ? 'true' : 'false' }}"
                            class="flex min-h-11 w-full cursor-pointer items-center gap-2 rounded-lg text-left @lg:gap-3">
                            <x-icon name="chevron" @class(['size-4 shrink-0 text-muted motion-safe:transition-transform', 'rotate-90' => $abierto]) />
                            <span class="hidden size-9 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent-ink @xs:grid">
                                <x-icon :name="$iconos[$prefijo] ?? 'key'" class="size-5" />
                            </span>
                            <span class="flex min-w-0 flex-1 flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                <span class="text-sm font-semibold wrap-anywhere">{{ $grupo['nombre'] }}</span>
                                <span class="flex flex-wrap items-center gap-1.5 text-xs font-medium text-muted">
                                    @if ($parcial)
                                        <span class="rounded-full bg-accent-soft px-2 py-0.5 font-semibold text-accent-ink">Parcial</span>
                                    @endif
                                    {{ $grupo['habilitados'] }} de {{ $grupo['total'] }} <span class="sr-only">habilitados</span>
                                </span>
                            </span>
                        </button>
                    </h4>
                    <x-administracion.interruptor-permiso :activo="$editable ? $grupo['activo'] : $grupo['habilitados'] === $grupo['total']"
                        :editable="$editable" :etiqueta="$grupo['nombre'].($editable ? ', permisos editables visibles' : ', sin permisos editables visibles')"
                        accion="alternarGrupo('{{ $prefijo }}')" />
                </div>
                @if ($abierto)
                    <ul class="divide-y divide-line border-t border-line px-3 @lg:px-4">
                        @foreach ($grupo['permisos'] as $clave => $permiso)
                            <li wire:key="permiso-{{ $clave }}" class="flex items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="text-sm font-semibold">{{ $permiso['nombre'] }}</span>
                                        @if ($individual)
                                            <span @class(['rounded-full px-2 py-0.5 text-xs font-medium',
                                                'bg-accent-soft text-accent-ink' => $permiso['individual'],
                                                'bg-neutral-state text-neutral-state-ink' => ! $permiso['individual']])>
                                                {{ $permiso['heredado'] ? 'Heredado del rol' : ($permiso['individual'] ? 'Permiso individual' : 'Sin asignar') }}
                                            </span>
                                        @endif
                                        @if (isset($cambios[$clave]))
                                            <span class="text-xs font-semibold text-accent-ink">{{ $permiso['activo'] ? 'Por agregar' : 'Por retirar' }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs leading-relaxed text-muted">{{ $permiso['descripcion'] }}</p>
                                    @unless ($permiso['editable'])
                                        <p id="bloqueo-{{ $clave }}" class="mt-1 flex items-start gap-1 text-xs text-muted">
                                            <x-icon name="lock" class="size-3.5 shrink-0" />
                                            {{ match (true) {
                                                $permiso['heredado'] => 'Se administra desde Roles y permisos.',
                                                ! $individual && ! $estado['editables'] => 'El rol Superadministrador está protegido.',
                                                $permiso['alcance'] === 'exclusivo' => 'Exclusivo del Superadministrador.',
                                                $permiso['alcance'] === 'delegacion' => 'Solo el Superadministrador puede delegarlo a un administrador individual.',
                                                $permiso['alcance'] === 'administrativo' => 'Requiere el rol Administrador.',
                                                default => 'No tienes autorización para asignar este permiso.',
                                            } }}
                                        </p>
                                    @endunless
                                    @if ($individual && $permiso['activo'] && ! isset($cambios[$clave]) && ! in_array($clave, $estado['efectivos'], true))
                                        <p class="mt-1 text-xs font-semibold text-muted">Asignado sin acceso efectivo. Revisa el estado de la cuenta y los permisos requeridos.</p>
                                    @endif
                                </div>
                                <x-administracion.interruptor-permiso :activo="$permiso['activo']" :editable="$permiso['editable']"
                                    :etiqueta="$grupo['nombre'].', '.$permiso['nombre']" :aria-describedby="$permiso['editable'] ? null : 'bloqueo-'.$clave"
                                    accion="alternar('{{ $clave }}')" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @empty
            <p class="rounded-xl border border-dashed border-line px-3 py-8 text-center text-sm text-muted">No hay permisos que coincidan con la búsqueda y los filtros.</p>
        @endforelse
    </div>
</div>

@include('livewire.administracion.configuracion.acciones')
