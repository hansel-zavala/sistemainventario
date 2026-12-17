<section x-data="toastStack" x-on:toast.window="notify($event.detail)" aria-label="Notificaciones temporales"
    class="pointer-events-none fixed inset-x-0 top-20 z-[80] ml-auto grid max-h-[calc(100dvh-5rem)] max-w-md auto-rows-max gap-3 overflow-y-auto p-4 sm:px-6">
    <div role="log" class="sr-only" aria-label="Avisos">
        <template x-for="notice in visible.filter(entry => entry.type !== 'error')" :key="notice.uid">
            <p x-text="notice.title + '. ' + notice.message"></p>
        </template>
    </div>
    <div role="alert" class="sr-only" aria-atomic="false">
        <template x-for="notice in visible.filter(entry => entry.type === 'error')" :key="notice.uid">
            <p x-text="notice.title + '. ' + notice.message"></p>
        </template>
    </div>
    <template x-for="item in visible" :key="item.uid">
        <article class="toast pointer-events-auto relative flex items-start gap-3 overflow-hidden rounded-xl border border-l-4 border-line bg-surface p-4 text-sm text-ink shadow-lg"
            :style="{ '--tone': 'var(--notice-' + item.type + ')', '--soft': 'var(--notice-' + item.type + '-soft)', borderLeftColor: 'var(--tone)' }"
            :data-closing="String(item.closing)"
            x-on:mouseenter="pause(item, 'hovered', true)" x-on:mouseleave="pause(item, 'hovered', false)"
            x-on:focusin="pause(item, 'focused', true, $event.relatedTarget)" x-on:focusout="pause(item, 'focused', false)"
            x-on:keydown.escape.prevent.stop="dismiss(item)">
            <span class="grid size-9 shrink-0 place-items-center rounded-full bg-(--soft) text-(--tone)">
                @foreach (['success' => 'check', 'warning' => 'alert-triangle', 'error' => 'shield-alert', 'info' => 'info', 'processing' => 'clock'] as $type => $icon)
                    <x-icon :name="$icon" x-show="item.type === '{{ $type }}'" class="size-5" />
                @endforeach
            </span>
            <div class="min-w-0 flex-1 wrap-anywhere">
                <p class="font-semibold text-(--tone)" x-text="item.title"></p>
                <p class="mt-1" x-text="item.message"></p>
                @can('reportes.ver')
                    @can('reportes.historial')
                        <template x-if="item.action === 'reportHistory'">
                            <a href="{{ route('reportes.historial') }}" class="mt-2 inline-block font-semibold text-(--tone) underline underline-offset-4">Ver historial</a>
                        </template>
                    @endcan
                @endcan
            </div>
            <button type="button" class="icon-button -m-2 shrink-0" :aria-label="'Cerrar notificación: ' + item.title"
                x-on:click="dismiss(item)">
                <x-icon name="close" class="size-4" />
            </button>
            <span x-show="item.duration" aria-hidden="true"
                class="toast-progress absolute inset-x-0 bottom-0 h-0.5 origin-left bg-(--tone) motion-reduce:hidden"
                :style="{ animationDuration: item.duration + 'ms', animationPlayState: pageHidden || item.hovered || item.focused ? 'paused' : 'running' }"></span>
        </article>
    </template>
</section>
