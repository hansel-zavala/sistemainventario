const marginKeys = ['superior', 'derecho', 'inferior', 'izquierdo'];

function headerContrast(hex) {
    const channels = hex.slice(1).match(/../g).map(pair => parseInt(pair, 16) / 255);
    const [red, green, blue] = channels.map(value => value <= 0.04045
        ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4);
    const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue;
    return luminance > 0.179 ? '#000000' : '#ffffff';
}

export function exportDesign(papers, templates, signableIds = []) {
    return {
        tab: 'encabezado',
        documentId: 'inventario:equipos:exportar',
        originals: {},
        initial: '',
        savedLogo: '',
        preview: '',
        filename: '',
        uploading: false,
        fileError: '',
        custom: false,

        sync() {
            this.clearFile();
            this.savedLogo = this.$refs.saved.src;
            this.custom = this.$refs.saved.dataset.custom === '1';
            this.initial = this.snapshot();
        },

        snapshot() {
            const titles = Object.values(this.$wire.personalizados).map(title => title.trim());
            return JSON.stringify([this.$wire.texto, this.$wire.encabezado, this.$wire.titulos, titles,
                this.$wire.pie, this.$wire.plantilla, this.$wire.firmas, this.$wire.pagina]);
        },

        addSignature() {
            const entries = this.$wire.firmas.responsables;
            if (entries.length >= 3) return;
            entries.push({ activa: true, nombre: '', cargo: '', responsabilidad: '' });
        },

        get signaturesComplete() {
            return this.$wire.firmas.responsables.every(entry =>
                [entry.nombre, entry.cargo, entry.responsabilidad].every(value => value.trim().length > 0));
        },

        get acceptsSignatures() {
            return signableIds.includes(this.documentId.replaceAll(':', '.'));
        },

        get visibleSignatures() {
            const { activas, todas, documentos, responsables } = this.$wire.firmas;
            if (!activas || !this.acceptsSignatures) return [];
            if (!todas && !documentos.includes(this.documentId.replaceAll(':', '.'))) return [];
            return responsables.filter(entry => entry.activa);
        },

        get signatureStyle() {
            const { espacio, alineacion } = this.$wire.firmas;
            return {
                paddingTop: espacio * 100 / this.paper.width + 'cqw',
                justifyContent: this.visibleSignatures.length === 1
                    ? { izquierda: 'flex-start', centro: 'center', derecha: 'flex-end' }[alineacion]
                    : 'space-around',
            };
        },

        tableStyle(id) {
            const template = templates[id];
            const background = template.fondo ?? this.$wire.encabezado.color;
            return {
                '--header-bg': background,
                '--header-text': headerContrast(background),
                '--row-bg': template.alterno ?? 'color-mix(in srgb, ' + background + ' 7%, white)',
                '--cell-border': '1px solid ' + template.borde,
                '--grid-border': template.cuadricula ? 'var(--cell-border)' : 'none',
                '--cell-padding': id === 'moderno' ? '0.85em' : '0.55em',
                color: id === 'ahorro-tinta' ? '#000000' : '#243746',
            };
        },

        get paper() {
            const { nombre, ancho, alto } = papers[this.$wire.pagina.papel];
            const landscape = this.$wire.pagina.orientacion === 'horizontal';
            return { name: nombre, width: landscape ? alto : ancho, height: landscape ? ancho : alto };
        },

        validMargin(value) {
            return Number.isInteger(value) && value >= 5 && value <= 40;
        },

        get margins() {
            return marginKeys.map(key => this.$wire.pagina[key]);
        },

        setMargins(value) {
            marginKeys.forEach(key => { this.$wire.pagina[key] = value; });
        },

        get sheetStyle() {
            const { width, height } = this.paper;
            return {
                aspectRatio: width + ' / ' + height,
                padding: this.margins.map(value => (this.validMargin(value) ? value : 5) * 100 / width + '%').join(' '),
                fontSize: '2.25cqw',
            };
        },

        previewDocument(id) {
            this.documentId = id;
            this.$refs.sheet.focus({ preventScroll: true });
            this.$refs.sheet.scrollIntoView({ block: 'nearest' });
        },

        textStyle(options) {
            return {
                textAlign: { izquierda: 'left', centro: 'center', derecha: 'right' }[options.alineacion],
                color: options.color,
                fontSize: options.tamano / 5 + 'cqw',
                fontWeight: options.negrita ? 'bold' : 'normal',
            };
        },

        get pending() {
            return this.snapshot() !== this.initial || !!this.preview || this.uploading
                || (this.custom && this.$wire.eliminarLogo) || this.$wire.restaurando;
        },

        get image() {
            return this.preview || (this.$wire.eliminarLogo ? this.$refs.saved.dataset.default : this.savedLogo || this.$refs.saved.src);
        },

        get lines() {
            return this.$wire.texto.split(/\r\n?|\n/);
        },

        get textError() {
            if (!this.$wire.texto.trim()) return 'Escribe al menos una línea.';
            if (this.lines.length > 8) return 'El encabezado admite hasta ocho líneas.';
            if (this.lines.some(line => [...line].length > 120)) return 'Cada línea admite hasta 120 caracteres.';
            if (this.lines.some(line => /[\x00-\x1F\x7F]/.test(line))) return 'Elimina las tabulaciones y los caracteres de control.';
            return '';
        },

        get canSave() {
            return this.pending && !this.uploading && !this.textError && !this.fileError
                && this.margins.every(value => this.validMargin(value))
                && this.signaturesComplete && this.$wire.pie.texto.length <= 960
                && Object.values(this.$wire.personalizados).every(title => title.length <= 120);
        },

        clearFile() {
            if (this.preview) URL.revokeObjectURL(this.preview);
            this.preview = this.filename = this.fileError = '';
            this.$refs.file.value = '';
        },

        destroy() {
            if (this.preview) URL.revokeObjectURL(this.preview);
        },

        async choose(file) {
            if (!file || this.uploading) return;
            this.$refs.file.value = '';
            this.fileError = '';
            if (!['image/png', 'image/jpeg'].includes(file.type) || file.size > 512 * 1024) {
                this.fileError = 'Selecciona un PNG o JPEG de hasta 512 KB.';
                return;
            }

            this.uploading = true;
            const image = new Image();
            image.src = URL.createObjectURL(file);
            try {
                await image.decode();
                if (image.naturalWidth > 1200 || image.naturalHeight > 1200) {
                    throw new Error();
                }
            } catch {
                URL.revokeObjectURL(image.src);
                this.fileError = 'Selecciona una imagen válida de hasta 1200 × 1200 píxeles.';
                this.uploading = false;
                return;
            }

            this.clearFile();
            this.preview = image.src;
            this.filename = file.name;
            this.$wire.eliminarLogo = false;
            const fail = () => {
                this.clearFile();
                this.uploading = false;
                this.fileError = 'No se pudo cargar la imagen. Vuelve a seleccionarla.';
            };
            this.$wire.upload('logo', file, () => { this.uploading = false; }, fail, () => {}, fail);
        },

        confirm(type, index) {
            const actions = {
                saveDesign: () => this.$wire.guardar(),
                discard: () => this.$wire.descartar(),
                resetDesign: () => this.$wire.restablecer(),
                removeLogo: () => this.$wire.quitarLogo(),
                removeSignature: () => { this.$wire.firmas.responsables.splice(index, 1); },
            };
            if (this.uploading || (type === 'saveDesign' && !this.canSave)) return;
            this.$dispatch('confirm-action', {
                type, run: actions[type],
                description: type === 'discard' ? 'Se recuperará el último diseño guardado.' : undefined,
            });
        },

        moveTab(event) {
            const tabs = [...event.currentTarget.querySelectorAll('[role=tab]')];
            const index = tabs.indexOf(event.target);
            const destination = {
                ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length,
                Home: 0, End: tabs.length - 1,
            }[event.key];
            if (destination === undefined) return;
            event.preventDefault();
            tabs[destination].click();
            tabs[destination].focus();
        },
    };
}
