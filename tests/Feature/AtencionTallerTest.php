<?php

namespace Tests\Feature;

use App\Livewire\Taller\Ingresos\Formulario;
use App\Models\Auditoria;
use App\Models\Equipo;
use App\Models\IngresoTaller;
use App\Models\PaseSalida;
use App\Models\ServicioTaller;
use App\Models\User;
use App\Services\RegistrarIngresoTaller;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AtencionTallerTest extends TestCase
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

    public function test_workshop_routes_require_workshop_access(): void
    {
        $ingreso = IngresoTaller::factory()->emitido()->create();
        $rutas = [
            route('taller.atencion.index'),
            route('taller.atencion.nueva'),
            route('taller.atencion.ver', $ingreso),
        ];

        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertRedirect(route('login'));
        }
        $this->iniciarSesion(User::factory()->create(['activo' => true]));
        foreach ($rutas as $ruta) {
            $this->get($ruta)->assertForbidden();
        }
    }

    public function test_an_intake_resumes_in_the_workflow_from_draft_to_signature(): void
    {
        $this->iniciarSesionTecnico();
        Storage::fake(RegistrarIngresoTaller::DISCO_FIRMAS);
        $equipo = Equipo::factory()->create();

        $this->get(route('taller.atencion.index'))->assertOk()->assertSee('Atención de Taller')
            ->assertSee(route('taller.atencion.nueva'));
        $this->get(route('taller.atencion.nueva'))->assertOk()
            ->assertSeeInOrder(['aria-label="Etapas de la atención"', 'aria-current="step"', 'Ingreso', 'Servicio', 'Diagnóstico', 'Pase de salida'], false)
            ->assertSee('Guardar borrador');

        $formulario = Livewire::test(Formulario::class, ['enAtencion' => true])
            ->set('datos.entregado_por', 'Ana Flores')->call('guardarBorrador')->assertHasNoErrors();
        $ingreso = IngresoTaller::query()->sole();
        $urlIngreso = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'ingreso']);
        $urlServicio = route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'servicio']);
        $formulario->assertRedirect($urlIngreso);
        $this->get(route('taller.atencion.index'))->assertOk()->assertSee(route('taller.atencion.ver', $ingreso));
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('Editar borrador')->assertSee('Ana Flores');
        $this->get($urlServicio)->assertForbidden();

        Livewire::test(Formulario::class, ['ingreso' => $ingreso, 'enAtencion' => true])
            ->call('seleccionarEquipo', $equipo->id)
            ->set('datos.condicion_equipo', 'Usado')->set('datos.estado_fisico', 'Bueno')
            ->set('datos.motivo', 'Revisión técnica')->set('datos.autoriza_respaldo', '0')
            ->call('emitir')->assertHasNoErrors()->assertRedirect($urlIngreso);
        $this->get($urlIngreso)->assertOk()->assertSee('Adjunta la hoja de ingreso firmada para continuar a Servicio.')
            ->assertSee('Adjuntar hoja firmada')->assertDontSee('Continuar a Servicio')
            ->assertDontSee(route('taller.servicio.index', ['ingreso' => $ingreso->id]));
        $this->get($urlServicio)->assertForbidden();

        $pdf = UploadedFile::fake()->createWithContent('hoja.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        Livewire::test(Formulario::class, ['ingreso' => $ingreso->refresh(), 'enAtencion' => true])
            ->set('archivo', $pdf)->set('confirmarFirma', true)
            ->call('adjuntarFirma')->assertHasNoErrors()->assertRedirect($urlIngreso);
        $this->get($urlIngreso)->assertOk()->assertSee('Continuar a Servicio')->assertSee('Descargar hoja firmada');
        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()->assertSee('La hoja de servicio está pendiente de registrar.');
        $this->get($urlServicio)->assertOk();
        $this->get(route('taller.atencion.ver', ['ingreso' => $ingreso, 'etapa' => 'diagnostico']))->assertNotFound();
        $this->assertDatabaseCount('ingresos_taller', 1);
        $this->assertDatabaseEmpty('servicios_taller');
        $this->assertSame(['creacion', 'actualizacion'], Auditoria::query()->where('modelo', IngresoTaller::class)->orderBy('id')->pluck('accion')->all());
    }

    public function test_a_previous_pass_is_recognized_without_inventing_a_diagnosis(): void
    {
        $this->iniciarSesionTecnico();
        $ingreso = IngresoTaller::factory()->emitido()->create(['firmado_en' => now()]);
        $servicio = ServicioTaller::factory()->create(['ingreso_id' => $ingreso->id]);
        $pase = PaseSalida::factory()->create(['servicio_id' => $servicio->id]);

        $this->get(route('taller.atencion.ver', $ingreso))->assertOk()
            ->assertSee('Sin diagnóstico registrado')
            ->assertSee(route('taller.servicio.imprimir', $servicio))
            ->assertSee(route('taller.salidas.imprimir', $pase));
    }

    private function iniciarSesionTecnico(): void
    {
        $usuario = User::factory()->create(['activo' => true]);
        $usuario->assignRole(Role::findOrCreate('Técnico'));
        $this->iniciarSesion($usuario);
    }

    private function iniciarSesion(User $usuario): void
    {
        $this->actingAs($usuario)->withSession(['auth_window' => [
            'user_id' => $usuario->id,
            'expires_at' => now()->addHour()->timestamp,
            'password' => hash('sha256', $usuario->getAuthPassword()),
        ]]);
    }
}
