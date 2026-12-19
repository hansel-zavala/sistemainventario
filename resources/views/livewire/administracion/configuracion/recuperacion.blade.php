<section class="rounded-2xl border border-line bg-surface p-5 text-sm" aria-labelledby="recuperacion-titulo">
    <div class="flex items-center gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-accent-soft text-accent-ink"><x-icon name="shield" class="size-5" /></span>
        <div>
            <h2 class="text-base font-bold" id="recuperacion-titulo">Recuperación de base de datos</h2>
            <p class="text-muted">Primero se comprueba la copia en una base temporal. El análisis no modifica los datos activos.</p>
        </div>
    </div>
    @foreach (['archivo', 'recuperacion', 'confirmacion', 'password', 'analisis'] as $campoError)
        @error($campoError)<p role="alert" class="mt-3 font-semibold text-red-600">{{ $message }}</p>@enderror
    @endforeach
    @if($ocupado && $historial->contains(fn ($fila) => $fila->operacion === 'restaurar' && in_array($fila->estado, ['pendiente','procesando'])))
        <p class="mt-4 rounded-xl bg-accent-soft p-4 text-accent-ink" role="status">Recuperación solicitada. El sistema entrará en mantenimiento. Vuelve a cargar esta página en unos minutos y revisa el historial.</p>
    @elseif(!$ocupado)
        <form action="{{ route('administracion.configuracion.respaldos.analizar') }}" method="POST" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="min-w-0 flex-1 basis-64 font-semibold">Archivo cifrado (.sql.enc, máximo 256 MB)
                <input name="archivo" type="file" accept=".enc" required class="mt-2 block min-h-11 w-full rounded-xl border border-line bg-canvas p-2 text-xs font-normal file:mr-3 file:cursor-pointer file:font-bold file:text-accent-ink">
            </label>
            <button class="secondary-button min-h-11">Analizar copia</button>
        </form>
        @if($vista)
            <div class="mt-5 space-y-3 rounded-xl border border-line bg-canvas p-4">
                <h3 class="font-bold">Copia verificada · {{ count($vista['filas']) }} tablas · {{ number_format(array_sum($vista['filas'])) }} registros</h3>
                <p class="break-all">{{ $vista['nombre'] }} · {{ number_format($vista['bytes']/1048576, 2) }} MB</p>
                <details>
                    <summary class="cursor-pointer font-semibold text-accent-ink">Ver tablas y huella SHA-256</summary>
                    <p class="my-2 break-all font-mono text-xs">{{ $vista['sha'] }}</p>
                    <dl class="grid gap-x-6 @xl:grid-cols-2">
                        @foreach($vista['filas'] as $tabla => $cantidad)
                            <div class="flex justify-between gap-2 border-b border-line py-1 text-xs"><dt class="break-all">{{ $tabla }}</dt><dd>{{ $cantidad }}</dd></div>
                        @endforeach
                    </dl>
                </details>
                <p><strong>Se reemplazarán los datos operativos</strong> de inventario, préstamos, taller, reportes y notificaciones. Se conservan las cuentas y permisos actuales, la auditoría y la configuración e historial de respaldos. No se recuperan documentos físicos.</p>
                <p>Antes de aplicar los cambios se activará el mantenimiento y se guardará una copia preventiva cifrada durante al menos 7 días. La vista previa vence a las {{ date('H:i:s', $vista['vence']) }}.</p>
                <form action="{{ route('administracion.configuracion.respaldos.restaurar') }}" method="POST" class="grid items-end gap-3 @xl:grid-cols-2">
                    @csrf
                    <input type="hidden" name="analisis" value="{{ $vista['id'] }}">
                    <label class="font-semibold">Escribe RESTAURAR
                        <input required name="confirmacion" pattern="RESTAURAR" autocomplete="off" class="mt-1 min-h-11 w-full rounded-xl border border-line bg-surface px-3">
                    </label>
                    <label class="font-semibold">Tu contraseña actual
                        <input required type="password" name="password" autocomplete="current-password" class="mt-1 min-h-11 w-full rounded-xl border border-line bg-surface px-3">
                    </label>
                    <button class="min-h-11 rounded-xl bg-red-700 px-4 font-semibold text-white hover:bg-red-800 @xl:col-span-2">Confirmar recuperación y activar mantenimiento</button>
                </form>
            </div>
        @endif
    @else
        <p class="mt-3 text-muted" role="status">Hay una operación en curso. Consulta el progreso en el historial.</p>
    @endif
</section>
