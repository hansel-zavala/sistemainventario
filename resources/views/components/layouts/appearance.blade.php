<script>
    (() => {
        const user = @js((string) auth()->id());
        const root = document.documentElement;
        const storageKey = `inventory.appearance.${user}`;
        const defaults = @js(config('appearance.defaults'));
        const allowed = {
            mode: @js(array_keys(config('appearance.modes'))),
            palette: @js(array_keys(config('appearance.palettes'))),
        };
        const existing = window.inventoryAppearance;

        if (existing?.storageKey === storageKey) {
            existing.apply();
            return;
        }

        existing?.controller.abort();
        const controller = new AbortController();
        const options = { signal: controller.signal };
        const system = window.matchMedia('(prefers-color-scheme: dark)');
        const valid = (field, value) => Object.hasOwn(allowed, field) && allowed[field].includes(value);
        let preferences = { ...defaults };

        const read = () => {
            let serialized;
            try {
                serialized = window.localStorage.getItem(storageKey);
            } catch {
                return null;
            }

            try {
                const stored = JSON.parse(serialized);
                return {
                    mode: valid('mode', stored?.mode) ? stored.mode : defaults.mode,
                    palette: valid('palette', stored?.palette) ? stored.palette : defaults.palette,
                };
            } catch {
                return { ...defaults };
            }
        };

        const apply = () => {
            root.dataset.appearanceUser = user;
            root.dataset.theme = preferences.mode === 'system' ? (system.matches ? 'dark' : 'light') : preferences.mode;
            root.dataset.palette = preferences.palette;

            document.querySelectorAll('[data-appearance-settings] [data-appearance-preference]').forEach((choice) => {
                choice.checked = preferences[choice.dataset.appearancePreference] === choice.value;
            });
        };

        const restore = () => {
            preferences = read() ?? preferences;
            apply();
        };

        const save = (next, message) => {
            preferences = next;
            apply();
            const detail = { id: 'appearance', type: 'success', title: 'Apariencia', message };
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(preferences));
            } catch {
                detail.type = 'warning';
                detail.message = 'Se aplicó el cambio, pero el navegador no pudo guardarlo para la próxima visita.';
            }
            window.dispatchEvent(new CustomEvent('toast', { detail }));
        };

        restore();
        window.inventoryAppearance = {
            storageKey, controller, apply,
            reset: () => save({ ...defaults }, 'Se restableció la apariencia predeterminada.'),
        };

        system.addEventListener('change', apply, options);
        window.addEventListener('storage', (event) => {
            if (event.key === storageKey || event.key === null) restore();
        }, options);
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) restore();
        }, options);
        document.addEventListener('DOMContentLoaded', apply, options);
        document.addEventListener('livewire:navigated', apply, options);

        document.addEventListener('change', (event) => {
            const choice = event.target;
            if (!(choice instanceof HTMLInputElement) || !choice.matches('[data-appearance-preference]:checked')) return;

            const panel = choice.closest('[data-appearance-settings]');
            const field = choice.dataset.appearancePreference;

            if (!panel || !valid(field, choice.value)) return;

            const message = field === 'mode' ? 'Se guardó el modo de apariencia.' : 'Se guardó la paleta de colores.';
            save({ ...preferences, [field]: choice.value }, message);
        }, options);
    })();
</script>
