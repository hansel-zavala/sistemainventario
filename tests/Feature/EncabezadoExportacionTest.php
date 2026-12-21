<?php

namespace Tests\Feature;

use App\Livewire\Administracion\Configuracion\EncabezadoExportacion as Editor;
use App\Models\DiagnosticoTaller;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\User;
use App\Services\Compartido\EncabezadoExportacion;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class EncabezadoExportacionTest extends TestCase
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

    public function test_role_permission_authorizes_the_editor_without_granting_other_configuration_access(): void
    {
        $url = route('administracion.configuracion.encabezado-exportacion');
        $usuario = User::factory()->conRol()->create(['activo' => true]);
        $this->login($usuario);
        $this->get($url)->assertForbidden();
        Livewire::test(Editor::class)->assertForbidden();

        Role::findByName(User::ROL_TECNICO)->givePermissionTo(EncabezadoExportacion::PERMISO);
        $this->actingAs($usuario->fresh());
        $this->get($url)->assertOk()->assertSeeLivewire(Editor::class)
            ->assertSee('próximas exportaciones de Inventario')
            ->assertSee('Movimientos (Entradas, Salidas, Préstamos y Devoluciones)')
            ->assertSee('Catálogos (Categorías, Tipos de equipo, Marcas, Departamentos y Unidades de medida)')
            ->assertSee('e Historial de movimientos.')
            ->assertSee('y a las hojas individuales que se generen.')
            ->assertSee('las exportaciones de Usuarios y Auditoría del sistema.')
            ->assertDontSee('Preferencias de reportes');
        $this->get(route('administracion.configuracion'))->assertForbidden();
    }

    public function test_saving_text_and_logo_updates_inventory_exports_and_rejects_invalid_images(): void
    {
        $usuario = User::factory()->conRol(User::ROL_SUPERADMINISTRADOR)->create(['activo' => true]);
        $this->login($usuario);
        $logo = UploadedFile::fake()->image('escudo.png', 80, 100);
        $bytes = $logo->get();

        $editor = Livewire::actingAs($usuario)->test(Editor::class)
            ->assertSet('texto', implode("\n", EncabezadoExportacion::LINEAS_INICIALES))
            ->set('texto', "Unidad de Inventario\nMunicipalidad de La Ceiba\nExtensión 283\n=1+1")
            ->set('logo', $logo)->call('guardar')->assertHasNoErrors()->assertSet('logo', null);
        $editor->set('logo', UploadedFile::fake()->createWithContent('escudo.png', 'No es una imagen'))
            ->call('guardar')->assertHasErrors(['logo']);
        $editor->set('logo', null)->set('texto', '')->call('guardar')->assertHasErrors('lineas');

        $parametros = ['columns' => ['numero_inventario']];
        $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Unidad de Inventario', 'Extensión 283', 'Equipos tecnológicos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $csv = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("Extensión 283\"\n'=1+1\nInventario\n", str_replace("\r\n", "\n", $csv));

        $xlsx = $this->get(route('inventario.equipos.exportar', [...$parametros, 'format' => 'xlsx']))->assertOk()->streamedContent();
        $archivo = tempnam(sys_get_temp_dir(), 'encabezado-test-');
        file_put_contents($archivo, $xlsx);
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($archivo));
            $this->assertSame($bytes, $zip->getFromName('xl/media/encabezado.png'));
            $hoja = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame('rId_encabezado', (string) $hoja->drawing->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')->id);
            $this->assertStringContainsString('Unidad de Inventario', $hoja->asXML());
        } finally {
            if ($zip->filename !== '') {
                $zip->close();
            }
            unlink($archivo);
        }

        $editor->set('texto', 'Departamento actualizado')->call('guardar')->assertHasNoErrors();
        $this->get(route('inventario.insumos.exportar', ['columns' => ['nombre'], 'format' => 'print']))
            ->assertOk()->assertSee('Departamento actualizado')->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('movimientos.prestamos.exportar', ['columns' => ['destino'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Préstamos de activos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('catalogos.categorias.exportar', ['columns' => ['nombre'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Categorías'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('historial.movimientos.exportar', ['columns' => ['detalle'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Historial de movimientos'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('administracion.usuarios.exportar', ['columns' => ['name'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Usuarios'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        $this->get(route('administracion.auditorias.exportar', ['columns' => ['fecha'], 'format' => 'print']))
            ->assertOk()->assertSeeInOrder(['Departamento actualizado', 'Auditoría del sistema'])
            ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);

        $ingreso = IngresoTaller::factory()->emitido()->create();
        $diagnostico = DiagnosticoTaller::factory()->create();
        $pase = PaseSalida::factory()->create();
        foreach ([
            'taller.ingresos.imprimir' => $ingreso->id,
            'taller.servicio.imprimir' => $diagnostico->servicio_id,
            'taller.diagnostico.imprimir' => $diagnostico->servicio_id,
            'taller.salidas.imprimir' => $pase->id,
        ] as $ruta => $id) {
            $this->get(route($ruta, $id))->assertOk()->assertSee('Departamento actualizado')
                ->assertSee('data:image/png;base64,'.base64_encode($bytes), false);
        }
    }

    private function login(User $usuario): void
    {
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
    }
}
