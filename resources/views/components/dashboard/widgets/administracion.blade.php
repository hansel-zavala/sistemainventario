@props(['titulo', 'resumen'])

<section aria-labelledby="administracion" class="col-span-full rounded-xl border border-line bg-surface p-5 shadow-sm">
    <h2 id="administracion" class="flex items-center gap-2 text-lg font-semibold text-ink"><x-icon name="shield" class="text-accent-ink" />{{ $titulo }}</h2>
    @if ($resumen === null)
        <p class="mt-3 text-sm text-muted">Información no disponible</p>
    @else
        <div class="mt-3 flex flex-wrap gap-x-10 gap-y-3">
            @foreach ($resumen as $clave => $total)
                <a href="{{ route($clave === 'auditoria' ? 'administracion.auditorias' : 'administracion.usuarios') }}"
                    class="inline-flex min-h-11 items-center gap-2 text-sm text-muted hover:text-accent-ink hover:underline">
                    <strong class="text-2xl text-ink tabular-nums">{{ number_format($total) }}</strong>
                    {{ ['activos' => 'Usuarios activos', 'inactivos' => 'Usuarios inactivos', 'auditoria' => 'Eventos de administración y acceso de hoy'][$clave] }}
                    <x-icon name="arrow-right" class="size-4" />
                </a>
            @endforeach
        </div>
    @endif
</section>
