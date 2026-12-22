@props(['encabezado', 'estilo'])

<div class="institucion-impresa">
    @if ($estilo['mostrarLogo'])
        <img src="{{ \App\Services\Compartido\EncabezadoExportacion::imagen($encabezado) }}" alt="">
    @endif
    <div>
        @foreach ($encabezado['lineas'] as $linea)
            @if ($loop->first && $estilo['primeraLineaNegrita'])<strong>{{ $linea }}</strong>@else{{ $linea }}@endif
            @unless ($loop->last)<br>@endunless
        @endforeach
    </div>
</div>
