<dl class="my-4 grid grid-cols-2 gap-3 border-t border-line pt-4 {{ count($cifras) === 4 ? '@md:grid-cols-4' : '@sm:grid-cols-3' }}">
    @foreach ($cifras as $etiqueta => $valor)
        <div class="flex flex-col-reverse">
            <dt class="text-xs font-medium wrap-anywhere text-muted">{{ $etiqueta }}</dt>
            <dd class="text-xl font-bold tabular-nums">{{ $valor }}</dd>
        </div>
    @endforeach
</dl>
<p class="flex items-start gap-2 rounded-xl bg-accent-soft p-3 text-sm text-accent-ink">
    <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
    {{ $aviso }}
</p>
