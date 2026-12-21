@php
    $filtrosActivos = (int) ($campoBusquedaEquipo !== 'ambos') + (int) ($tipoBusquedaEquipo !== 0) + (int) ($marcaBusquedaEquipo !== 0);
    $cargandoBusqueda = 'buscarEquipo, campoBusquedaEquipo, tipoBusquedaEquipo, marcaBusquedaEquipo, limpiarFiltrosEquipo, previousPage, nextPage';
@endphp

<div wire:key="busqueda-equipo-ingreso" class="mt-4 min-w-0 space-y-3 rounded-xl border border-line bg-canvas p-3 sm:p-4">
    <div class="relative flex flex-col items-end gap-2 sm:flex-row sm:items-center">
        <div class="relative w-full min-w-0 flex-1">
            <label for="buscar-equipo-ingreso" class="sr-only">Buscar por número de inventario o de serie</label>
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
            <input id="buscar-equipo-ingreso" type="search" wire:model.live.debounce.300ms="buscarEquipo" maxlength="100"
                placeholder="Buscar por número de inventario o de serie" @keydown.enter.prevent
                @error('buscarEquipo') aria-invalid="true" aria-describedby="error-buscar-equipo" @enderror
                class="profile-input rounded-full bg-surface pl-9 placeholder:text-xs sm:placeholder:text-sm">
        </div>
        <div class="shrink-0" x-data="{ filtrosAbiertos: false }" @click.outside="filtrosAbiertos = false"
            @keydown.escape="if (filtrosAbiertos) { $event.preventDefault(); $event.stopPropagation(); filtrosAbiertos = false; $refs.filtros.focus({ preventScroll: true }) }">
            <button type="button" class="secondary-button" x-ref="filtros" @click="filtrosAbiertos = !filtrosAbiertos"
                aria-expanded="false" :aria-expanded="filtrosAbiertos" aria-controls="filtros-buscar-equipo">
                <x-icon name="columns" class="size-4" />
                Filtros
                @if ($filtrosActivos)
                    <span class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent-ink">
                        {{ $filtrosActivos }}<span class="sr-only">{{ $filtrosActivos === 1 ? ' activo' : ' activos' }}</span>
                    </span>
                @endif
            </button>

            <div id="filtros-buscar-equipo" x-show="filtrosAbiertos" style="display: none"
                role="region" aria-labelledby="titulo-filtros-buscar-equipo"
                class="absolute inset-x-0 top-full z-30 mt-2 max-h-[50dvh] overflow-y-auto rounded-xl border border-line bg-surface p-4 text-ink shadow-xl sm:left-auto sm:w-96">
                <h4 id="titulo-filtros-buscar-equipo" class="mb-3 text-sm font-semibold">Filtros</h4>
                <div class="grid grid-cols-2 gap-3">
                    <div class="col-span-2 min-w-0 space-y-1">
                        <label for="campo-buscar-equipo" class="block text-sm font-medium text-muted">Buscar por</label>
                        <x-searchable-select id="campo-buscar-equipo" label="Buscar por" model="campoBusquedaEquipo" external-label
                            :options="['ambos' => 'Inventario o serie', 'inventario' => 'Solo inventario', 'serie' => 'Solo serie']" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <label for="tipo-buscar-equipo" class="block text-sm font-medium text-muted">Tipo de equipo</label>
                        <x-searchable-select id="tipo-buscar-equipo" label="Tipo de equipo" model="tipoBusquedaEquipo" external-label
                            :options="collect([0 => 'Todos'])->union($tiposBusquedaEquipo->pluck('nombre', 'id'))" />
                    </div>
                    <div class="min-w-0 space-y-1">
                        <label for="marca-buscar-equipo" class="block text-sm font-medium text-muted">Marca</label>
                        <x-searchable-select id="marca-buscar-equipo" label="Marca" model="marcaBusquedaEquipo" external-label
                            :options="collect([0 => 'Todas'])->union($marcasBusquedaEquipo->pluck('nombre', 'id'))" />
                    </div>
                </div>
                <div class="mt-4 flex justify-end">
                    <button type="button" wire:click="limpiarFiltrosEquipo" wire:loading.attr="disabled" wire:target="limpiarFiltrosEquipo"
                        @disabled($filtrosActivos === 0)
                        class="secondary-button disabled:cursor-not-allowed disabled:opacity-50">
                        Limpiar filtros
                    </button>
                </div>
            </div>
        </div>
    </div>

    @error('buscarEquipo')
        <p id="error-buscar-equipo" role="alert" class="text-sm text-red-700">{{ $message }}</p>
    @enderror

    <div class="space-y-2" wire:loading.attr="aria-busy" wire:target="{{ $cargandoBusqueda }}">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <h3 id="resultados-buscar-equipo" class="flex items-center gap-2 text-sm font-semibold text-ink">
                Resultados
                <span role="status" class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-800">
                    {{ $resultadosEquipo?->total() ?? 0 }}<span class="sr-only"> coincidencias</span>
                </span>
            </h3>
            <p class="text-xs text-muted sm:ml-auto sm:text-right">Al seleccionar un equipo, sus datos se completarán automáticamente</p>
        </div>

        <p wire:loading.delay wire:target="{{ $cargandoBusqueda }}" role="status" class="text-sm text-muted">Buscando equipos…</p>

        @if ($resultadosEquipo === null || $resultadosEquipo->isEmpty())
            <p class="rounded-lg border border-line bg-surface px-3 py-3 text-sm text-muted">
                {{ $resultadosEquipo === null ? 'Escribe un número de inventario o de serie, o aplica un filtro de tipo o marca.' : 'No se encontraron equipos que coincidan con la búsqueda.' }}
            </p>
        @else
            <div wire:key="tabla-buscar-equipo-{{ md5(serialize([$buscarEquipo, $campoBusquedaEquipo, $tipoBusquedaEquipo, $marcaBusquedaEquipo, $resultadosEquipo->currentPage()])) }}"
                role="region" aria-labelledby="resultados-buscar-equipo" tabindex="0"
                class="max-h-[352px] scroll-pt-12 overflow-auto overscroll-contain rounded-lg border border-line bg-surface">
                <table aria-labelledby="resultados-buscar-equipo" class="w-full table-fixed border-separate border-spacing-0 text-left text-sm">
                    <thead class="sticky top-0 z-10 bg-surface text-xs text-ink">
                        <tr class="[&>th]:h-10 [&>th]:border-b [&>th]:border-line [&>th]:bg-green-100/35 [&>th]:px-1.5 sm:[&>th]:px-3">
                            <th scope="col" class="font-semibold">Equipo</th>
                            <th scope="col" class="w-[22%] font-semibold">N.º de inventario</th>
                            <th scope="col" class="w-[20%] font-semibold">N.º de serie</th>
                            <th scope="col" class="w-[4.75rem] text-right font-semibold sm:w-28">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="[&>tr:not(:last-child)>*]:border-b [&>tr>*]:border-line">
                        @foreach ($resultadosEquipo as $equipo)
                            @php
                                $tipo = $equipo->tipoEquipo->nombre;
                                $marca = trim($equipo->marca->nombre);
                                $modelo = trim($equipo->modelo ?? '');
                                $marcaNormalizada = mb_strtolower($marca);
                                $modeloNormalizado = mb_strtolower($modelo);
                                $nombre = $modeloNormalizado === $marcaNormalizada || str_starts_with($modeloNormalizado, $marcaNormalizada.' ')
                                    ? $modelo : trim($marca.' '.$modelo);
                                $tipoNormalizado = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($tipo));
                                $icono = match (true) {
                                    str_contains($tipoNormalizado, 'impres'), str_contains($tipoNormalizado, 'multifunc') => 'printer',
                                    str_contains($tipoNormalizado, 'monitor'), str_contains($tipoNormalizado, 'pantalla'),
                                    str_contains($tipoNormalizado, 'televisor') => 'monitor',
                                    str_contains($tipoNormalizado, 'disco'), str_contains($tipoNormalizado, 'almacenamiento') => 'database',
                                    default => 'devices',
                                };
                            @endphp
                            <tr wire:key="seleccionar-equipo-{{ $equipo->id }}"
                                class="h-[62px] hover:bg-green-50 focus-within:bg-green-50 [&>td]:px-1.5 [&>td]:py-2 sm:[&>td]:px-3">
                                <td>
                                    <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:gap-2.5">
                                        <span class="grid size-6 shrink-0 place-items-center rounded-md bg-canvas text-muted sm:size-9 sm:rounded-lg">
                                            <x-icon :name="$icono" class="size-4" />
                                        </span>
                                        <div class="min-w-0 wrap-anywhere">
                                            <p class="text-xs font-semibold text-ink sm:text-sm">{{ $nombre }}</p>
                                            @if (! in_array(mb_strtolower(trim($tipo)), [mb_strtolower($nombre), $marcaNormalizada, $modeloNormalizado], true))
                                                <p class="text-xs text-muted">{{ $tipo }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="text-xs font-semibold wrap-anywhere text-ink sm:text-sm">{{ $equipo->numero_inventario }}</td>
                                <td class="text-xs wrap-anywhere text-muted sm:text-sm">{{ $equipo->numero_serie ?? '—' }}</td>
                                <td class="text-right">
                                    <button type="button" wire:click="seleccionarEquipo({{ $equipo->id }})" wire:loading.attr="disabled"
                                        wire:target="{{ $cargandoBusqueda }}, seleccionarEquipo"
                                        aria-label="Seleccionar equipo {{ $equipo->numero_inventario }}"
                                        class="secondary-button min-h-10 rounded-full px-1.5 py-1 text-xs text-green-800 hover:bg-green-100 disabled:opacity-50 sm:px-3">
                                        Seleccionar
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($resultadosEquipo->hasPages())
                <x-tablas.table-pagination :paginator="$resultadosEquipo" label="Páginas de equipos encontrados" />
            @endif
        @endif
    </div>
</div>
