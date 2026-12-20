<?php

namespace Tests\Feature;

use App\Livewire\Movimientos\Prestamos\Index;
use App\Models\Departamento;
use App\Models\Equipo;
use App\Models\Herramienta;
use App\Models\Insumo;
use App\Models\Prestamo;
use App\Models\User;
use App\Services\Movimientos\RegistrarMovimiento;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ConcurrenciaInventarioTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('INVENTARIO_PRUEBAS_CONCURRENCIA') !== '1') {
            $this->markTestSkipped('Requiere una base MySQL de pruebas independiente.');
        }

        $this->assertSame('127.0.0.1', DB::connection()->getConfig('host'));
        $this->assertSame('prueba_concurrencia', DB::scalar('SELECT DATABASE()'));
        $this->assertNotSame(3306, (int) DB::scalar('SELECT @@port'));
        DB::build(['name' => 'competidor'] + DB::connection()->getConfig());
        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    }

    public function test_dos_salidas_por_la_ultima_unidad_solo_generan_un_descuento(): void
    {
        $insumo = Insumo::factory()->create(['cantidad_actual' => 1]);
        $cabecera = ['tipo' => 'salida', 'registrado_por' => $insumo->creado_por, 'departamento_destino_id' => Departamento::factory()->create()->id,
            'persona_recibe' => 'Responsable', 'motivo' => 'Prueba', 'observaciones' => null];
        $detalles = [['tipo_item' => 'insumo', 'item_id' => $insumo->id, 'cantidad' => 1]];
        $servicio = app(RegistrarMovimiento::class);

        DB::beginTransaction();
        try {
            $this->assertSame('1.00', $insumo->refresh()->cantidad_actual);
            DB::usingConnection('competidor', fn () => $servicio->registrar($cabecera, $detalles));
            $this->assertSame('1.00', $insumo->refresh()->cantidad_actual);
            $servicio->registrar($cabecera, $detalles);
            $this->fail('Se descontó dos veces la última unidad.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('detalles.0.cantidad', $error->errors());
        } finally {
            DB::rollBack();
        }

        $this->assertSame('0.00', $insumo->refresh()->cantidad_actual);
        $this->assertSame(1, DB::table('movimiento_inventario_detalles')->where('tipo_item', 'insumo')->where('item_id', $insumo->id)->count());
    }

    public function test_una_reserva_confirmada_despues_de_la_primera_lectura_impide_otro_prestamo(): void
    {
        $usuario = User::factory()->conRol()->create();
        $destino = Departamento::firstWhere('nombre', 'Informática') ?? Departamento::factory()->create(['nombre' => 'Informática']);
        $equipo = Equipo::factory()->for($destino)->create();
        $formulario = Livewire::actingAs($usuario)->test(Index::class)->call('nuevoPrestamo')
            ->set('departamentoDestinoId', (string) $destino->id)
            ->set('personaRecibe', 'Responsable')
            ->set('fechaPrevistaDevolucion', now()->addDay()->format('Y-m-d\TH:i'))
            ->set('activosSeleccionados.0.tipo', 'equipo')
            ->set('activosSeleccionados.0.item_id', (string) $equipo->id);

        DB::beginTransaction();
        try {
            $this->assertSame(0, $equipo->prestamos()->count());
            $this->reservar($usuario, $destino, ['equipo_id' => $equipo->id]);
            $this->assertSame(0, $equipo->prestamos()->count());
            $formulario->call('guardarPrestamo')->assertHasErrors('activosSeleccionados.0.cantidad')
                ->assertSee('El equipo ya está prestado.');
        } finally {
            DB::rollBack();
        }
        $this->assertSame(1, $equipo->prestamos()->count());
    }

    public function test_una_salida_respeta_la_reserva_que_no_aparece_en_la_lectura_inicial(): void
    {
        $usuario = User::factory()->create();
        $destino = Departamento::factory()->create();
        $herramienta = Herramienta::factory()->create(['cantidad_actual' => '1.25']);
        $cabecera = ['tipo' => 'salida', 'registrado_por' => $usuario->id, 'departamento_destino_id' => $destino->id,
            'persona_recibe' => 'Responsable', 'motivo' => 'Prueba', 'observaciones' => null];
        $detalle = ['tipo_item' => 'herramienta', 'item_id' => $herramienta->id];

        DB::beginTransaction();
        try {
            $this->assertSame('1.25', $herramienta->refresh()->cantidad_actual);
            $this->reservar($usuario, $destino, ['herramienta_id' => $herramienta->id]);
            try {
                app(RegistrarMovimiento::class)->registrar($cabecera, [$detalle + ['cantidad' => '0.26']]);
                $this->fail('Se descontaron unidades reservadas.');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey('detalles.0.cantidad', $error->errors());
            }

            app(RegistrarMovimiento::class)->registrar($cabecera, [$detalle + ['cantidad' => '0.25']]);
            $this->assertSame('1.00', $herramienta->refresh()->cantidad_actual);
            try {
                DB::connection('competidor')->select('SELECT id FROM herramientas WHERE id = ? FOR UPDATE NOWAIT', [$herramienta->id]);
                $this->fail('Otra sesión obtuvo el bloqueo antes de confirmar la salida.');
            } catch (QueryException $error) {
                $this->assertSame(3572, $error->errorInfo[1]);
            }
        } finally {
            DB::rollBack();
        }
        $this->assertSame('1.25', $herramienta->refresh()->cantidad_actual);
    }

    /** @param array{herramienta_id?: int, equipo_id?: int} $activo */
    private function reservar(User $usuario, Departamento $destino, array $activo): void
    {
        DB::usingConnection('competidor', function () use ($usuario, $destino, $activo): void {
            DB::transaction(function () use ($usuario, $destino, $activo): void {
                $prestamo = Prestamo::create([
                    'departamento_destino_id' => $destino->id, 'persona_recibe' => 'Otro usuario',
                    'fecha_prestamo' => now(), 'fecha_prevista_devolucion' => now()->addDay(),
                    'estado' => 'pendiente_firma', 'registrado_por' => $usuario->id,
                ]);
                $prestamo->detalles()->create($activo + ['cantidad_prestada' => 1, 'cantidad_devuelta' => 0, 'estado' => 'prestado']);
            });
        });
    }
}
