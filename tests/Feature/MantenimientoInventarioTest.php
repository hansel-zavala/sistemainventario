<?php

namespace Tests\Feature;

use App\Services\AccesosMySql;
use App\Services\CifradoRespaldo;
use App\Services\MantenimientoInventario;
use App\Services\RespaldoInventario;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class MantenimientoInventarioTest extends TestCase
{
    private string $ruta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ruta = sys_get_temp_dir().'/inventario-'.bin2hex(random_bytes(12));
        mkdir($this->ruta, 0700);
        config(['database.inventario_claves' => $this->ruta, 'database.respaldo_externo' => null, 'database.respaldo_alerta' => null]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->ruta);
        parent::tearDown();
    }

    public function test_recupera_un_bloque_completo_y_no_reemplaza_la_clave(): void
    {
        $this->artisan('inventario:clave-respaldo')->assertSuccessful();
        $cifrado = app(CifradoRespaldo::class);
        $sql = $this->ruta.'/datos.sql';
        $datos = str_repeat('privado!', 131072);
        file_put_contents($sql, $datos);
        $huella = hash('sha256', 'esquema');
        $cifrado->cifrar($sql, $sql.'.enc', $huella);
        $this->assertStringNotContainsString('privado!', file_get_contents($sql.'.enc'));
        $salida = fopen('php://memory', 'w+b');
        $this->assertSame($huella, $cifrado->verificar($sql.'.enc', $salida));
        rewind($salida);
        $this->assertSame($datos, stream_get_contents($salida));
        fclose($salida);
        $this->expectException(RuntimeException::class);
        $cifrado->inicializar();
    }

    /** @return list<array{string}> */
    public static function alteraciones(): array
    {
        return [['corte'], ['anexo'], ['huella'], ['clave']];
    }

    #[DataProvider('alteraciones')]
    public function test_rechaza_copias_no_autenticas(string $modo): void
    {
        $cifrado = app(CifradoRespaldo::class);
        $cifrado->inicializar();
        $sql = $this->ruta.'/datos.sql';
        file_put_contents($sql, 'SELECT 1');
        $cifrado->cifrar($sql, $sql.'.enc', hash('sha256', 'datos'));
        $datos = file_get_contents($sql.'.enc');
        match ($modo) {
            'corte' => file_put_contents($sql.'.enc', substr($datos, 0, -1)),
            'anexo' => file_put_contents($sql.'.enc', 'x', FILE_APPEND),
            'huella' => file_put_contents($sql.'.enc', substr_replace($datos, '!', 32, 1)),
            'clave' => file_put_contents($this->ruta.'/inventario_cifrado.key', random_bytes(32)),
        };
        $this->expectException(RuntimeException::class);
        $cifrado->verificar($sql.'.enc');
    }

    public function test_conserva_periodos_distintos_y_verifica_el_destino_externo(): void
    {
        config(['database.respaldo_externo' => $this->ruta, 'database.connections.mysql.database' => 'prueba']);
        $local = $this->ruta.'/local';
        mkdir($local);
        $nombre = fn (string $dia): string => "inventario-$dia-020500-".str_repeat('a', 24).'.sql.enc';
        foreach (['20260501', '20260601', '20260701', '20260801', '20260810', '20260817', '20260823', '20260824', '20260825', '20260826', '20260827', '20260828', '20260829', '20260830'] as $dia) {
            file_put_contents($local.'/'.$nombre($dia), $dia);
        }
        file_put_contents($local.'/manual.sql', 'manual');
        $nuevo = $local.'/'.$nombre('20260830');
        $remoto = realpath($this->ruta).'/'.AccesosMySql::prefijoTemporal('prueba').'/'.basename($nuevo);
        $respaldo = $this->mock(RespaldoInventario::class);
        $respaldo->shouldReceive('generar')->once()->with(true)->andReturn($nuevo);
        $respaldo->shouldReceive('recuperar')->once()->with($remoto, false)->andReturn($remoto);
        $servicio = app(MantenimientoInventario::class);
        $this->assertSame($nuevo, $servicio->diario());
        $this->assertFileEquals($nuevo, $remoto);
        $this->assertSame($remoto, $servicio->verificar(externo: true));
        $this->assertFileExists($local.'/manual.sql');
        $this->assertFileDoesNotExist($local.'/'.$nombre('20260501'));
        $this->assertFileDoesNotExist($local.'/'.$nombre('20260817'));
        foreach (['20260601', '20260701', '20260801', '20260810', '20260823', '20260824', '20260830'] as $dia) {
            $this->assertFileExists($local.'/'.$nombre($dia));
        }
    }

    public function test_informa_un_destino_inaccesible_y_conserva_la_copia_local(): void
    {
        config(['database.respaldo_externo' => $this->ruta.'/ausente', 'database.respaldo_alerta' => 'prueba@example.org']);
        $archivo = $this->ruta.'/copia.enc';
        file_put_contents($archivo, 'prueba');
        $this->mock(RespaldoInventario::class)->shouldReceive('generar')->once()->andReturn($archivo);
        Log::shouldReceive('critical')->once();
        Mail::shouldReceive('raw')->once();
        $this->artisan('inventario:mantenimiento diario')->assertFailed();
        $this->assertFileExists($archivo);
    }

    public function test_rechaza_rutas_fuera_del_directorio_de_copias(): void
    {
        $respaldo = $this->mock(RespaldoInventario::class);
        $respaldo->shouldNotReceive('recuperar');
        config(['database.respaldo_externo' => $this->ruta, 'database.connections.mysql.database' => 'prueba']);
        mkdir($this->ruta.'/'.AccesosMySql::prefijoTemporal('prueba'));
        $this->expectException(RuntimeException::class);
        app(MantenimientoInventario::class)->verificar('../inventario_cifrado.key', externo: true);
    }

    public function test_no_genera_claves_dentro_del_repositorio(): void
    {
        config(['database.inventario_claves' => base_path()]);
        $this->expectException(RuntimeException::class);
        app(CifradoRespaldo::class)->inicializar();
    }

    public function test_registra_solo_la_huella_de_consultas_lentas(): void
    {
        config(['database.consulta_lenta_ms' => 100]);
        Log::shouldReceive('warning')->once()->with('Consulta lenta de inventario', [
            'ms' => 100, 'huella' => hash('sha256', 'SELECT ?'),
        ]);
        foreach ([99, 100] as $tiempo) {
            event(new QueryExecuted('SELECT ?', ['privado'], $tiempo, DB::connection()));
        }
    }
}
