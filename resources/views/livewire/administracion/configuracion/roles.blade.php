@php
    $detalles = [
        'super_admin' => ['lock', 'Control completo del sistema y de los accesos.'],
        'Administrador' => ['shield', 'Gestiona usuarios, configuración y operaciones del sistema.'],
        'Técnico' => ['tools', 'Realiza operaciones de inventario y taller.'],
    ];
    $habilitados = count($estado['habilitados']);
@endphp

<x-administracion.panel-permisos seccion="roles" titulo="Roles y permisos" icono="shield"
    descripcion="Administra los permisos y niveles de acceso de los roles del sistema.">
    <x-slot:indicador><x-icon name="key" class="size-4 text-accent-ink" /> {{ $total }} permisos</x-slot:indicador>
    <x-slot:lista>
        <h2 class="px-1 text-base font-semibold">Roles del sistema</h2>
        @foreach ($roles as $id => $datos)
            <button type="button" wire:key="rol-{{ $id }}"
                @if ($cambios)
                    aria-haspopup="dialog" data-record="Cambiar a {{ $datos['nombre'] }}"
                    x-on:click="$dispatch('confirm-action', { type: 'discard', record: $el.dataset.record, run: () => $wire.seleccionarRol(@js($id)) })"
                @else
                    wire:click="seleccionarRol('{{ $id }}')"
                @endif
                aria-pressed="{{ $rol === $id ? 'true' : 'false' }}" @disabled($rol === $id)
                class="block w-full cursor-pointer space-y-2 rounded-xl border border-line p-3 text-left enabled:hover:bg-canvas aria-pressed:cursor-default aria-pressed:border-accent aria-pressed:bg-accent-soft">
                <span class="flex items-center gap-2 text-sm font-semibold">
                    <x-icon :name="$detalles[$id][0]" class="size-5 shrink-0 text-accent-ink" />
                    <span class="flex-1 wrap-anywhere">{{ $datos['nombre'] }}</span>
                    @if ($rol === $id)
                        <x-icon name="check" class="size-4 shrink-0 text-accent-ink" />
                    @endif
                </span>
                <span class="block text-xs leading-relaxed text-muted">{{ $detalles[$id][1] }}</span>
                <span class="flex flex-wrap justify-between gap-1 text-xs font-medium">
                    <span>{{ $datos['usuarios'] }} {{ $datos['usuarios'] === 1 ? 'usuario' : 'usuarios' }}</span>
                    <span>{{ count($datos['habilitados']) }} de {{ $total }} permisos</span>
                </span>
                <span class="block text-xs font-semibold text-accent-ink">{{ $datos['editables'] ? 'Configurable' : 'Rol protegido' }}</span>
            </button>
        @endforeach
    </x-slot:lista>

    <div class="rounded-2xl border border-line bg-surface p-4 @lg:p-5">
        <div class="flex items-center gap-3">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink">
                <x-icon :name="$detalles[$rol][0]" class="size-6" />
            </span>
            <div>
                <h2 class="text-lg font-semibold wrap-anywhere">{{ $estado['nombre'] }}</h2>
                <p class="text-sm text-muted">{{ $detalles[$rol][1] }}</p>
            </div>
        </div>
        @include('livewire.administracion.configuracion.resumen', [
            'cifras' => ['Usuarios' => $estado['usuarios'], 'Habilitados' => $habilitados, 'Deshabilitados' => $total - $habilitados, 'Total' => $total],
            'aviso' => $estado['editables']
                ? 'Los cambios realizados en los permisos de este rol afectarán a todos los usuarios que lo tengan asignado.'
                : 'Rol protegido. El Superadministrador siempre conserva el acceso completo al sistema.',
        ])
    </div>
    @include('livewire.administracion.configuracion.editor', ['individual' => false, 'destino' => $estado['nombre']])
</x-administracion.panel-permisos>
