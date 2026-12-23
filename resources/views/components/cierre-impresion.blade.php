@props(['diseno'])
@if ($diseno['firmantes'])
    <div class="firmas-institucionales">
        @foreach ($diseno['firmantes'] as $firma)
            <div>
                <strong>{{ $firma['nombre'] }}</strong><br>{{ $firma['cargo'] }}
                @if ($firma['responsabilidad'] !== '')<br>{{ $firma['responsabilidad'] }}@endif
            </div>
        @endforeach
    </div>
@endif
@php($pie = $diseno['pie'])
@if ($pie['mostrar'] && ($pie['texto'] !== '' || $diseno['metadatos'] || $pie['mostrarLinea']))
    <footer class="pie-institucional">{{ implode("\n", array_filter([$pie['texto'], implode(' · ', $diseno['metadatos'])], 'strlen')) }}</footer>
@endif
