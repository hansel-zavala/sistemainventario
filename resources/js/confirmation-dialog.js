const variants = {
    saveDesign: {
        tone: 'info', icon: 'shield', title: '¿Guardar cambios?', label: 'Guardar cambios',
        description: 'Los cambios realizados se aplicarán a las próximas exportaciones generadas por el sistema.',
    },
    resetDesign: {
        tone: 'warning', icon: 'history', title: '¿Restablecer el diseño?', label: 'Restablecer',
        description: 'Se recuperarán los valores predeterminados de todas las pestañas y el logo original. Podrás revisarlos antes de guardar.',
    },
    removeSignature: {
        tone: 'error', icon: 'trash', title: '¿Eliminar esta firma?', label: 'Eliminar firma',
        description: 'La firma se quitará del borrador. El cambio se aplicará al guardar el diseño.',
    },
    removeLogo: {
        tone: 'error', icon: 'trash', title: '¿Quitar el logo personalizado?', label: 'Quitar logo',
        description: 'Al guardar se volverá a utilizar el escudo original.',
    },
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
    createUser: { tone: 'info', icon: 'shield', title: '¿Crear la cuenta?', label: 'Sí, crear usuario' },
    updateUser: { tone: 'info', icon: 'shield', title: '¿Guardar los cambios de la cuenta?', label: 'Sí, guardar' },
    activateUser: { tone: 'success', icon: 'power', title: '¿Activar la cuenta?', label: 'Sí, activar' },
    deactivateUser: { tone: 'warning', icon: 'power', title: '¿Desactivar la cuenta?', label: 'Sí, desactivar' },
    changePassword: {
        tone: 'warning', icon: 'shield', title: '¿Cambiar tu contraseña?', label: 'Sí, cambiar contraseña',
        description: 'Esta sesión seguirá abierta. En tus otros dispositivos tendrás que iniciar sesión con la nueva contraseña.',
    },
    recoverPassword: {
        tone: 'warning', icon: 'shield', title: '¿Guardar la nueva contraseña?', label: 'Sí, guardar contraseña',
        description: 'Tendrás que iniciar sesión con la nueva contraseña en todos tus dispositivos.',
    },
    issueIntake: {
        tone: 'info', icon: 'shield', title: '¿Emitir la hoja de ingreso?', label: 'Sí, emitir hoja',
        description: 'Revisa los datos del equipo. La hoja quedará lista para imprimir y firmar.',
    },
    reviseIntake: {
        tone: 'warning', icon: 'alert-triangle', title: '¿Guardar la corrección?', label: 'Sí, guardar cambios',
        description: 'Si cambias la hoja, deberás imprimir la nueva revisión y solicitar la firma nuevamente.',
    },
    linkEquipment: {
        tone: 'info', icon: 'shield', title: '¿Vincular el equipo?', label: 'Sí, vincular',
        description: 'El historial de Taller se asociará al equipo seleccionado en Inventario.',
    },
    registerEquipment: {
        tone: 'info', icon: 'shield', title: '¿Registrar el equipo en Inventario?', label: 'Sí, registrar',
        description: 'Se creará un equipo en Inventario y se vinculará a su historial de Taller.',
    },
    issuePass: {
        tone: 'info', icon: 'shield', title: '¿Emitir el pase de salida?', label: 'Sí, emitir pase',
        description: 'Verifica el destino, la persona responsable y la fecha de salida del equipo.',
    },
    stockIn: {
        tone: 'info', icon: 'shield', title: '¿Registrar la entrada?', label: 'Sí, registrar entrada',
        description: 'Las cantidades indicadas se sumarán a las existencias de cada artículo.',
    },
    stockOut: {
        tone: 'info', icon: 'shield', title: '¿Registrar la salida?', label: 'Sí, registrar salida',
        description: 'Las cantidades indicadas se descontarán de las existencias de cada artículo.',
    },
    reserve: {
        tone: 'info', icon: 'shield', title: '¿Reservar los artículos?', label: 'Sí, reservar',
        description: 'Los artículos quedarán reservados. Para activar el préstamo debes adjuntar la hoja firmada.',
    },
    returnItems: {
        tone: 'info', icon: 'shield', title: '¿Registrar la devolución?', label: 'Sí, registrar devolución',
        description: 'Se registrarán las cantidades recibidas. Si no quedan artículos pendientes, se completará el préstamo.',
    },
    savePermissions: { tone: 'info', icon: 'shield', title: '¿Guardar los cambios de permisos?', label: 'Sí, guardar' },
    disablePermissions: { tone: 'warning', icon: 'alert-triangle', title: '¿Desactivar también los permisos relacionados?', label: 'Sí, desactivar' },
    reset: { tone: 'warning', icon: 'history', title: '¿Restablecer los permisos individuales?', label: 'Sí, restablecer' },
    resetAppearance: {
        tone: 'warning', icon: 'history', title: '¿Restablecer la apariencia?', label: 'Sí, restablecer',
        description: 'El modo y la paleta de colores volverán a sus valores predeterminados en este navegador.',
    },
    restriction: { tone: 'error', icon: 'shield-alert', title: 'No se puede completar la operación' },
};

export function userForm(wire, roles) {
    const creating = wire.usuarioId === null;
    const active = wire.activoUsuario;
    const role = wire.rolUsuario;
    const email = wire.email;

    return {
        ...formWithDiscard(() => [
            wire.name, wire.email, wire.rolUsuario, wire.activoUsuario,
            Boolean(wire.password), Boolean(wire.password_confirmation),
        ]),

        reviewUser() {
            const details = [];
            let type = creating ? 'createUser' : 'updateUser';
            if (creating) {
                details.push(wire.activoUsuario ? 'La cuenta quedará activa.' : 'La cuenta se creará inactiva.');
            } else if (active !== wire.activoUsuario) {
                type = wire.activoUsuario ? 'activateUser' : 'deactivateUser';
                details.push(wire.activoUsuario ? 'Podrá volver a iniciar sesión.' : 'No podrá iniciar sesión. Se conservará su historial.');
            }
            if (creating || role !== wire.rolUsuario) details.push(`Se asignará el rol ${roles[wire.rolUsuario]}.`);
            if (!creating && email !== wire.email) details.push(`El nuevo correo será ${wire.email.trim()}.`);
            if (!creating && wire.password) details.push('Se reemplazará la contraseña actual.');

            this.$dispatch('confirm-action', {
                type, record: creating ? wire.email.trim() : email,
                description: details.join(' ') || 'Se guardarán los datos del usuario.',
                run: () => wire.guardarUsuario(),
            });
        },
    };
}

export function movementForm(values) {
    return formWithDiscard(values, 'Se perderán los cambios que aún no has guardado en este movimiento.');
}

export function formWithDiscard(values, description = 'Se perderán los cambios que aún no has guardado en este formulario.') {
    const initial = JSON.stringify(values());

    return {
        closeForm(run = () => this.$wire.cerrarModal()) {
            if (JSON.stringify(values()) === initial) return run();

            this.$dispatch('confirm-action', { type: 'discard', run, description });
        },
    };
}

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

            if (source?.tagName === 'FORM') {
                trigger = source.querySelector('[type="submit"]') ?? document.activeElement;
            } else if (source?.tagName === 'DIALOG' && source.contains(document.activeElement)) {
                trigger = document.activeElement;
            } else {
                trigger = source ?? document.activeElement;
            }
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
            } catch (failure) {
                // Request failures already have a global notice. Server-managed dialogs still need their cancel action.
                if (failure?.status !== undefined && failure.errors === null) {
                    if (!confirmed || !cancelAction) {
                        this.$root.close();
                        this.restoreFocus();
                        return;
                    }
                    this.variant = { ...variants.restriction, description: 'Cierra esta ventana para revisar la selección.' };
                } else {
                    this.error = 'No se pudo verificar el resultado. Actualiza la página antes de volver a intentarlo.';
                }
                this.$nextTick(() => this.$refs.cancel.focus());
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
