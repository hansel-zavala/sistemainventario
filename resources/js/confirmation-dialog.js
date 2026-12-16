const variants = {
    activate: {
        tone: 'success', icon: 'power', title: '¿Activar este registro?', label: 'Sí, activar',
        description: 'Volverá a estar disponible para las operaciones autorizadas.',
    },
    deactivate: {
        tone: 'warning', icon: 'power', title: '¿Desactivar este registro?', label: 'Sí, desactivar',
        description: 'Dejará de estar disponible para nuevas operaciones. Se conservarán sus datos y su historial.',
    },
    cancelReservation: {
        tone: 'error', icon: 'trash', title: '¿Cancelar la reserva?', label: 'Sí, cancelar reserva',
        description: 'Todos los artículos reservados quedarán disponibles. Esta acción no se puede deshacer.',
    },
    discard: {
        tone: 'warning', icon: 'alert-triangle', title: '¿Descartar los cambios?', label: 'Sí, descartar',
        description: 'Se perderán los cambios de permisos que aún no has guardado.',
    },
    confirm: { tone: 'info', icon: 'shield', title: '¿Confirmar la operación?', label: 'Sí, confirmar' },
    savePermissions: { tone: 'info', icon: 'shield', title: '¿Guardar los cambios de permisos?', label: 'Sí, guardar' },
    disablePermissions: { tone: 'warning', icon: 'alert-triangle', title: '¿Desactivar también los permisos relacionados?', label: 'Sí, desactivar' },
    reset: { tone: 'warning', icon: 'history', title: '¿Restablecer los permisos individuales?', label: 'Sí, restablecer' },
    restriction: { tone: 'error', icon: 'shield-alert', title: 'No se puede completar la operación' },
};

export function confirmationDialog() {
    let trigger;
    let confirmAction;
    let cancelAction;

    return {
        variant: variants.confirm,
        record: '',
        busy: false,
        error: '',

        show({ type, run, cancel, record = '', description }, source) {
            if (trigger || this.$root.open || !Object.hasOwn(variants, type)) return;
            if (type !== 'restriction' && typeof run !== 'function') return;

            trigger = source ?? document.activeElement;
            confirmAction = run;
            cancelAction = cancel;
            this.record = record;
            this.error = '';
            this.variant = { ...variants[type], description: description ?? variants[type].description };
            this.$nextTick(() => {
                if (!trigger) return;
                this.$root.showModal();
                this.$refs.cancel.focus();
            });
        },

        async finish(confirmed) {
            if (this.busy || !this.$root.open || (confirmed && (!this.variant.label || this.error))) return;
            this.busy = true;
            this.error = '';
            try {
                const reason = await (confirmed ? confirmAction : cancelAction)?.();
                if (confirmed && typeof reason === 'string' && reason) {
                    this.variant = { ...variants.restriction, description: reason };
                    this.$nextTick(() => this.$refs.cancel.focus());
                    return;
                }
                this.$root.close();
                this.restoreFocus();
            } catch {
                this.error = 'No se pudo verificar el resultado. Actualiza la página antes de volver a intentarlo.';
            } finally {
                this.busy = false;
            }
        },

        restoreFocus() {
            if (!trigger) return;
            const target = trigger;
            trigger = confirmAction = cancelAction = null;
            this.$nextTick(() => {
                if (target.isConnected && !target.disabled) target.focus();
                else document.getElementById('main-content')?.focus();
            });
        },

        destroy() {
            this.restoreFocus();
        },
    };
}
