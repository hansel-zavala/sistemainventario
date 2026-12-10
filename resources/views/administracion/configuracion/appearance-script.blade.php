<script>
    (() => {
        const settings = document.currentScript.parentElement;
        const storageKey = `inventory.appearance.${settings.dataset.userId}`;
        const defaults = { mode: 'system', palette: 'azul-institucional' };
        const validModes = @js(array_keys($modes));
        const validPalettes = @js(array_keys($palettes));
        const system = window.matchMedia('(prefers-color-scheme: dark)');
        let preferences = { ...defaults };

        try {
            const stored = JSON.parse(window.localStorage.getItem(storageKey));

            if (validModes.includes(stored?.mode)) {
                preferences.mode = stored.mode;
            }
            if (validPalettes.includes(stored?.palette)) {
                preferences.palette = stored.palette;
            }
        } catch {}

        const applyPreview = () => {
            settings.dataset.theme = preferences.mode === 'system'
                ? (system.matches ? 'dark' : 'light')
                : preferences.mode;
            settings.dataset.palette = preferences.palette;
        };

        const save = () => {
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(preferences));
            } catch {}
        };

        applyPreview();
        system.addEventListener('change', applyPreview);

        document.addEventListener('DOMContentLoaded', () => {
            const choices = settings.querySelectorAll('[data-appearance-preference]');
            const status = settings.querySelector('[data-appearance-status]');
            const syncChoices = () => {
                choices.forEach((choice) => {
                    choice.checked = preferences[choice.dataset.appearancePreference] === choice.value;
                });
            };

            syncChoices();

            choices.forEach((choice) => {
                choice.addEventListener('change', () => {
                    preferences[choice.dataset.appearancePreference] = choice.value;
                    status.textContent = '';
                    applyPreview();
                    save();
                });
            });

            settings.querySelector('[data-appearance-reset]').addEventListener('click', () => {
                preferences = { ...defaults };
                syncChoices();
                applyPreview();
                save();
                status.textContent = 'Se restableció la apariencia predeterminada.';
            });
        }, { once: true });
    })();
</script>
