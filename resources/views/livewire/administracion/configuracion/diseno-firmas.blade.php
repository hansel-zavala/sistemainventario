<div class="grid gap-4 text-sm">
    <div>
        @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'firmas.activas', 'etiqueta' => 'Activar firmas manuales'])
        <p class="text-xs leading-relaxed text-muted">Reserva hasta tres espacios para firmar a mano. No genera firmas digitales ni autoriza documentos.</p>
    </div>
    <template x-for="(entry, index) in $wire.firmas.responsables" :key="index">
        <fieldset class="grid min-w-0 gap-3 rounded-xl border border-line px-3 pb-3">
            <legend class="px-1 font-semibold" x-text="'Firma ' + (index + 1)"></legend>
            <div class="flex items-center gap-3">
                <div class="grow">
                    @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'firmas.responsables[index].activa', 'etiqueta' => 'Activa'])
                </div>
                <button type="button" class="icon-button rounded-full text-(--notice-error)" title="Eliminar firma"
                    :aria-label="'Eliminar firma ' + (index + 1)" x-on:click="confirm('removeSignature', index)">
                    <x-icon name="trash" class="size-4" />
                </button>
            </div>
            @foreach (['nombre' => 'Nombre del responsable', 'cargo' => 'Cargo o representación institucional', 'responsabilidad' => 'Tipo de responsabilidad'] as $campo => $etiqueta)
                <label class="grid min-w-0 gap-1 text-xs font-semibold">
                    <span>
                        {{ $etiqueta }}
                        @if ($campo === 'responsabilidad')
                            <span class="font-normal text-muted">(opcional)</span>
                        @else
                            <span aria-hidden="true" class="text-(--notice-error)">*</span>
                        @endif
                    </span>
                    <input type="text" maxlength="120" x-model="$wire.firmas.responsables[index].{{ $campo }}" aria-describedby="ayuda-firmas"
                        @if ($campo !== 'responsabilidad') required :aria-invalid="!entry.{{ $campo }}.trim()" @endif
                        class="min-h-11 w-full rounded-full border border-line bg-surface px-3 text-sm font-normal">
                </label>
            @endforeach
        </fieldset>
    </template>
    <p id="ayuda-firmas" x-show="$wire.firmas.responsables.length" class="text-xs text-muted"
        :class="{ 'text-(--notice-error)': signatureError }"
        x-text="signatureError || 'Usa Guardar cambios al final del formulario para guardar las firmas.'"></p>
    <button type="button" class="secondary-button rounded-full disabled:opacity-50" :disabled="$wire.firmas.responsables.length >= 3"
        x-on:click="addSignature()"><span x-text="$wire.firmas.responsables.length === 3 ? 'Máximo de firmas alcanzado' : ($wire.firmas.responsables.length ? 'Agregar otra firma' : 'Agregar firma')">Agregar firma</span>
        <span x-text="'(' + $wire.firmas.responsables.length + '/3)'"></span></button>
    <fieldset class="grid min-w-0 gap-3 rounded-xl border border-line p-3">
        <legend class="px-1 font-semibold">Distribución</legend>
        <label class="grid gap-1 text-xs font-semibold">
            Alineación de una sola firma
            <select x-model="$wire.firmas.alineacion" class="min-h-11 rounded-full border border-line bg-surface px-3 text-sm font-normal">
                <option value="izquierda">Izquierda</option>
                <option value="centro">Centro</option>
                <option value="derecha">Derecha</option>
            </select>
        </label>
        <p class="text-xs text-muted">Dos o tres firmas se distribuyen a partes iguales.</p>
        <label class="grid gap-2 text-xs font-semibold">
            <span>Espacio para firmar · <span x-text="$wire.firmas.espacio + ' mm'"></span></span>
            <input type="range" min="5" max="60" step="1" x-model.number="$wire.firmas.espacio" class="w-full accent-accent">
        </label>
    </fieldset>
    <fieldset class="min-w-0">
        <legend class="font-semibold">Exportaciones con firmas</legend>
        @include('livewire.administracion.configuracion.diseno-interruptor', ['campo' => 'firmas.todas', 'etiqueta' => 'Aplicar a todas las exportaciones compatibles'])
        <p class="text-xs text-muted">Los documentos de Taller y Préstamos que tienen firmas propias las conservan.</p>
        <div x-show="!$wire.firmas.todas" class="mt-3 grid gap-2">
            <p class="text-xs font-semibold">Solo las seleccionadas (<span x-text="$wire.firmas.documentos.length"></span>)</p>
            @foreach ($documentosFirmables as $grupo => $lista)
                <details wire:key="firmas-grupo-{{ $loop->index }}" wire:ignore.self class="rounded-xl border border-line px-3">
                    <summary class="cursor-pointer py-3 font-semibold">{{ $grupo }}</summary>
                    <div class="max-h-64 divide-y divide-line overflow-auto px-1">
                        @foreach ($lista as $clave => $documento)
                            <label wire:key="firma-{{ $clave }}" class="flex min-h-11 cursor-pointer items-center gap-2">
                                <input type="checkbox" value="{{ $documento['id'] }}" x-model="$wire.firmas.documentos"
                                    x-on:change="documentId = '{{ $clave }}'" class="size-4 shrink-0 accent-accent">
                                {{ $documento['titulo'] }}
                            </label>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>
    </fieldset>
</div>
