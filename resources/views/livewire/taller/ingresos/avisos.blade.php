@if (session('taller_mensaje'))
    <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('taller_mensaje') }}</p>
@endif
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
@if ($editable && $errors->has('datos.*'))
    <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">Revisa los campos señalados antes de guardar.</p>
@endif
