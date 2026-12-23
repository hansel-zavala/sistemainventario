@php($generado = now())
<figure class="min-w-0 rounded-xl border border-line bg-canvas p-3 @3xl:sticky @3xl:top-4">
    <figcaption class="mb-3 flex items-center gap-2 text-sm font-semibold">
        <x-icon name="eye" class="size-4 text-accent-ink" /> Vista previa
        <span class="ml-auto text-xs font-normal text-muted" x-text="paper.name + ' · ' + $wire.pagina.orientacion"></span>
    </figcaption>
    <label for="ejemplo" class="text-xs font-semibold">Documento de ejemplo</label>
    <select id="ejemplo" x-model="documentId" x-init="originals = Object.fromEntries(Array.from($el.options, option => [option.value, option.text]))"
        class="mt-1 mb-4 min-h-11 w-full rounded-xl border border-line bg-surface px-3 text-sm text-ink">
        @foreach ($documentos as $grupo => $lista)
            <optgroup label="{{ $grupo }}">
                @foreach ($lista as $clave => $documento)
                    <option value="{{ $clave }}">{{ $documento['titulo'] }}</option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
    <div class="max-h-[65vh] overflow-auto p-1" x-ref="sheet" tabindex="0" aria-label="Hoja de ejemplo">
        <div class="@container mx-auto min-w-72 bg-white text-[#243746] shadow-md" style="color-scheme:light">
            <div class="flex w-full flex-col wrap-anywhere" :style="sheetStyle">
                <div class="flex items-center gap-[2cqw] pb-[1.8cqw]"
                    :style="{ flexDirection: { izquierda: 'row', centro: 'column', derecha: 'row-reverse' }[$wire.encabezado.distribucion],
                        textAlign: $wire.encabezado.distribucion === 'centro' ? 'center' : 'left',
                        color: $wire.encabezado.color, borderBottom: $wire.encabezado.mostrarLinea ? $wire.encabezado.grosorLinea + 'px solid ' + $wire.encabezado.colorLinea : 'none' }">
                    <img x-show="$wire.encabezado.mostrarLogo" :src="image" alt="" class="shrink-0 object-contain"
                        :style="{ width: $wire.encabezado.tamanoLogo / 5 + 'cqw', height: $wire.encabezado.tamanoLogo / 5 + 'cqw' }">
                    <div class="min-w-0 flex-1 leading-snug" :style="{ fontSize: $wire.encabezado.tamanoTexto / 5 + 'cqw' }">
                        <template x-for="(line, index) in lines.slice(0, 8)" :key="index">
                            <p class="min-h-[1.375em] whitespace-pre-wrap" :class="{ 'font-bold': !index && $wire.encabezado.primeraLineaNegrita }" x-text="line"></p>
                        </template>
                    </div>
                </div>
                <h3 class="my-[3cqw] leading-tight" :style="textStyle(documentId in $wire.personalizados ? $wire.titulos : @js($estiloTituloInicial))"
                    x-text="$wire.personalizados[documentId]?.trim() || originals[documentId]"></h3>
                <table class="export-sample" :style="tableStyle($wire.plantilla)">
                    <thead>
                        <tr><th>Código</th><th>Descripción</th><th>Departamento</th></tr>
                    </thead>
                    <tbody>
                        @foreach (['Computadora portátil' => 'Administración', 'Monitor LED' => 'Informática', 'Impresora láser' => 'Contabilidad', 'Teclado USB' => 'Secretaría'] as $articulo => $departamento)
                            <tr>
                                <td>INV-00{{ $loop->iteration }}</td>
                                <td>{{ $articulo }}</td>
                                <td>{{ $departamento }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="flex shrink-0 break-inside-avoid gap-[2cqw] text-center text-[1.8cqw] leading-snug"
                    x-show="visibleSignatures.length" :style="signatureStyle">
                    <template x-for="(entry, index) in visibleSignatures" :key="index">
                        <div class="w-1/3 min-w-0 border-t border-current pt-[0.8cqw]">
                            <p class="font-semibold" x-text="entry.nombre"></p>
                            <p x-text="entry.cargo"></p>
                            <p x-show="entry.responsabilidad?.trim()" x-text="entry.responsabilidad"></p>
                        </div>
                    </template>
                </div>
                <div class="mt-auto pt-[3cqw]" x-show="$wire.pie.mostrar" x-cloak>
                    <div class="space-y-[0.8cqw] pt-[1.5cqw] leading-snug" :style="textStyle($wire.pie)" :class="{ 'border-t border-current': $wire.pie.mostrarLinea }">
                        <p class="whitespace-pre-wrap" x-show="$wire.pie.texto.trim()" x-text="$wire.pie.texto"></p>
                        <p x-show="$wire.pie.filtros">Filtros: Departamento · Informática</p>
                        <p x-text="[$wire.pie.fecha && '{{ $generado->format('d/m/Y') }}', $wire.pie.hora && '{{ $generado->format('H:i') }}',
                            $wire.pie.usuario && 'Generado por Usuario de ejemplo', $wire.pie.numeracion && 'Página 1 de 1'].filter(Boolean).join(' · ')"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <p class="mt-3 text-xs text-muted">Datos de ejemplo. La presentación puede variar según el formato de exportación.</p>
    <p x-show="tab === 'firmas' && !acceptsSignatures" class="mt-2 text-xs font-semibold text-accent-ink">Este documento conserva sus firmas propias.</p>
</figure>
