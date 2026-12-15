<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Reportes\Generar;
use App\Livewire\Reportes\Index;
use App\Models\Auditoria;
use App\Models\Equipo;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportesAdministrativosTest extends TestCase
{
    use LazilyRefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return ['--realpath' => true, '--path' => array_values(array_filter(
            glob(database_path('migrations/*.php')),
            fn (string $path): bool => ! str_contains($path, '082647_upgrade_prestamos'),
        ))];
    }

    private function iniciarSesion(string $rol = User::ROL_ADMINISTRADOR): User
    {
        $usuario = User::factory()->conRol($rol)->create();
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);

        return $usuario;
    }

    public function test_el_catalogo_y_las_descargas_exigen_permisos_administrativos_y_de_origen(): void
    {
        $this->iniciarSesion(User::ROL_TECNICO);
        Livewire::test(Index::class)->assertDontSee('Reportes administrativos');
        $this->get(route('reportes.generar', 'administrativos.usuarios'))->assertNotFound();
        $this->get(route('reportes.exportar', ['administrativos.accesos', 'excel']))->assertNotFound();

        $admin = $this->iniciarSesion();
        Livewire::test(Index::class)->set('categoria', 'administrativos')->assertSee('Actividad por usuario')
            ->assertSee('Auditoría del sistema')->assertSee('Accesos al sistema')->assertSee('Usuarios registrados');
        $rol = Role::findByName(User::ROL_ADMINISTRADOR);
        $rol->revokePermissionTo('auditoria.exportar');
        $rol->revokePermissionTo('usuarios.exportar');
        $this->actingAs($admin->fresh());
        foreach (['auditoria', 'actividad', 'accesos', 'usuarios'] as $tipo) {
            $this->get(route('reportes.exportar', ['administrativos.'.$tipo, 'pdf']))->assertForbidden();
        }
        $rol->revokePermissionTo('reportes.auditoria');
        $this->actingAs($admin->fresh());
        foreach (['auditoria', 'actividad', 'accesos'] as $tipo) {
            $this->get(route('reportes.generar', 'administrativos.'.$tipo))->assertNotFound();
        }
        $this->get(route('reportes.generar', 'administrativos.usuarios'))->assertOk();
    }

    public function test_auditoria_filtra_y_solo_muestra_cambios_permitidos_con_detalle(): void
    {
        $admin = $this->iniciarSesion();
        $datos = ['modelo' => Equipo::class, 'registro_id' => 82, 'accion' => 'actualizacion', 'usuario_id' => $admin->id];
        Auditoria::create([...$datos, 'valores_anteriores' => ['modelo' => 'Equipo antiguo', 'password' => 'SECRETO'],
            'valores_nuevos' => ['modelo' => 'Equipo nuevo', 'token' => 'SECRETO', 'nombre' => ['interno' => 'SECRETO'], 'campo_desconocido' => 'SECRETO'],
            'ip_address' => '192.0.2.123']);
        Auditoria::create([...$datos, 'accion' => 'creacion', 'valores_nuevos' => ['modelo' => 'Fuera del filtro']]);
        $filtros = ['modulo' => Equipo::class, 'accion' => 'actualizacion', 'usuario' => (string) $admin->id];
        Livewire::test(Generar::class, ['tipo' => 'administrativos.auditoria'])->set('filtros', $filtros)->call('consultar')
            ->assertHasNoErrors()->assertSee('Equipo antiguo')->assertSee('Equipo nuevo')->assertDontSee('Fuera del filtro')
            ->assertDontSee('SECRETO')->assertDontSee('192.0.2.123');
        $url = route('reportes.exportar', ['administrativos.auditoria', 'pdf', 'filtros' => $filtros]);
        $this->get($url)->assertOk()->assertSee('Equipo nuevo')->assertDontSee('SECRETO')->assertDontSee('192.0.2.123');
        $excel = $this->excel('auditoria', $filtros);
        $this->assertStringContainsString('Equipo antiguo', $excel);
        $this->assertStringNotContainsString('SECRETO', $excel);
        Role::findByName(User::ROL_ADMINISTRADOR)->revokePermissionTo('auditoria.detalle');
        $this->actingAs($admin->fresh())->get($url)->assertOk()->assertSee('#82')->assertDontSee('Equipo nuevo')->assertDontSee('Valores anteriores');
        $this->assertStringNotContainsString('Equipo antiguo', $this->excel('auditoria', $filtros));
    }

    public function test_actividad_agrupa_el_periodo_completo_antes_de_paginar(): void
    {
        $admin = $this->iniciarSesion();
        $otro = User::factory()->create();
        $datos = ['modelo' => Equipo::class, 'registro_id' => 1, 'accion' => 'creacion', 'usuario_id' => $admin->id];
        $dia = today()->subDay();
        foreach (range(1, 16) as $id) {
            Auditoria::create([...$datos, 'registro_id' => $id])->forceFill(['created_at' => $dia->copy()->endOfDay()])->save();
        }
        Auditoria::create([...$datos, 'usuario_id' => $otro->id, 'modelo' => User::class, 'accion' => 'activacion'])->forceFill(['created_at' => $dia])->save();
        Auditoria::create($datos);
        $componente = Livewire::test(Generar::class, ['tipo' => 'administrativos.actividad']);
        foreach (['usuario' => 16, 'modulo' => 16, 'accion' => 16, 'dia' => 17] as $agrupar => $cantidad) {
            $componente->set('desde', $dia->toDateString())->set('hasta', $dia->toDateString())->set('filtros.agrupar', $agrupar)
                ->call('consultar')->assertHasNoErrors()->assertViewHas('totales', ['Responsables' => 2, 'Módulos' => 2, 'Tipos de operación' => 2])
                ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 17 && $pagina->count() === 15 && $pagina->max('operaciones') === $cantidad)
                ->call('modificar');
        }
        $this->get(route('reportes.exportar', ['administrativos.actividad', 'excel', 'filtros' => ['agrupar' => 'invalido']]))->assertUnprocessable();
    }

    public function test_accesos_distingue_la_cuenta_del_responsable_y_conserva_los_eventos_anonimos(): void
    {
        $admin = $this->iniciarSesion();
        $datos = ['modelo' => 'autenticacion', 'registro_id' => $admin->id, 'accion' => 'inicio_sesion_fallido'];
        Auditoria::create([...$datos, 'valores_nuevos' => ['codigo' => 'DATO PRIVADO']]);
        Auditoria::create([...$datos, 'registro_id' => null]);
        Auditoria::create([...$datos, 'accion' => 'inicio_sesion_exitoso', 'usuario_id' => $admin->id]);
        Auditoria::create([...$datos, 'modelo' => User::class, 'accion' => 'actualizacion']);
        Livewire::test(Generar::class, ['tipo' => 'administrativos.accesos'])->call('consultar')
            ->assertSee('Inicio de sesión exitoso')->assertSee('Inicio de sesión fallido')->assertSee('Evento anónimo')
            ->assertDontSee('DATO PRIVADO')->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 3)
            ->call('modificar')->set('filtros', ['cuenta' => (string) $admin->id, 'accion' => 'inicio_sesion_fallido'])
            ->call('consultar')->assertSee('Sistema / No autenticado')->assertDontSee('Evento anónimo')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 1 && $pagina[0]['registro'] === $admin->name);
        $this->get(route('reportes.exportar', ['administrativos.accesos', 'pdf', 'filtros' => ['modulo' => User::class]]))->assertUnprocessable();
    }

    public function test_usuarios_respeta_la_visibilidad_y_no_expone_credenciales(): void
    {
        $this->iniciarSesion();
        $super = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create();
        $tecnico = User::factory()->conRol()->create();
        $tecnico->forceFill(['activo' => false, 'remember_token' => 'NO_EXPORTAR'])->save();
        $filtros = ['estado' => 'inactivo', 'rol' => User::ROL_TECNICO];
        Livewire::test(Generar::class, ['tipo' => 'administrativos.usuarios'])->set('filtros', $filtros)->call('consultar')->assertHasNoErrors()
            ->assertSee($tecnico->email)->assertSee('Inactivo')->assertDontSee('NO_EXPORTAR')
            ->assertViewHas('resultados', fn ($pagina): bool => $pagina->total() === 1 && $pagina[0]['fecha'] === $tecnico->created_at->format('d/m/Y H:i:s'));
        $excel = $this->excel('usuarios', []);
        $this->assertStringContainsString($tecnico->email, $excel);
        foreach ([$super->email, 'NO_EXPORTAR', $tecnico->getAuthPassword()] as $privado) {
            $this->assertStringNotContainsString($privado, $excel);
        }
        $this->get(route('reportes.exportar', ['administrativos.usuarios', 'pdf', 'filtros' => ['rol' => User::ROL_SUPERADMINISTRADOR]]))->assertUnprocessable();
    }

    /** @param array<string,string> $filtros */
    private function excel(string $tipo, array $filtros): string
    {
        $respuesta = $this->get(route('reportes.exportar', ['administrativos.'.$tipo, 'excel', 'filtros' => $filtros]))->assertDownload();
        $archivo = tempnam(sys_get_temp_dir(), 'administrativos-');
        file_put_contents($archivo, $respuesta->streamedContent());
        $lector = new Reader;
        $filas = [];
        try {
            $lector->open($archivo);
            foreach ($lector->getSheetIterator() as $hoja) {
                foreach ($hoja->getRowIterator() as $fila) {
                    $filas[] = $fila->toArray();
                }
            }
        } finally {
            $lector->close();
            unlink($archivo);
        }

        return json_encode($filas, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
