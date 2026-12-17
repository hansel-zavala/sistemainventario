const durations = { success: 4000, info: 4000, warning: 6000, error: 8000, processing: 0 };

export function toastStack() {
    let sequence = 0;
    let previousFocus;
    const cleanup = [];

    return {
        items: [],
        pageHidden: false,

        init() {
            const stack = this.$root;
            const home = stack.parentElement;
            const move = host => {
                if (stack.parentElement !== host) {
                    window.Alpine.mutateDom(() => host.append(stack));
                }
            };
            // Native modal dialogs make the rest of the document inert, including fixed overlays.
            const restore = () => move(home);
            const position = () => {
                if (!this.items.length) return restore();
                const dialogs = document.querySelectorAll('dialog[open]');
                const active = document.activeElement?.closest('dialog[open]') ?? dialogs[dialogs.length - 1];
                move(active ?? home);
            };

            this.$watch('items.length', position);
            const syncVisibility = () => {
                this.pageHidden = document.hidden;
                for (const item of this.visible) this.pause(item, 'hidden', this.pageHidden);
            };
            syncVisibility();
            document.addEventListener('visibilitychange', syncVisibility);
            cleanup.push(() => document.removeEventListener('visibilitychange', syncVisibility));
            const followFocus = event => {
                if (this.items.length && !stack.contains(event.target)) position();
            };
            document.addEventListener('focusin', followFocus);
            cleanup.push(() => document.removeEventListener('focusin', followFocus));
            cleanup.push(window.Livewire.hook('morph', restore));
            cleanup.push(window.Livewire.hook('morphed', position));
            document.addEventListener('close', position, true);
            cleanup.push(() => document.removeEventListener('close', position, true));
            document.addEventListener('livewire:navigating', restore);
            cleanup.push(() => document.removeEventListener('livewire:navigating', restore));
        },

        get visible() {
            return this.items.slice(0, 3);
        },

        notify(detail) {
            if (!detail || !Object.hasOwn(durations, detail.type)) return;
            const { type, title, message, id, duration, critical } = detail;
            if (typeof title !== 'string' || !title.trim() || typeof message !== 'string' || !message.trim()) return;

            const key = id ? String(id) : JSON.stringify([type, title, message]);
            const index = this.items.findIndex(item => item.key === key);
            const previous = this.items[index];
            if (previous && !previous.closing && previous.type === type
                && previous.title === title && previous.message === message) return;

            const manual = type === 'processing' || (type === 'error' && critical === true);
            const delay = Number.isInteger(duration) && duration >= 0 ? duration : durations[type];
            const item = {
                key, uid: ++sequence, type, title, message, duration: manual ? 0 : delay,
                remaining: manual ? 0 : delay, hovered: false, focused: false, closing: false,
            };

            if (previous) {
                clearTimeout(previous.timer);
                this.items.splice(index, 1, item);
            } else {
                this.items.push(item);
            }
            this.schedule();
        },

        schedule() {
            if (this.pageHidden) return;
            for (const item of this.visible) {
                if (!item.duration || item.timer != null || item.hovered || item.focused || item.closing) continue;
                item.started = Date.now();
                item.timer = setTimeout(() => this.dismiss(item), item.remaining);
            }
        },

        pause(item, reason, active, origin) {
            if (item.closing) return;
            if (reason === 'focused' && active && origin && !this.$root.contains(origin)) {
                previousFocus = origin;
            }
            item[reason] = active;
            if (active && item.timer != null) {
                clearTimeout(item.timer);
                item.timer = null;
                item.remaining = Math.max(0, item.remaining - (Date.now() - item.started));
            }
            this.schedule();
        },

        dismiss(item) {
            if (item.closing) return;
            clearTimeout(item.timer);
            item.closing = true;
            if (item.focused) {
                const dialog = this.$root.closest('dialog[open]');
                if (previousFocus?.isConnected && !previousFocus.disabled && (!dialog || dialog.contains(previousFocus))) {
                    previousFocus.focus({ preventScroll: true });
                } else {
                    const fallback = dialog?.querySelector('[autofocus]:enabled') ?? dialog ?? document.getElementById('main-content');
                    fallback?.focus({ preventScroll: true });
                }
                previousFocus = null;
            }
            item.timer = setTimeout(() => {
                this.items = this.items.filter(entry => entry.uid !== item.uid);
                this.schedule();
            }, 150);
        },

        destroy() {
            cleanup.forEach(unsubscribe => unsubscribe());
            this.items.forEach(item => clearTimeout(item.timer));
        },
    };
}
