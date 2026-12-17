let sequence = 0;

function downloadError(status) {
    switch (status) {
        case 401:
        case 419:
            return 'Tu sesión venció. Inicia sesión de nuevo.';
        case 403:
            return 'No tienes permiso para descargar este reporte.';
        case 404:
            return 'El reporte solicitado ya no está disponible.';
        case 422:
            return 'Revisa los filtros y las opciones del reporte.';
        case 0:
            return 'No se pudo conectar con el servidor. Revisa tu conexión.';
        default:
            return 'No se pudo obtener el archivo. Vuelve a intentarlo.';
    }
}

export function reportDownload() {
    return {
        busy: false,

        async download(url, format, data) {
            if (this.busy) return;
            this.busy = true;
            const id = 'report-download-' + ++sequence;
            const notify = (type, title, message) => {
                const action = type === 'success' && data ? 'reportHistory' : null;
                window.dispatchEvent(new CustomEvent('toast', { detail: { id, type, title, message, action } }));
            };
            notify('processing', data ? 'Generando reporte' : 'Descargando original',
                data ? `Preparando el archivo ${format}…` : 'Recuperando el archivo guardado…');

            let response;
            try {
                const options = { headers: { Accept: 'application/json' } };
                if (data) {
                    options.method = 'POST';
                    options.headers['Content-Type'] = 'application/json';
                    options.headers['X-CSRF-TOKEN'] = data.token;
                    options.body = JSON.stringify({ filtros: data.filtros, opciones: data.opciones });
                }
                response = await fetch(url, options);
                const disposition = response.headers.get('content-disposition') ?? '';
                const filename = disposition.match(/\bfilename="?([^";/\\]+\.(?:pdf|xlsx))"?(?:;|$)/i)?.[1];
                if (!response.ok || !filename) throw new Error();
                const file = await response.blob();
                if (!file.size) throw new Error();

                const link = document.createElement('a');
                link.href = URL.createObjectURL(file);
                link.download = filename;
                setTimeout(() => URL.revokeObjectURL(link.href), 60000);
                link.click();
                notify('success', data ? 'Reporte generado' : 'Original disponible', 'Se inició la descarga de ' + filename + '.');
            } catch {
                notify('error', 'Descarga no iniciada', downloadError(response?.redirected ? 401 : response?.status ?? 0));
            } finally {
                this.busy = false;
            }
        },
    };
}
