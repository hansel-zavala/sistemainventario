@props([
    'id', 'label', 'options', 'model', 'allLabel' => null, 'errorId' => null, 'descriptionId' => null,
    'catalog' => false, 'inputClass' => null, 'placeholder' => 'Buscar o seleccionar',
    'disabled' => false, 'required' => false, 'live' => true, 'autofocus' => false, 'externalLabel' => false,
])

@php
    $describedBy = trim($descriptionId.' '.$errorId);
    $choices = [
        ...($allLabel === null ? [] : [['value' => '', 'label' => $allLabel]]),
        ...collect($options)->map(fn ($optionLabel, $value) => [
            'value' => (string) $value,
            'label' => $optionLabel,
        ])->values()->all(),
    ];
@endphp

<div {{ $attributes->class(['min-w-0']) }}
    x-data="searchableSelect(@js($model), @js($live))"
    data-options="{{ json_encode($choices, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}"
    @click.outside="if (open) close()"
    @focusout="if (open && !$el.contains($event.relatedTarget)) close()">
    @unless ($catalog || $externalLabel)
        <label for="{{ $id }}" class="mb-1 block text-sm font-medium text-muted">{{ $label }}</label>
    @endunless
    <div x-ref="control" x-resize="controlWidth = $width" class="relative">
        <input id="{{ $id }}" x-ref="input" type="text" role="combobox" autocomplete="off"
            aria-autocomplete="list" aria-controls="{{ $id }}-options" aria-expanded="false"
            @if ($errorId !== null) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if ($required) aria-required="true" x-effect="$el.setCustomValidity(selectedLabel ? '' : 'Seleccione una opción de la lista.')" @endif
            @if ($autofocus) autofocus @endif
            @disabled($disabled)
            :aria-expanded="open" :aria-activedescendant="activeOptionId"
            value="{{ $allLabel }}" placeholder="{{ $placeholder }}" :value="inputValue" :placeholder="selectedLabel || @js($placeholder)"
            @focus="focused = true" @blur="focused = false" @click="openMenu()"
            @input="search($event.target.value)" @keydown="handleKeydown($event)"
            class="{{ $inputClass ?? 'min-h-11 w-full truncate rounded-full border border-line bg-surface py-2 pr-11 pl-4 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:bg-field-disabled aria-invalid:border-red-600' }}">
        <button type="button" tabindex="-1" aria-label="Mostrar opciones de {{ $label }}" @disabled($disabled)
            aria-controls="{{ $id }}-options" :aria-expanded="open"
            @mousedown.prevent @click="toggleMenu()"
            @class([
                'absolute inset-y-0 right-0 flex cursor-pointer items-center justify-center rounded-full text-muted disabled:cursor-not-allowed',
                'w-11 hover:text-ink' => ! $catalog,
                'w-9' => $catalog,
            ])>
            @if ($catalog)
                <x-icon name="chevron" class="size-3.5 rotate-90" />
            @else
                <x-icon name="chevron" class="size-3.5" ::class="open ? '-rotate-90' : 'rotate-90'" />
            @endif
        </button>
    </div>

    <div x-ref="popup" popover="manual" x-show="open" style="display: none"
        x-anchor.bottom-start.fixed.offset.4="$refs.control"
        :style="{ '--control-width': controlWidth + 'px' }"
        @class([
            'fixed inset-auto z-40 m-0 overflow-y-auto rounded-2xl border border-line bg-surface p-2 text-sm text-ink shadow-lg',
            'max-h-[min(16rem,40dvh)] w-[min(max(var(--control-width),13rem),calc(100vw-1rem))]' => ! $catalog && ! $externalLabel,
            'max-h-[min(16rem,45dvh)] w-(--control-width)' => $catalog || $externalLabel,
        ])>
        <ul id="{{ $id }}-options" role="listbox" aria-label="{{ $label }}">
            <template x-for="(option, index) in matches" :key="option.value">
                <li :id="optionId(option)" role="option" :aria-selected="option.value === selectedValue"
                    @mousedown.prevent @click="choose(option)"
                    :class="index === activeIndex || option.value === selectedValue ? 'bg-accent-soft text-accent-ink' : ''"
                    @class([
                        'flex min-h-8 cursor-pointer items-center justify-between gap-2 rounded-lg py-1 hover:bg-canvas',
                        'px-3' => ! $catalog,
                        'px-7' => $catalog,
                    ])>
                    <span class="min-w-0 wrap-anywhere" x-text="option.label"></span>
                    @if ($catalog)
                        <span aria-hidden="true" x-show="option.value === selectedValue">✓</span>
                    @else
                        <x-icon name="check" class="size-3.5" x-show="option.value === selectedValue" />
                    @endif
                </li>
            </template>
        </ul>
        <p x-show="matches.length === 0" aria-hidden="true" class="px-3 py-1 text-muted">Sin resultados</p>
    </div>
    <span role="status" class="sr-only" x-text="open && matches.length === 0 ? 'Sin resultados' : ''"></span>
</div>
