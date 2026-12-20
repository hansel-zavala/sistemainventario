<?php

namespace Tests\Feature;

use App\Models\Insumo;
use App\Models\MovimientoInventarioDetalle;
use App\Models\User;
use App\Services\Administracion\Respaldos\AccesosMySql;
use App\Services\Administracion\Respaldos\DiagnosticoInventario;
use App\Services\Administracion\Respaldos\RespaldoInventario;
use App\Services\Inventario\RegistrarAperturaInventario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class InventarioBaseDatosTest extends TestCase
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

    public function test_detecta_saldos_invalidos_y_referencias_sin_modificar_datos(): void
    {
        $this->actingAs(User::factory()->create());
        $insumo = Insumo::factory()->create(['cantidad_actual' => -1]);
        RegistrarAperturaInventario::registrar('insumo', $insumo->id, 0);
        RegistrarAperturaInventario::registrar('insumo', $insumo->id + 1, 2);
        MovimientoInventarioDetalle::where('item_id', $insumo->id + 1)->update(['existencia_posterior' => 3]);

        $resultado = app(DiagnosticoInventario::class)->revisarDatos();

        $this->assertSame(1, $resultado['insumos']['total']);
        $this->assertSame(1, $resultado['referencias']['total']);
        $this->assertSame(1, $resultado['movimientos']['total']);
        $this->assertDatabaseHas('insumos', ['id' => $insumo->id, 'cantidad_actual' => -1]);
        $this->assertDatabaseCount('movimiento_inventario_detalles', 2);
    }

    public function test_informa_la_ruta_del_respaldo_verificado(): void
    {
        $this->mock(RespaldoInventario::class)->shouldReceive('generar')->once()->andReturn('privado/inventario.sql');

        $this->artisan('inventario:respaldar')
            ->expectsOutputToContain('privado/inventario.sql')
            ->assertSuccessful();
    }

    public function test_limita_las_escrituras_y_separa_la_restauracion_del_origen(): void
    {
        $permisos = app(AccesosMySql::class)->permisos('inventario_local', [
            'auditorias', 'migrations', 'roles', 'insumos', 'sessions',
        ]);

        $this->assertSame([
            'SELECT, INSERT ON `inventario_local`.`auditorias`',
            'SELECT ON `inventario_local`.`roles`',
            'SELECT, INSERT, UPDATE ON `inventario_local`.`insumos`',
            'SELECT, INSERT, UPDATE, DELETE ON `inventario_local`.`sessions`',
        ], $permisos['app']);
        $this->assertSame(['SELECT ON `inventario\_local`.*'], $permisos['lectura']);
        $this->assertSame('SELECT, SHOW VIEW ON `inventario\_local`.*', $permisos['backup'][0]);
        $this->assertMatchesRegularExpression('/ ON `invrestore[a-f0-9]{16}%`\.\*$/', $permisos['backup'][1]);
        $this->assertStringContainsString('ALTER, DROP', $permisos['migraciones'][0]);
    }

    public function test_impide_crear_cuentas_con_una_conexion_no_administrativa(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ejecute la preparación inicial con el administrador de MySQL local.');
        $this->artisan('inventario:preparar-accesos', ['directorio' => base_path()])->run();
    }

    /** @return array<string, array{string, string}> */
    public static function comandos(): array
    {
        return [
            'diagnóstico' => ['inventario:diagnosticar', 'El diagnóstico de esquema requiere MySQL.'],
            'respaldo' => ['inventario:respaldar', 'La verificación requiere una conexión MySQL local por TCP.'],
        ];
    }

    #[DataProvider('comandos')]
    public function test_rechaza_sqlite_antes_de_crear_archivos(string $comando, string $mensaje): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($mensaje);
        $this->artisan($comando)->run();
    }
}
