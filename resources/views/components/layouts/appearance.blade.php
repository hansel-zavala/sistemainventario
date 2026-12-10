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

        const save = (next) => {
            preferences = next;
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(preferences));
            } catch {}
            apply();
        };

        restore();
        window.inventoryAppearance = { storageKey, controller, apply };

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

            save({ ...(read() ?? preferences), [field]: choice.value });
            panel.querySelector('[data-appearance-status]').textContent = '';
        }, options);

        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return;

            const reset = event.target.closest('[data-appearance-settings] [data-appearance-reset]');
            if (!reset) return;

            save({ ...defaults });
            reset.closest('[data-appearance-settings]').querySelector('[data-appearance-status]').textContent =
                'Se restableció la apariencia predeterminada.';
        }, options);
    })();
</script>
