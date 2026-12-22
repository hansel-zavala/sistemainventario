<div class="grid gap-3 text-sm">
    <div class="rounded-xl border border-line px-3 py-1 font-semibold">
        @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'pie.mostrar', 'etiqueta' => 'Mostrar pie de página'])
    </div>
    <p x-show="!$wire.pie.mostrar" class="text-xs text-muted">El pie está oculto. Actívalo para ver los cambios en el documento.</p>
    <div class="grid gap-3 rounded-xl border border-line p-3">
        <label for="texto-pie" class="font-semibold">Información institucional</label>
        <textarea id="texto-pie" x-model="$wire.pie.texto" rows="3" maxlength="960" aria-describedby="contador-pie"
            placeholder="Municipalidad de La Ceiba | Departamento de Informática"
            class="w-full resize-y rounded-2xl border border-line bg-surface p-3"></textarea>
        <span id="contador-pie" class="text-right text-xs text-muted tabular-nums" x-text="$wire.pie.texto.length + ' / 960'"></span>
        @include('livewire.administracion.configuracion.diseno-estilo', ['seccion' => 'pie'])
        @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'pie.mostrarLinea', 'etiqueta' => 'Línea divisoria superior'])
    </div>
    <fieldset class="rounded-xl border border-line px-3 py-2">
        <legend class="px-1 font-semibold">Información del documento</legend>
        <div class="divide-y divide-line">
            @foreach (['numeracion' => 'Numeración de páginas', 'fecha' => 'Fecha de generación', 'hora' => 'Hora de generación', 'usuario' => 'Generado por', 'filtros' => 'Filtros aplicados'] as $campo => $etiqueta)
                @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'pie.'.$campo, 'etiqueta' => $etiqueta])
            @endforeach
        </div>
    </fieldset>
</div>
