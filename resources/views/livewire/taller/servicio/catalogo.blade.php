@if ($tipoCatalogo !== '')
    <x-catalogos.catalogo-rapido-equipo id="catalogo-servicio" :tipo="$tipoCatalogo" :categoria="null" :opciones="[]"
        :vinculable="false" :vincular-existente="false" input-class="rounded-full" />
@endif
