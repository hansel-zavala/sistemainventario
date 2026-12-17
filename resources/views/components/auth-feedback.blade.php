@props(['title', 'profile' => false, 'informational' => false])

@php
    $mensajes = $errors->all();
    if ($profile) {
        $mensajes = [...$mensajes, ...$errors->perfil->all(), ...$errors->password->all()];
    }
    $aviso = session()->pull('auth_notice');
    $estado = session()->pull('status');
    $tipo = $informational ? 'info' : 'success';
    $mensaje = $estado;
    if ($aviso) {
        $tipo = 'warning';
        $mensaje = $aviso;
    } elseif ($mensajes) {
        $tipo = $errors->has('throttle') || $errors->password->has('throttle') || $errors->has('session') || count($mensajes) > 1 ? 'warning' : 'error';
        $mensaje = count($mensajes) > 1 ? 'Revisa los campos señalados antes de continuar.' : $mensajes[0];
    }
@endphp

@if ($mensaje)
    <div hidden x-data data-type="{{ $tipo }}" data-title="{{ $title }}" data-message="{{ $mensaje }}"
        x-init="$nextTick(() => $dispatch('toast', { ...$el.dataset }))"></div>
    <noscript><p role="status">{{ $mensaje }}</p></noscript>
@endif

@unless ($profile)
    <x-toast-stack />
    <x-confirmation-dialog />
    @livewireScripts
@endunless
