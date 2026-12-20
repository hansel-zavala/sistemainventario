@php
    $detalle = \App\Services\Administracion\Auditorias\AuditoriasTable::values($auditoriaSeleccionada);
    [$tituloActividad, $descripcionActividad, $iconoActividad] = match ($auditoriaSeleccionada->accion) {
        'creacion' => ['Creación de registro', 'Nuevo registro incorporado al sistema.', 'circle-plus'],
        'actualizacion' => ['Actualización de registro', 'Modificación de información existente.', 'edit'],
        'eliminacion' => ['Eliminación de registro', 'Eliminación de información.', 'trash'],
        'inicio_sesion_exitoso' => [$detalle['accion'], 'Acceso autorizado al sistema.', 'entry'],
        'inicio_sesion_fallido' => [$detalle['accion'], 'Intento de autenticación no exitoso.', 'shield-alert'],
        'cierre_sesion' => [$detalle['accion'], 'Finalización de la sesión del usuario.', 'exit'],
        'activacion' => ['Activación de registro', 'Registro habilitado.', 'brand'],
        'desactivacion' => ['Desactivación de registro', 'Registro deshabilitado.', 'ban'],
        'cambio_rol' => [$detalle['accion'], 'Se modificó el rol asignado al usuario.', 'users'],
        'permisos_rol' => [$detalle['accion'], 'El cambio afecta a las cuentas con este rol.', 'shield'],
        'asignacion_individual', 'retiro_individual', 'cambio_permisos_individuales' => [$detalle['accion'], 'Solo se modificaron los permisos directos de esta cuenta.', 'key'],
        'restablecimiento_individual' => [$detalle['accion'], 'Se retiraron los permisos directos y se conservaron los heredados.', 'history'],
        'cambio_contrasena' => [$detalle['accion'], 'Se modificó la contraseña del usuario.', 'lock'],
        'bloqueo_login' => [$detalle['accion'], 'Acceso bloqueado temporalmente por demasiados intentos.', 'lock'],
        'sesion_vencida' => [$detalle['accion'], 'La sesión alcanzó su tiempo límite.', 'history'],
        'recuperacion_solicitada' => [$detalle['accion'], 'Se solicitó un código para restablecer la contraseña.', 'lock'],
        'codigo_recuperacion_verificado' => [$detalle['accion'], 'La verificación permite continuar con el restablecimiento.', 'check'],
        'contrasena_restablecida' => [$detalle['accion'], 'El usuario recuperó el acceso con una nueva contraseña.', 'shield'],
        default => [$detalle['accion'], null, 'history'],
    };
    [$fondoActividad, $colorActividad] = $coloresActividad;
    $fecha = $auditoriaSeleccionada->created_at;
    $ip = $auditoriaSeleccionada->ip_address;
    $idAuditoria = '#'.$auditoriaSeleccionada->id;
    $anteriores = $auditoriaSeleccionada->valores_anteriores ?? [];
    $nuevos = $auditoriaSeleccionada->valores_nuevos ?? [];
    $listas = [];
    if (isset(\App\Services\Administracion\Auditorias\AuditoriasTable::ACCIONES_ACCESO[$auditoriaSeleccionada->accion], $nuevos['permisos'])) {
        $catalogo = \App\Services\Administracion\Permisos\CatalogoPermisos::todos();
        $etiquetar = static fn (array $claves): array => array_map(
            static fn (string $clave): string => isset($catalogo[$clave])
                ? $catalogo[$clave]['modulo'].' · '.$catalogo[$clave]['nombre']
                : $clave,
            $claves
        );
        $listas = [
            'Permisos agregados' => $etiquetar($nuevos['agregados']),
            'Permisos retirados' => $etiquetar($nuevos['retirados']),
            'Permisos anteriores' => $etiquetar($anteriores['permisos']),
            'Permisos posteriores' => $etiquetar($nuevos['permisos']),
        ];
        $roles = \App\Models\User::ROLES_VISIBLES;
        $ambito = in_array($auditoriaSeleccionada->accion, ['cambio_rol', 'permisos_rol'], true)
            ? 'Permisos del rol' : 'Permisos individuales';
        $resultado = ucfirst($nuevos['resultado']);
        $anteriores = ['rol' => $roles[$anteriores['rol']] ?? $anteriores['rol']];
        $nuevos = ['rol' => $roles[$nuevos['rol']] ?? $nuevos['rol']];
    }
    $campos = array_unique(array_merge(array_keys($anteriores), array_keys($nuevos)));
    $formatearValor = static fn ($valor) => match (true) {
        $valor === null => '—',
        is_bool($valor) => $valor ? 'Sí' : 'No',
        is_array($valor) => json_encode($valor, JSON_UNESCAPED_UNICODE),
        default => (string) $valor,
    };
    $filas = array_map(static fn ($campo) => [
        ucfirst(str_replace('_', ' ', (string) $campo)),
        $formatearValor($anteriores[$campo] ?? null),
        $formatearValor($nuevos[$campo] ?? null),
    ], $campos);
    $textoCopia = implode("\n", [
        'Detalle de auditoría '.$idAuditoria,
        'Actividad: '.$tituloActividad,
        'Fecha: '.$detalle['fecha'],
        'Usuario responsable: '.$detalle['responsable'],
        'Módulo: '.$detalle['modulo'],
        'Registro afectado: '.$detalle['registro'],
        'Dirección IP: '.($ip ?? 'No registrada'),
        ...($listas ? [$ambito, 'Resultado: '.$resultado] : []),
        ...($filas === [] ? [] : [
            '',
            'Campo | Valor anterior | Valor nuevo',
            ...array_map(static fn ($fila) => implode(' | ', $fila), $filas),
        ]),
        ...array_map(static fn (string $titulo, array $lista): string => $titulo.' ('.count($lista).')'.PHP_EOL.implode(PHP_EOL, $lista), array_keys($listas), $listas),
    ]);
@endphp

<dialog wire:key="modal-auditoria-{{ $auditoriaSeleccionada->id }}" wire:ignore.self
    x-data="{
        estadoCopia: '',
        async copiar(texto, mensaje) {
            try {
                await navigator.clipboard.writeText(texto)
                this.estadoCopia = mensaje
            } catch {
                this.estadoCopia = 'No se pudo copiar. Selecciona el texto para copiarlo manualmente.'
            }
        },
    }"
    x-init="$el.showModal()" x-on:cancel.prevent="$refs.cerrarAuditoria.click()"
    aria-labelledby="auditoria-detalle-titulo" aria-describedby="auditoria-detalle-estado"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <div class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="audit" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="auditoria-detalle-titulo" class="text-lg leading-tight font-semibold sm:text-xl">Detalle de auditoría</h2>
                <p id="auditoria-detalle-estado" class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted">
                    <span>Registro {{ $idAuditoria }}</span>
                    <span class="inline-flex items-center gap-1 rounded-full bg-canvas px-2 py-0.5 text-xs">
                        <x-icon name="lock" class="size-3" /> Solo lectura
                    </span>
                </p>
            </div>
            <button type="button" x-ref="cerrarAuditoria" wire:click="cerrarDetalle"
                aria-label="Cerrar detalle de auditoría" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 space-y-4 overflow-y-auto overscroll-contain px-4 py-4 sm:space-y-5 sm:px-6 sm:py-5">
            <section aria-labelledby="auditoria-actividad" class="rounded-xl border border-line bg-canvas p-3 sm:px-4">
                <div class="flex items-center gap-3 {{ $colorActividad }}">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $fondoActividad }}">
                        <x-icon :name="$iconoActividad" />
                    </span>
                    <div class="min-w-0">
                        <h3 id="auditoria-actividad" class="text-base leading-tight font-semibold wrap-anywhere">{{ $tituloActividad }}</h3>
                        @if ($descripcionActividad !== null)
                            <p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $descripcionActividad }}</p>
                        @endif
                    </div>
                </div>
                <div class="mt-3 flex items-center gap-2 border-t border-line pt-2.5 text-sm text-muted">
                    <x-icon name="calendar" class="size-4" />
                    @if ($fecha)
                        <time datetime="{{ $fecha->toIso8601String() }}" class="flex min-w-0 flex-1 flex-wrap justify-between gap-x-3 gap-y-1 tabular-nums">
                            <span>{{ $fecha->format('d/m/Y') }}</span>
                            <span>{{ $fecha->format('H:i:s') }}</span>
                        </time>
                    @else
                        {{ $detalle['fecha'] }}
                    @endif
                </div>
            </section>

            <section aria-labelledby="auditoria-responsable" class="space-y-2">
                <h3 id="auditoria-responsable" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="user" class="size-4 text-muted" /> Usuario responsable
                </h3>
                <p class="flex items-center gap-3 rounded-xl border border-line px-3 py-2.5 text-sm font-semibold sm:px-4">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-canvas text-muted">
                        <x-icon name="user" class="size-4" />
                    </span>
                    <span class="min-w-0 wrap-anywhere">{{ $detalle['responsable'] }}</span>
                </p>
            </section>

            <section aria-labelledby="auditoria-informacion" class="space-y-2">
                <h3 id="auditoria-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="audit" class="size-4 text-muted" /> Información del evento
                </h3>
                <dl class="grid grid-cols-2 gap-3 rounded-xl border border-line p-3 sm:gap-4 sm:px-4">
                    @foreach (['Módulo' => $detalle['modulo'], 'Registro afectado' => $detalle['registro'], 'Dirección IP' => $ip ?? 'No registrada', 'ID de auditoría' => $idAuditoria] as $etiqueta => $valor)
                        <div wire:key="auditoria-evento-{{ $loop->index }}" class="min-w-0">
                            <dt class="text-xs font-medium text-muted">{{ $etiqueta }}</dt>
                            <dd class="mt-0.5 flex flex-wrap items-center gap-x-2 text-sm font-semibold">
                                <span class="min-w-0 wrap-anywhere">{{ $valor }}</span>
                                @if ($etiqueta === 'Dirección IP' && $ip)
                                    <button type="button" x-on:click="copiar(@js($ip), 'Dirección IP copiada.')" aria-label="Copiar dirección IP"
                                        class="icon-button size-8 rounded-full">
                                        <x-icon name="copy" class="size-3.5" />
                                    </button>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            @if ($listas)
                <section aria-labelledby="permisos-auditados" class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 id="permisos-auditados" class="text-base font-semibold">{{ $ambito }}</h3>
                        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Resultado {{ mb_strtolower($resultado) }}</span>
                    </div>
                    @foreach ($listas as $titulo => $permisos)
                        <details @if ($loop->index < 2 && $permisos) open @endif class="rounded-xl border border-line">
                            <summary class="min-h-11 cursor-pointer rounded-xl px-3 py-3 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-focus">
                                {{ $titulo }} ({{ count($permisos) }})
                            </summary>
                            <ul class="divide-y divide-line border-t border-line px-3 text-sm">
                                @forelse ($permisos as $permiso)
                                    <li class="py-2 wrap-anywhere">{{ $permiso }}</li>
                                @empty
                                    <li class="py-2 text-muted">Ninguno</li>
                                @endforelse
                            </ul>
                        </details>
                    @endforeach
                </section>
            @endif

            <details open class="group border-t border-line pt-2">
                <summary class="flex min-h-11 cursor-pointer list-none flex-wrap items-center justify-between gap-x-3 rounded-lg text-base font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus [&::-webkit-details-marker]:hidden">
                    <span class="flex items-center gap-2">
                        <x-icon name="history" class="size-4 text-muted" /> Datos de la actividad
                    </span>
                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted">
                        {{ count($filas) }} {{ count($filas) === 1 ? 'campo' : 'campos' }}
                        <x-icon name="chevron" class="size-3.5 rotate-90 group-open:-rotate-90" />
                    </span>
                </summary>

                @if ($filas === [])
                    <p class="rounded-xl border border-line bg-canvas p-3 text-sm text-muted">Esta operación no tiene valores adicionales para mostrar.</p>
                @else
                    <div class="overflow-hidden rounded-xl border border-line">
                        <table class="w-full table-fixed divide-y divide-line text-left text-sm" aria-label="Valores anteriores y nuevos">
                            <thead class="bg-canvas text-xs font-semibold text-muted">
                                <tr>
                                    <th scope="col" class="px-2 py-2.5 sm:px-3">Campo</th>
                                    <th scope="col" class="px-2 py-2.5 sm:px-3">Valor anterior</th>
                                    <th scope="col" class="px-2 py-2.5 sm:px-3">Valor nuevo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($filas as [$campo, $anterior, $nuevo])
                                    <tr wire:key="auditoria-campo-{{ $loop->index }}" class="align-top">
                                        <th scope="row" class="px-2 py-2.5 font-medium wrap-anywhere sm:px-3">{{ $campo }}</th>
                                        <td class="px-2 py-2.5 wrap-anywhere whitespace-pre-wrap text-muted sm:px-3">{{ $anterior }}</td>
                                        <td class="px-2 py-2.5 wrap-anywhere whitespace-pre-wrap sm:px-3">{{ $nuevo }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-t border-line bg-surface px-4 py-3 sm:px-6">
            <button type="button" x-on:click="copiar(@js($textoCopia), 'Información copiada.')" class="secondary-button rounded-full">
                <x-icon name="copy" class="size-4" /> Copiar información
            </button>
            <span role="status" x-text="estadoCopia" class="text-xs text-muted"></span>
        </footer>
    </div>
</dialog>
