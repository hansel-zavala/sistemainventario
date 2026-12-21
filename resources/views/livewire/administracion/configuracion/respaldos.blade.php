<div class="appearance-settings flex w-full flex-col gap-5 text-ink" x-data x-on:carpeta-elegida.window="$refs.explorador.close()">
    <x-page-header title="Respaldos" section="Configuración" icon="database" description="Gestiona las copias cifradas de la base de datos y comprueba su recuperación.">
        <x-slot:actions>
            @if($habilitado)
                <button type="button" wire:click="generar" wire:loading.attr="disabled" @disabled($ocupado) class="primary-button min-h-11">
                    <x-icon name="database" class="size-5" /> {{ $ocupado ? 'Operación en curso' : 'Generar respaldo' }}
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>
    <div class="grid items-start gap-4 @3xl:grid-cols-[17rem_minmax(0,1fr)]">
        <aside><x-administracion.configuracion-nav actual="respaldos" /></aside>
        @if(!$habilitado)
            <p role="alert" class="rounded-2xl border border-line bg-surface p-5">Falta habilitar las tablas de respaldos. Aplica la migración y ejecuta <code>php artisan inventario:permisos-respaldos</code> en el servidor.</p>
        @else
        <div class="@container min-w-0 space-y-4">
            <dl class="grid grid-cols-2 gap-3 @3xl:grid-cols-4">
                @foreach($indicadores as $nombre => $valor)
                    <div class="rounded-2xl border border-line bg-surface p-4">
                        <dt class="text-xs font-semibold text-muted">{{ $nombre }}</dt>
                        <dd class="mt-2 text-base font-bold tabular-nums">{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>
            @if($aviso && !$errors->any()) <p role="status" class="rounded-xl bg-accent-soft p-3 text-sm text-accent-ink">{{ $aviso }}</p> @endif
            @error('operacion')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
            <form wire:submit="guardar" class="divide-y divide-line rounded-2xl border border-line bg-surface text-sm">
                @if(!app()->isProduction())
                    <p class="p-5 text-muted"><strong class="text-ink">Modo manual.</strong> Las copias automáticas solo se ejecutan en producción. Puedes generar, verificar y recuperar copias desde aquí.</p>
                @elseif($config->automatico && !\Illuminate\Support\Facades\Cache::has(\App\Services\Administracion\Respaldos\GestionRespaldos::ACTIVIDAD))
                    <p role="alert" class="p-5 text-amber-700 dark:text-amber-300">No se detectó actividad del programador en los últimos 5 minutos. Revisa la ejecución de Laravel Scheduler en el servidor.</p>
                @endif
                @foreach(['automatico' => ['Respaldos automáticos', 'Puedes generar una copia manual en cualquier momento.'], 'externo' => ['Copia externa', 'Guarda otra copia cifrada en una carpeta del servidor.']] as $campo => [$titulo, $texto])
                    @continue($campo === 'automatico' && !app()->isProduction())
                    <section class="space-y-3 p-5">
                        <label class="flex min-h-11 cursor-pointer items-center justify-between gap-4">
                            <span><span class="block text-base font-bold">{{ $titulo }}</span><span class="text-muted">{{ $texto }}</span></span>
                            <input type="checkbox" role="switch" aria-label="{{ $titulo }}" wire:model.live="{{ $campo }}" class="peer sr-only">
                            <span aria-hidden="true" class="relative h-6 w-11 shrink-0 rounded-full bg-muted transition-colors after:absolute after:left-1 after:top-1 after:size-4 after:rounded-full after:bg-white after:transition-transform peer-checked:bg-accent peer-checked:after:translate-x-5 peer-focus-visible:ring-2 peer-focus-visible:ring-accent peer-focus-visible:ring-offset-2"></span>
                        </label>
                        @if($campo === 'automatico' && $automatico)
                            <label class="flex flex-wrap items-center gap-3 font-semibold">Hora diaria
                                <input type="time" required wire:model="hora" class="min-h-11 rounded-xl border border-line bg-canvas px-3">
                                <span class="text-xs font-normal text-muted">{{ config('app.timezone') }}</span>
                            </label>
                            @error('hora')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
                        @elseif($campo === 'externo' && $externo)
                            <p class="break-all rounded-xl bg-canvas p-3 font-mono text-xs">{{ $carpeta ?: 'Sin carpeta seleccionada' }}</p>
                            <div class="flex flex-wrap gap-2">
                                <button type="button" class="secondary-button min-h-11" x-on:click="$refs.explorador.showModal()" wire:click="explorar">Seleccionar carpeta</button>
                                <button type="button" class="secondary-button min-h-11" wire:click="probar" @disabled(!$carpeta)>Probar ubicación</button>
                            </div>
                            <p class="text-xs text-muted">En carpetas sincronizadas solo se comprueba la escritura local. La sincronización depende del proveedor.</p>
                            @error('carpeta')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
                        @endif
                    </section>
                @endforeach
                <div class="flex flex-wrap items-end justify-between gap-4 p-5">
                    <label class="min-w-0 flex-1 basis-64 font-semibold">Correo para alertas de fallos
                        <input wire:model="correo" type="email" placeholder="Sin avisos por correo" class="mt-2 min-h-11 w-full rounded-xl border border-line bg-canvas px-3 font-normal">
                        @error('correo')<span role="alert" class="text-red-600">{{ $message }}</span>@enderror
                    </label>
                    <button class="primary-button min-h-11" wire:loading.attr="disabled" @disabled($ocupado)>Guardar cambios</button>
                </div>
            </form>
            @include('livewire.administracion.configuracion.recuperacion')
            <section class="rounded-2xl border border-line bg-surface" @if($ocupado && !$historial->contains(fn ($fila) => $fila->operacion === 'restaurar' && in_array($fila->estado, ['pendiente','procesando']))) wire:poll.5s @endif>
                <div class="flex flex-wrap items-center justify-between gap-2 p-5">
                    <h2 class="font-bold">Historial de respaldos</h2>
                    <span class="text-xs text-muted">Retención de 7 días, 4 semanas y 3 meses</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-canvas text-xs text-muted"><tr>
                            @foreach(['Fecha y origen','Operación','Tamaño','Estado','Acciones'] as $titulo)
                                <th class="whitespace-nowrap px-4 py-3">{{ $titulo }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody class="divide-y divide-line">
                        @forelse($historial as $fila)
                            @php($disponible = isset($locales[$fila->archivo]) && $fila->operacion === 'generar')
                            <tr wire:key="respaldo-{{ $fila->id }}">
                                <td class="whitespace-nowrap px-4 py-3">{{ date('d/m/Y H:i', strtotime($fila->created_at)) }}<div class="text-xs text-muted">{{ ucfirst($fila->origen) }}</div></td>
                                <td class="px-4 py-3">{{ match($fila->operacion) { 'generar' => 'Respaldo', 'analizar' => 'Análisis', 'restaurar' => 'Recuperación', default => 'Verificación' } }}<div class="text-xs text-muted">{{ $fila->externo ? 'Local + externa' : 'Local' }}</div></td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums">{{ $fila->bytes ? number_format($fila->bytes/1048576, 2).' MB' : '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full bg-canvas px-2 py-1 text-xs font-semibold">{{ ucfirst($fila->estado) }}</span>
                                    @if($fila->error)<p class="mt-1 min-w-40 text-xs text-muted">{{ $fila->error }}</p>@endif
                                </td>
                                <td class="px-4 py-3">
                                    @if($disponible)
                                        <div class="flex gap-3 font-semibold text-accent-ink">
                                            <a class="inline-flex min-h-11 items-center" href="{{ route('administracion.configuracion.respaldos.descargar', $fila->id) }}">Descargar</a>
                                            <button class="min-h-11" wire:click="verificar({{ $fila->id }})" wire:loading.attr="disabled" @disabled($ocupado)>Verificar</button>
                                        </div>
                                    @elseif($fila->archivo && $fila->operacion === 'generar') <span class="text-xs text-muted">Sin copia local</span>
                                    @else — @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-8 text-center text-muted">Aún no hay operaciones registradas.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($historial->hasPages())<div class="p-4">{{ $historial->links() }}</div>@endif
            </section>
            <dialog x-ref="explorador" wire:ignore.self aria-labelledby="titulo-carpetas" class="m-auto w-[min(92vw,32rem)] rounded-2xl border border-line bg-surface p-5 text-ink backdrop:bg-black/50">
                <h2 id="titulo-carpetas" class="text-lg font-bold">Carpetas del servidor</h2>
                <p class="my-3 break-all text-sm text-muted">{{ last($niveles) ?: 'Ubicaciones autorizadas' }}</p>
                @if($niveles)<button wire:click="explorar(-1)" class="min-h-11 font-semibold text-accent-ink">← Subir un nivel</button>@endif
                <div class="max-h-[40vh] overflow-auto rounded-xl border border-line">
                    @forelse($opciones as $indice => $ruta)
                        <button wire:click="explorar({{ $indice }})" wire:key="ruta-{{ md5($ruta) }}" class="flex min-h-11 w-full items-center justify-between gap-2 break-all p-3 text-left hover:bg-accent-soft">{{ $niveles ? basename($ruta) : $ruta }}<x-icon name="chevron" class="size-4"/></button>
                    @empty <p class="p-4 text-sm text-muted">{{ $niveles ? 'Sin subcarpetas.' : 'No hay ubicaciones disponibles. Revisa las unidades montadas y DB_RESPALDO_RAICES.' }}</p> @endforelse
                </div>
                @error('carpeta')<p role="alert" class="text-red-600">{{ $message }}</p>@enderror
                <div class="mt-5 flex justify-end gap-2">
                    <button class="secondary-button" x-on:click="$refs.explorador.close()">Cancelar</button>
                    <button class="primary-button" wire:click="elegir" @disabled(!$niveles)>Usar carpeta</button>
                </div>
            </dialog>
        </div>
        @endif
    </div>
</div>
