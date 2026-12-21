@php
    $filtrosUsuarios = [];
    if (auth()->user()->esSuperadministradorActivo()) {
        $filtrosUsuarios['rolUsuario'] = ['Rol', ['' => 'Todos los roles', 'Administrador' => 'Administrador', 'Técnico' => 'Técnico']];
    }
    $filtrosUsuarios['estadoUsuario'] = ['Estado', ['' => 'Todos los estados', 'activo' => 'Activo', 'inactivo' => 'Inactivo']];
    $filtrosUsuarios['adicionales'] = ['Permisos adicionales', ['' => 'Todos los usuarios', 'con' => 'Con permisos adicionales', 'sin' => 'Sin permisos adicionales']];
@endphp

<x-administracion.panel-permisos seccion="individuales" titulo="Permisos individuales" icono="key"
    descripcion="Personaliza los accesos de cada usuario mediante permisos adicionales a los establecidos por su rol.">
    <x-slot:indicador><x-icon name="users" class="size-4 text-accent-ink" /> {{ $usuarios->total() }} {{ $usuarios->total() === 1 ? 'usuario' : 'usuarios' }}</x-slot:indicador>
    <x-slot:lista>
        <h2 class="px-1 text-base font-semibold">Usuarios</h2>
        @include('livewire.administracion.configuracion.buscador', [
            'campoBusqueda' => 'buscarUsuario', 'etiquetaBusqueda' => 'Buscar por nombre o correo electrónico',
            'ejemplo' => 'Nombre o correo', 'objeto' => 'usuarios', 'opciones' => $filtrosUsuarios, 'limpiar' => 'limpiarUsuarios',
        ])
        @forelse ($usuarios as $usuario)
            <button type="button" wire:key="usuario-{{ $usuario->id }}"
                @if ($cambios)
                    aria-haspopup="dialog" data-record="Cambiar a {{ $usuario->name }}"
                    x-on:click="$dispatch('confirm-action', { type: 'discard', record: $el.dataset.record, run: () => $wire.seleccionarUsuario({{ $usuario->id }}) })"
                @else
                    wire:click="seleccionarUsuario({{ $usuario->id }})"
                @endif
                aria-pressed="{{ $usuarioId === $usuario->id ? 'true' : 'false' }}" @disabled($usuarioId === $usuario->id)
                class="block w-full cursor-pointer rounded-xl border border-line p-3 text-left enabled:hover:bg-canvas aria-pressed:cursor-default aria-pressed:border-accent aria-pressed:bg-accent-soft">
                @include('livewire.administracion.configuracion.usuario', ['persona' => $usuario, 'ficha' => false])
            </button>
        @empty
            <p role="status" class="p-3 text-center text-sm text-muted">No se encontraron usuarios.</p>
        @endforelse
        @if ($usuarios->hasPages())
            <x-tablas.table-pagination :paginator="$usuarios" label="Paginación de usuarios" />
        @endif
    </x-slot:lista>

    @if ($seleccionado)
        <div class="rounded-2xl border border-line bg-surface p-4 @lg:p-5">
            <h2 class="sr-only">Usuario seleccionado</h2>
            @include('livewire.administracion.configuracion.usuario', ['persona' => $seleccionado, 'ficha' => true])
            @include('livewire.administracion.configuracion.resumen', [
                'cifras' => ['Heredados' => count($estado['heredados']), 'Adicionales' => count($estado['directos']), 'Efectivos' => count($estado['efectivos'])],
                'aviso' => 'Los permisos adicionales asignados en este apartado únicamente afectan al usuario seleccionado y no modifican los permisos generales de su rol.',
            ])
            <button type="button" wire:click="revisarRestablecimiento" wire:loading.attr="disabled" aria-haspopup="dialog" @disabled(! $estado['puedeRestablecer'] || $cambios)
                class="secondary-button mt-3 disabled:cursor-not-allowed disabled:opacity-60">
                <x-icon name="history" class="size-4 shrink-0" /> Restablecer permisos individuales
            </button>
            @if ($cambios)
                <p class="mt-2 text-xs text-muted">Guarda o cancela los cambios antes de restablecer.</p>
            @elseif (! $estado['puedeRestablecer'] && $estado['directos'])
                <p class="mt-2 text-xs text-muted">Solo el Superadministrador puede retirar todos los permisos de esta cuenta.</p>
            @endif
        </div>
        @include('livewire.administracion.configuracion.editor', ['individual' => true, 'destino' => $seleccionado->name])
    @else
        <p class="rounded-2xl border border-line bg-surface px-4 py-10 text-center text-sm text-muted">No hay cuentas disponibles para administrar.</p>
    @endif
</x-administracion.panel-permisos>
