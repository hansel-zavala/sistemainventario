@error('ingreso')
    <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        {{ $message }}
        @if ($ingreso)
            @if (auth()->user()->can('taller.ingresos.detalle'))
                <a href="{{ route('taller.ingresos.ver', $ingreso) }}" class="font-semibold underline">Recargar ingreso</a>
            @endif
        @endif
    </div>
@enderror
