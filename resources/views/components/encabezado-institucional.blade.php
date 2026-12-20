@props(['encabezado', 'anchoLogo' => 54, 'altoLogo' => 54])

<img src="{{ \App\Services\Compartido\EncabezadoExportacion::imagen($encabezado) }}" alt="" width="{{ $anchoLogo }}" height="{{ $altoLogo }}">
<div {{ $attributes->merge(['style' => 'min-width: 0; overflow-wrap: anywhere;']) }}>
    @foreach ($encabezado['lineas'] as $linea)
        @if ($loop->first)<strong>{{ $linea }}</strong>@else{{ $linea }}@endif
        @unless ($loop->last)<br>@endunless
    @endforeach
</div>
