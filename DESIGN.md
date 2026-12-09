# Sistema de Diseño (`DESIGN.md`)

> Referencia oficial de interfaz para el proyecto **Sistema de Inventario**. Toma como estándar visual y funcional las vistas de `resources/views/livewire/inventario/herramientas/` y los componentes compartidos de `resources/views/components/`.

---

## 1. Tokens de Color y Tema Dinámico (`resources/css/app.css`)

Los colores de la interfaz se controlan mediante variables CSS en `:root` y utilidades Tailwind definidas en `@theme inline`:

| Token Tailwind | Variable CSS | Valor base | Uso principal |
| :--- | :--- | :--- | :--- |
| `bg-canvas` / `text-canvas` | `--app-canvas` | `#f4f6f9` | Fondo general de la aplicación, encabezados de tabla y campos de búsqueda. |
| `bg-surface` | `--app-surface` | `#ffffff` | Superficie de tarjetas, tablas, menús desplegables y modales. |
| `text-ink` | `--app-ink` | `#243746` | Texto principal, títulos y valores destacados. |
| `text-muted` | `--app-muted` | `#5c6c80` | Subtítulos, etiquetas `<dt>`, metadatos y texto secundario. |
| `border-line` / `divide-line` | `--app-line` | `#e1e7ef` | Bordes de tarjetas, divisores internos e inputs base. |
| `bg-accent` / `text-accent` | `--app-accent` | `#175cba` | Color primario dinámico: botón principal, enlace activo del sidebar, flecha de ordenamiento activa, pestaña activa y foco. |
| `bg-accent-soft` | `--app-accent-soft` | `#eaf2ff` | Fondo suave del color de acento: hover de `.icon-button`, chips, contadores de filtros y pestaña seleccionada. |

### Regla de color dinámico (obligatoria)
- **Usar siempre tokens de acento (`bg-accent`, `text-accent`, `bg-accent-soft`, `border-accent`, `accent-accent`, `.primary-button`)** en lugar de colores fijos de Tailwind como `bg-blue-600`, `hover:bg-blue-700`, `text-blue-600` o `accent-blue-600`.
- Esto permite cambiar el color principal del sistema desde `--app-accent` y `--app-accent-soft` (por ejemplo, desde un módulo de Configuración) sin modificar código ni recompilar estilos.
- **Colores semánticos de estado:** reservar `green` (disponible/activo/éxito), `amber` (prestado/advertencia), `red` (sin disponibilidad/inactivo/error/stock bajo) y `gray` (neutro) exclusivamente para estados e indicadores semánticos, nunca para el color de marca.
- **Texto y bordes neutros:** preferir `text-ink`, `text-muted`, `bg-surface`, `bg-canvas` y `border-line` sobre `text-gray-*` o `border-neutral-*` en nuevos componentes.

---

## 2. Tipografía, Espaciado y Accesibilidad

- **Fuente:** `Instrument Sans` / `Segoe UI` (configurada en `.app-shell`).
- **Jerarquía tipográfica:**
  - Título de página (`<h1>`): `text-2xl font-bold text-ink` + subtítulo `mt-1 text-sm text-muted`.
  - Título de modal (`<h2>`): `text-lg font-semibold` (o `text-base sm:text-lg`) + descripción `mt-0.5 text-xs text-muted`.
  - Subtítulo de sección en modales (`<h3>`): `text-sm font-semibold` acompañado de un ícono `<x-icon ... class="size-4 text-muted" />`.
  - Ayudas y etiquetas de detalle (`<dt>`): `text-xs text-muted`.
- **Foco visible:** todo control interactivo (`a`, `button`, `input`, `summary`) debe mantener el anillo accesible definido en `.app-shell` (`outline: 2px solid var(--app-accent); outline-offset: 3px;`).
- **Área táctil mínima:** botones de acción principales y controles de barra usan altura mínima `min-h-11` (`44px`), iconos de acción `.icon-button` (`size-11`) y botones de pie de modal al menos `min-h-9`.

---

## 3. Estructura Estándar de Páginas de Listado

1. **Cabecera (`mb-6 flex items-center justify-between`):**
   - Izquierda: `<h1>` con el nombre del módulo y `<p>` con descripción breve.
   - Derecha: botón de acción primaria en forma píldora (`rounded-full bg-accent px-4 py-2 font-medium text-white hover:brightness-95`), con etiqueta `+ Nuevo/a ...`.
2. **Mensajes de retroalimentación:**
   - Éxito (`session('mensaje')`): `mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-green-700`.
   - Error general (`@error`): `mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700`.
3. **Tabla principal:** usar `<x-data-table>`.

---

## 4. Tablas de Datos (`<x-data-table>`)

Toda pantalla con listado tabular debe reutilizar `<x-data-table>` (`rounded-xl border border-line bg-surface shadow-sm`):

### Barra superior obligatoria

Tomar como referencia [Ingresos de Taller](resources/views/livewire/taller/ingresos/index.blade.php). Toda tabla principal nueva debe incluir **Búsqueda, Filtros, Columnas y Exportar** en la barra de `<x-data-table>`. En escritorio, ubicar el buscador a la izquierda y los tres botones `.secondary-button` a la derecha en ese orden. En móvil, ubicar el buscador a todo el ancho y los botones debajo, con paneles que se ajusten al ancho de la barra.

- **Búsqueda.** Usar el campo compartido `type="search"` con ícono, nombre accesible y `wire:model.live.debounce.300ms="buscar"`. Indicar en el placeholder qué identificadores o datos admite el módulo. Combinar la búsqueda con los filtros y volver a la primera página al cambiar el texto.
- **Filtros.** Activar `:collapsible-filters="true"` y usar el slot `filters`. Usar `<x-searchable-select>` para los catálogos y estados y `<x-table-date-filters>` para rangos cuando la tabla tenga una fecha relevante. Nombrar la fecha filtrada, validar el rango y usar el contador de filtros activos y el botón `Limpiar filtros`. Cambiar, quitar o limpiar filtros vuelve a la primera página. Los filtros siguen disponibles con sus columnas ocultas.
- **Columnas.** Pasar `:visible-columns="$visibleColumns"` al componente y renderizar las celdas en ese mismo orden. El menú usa casillas con `accent-accent` y guarda la selección en `localStorage` bajo `{id}.visibleColumns`. Usar un ID único por tabla, validar las claves permitidas y conservar al menos una columna de datos visible.
- **Exportar.** Usar el slot `export` con `<x-table-export>` para ofrecer Excel, CSV e impresión o PDF. Exportar todas las coincidencias de la consulta, aplicando la búsqueda, los filtros, el orden y las columnas visibles. Reutilizar la consulta del listado y validar los parámetros en el servidor. Desactivar el botón cuando los filtros tengan errores.
- **Resumen y filtros aplicados.** Mostrar `Mostrando X de Y …`, los filtros removibles en `<x-slot:filterChips>` y el indicador `Actualizando…` del componente. Si una validación bloquea la consulta, mostrar el error en el resumen.

### Encabezados ordenables con flechas (regla obligatoria)
- Todas las columnas ordenables de las tablas principales deben incluir un `<button type="button" wire:click="sortBy(...)">` dentro del `<th>` con atributo `aria-sort` (`none`, `ascending`, `descending`).
- Cada encabezado ordenable debe mostrar **siempre** un ícono de flechas (`<x-icon>`):
  - Inactivo: ícono `sort` en tono apagado (`text-muted` / `text-gray-400`).
  - Ascendente: ícono `arrow-up` en color `text-accent`.
  - Descendente: ícono `arrow-down` en color `text-accent`.
- Al hacer clic en un encabezado, se alterna el ordenamiento (ascendente → descendente → orden por defecto), manteniendo búsqueda y filtros activos y reiniciando la paginación a la página 1.

### Filas, celdas y acciones
- **Filas interactivas:** clic en la fila abre la ficha/detalle (`wire:click`), con `cursor-pointer hover:bg-canvas/60 focus-within:bg-canvas/60`.
- **Celda principal:** nombre en `font-medium text-ink` y dato secundario (ej. marca) debajo en `mt-0.5 text-xs text-muted`.
- **Celda de acciones (alineada a la derecha):** usar `cursor-default px-4 py-2 text-right` y grupo `flex justify-end gap-1` con `.icon-button` y `wire:click.stop` (para evitar disparar el clic de la fila):
  - Ver detalle: ícono `eye` con `aria-haspopup="dialog"`.
  - Editar: ícono `edit` en `text-accent`.
  - Activar/Desactivar: ícono `power` (`text-red-600` si está activo, `text-green-700` si está inactivo) con `wire:confirm`.
- **Estado vacío:** fila única con `colspan` dinámico, `px-6 py-12 text-center text-muted`.
- **Paginación:** slot `pagination` con `<x-table-pagination>`.

---

## 5. Badges e Indicadores de Estado

Usar píldoras `inline-flex rounded-full px-3 py-1 text-xs font-semibold` (o `px-2.5 py-0.5` dentro de encabezados de detalle):

| Tono | Clases | Uso |
| :--- | :--- | :--- |
| Positivo | `bg-green-100 text-green-800` / `bg-green-50 text-green-700` | Disponible, Activo/a, Completado. |
| Advertencia | `bg-amber-100 text-amber-800` | Prestado/a, Pendiente. |
| Peligro | `bg-red-100 text-red-800` / `bg-red-50 text-red-700` | Sin disponibilidad, Inactivo/a, Vencido, Stock bajo. |
| Neutro | `bg-gray-100 text-gray-600` | Inactivo/a (contexto de disponibilidad). |

---

## 6. Modales de Formulario (`<dialog>`)

Tomar como referencia `resources/views/livewire/inventario/herramientas/formulario.blade.php`:

- **Contenedor:** `<dialog wire:ignore.self x-data x-init="$el.showModal()" x-on:cancel.prevent="$wire.cerrarModal()">` con `m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-[43rem] overflow-y-auto rounded-2xl border border-line bg-surface p-4 text-ink shadow-xl backdrop:bg-black/50 sm:px-5`.
- **Encabezado:** ícono en caja `size-9 rounded-xl bg-canvas`, título `text-lg font-semibold`, descripción `text-xs text-muted` y botón cerrar circular a la derecha.
- **Secciones:** `<form class="divide-y divide-line">` con bloques `<section class="py-5">`, encabezado `<h3>` con ícono y grilla `grid gap-3 sm:grid-cols-2`.
- **Controles de entrada:**
  - Inputs de texto/número y `<x-searchable-select>`: `rounded-full border border-line bg-surface px-4 py-2 text-sm text-ink`.
  - `<textarea>`: `rounded-2xl` con las mismas propiedades de borde y foco.
  - Botón `+` circular adjunto (`size-9 rounded-full border border-line`) cuando el campo admite alta rápida de catálogo.
  - Campos obligatorios marcados con `<span aria-hidden="true" class="text-red-600">*</span>`.
  - Validación accesible: `aria-invalid="true"` + `aria-describedby` apuntando al `<p class="mt-1 text-sm text-red-700">` de error.
- **Pie del modal:** leyenda `<span class="text-red-600">*</span> Campos obligatorios` a la izquierda y botones `rounded-full` a la derecha (`Cancelar` secundario + `Guardar ...` primario con `bg-accent`, `wire:loading.attr="disabled"` e ícono `save`).

---

## 7. Modales de Ficha / Detalle (`<x-inventory-detail-dialog>`)

Tomar como referencia `resources/views/livewire/inventario/herramientas/detalle.blade.php` y `<x-inventory-detail-dialog>`:

- **Contenedor:** `<dialog>` de `max-w-[43rem]` con `h-[min(46rem,calc(100dvh-2rem))] flex-col overflow-hidden rounded-2xl`.
- **Encabezado:** ícono, título + badge de estado en píldora, subtítulo descriptivo y barra de pestañas ARIA (`role="tablist"`) con navegación por teclado (`←`, `→`, `Home`, `End`). La pestaña activa usa `aria-selected:bg-accent-soft aria-selected:text-accent`.
- **Contenido:** secciones separadas por `divide-y divide-line`, con listas de definición `<dl class="grid gap-x-5 gap-y-3 sm:grid-cols-2">` (`dt` en `text-xs text-muted` y `dd` en `text-sm font-medium wrap-anywhere`, mostrando `'Sin registrar'` cuando esté vacío).
- **Pie:** botón secundario de edición (`Editar ...`) y botón primario contextual (`Ver movimientos`).
