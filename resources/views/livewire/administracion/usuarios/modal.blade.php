@php
    $editando = $usuarioId !== null;
    $claseControl = 'min-h-11 w-full rounded-full border border-field-border bg-surface px-4 py-2 text-sm text-ink placeholder:text-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus aria-invalid:border-red-600';
    $claseError = 'mt-1 text-sm text-red-700';
    $roles = [
        'super_admin' => ['lock', 'Control completo del sistema, administración de roles, permisos, usuarios y configuraciones críticas.'],
        'Administrador' => ['shield', 'Gestiona usuarios, configuraciones y operaciones del sistema.'],
        'Técnico' => ['user', 'Accede a las operaciones autorizadas de inventario y taller.'],
    ];
@endphp

<dialog wire:key="modal-usuario" wire:ignore.self x-data="userForm($wire, @js($rolesAsignables))" x-init="$el.showModal()"
    x-on:cancel.prevent="$refs.cerrarUsuario.click()" aria-labelledby="usuario-titulo" aria-describedby="usuario-descripcion"
    class="m-auto max-h-none w-[calc(100%-1.5rem)] max-w-xl overflow-hidden rounded-2xl border border-line bg-surface text-ink shadow-2xl backdrop:bg-overlay sm:w-[calc(100%-2rem)]">
    <form x-on:submit.prevent="reviewUser()" class="flex max-h-[calc(100dvh-1.5rem-2px)] flex-col sm:max-h-[calc(100dvh-2rem-2px)]">
        <header class="flex shrink-0 items-start gap-3 border-b border-line bg-surface px-4 py-4 text-ink sm:gap-4 sm:px-6 sm:py-5">
            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink">
                <x-icon name="users" />
            </span>
            <div class="min-w-0 flex-1">
                <h2 id="usuario-titulo" class="text-lg leading-tight font-semibold sm:text-xl">{{ $editando ? 'Editar usuario' : 'Nuevo usuario' }}</h2>
                <p id="usuario-descripcion" class="mt-1 text-sm text-muted">
                    {{ $editando ? 'Actualiza los datos y permisos de la cuenta.' : 'Registra un usuario y configura su acceso al sistema.' }}
                </p>
            </div>
            <button type="button" x-ref="cerrarUsuario" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarUsuario"
                aria-label="Cerrar formulario de usuario" class="icon-button rounded-full text-muted hover:bg-canvas hover:text-ink focus-visible:outline-focus disabled:opacity-60">
                <x-icon name="close" class="size-4" />
            </button>
        </header>

        <div class="min-h-0 divide-y divide-line overflow-y-auto overscroll-contain">
            <section aria-labelledby="usuario-informacion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="usuario-informacion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="user" class="size-4 text-muted" /> Información personal
                </h3>

                <div>
                    <label for="usuario-nombre" class="mb-1 block text-sm font-medium">
                        Nombre completo <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="usuario-nombre" type="text" wire:model="name" autocomplete="section-cuenta name" required maxlength="150" placeholder="Ej. Juan Carlos Martínez"
                        @error('name') aria-invalid="true" aria-describedby="usuario-nombre-error" @enderror class="{{ $claseControl }}">
                    @error('name')
                        <p id="usuario-nombre-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="usuario-correo" class="mb-1 block text-sm font-medium">
                        Correo electrónico <span aria-hidden="true" class="text-red-700">*</span>
                    </label>
                    <input id="usuario-correo" type="email" wire:model="email" autocomplete="section-cuenta email" required maxlength="150" placeholder="Ej. usuario@municipalidad.local"
                        aria-describedby="usuario-correo-ayuda{{ $errors->has('email') ? ' usuario-correo-error' : '' }}"
                        @error('email') aria-invalid="true" @enderror class="{{ $claseControl }}">
                    <p id="usuario-correo-ayuda" class="mt-1 text-xs text-muted">Se usará para iniciar sesión.</p>
                    @error('email')
                        <p id="usuario-correo-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            @if (! $editando || auth()->user()->can('usuarios.cambiar-contrasena'))
            <section aria-labelledby="usuario-credenciales" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="usuario-credenciales" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="lock" class="size-4 text-muted" /> Credenciales de acceso
                </h3>

                    @foreach (['password' => 'Contraseña', 'password_confirmation' => 'Confirmar contraseña'] as $campo => $etiqueta)
                        <div wire:key="usuario-{{ $campo }}" x-data="{ visible: false }">
                            <label for="usuario-{{ $campo }}" class="mb-1 block text-sm font-medium">
                                {{ $etiqueta }}
                                @unless ($editando)
                                    <span aria-hidden="true" class="text-red-700">*</span>
                                @endunless
                            </label>
                            <div class="relative">
                                <input id="usuario-{{ $campo }}" type="password" x-bind:type="visible ? 'text' : 'password'" wire:model="{{ $campo }}"
                                    autocomplete="section-cuenta new-password" @required(! $editando)
                                    @if ($campo === 'password') aria-describedby="usuario-password-ayuda{{ $errors->has('password') ? ' usuario-password-error' : '' }}" @endif
                                    @error($campo) aria-invalid="true" @enderror class="{{ $claseControl }} pr-14">
                                <button type="button" x-on:click="visible = !visible" x-bind:aria-pressed="visible.toString()" aria-pressed="false"
                                    aria-label="{{ $campo === 'password' ? 'Mostrar contraseña' : 'Mostrar confirmación de contraseña' }}" aria-controls="usuario-{{ $campo }}"
                                    class="icon-button absolute inset-y-0 right-0 rounded-full aria-pressed:bg-accent-soft aria-pressed:text-accent-ink">
                                    <x-icon name="eye" class="size-4" />
                                    <span x-show="visible" style="display: none" aria-hidden="true" class="absolute h-px w-5 rotate-45 bg-current"></span>
                                </button>
                            </div>
                            @if ($campo === 'password')
                                <p id="usuario-password-ayuda" class="mt-1 text-xs text-muted">
                                    {{ $editando ? 'Déjala vacía para conservar la contraseña actual. Si la cambias, usa al menos 8 caracteres.' : 'Usa al menos 8 caracteres.' }}
                                </p>
                            @endif
                            @error($campo)
                                <p id="usuario-{{ $campo }}-error" class="{{ $claseError }}">{{ $message }}</p>
                            @enderror
                        </div>
                    @endforeach
            </section>
            @endif

            <section aria-labelledby="usuario-configuracion" class="space-y-3 px-4 py-4 sm:px-6">
                <h3 id="usuario-configuracion" class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="shield" class="size-4 text-muted" /> Configuración de la cuenta
                </h3>

                <fieldset @disabled(! auth()->user()->can('usuarios.gestionar-roles')) @error('rolUsuario') aria-describedby="usuario-rol-error" @enderror>
                    <legend class="mb-1 text-sm font-medium">Rol del usuario <span aria-hidden="true" class="text-red-700">*</span></legend>
                    <div class="grid gap-2">
                        @foreach ($rolesAsignables as $rolDisponible => $nombreRol)
                            @php([$icono, $descripcion] = $roles[$rolDisponible])
                            <label wire:key="usuario-rol-{{ $loop->index }}"
                                class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line px-3 py-2.5 hover:bg-canvas has-checked:border-accent has-checked:bg-accent-soft has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus">
                                <input type="radio" name="usuario-rol" wire:model="rolUsuario" value="{{ $rolDisponible }}" required @checked($rolUsuario === $rolDisponible)
                                    aria-labelledby="usuario-rol-{{ $loop->index }}" aria-describedby="usuario-rol-ayuda-{{ $loop->index }}"
                                    @error('rolUsuario') aria-invalid="true" @enderror class="peer sr-only">
                                <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-canvas text-muted peer-checked:bg-surface peer-checked:text-accent-ink">
                                    <x-icon :name="$icono" class="size-4" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span id="usuario-rol-{{ $loop->index }}" class="block text-sm font-semibold">{{ $nombreRol }}</span>
                                    <span id="usuario-rol-ayuda-{{ $loop->index }}" class="mt-0.5 block text-xs text-muted">{{ $descripcion }}</span>
                                </span>
                                <span aria-hidden="true" class="grid size-5 shrink-0 place-items-center rounded-full border border-field-border bg-surface text-transparent peer-checked:border-accent peer-checked:bg-accent peer-checked:text-on-accent">
                                    <x-icon name="check" class="size-3.5" />
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('rolUsuario')
                        <p id="usuario-rol-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div>
                    <label for="usuario-activo" class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border border-line px-3 py-2.5 hover:bg-canvas">
                        <input id="usuario-activo" type="checkbox" wire:model="activoUsuario" @disabled(! auth()->user()->can($activoUsuario ? 'usuarios.desactivar' : 'usuarios.activar')) @checked($activoUsuario)
                            aria-labelledby="usuario-activo-etiqueta" aria-describedby="usuario-activo-ayuda{{ $errors->has('activoUsuario') ? ' usuario-activo-error' : '' }}"
                            @error('activoUsuario') aria-invalid="true" @enderror class="peer sr-only">
                        <span class="min-w-0 flex-1">
                            <span id="usuario-activo-etiqueta" class="block text-sm font-semibold">Usuario activo</span>
                            <span id="usuario-activo-ayuda" class="mt-0.5 block text-xs text-muted">Permite iniciar sesión y acceder al sistema.</span>
                        </span>
                        <span aria-hidden="true" class="relative h-6 w-11 shrink-0 rounded-full bg-slate-500 peer-checked:bg-accent peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-focus after:absolute after:top-1 after:left-1 after:size-4 after:rounded-full after:bg-surface peer-checked:after:translate-x-5"></span>
                    </label>
                    @error('activoUsuario')
                        <p id="usuario-activo-error" class="{{ $claseError }}">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            <section aria-labelledby="usuario-resumen" class="px-4 py-4 sm:px-6">
                <div class="space-y-3 rounded-xl bg-canvas p-3 sm:px-4">
                    <h3 id="usuario-resumen" class="flex items-center gap-2 text-sm font-semibold">
                        <x-icon name="audit" class="size-4 text-muted" /> Resumen de la cuenta
                    </h3>
                    <div class="flex items-start gap-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-surface text-muted">
                            <x-icon name="user" class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p x-text="$wire.name.trim() || 'Nombre pendiente'" class="text-sm font-semibold wrap-anywhere"></p>
                            <p x-text="$wire.email.trim() || 'Correo electrónico pendiente'" class="text-xs wrap-anywhere text-muted"></p>
                        </div>
                        <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                            x-bind:class="$wire.activoUsuario ? 'bg-green-100 text-green-800' : 'bg-neutral-state text-neutral-state-ink'"
                            x-text="$wire.activoUsuario ? 'Activo' : 'Inactivo'"></span>
                    </div>
                    <dl class="flex flex-wrap justify-between gap-x-3 gap-y-1 border-t border-line pt-2 text-xs">
                        <dt class="text-muted">Rol asignado</dt>
                        <dd class="font-semibold" x-text="@js($rolesAsignables)[$wire.rolUsuario]"></dd>
                    </dl>
                </div>
            </section>
        </div>

        <footer class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-line bg-surface px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-xs text-muted"><span aria-hidden="true" class="text-red-700">*</span> Campos obligatorios</p>
            <div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto">
                <button type="button" x-on:click="closeForm()" wire:loading.attr="disabled" wire:target="guardarUsuario"
                    class="secondary-button grow rounded-full disabled:opacity-60 sm:grow-0">Cancelar</button>
                <button type="submit" aria-haspopup="dialog" wire:loading.attr="disabled" wire:target="guardarUsuario" class="primary-button grow rounded-full sm:grow-0">
                    <x-icon :name="$editando ? 'save' : 'plus'" class="size-4" />
                    <span wire:loading.remove wire:target="guardarUsuario">{{ $editando ? 'Guardar cambios' : 'Crear usuario' }}</span>
                    <span wire:loading wire:target="guardarUsuario">Guardando…</span>
                </button>
            </div>
        </footer>
    </form>
</dialog>
