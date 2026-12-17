<div class="relative shrink-0" data-notifications x-data
    x-on:abrir-notificaciones="$wire.abrir()"
    x-on:toast.window="if ($event.detail?.type === 'success') $wire.$refresh()">
    <button type="button" wire:ignore.self data-notifications-toggle aria-controls="notifications-panel"
        aria-expanded="false" class="icon-button relative">
        <x-icon name="bell" />
        <span class="sr-only" aria-live="polite">Notificaciones, {{ $pendientes }} sin leer</span>
        @if ($pendientes)
            <span aria-hidden="true" class="absolute -top-1 -right-1 min-w-5 rounded-full bg-ink px-1 text-center text-xs leading-5 font-bold text-surface ring-2 ring-surface">{{ $pendientes > 99 ? '99+' : $pendientes }}</span>
        @endif
    </button>
    <section id="notifications-panel" wire:ignore.self hidden aria-labelledby="notifications-title"
        class="absolute top-14 right-0 w-96 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-line bg-surface text-sm text-ink shadow-lg">
        <div class="flex flex-wrap items-center justify-between gap-x-3 border-b border-line px-4 py-3">
            <div>
                <h2 id="notifications-title" class="text-base font-semibold">Notificaciones</h2>
                <p class="text-xs text-muted">{{ $pendientes ? $pendientes.' sin leer' : 'Todo al día' }}</p>
            </div>
            @if ($pendientes)
                <button type="button" wire:click="marcarTodas" wire:loading.attr="disabled"
                    class="min-h-11 font-semibold text-accent hover:underline">Marcar todas como leídas</button>
            @endif
        </div>
        <div wire:loading.block wire:target="abrir,cambiarPagina" role="status" class="p-5 text-center text-muted">Cargando avisos…</div>
        <div wire:loading.remove wire:target="abrir,cambiarPagina">
            @if ($avisos)
                <div wire:key="pagina-{{ $pagina }}" class="max-h-[calc(100dvh-17rem)] divide-y divide-line overflow-y-auto overscroll-contain">
                    @forelse ($avisos as $aviso)
                        @php
                            $resuelta = str_starts_with($aviso->type, 'resuelta:');
                            $pendiente = ! $resuelta && ! $aviso->read_at;
                            $destino = match ($aviso->type) {
                                'alerta:prestamos' => route('movimientos.prestamos', ['filtroEstado' => 'vencido']),
                                'alerta:taller' => route('taller.atencion.index', ['estadoAtencion' => 'emitidos_sin_pase', 'q' => $aviso->data['folio']]),
                                'alerta:herramientas' => route('inventario.herramientas'),
                                'alerta:insumos' => route('inventario.insumos'),
                                'alerta:tintas' => route('inventario.tintas'),
                                default => null,
                            };
                        @endphp
                        <article wire:key="aviso-{{ $aviso->id }}" @class(['flex gap-3 px-4 py-3', 'bg-accent-soft' => $pendiente])>
                            <span class="mt-1 text-accent"><x-icon :name="$destino ? 'alert-triangle' : ($pendiente ? 'bell' : 'check')" class="size-4" /></span>
                            <div class="min-w-0 flex-1 wrap-anywhere">
                                <h3 class="font-semibold">{{ $aviso->data['title'] ?? 'Notificación' }}</h3>
                                <p class="mt-1">{{ $aviso->data['message'] ?? '' }}</p>
                                <p class="mt-2 text-xs text-muted">{{ $aviso->created_at->format('d/m/Y H:i') }}</p>
                                @if ($resuelta)
                                    <p class="mt-1 text-xs font-semibold text-muted">Alerta resuelta</p>
                                @elseif ($destino)
                                    <a href="{{ $destino }}" class="mr-3 inline-flex min-h-11 items-center font-semibold text-accent underline underline-offset-4">Ir al módulo</a>
                                @endif
                                @if ($aviso->read_at)
                                    <p class="mt-1 text-xs text-muted">Leída el {{ $aviso->read_at->format('d/m/Y H:i') }}</p>
                                @elseif ($pendiente)
                                    <button type="button" wire:click="marcarLeida('{{ $aviso->id }}')" wire:loading.attr="disabled"
                                        class="min-h-11 font-semibold text-accent hover:underline">Marcar como leída<span class="sr-only">, {{ $aviso->data['title'] ?? 'Notificación' }}</span></button>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="grid justify-items-center gap-3 px-4 py-8 text-center text-muted">
                            <span class="rounded-full bg-canvas p-3"><x-icon name="bell" class="size-6" /></span>
                            <p>Aún no tienes notificaciones.</p>
                        </div>
                    @endforelse
                </div>
                @if ($avisos->hasPages())
                    <nav aria-label="Historial de notificaciones" class="flex items-center justify-between border-t border-line px-4">
                        <button type="button" wire:click="cambiarPagina({{ $pagina - 1 }})" @disabled($avisos->onFirstPage())
                            class="min-h-11 font-semibold text-accent disabled:text-muted">Anterior</button>
                        <span class="text-xs text-muted" aria-live="polite">Página {{ $pagina }}</span>
                        <button type="button" wire:click="cambiarPagina({{ $pagina + 1 }})" @disabled(! $avisos->hasMorePages())
                            class="min-h-11 font-semibold text-accent disabled:text-muted">Siguiente</button>
                    </nav>
                @endif
            @endif
        </div>
    </section>
</div>
