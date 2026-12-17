function requestNotice(status) {
    switch (status) {
        case 401:
        case 419:
            return {
                id: 'session-expired', type: 'error', critical: true, title: 'Sesión vencida',
                message: 'Actualiza la página e inicia sesión de nuevo para continuar.',
            };
        case 403:
            return {
                type: 'warning', title: 'Acceso denegado',
                message: 'No tienes permiso para realizar esta operación.',
            };
        case 404:
            return {
                type: 'warning', title: 'Recurso no disponible',
                message: 'Actualiza la página para consultar los registros disponibles.',
            };
        case 409:
        case 412:
            return {
                type: 'warning', title: 'Los datos cambiaron',
                message: 'Actualiza la página y revisa los datos actuales antes de continuar.',
            };
        case 413:
            return {
                type: 'warning', title: 'Tamaño excedido',
                message: 'El contenido supera el tamaño permitido. Reduce su tamaño e inténtalo de nuevo.',
            };
        case 422:
            return {
                type: 'warning', title: 'Datos no válidos',
                message: 'Revisa los datos de la solicitud antes de continuar.',
            };
        case 429:
            return {
                type: 'warning', title: 'Demasiadas solicitudes',
                message: 'Espera un momento antes de volver a intentarlo.',
            };
        case 0:
            return {
                type: 'error', title: 'Error de conexión',
                message: 'Revisa tu conexión y comprueba el resultado antes de repetir la operación.',
            };
        default:
            return {
                type: 'error', title: 'Error del servidor',
                message: 'No se pudo confirmar el resultado. Comprueba los datos antes de repetir la operación.',
            };
    }
}

function notify(detail) {
    window.dispatchEvent(new CustomEvent('toast', { detail }));
}

function handleRequestErrors({ onError, onFailure, onDump }) {
    onError(({ response, preventDefault }) => {
        preventDefault();
        if (!response.aborted) notify(requestNotice(response.status));
    });
    onFailure(({ error }) => {
        if (error?.name !== 'AbortError') notify(requestNotice(0));
    });
    onDump(({ preventDefault }) => preventDefault());
}

export function registerLivewireErrors() {
    window.Livewire.interceptRequest(handleRequestErrors);
    window.addEventListener('livewire-upload-error', () => notify({
        type: 'error', title: 'No se pudo subir el archivo',
        message: 'Revisa el formato, el tamaño y la conexión antes de volver a adjuntarlo.',
    }));
}
