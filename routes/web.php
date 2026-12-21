<?php

use App\Http\Controllers\AuditoriasExportController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordRecoveryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DevolucionesExportController;
use App\Http\Controllers\DiagnosticosTallerExportController;
use App\Http\Controllers\DiagnosticoTallerDocumentoController;
use App\Http\Controllers\EntradasExportController;
use App\Http\Controllers\EquiposExportController;
use App\Http\Controllers\HistorialMovimientosExportController;
use App\Http\Controllers\IngresosTallerExportController;
use App\Http\Controllers\IngresoTallerDocumentoController;
use App\Http\Controllers\InventoryExportController;
use App\Http\Controllers\PaseSalidaDocumentoController;
use App\Http\Controllers\PasesSalidaExportController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PrestamoDocumentoController;
use App\Http\Controllers\PrestamosExportController;
use App\Http\Controllers\RecargasExportController;
use App\Http\Controllers\RecuperacionController;
use App\Http\Controllers\ReportesExportController;
use App\Http\Controllers\SalidasExportController;
use App\Http\Controllers\ServicioTallerDocumentoController;
use App\Http\Controllers\ServicioTallerExportController;
use App\Livewire\Administracion\Auditorias\Index as AuditoriasIndex;
use App\Livewire\Administracion\Configuracion\EncabezadoExportacion;
use App\Livewire\Administracion\Configuracion\Individuales;
use App\Livewire\Administracion\Configuracion\Respaldos;
use App\Livewire\Administracion\Configuracion\Roles;
use App\Livewire\Administracion\Configuracion\Taller as ConfiguracionTaller;
use App\Livewire\Administracion\Usuarios\Index as UsuariosIndex;
use App\Livewire\Catalogos\Categorias\Index as CategoriasIndex;
use App\Livewire\Catalogos\Departamentos\Index as DepartamentosIndex;
use App\Livewire\Catalogos\Marcas\Index as MarcasIndex;
use App\Livewire\Catalogos\TiposEquipo\Index as TiposEquipoIndex;
use App\Livewire\Catalogos\UnidadesMedida\Index as UnidadesMedidaIndex;
use App\Livewire\Historial\Movimientos\Index as HistorialMovimientosIndex;
use App\Livewire\Inventario\Equipos\Index as EquiposIndex;
use App\Livewire\Inventario\Herramientas\Index as HerramientasIndex;
use App\Livewire\Inventario\Insumos\Index as InsumosIndex;
use App\Livewire\Inventario\Tintas\Index as TintasIndex;
use App\Livewire\Inventario\Tintas\Recargas\Index as RecargasTintaIndex;
use App\Livewire\Movimientos\Devoluciones\Index as DevolucionesIndex;
use App\Livewire\Movimientos\Entradas\Index as EntradasIndex;
use App\Livewire\Movimientos\Prestamos\Index as PrestamosIndex;
use App\Livewire\Movimientos\Salidas\Index as SalidasIndex;
use App\Livewire\Reportes\Generar as GenerarReporte;
use App\Livewire\Reportes\Historial;
use App\Livewire\Reportes\Index as ReportesIndex;
use App\Livewire\Taller\Atencion\Detalle as AtencionTallerDetalle;
use App\Livewire\Taller\Diagnostico\Index as DiagnosticoTallerIndex;
use App\Livewire\Taller\Ingresos\Formulario as IngresoTallerFormulario;
use App\Livewire\Taller\Ingresos\Index as IngresosTallerIndex;
use App\Livewire\Taller\Salidas\Index as SalidasTallerIndex;
use App\Livewire\Taller\Servicio\Index as ServicioTallerIndex;
use App\Services\Administracion\Respaldos\GestionRespaldos;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {

    Route::get('/login', [LoginController::class, 'create'])
        ->name('login');

    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/olvide-mi-contrasena', [PasswordRecoveryController::class, 'create'])->name('password.request');
    Route::post('/olvide-mi-contrasena', [PasswordRecoveryController::class, 'send'])
        ->middleware('throttle:recovery-send')->name('password.email');
    Route::get('/recuperar-contrasena/codigo', [PasswordRecoveryController::class, 'code'])->name('password.code');
    Route::post('/recuperar-contrasena/codigo', [PasswordRecoveryController::class, 'verify'])
        ->middleware('throttle:recovery-verify')->name('password.verify');
    Route::get('/recuperar-contrasena/nueva', [PasswordRecoveryController::class, 'edit'])->name('password.reset');
    Route::post('/recuperar-contrasena/nueva', [PasswordRecoveryController::class, 'update'])
        ->middleware('throttle:recovery-verify')->name('password.update');
});

Route::middleware('auth')->group(function () {

    Route::get('/inventario/equipos/exportar', EquiposExportController::class)
        ->can('inventario.equipos.exportar')->name('inventario.equipos.exportar');

    Route::get('/inventario/herramientas/exportar', InventoryExportController::class)
        ->defaults('module', 'herramientas')->can('inventario.herramientas.exportar')->name('inventario.herramientas.exportar');

    Route::get('/inventario/insumos/exportar', InventoryExportController::class)
        ->defaults('module', 'insumos')->can('inventario.insumos.exportar')->name('inventario.insumos.exportar');

    Route::get('/inventario/tintas/exportar', InventoryExportController::class)
        ->defaults('module', 'tintas')->can('inventario.tintas.exportar')->name('inventario.tintas.exportar');

    Route::get('/catalogos/categorias/exportar', InventoryExportController::class)
        ->defaults('module', 'categorias')->can('catalogos.categorias.exportar')->name('catalogos.categorias.exportar');

    Route::get('/catalogos/tipos-equipo/exportar', InventoryExportController::class)
        ->defaults('module', 'tipos-equipo')->can('catalogos.tipos-equipo.exportar')->name('catalogos.tipos-equipo.exportar');

    Route::get('/catalogos/marcas/exportar', InventoryExportController::class)
        ->defaults('module', 'marcas')->can('catalogos.marcas.exportar')->name('catalogos.marcas.exportar');

    Route::get('/catalogos/departamentos/exportar', InventoryExportController::class)
        ->defaults('module', 'departamentos')->can('catalogos.departamentos.exportar')->name('catalogos.departamentos.exportar');

    Route::get('/catalogos/unidades-medida/exportar', InventoryExportController::class)
        ->defaults('module', 'unidades-medida')->can('catalogos.unidades-medida.exportar')->name('catalogos.unidades-medida.exportar');

    Route::get('/mi-perfil', [PerfilController::class, 'show'])->name('perfil.show');
    Route::get('/mi-perfil/apariencia', function () {
        return view('administracion.configuracion.index', ['personal' => true]);
    })->name('perfil.apariencia');
    Route::patch('/mi-perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::put('/mi-perfil/contrasena', [PerfilController::class, 'updatePassword'])
        ->middleware('throttle:profile-password')->name('perfil.password.update');

    Route::get('/', function () {
        return redirect()->route(auth()->user()->rutaInicio());
    });

    Route::prefix('reportes')->name('reportes.')->middleware('can:reportes.ver')->group(function (): void {
        Route::get('/', ReportesIndex::class)->name('index');
        Route::view('/preferencias', 'administracion.configuracion.preferencias-reportes', ['personal' => true])
            ->name('preferencias');
        Route::get('/historial', Historial::class)->can('reportes.historial')->name('historial');
        Route::get('/historial/{id}/original', [ReportesExportController::class, 'original'])->whereNumber('id')->can('reportes.descargar')->name('original');
        Route::get('/generar/{tipo}', GenerarReporte::class)->where('tipo', '[a-z0-9.-]+')->name('generar');
        Route::match(['get', 'post'], '/exportar/{tipo}/{formato}', ReportesExportController::class)
            ->where('tipo', '[a-z0-9.-]+')->whereIn('formato', ['pdf', 'excel'])->name('exportar');
    });

    Route::get('/dashboard', DashboardController::class)->can('dashboard.ver')->name('dashboard');

    Route::get('/administracion/configuracion/encabezado-de-exportacion', EncabezadoExportacion::class)
        ->can(App\Services\Compartido\EncabezadoExportacion::PERMISO)->name('administracion.configuracion.encabezado-exportacion');

    Route::get('/administracion/configuracion/taller', ConfiguracionTaller::class)
        ->can(App\Services\Taller\ConfiguracionTaller::PERMISO)->name('administracion.configuracion.taller');

    Route::middleware('role:Administrador|super_admin,web')->group(function () {

        Route::get('/administracion/usuarios/exportar', InventoryExportController::class)
            ->defaults('module', 'usuarios')->can('usuarios.exportar')->name('administracion.usuarios.exportar');

        Route::get(
            '/administracion/usuarios',
            UsuariosIndex::class
        )->can('usuarios.ver')->name('administracion.usuarios');

        Route::get(
            '/administracion/auditorias',
            AuditoriasIndex::class
        )->can('auditoria.ver')->name('administracion.auditorias');

        Route::get('/administracion/auditorias/exportar', AuditoriasExportController::class)
            ->can('auditoria.exportar')->name('administracion.auditorias.exportar');

        Route::get('/administracion/configuracion', function () {
            return view('administracion.configuracion.index');
        })->name('administracion.configuracion');

        Route::view('/administracion/configuracion/preferencias-reportes', 'administracion.configuracion.preferencias-reportes')
            ->can('reportes.ver')->name('administracion.configuracion.preferencias-reportes');

        Route::get('/administracion/configuracion/respaldos', Respaldos::class)
            ->middleware('role:super_admin,web')->name('administracion.configuracion.respaldos');
        Route::post('/administracion/configuracion/respaldos/analizar', [RecuperacionController::class, 'analizar'])
            ->middleware(['role:super_admin,web', 'throttle:4,5'])->name('administracion.configuracion.respaldos.analizar');
        Route::post('/administracion/configuracion/respaldos/restaurar', [RecuperacionController::class, 'restaurar'])
            ->middleware(['role:super_admin,web', 'throttle:5,10'])->name('administracion.configuracion.respaldos.restaurar');
        Route::get('/administracion/configuracion/respaldos/{id}/descargar', function (int $id, GestionRespaldos $gestion) {
            abort_unless(auth()->user()?->esSuperadministradorActivo(), 403);
            $nombre = $gestion->archivo($id);
            $gestion->auditar('descargar_respaldo', $id);

            return response()->download(storage_path('app/private/inventario/'.$nombre), $nombre, ['Cache-Control' => 'private, no-store']);
        })->whereNumber('id')->middleware('role:super_admin,web')->name('administracion.configuracion.respaldos.descargar');

        Route::get('/administracion/configuracion/roles-y-permisos', Roles::class)
            ->middleware('role:super_admin,web')->name('administracion.configuracion.roles');
        Route::get('/administracion/configuracion/permisos-individuales', Individuales::class)
            ->name('administracion.configuracion.individuales');
    });

    Route::get(
        '/catalogos/categorias',
        CategoriasIndex::class
    )->can('catalogos.categorias.ver')->name('catalogos.categorias');

    Route::get(
        '/catalogos/tipos-equipo',
        TiposEquipoIndex::class
    )->can('catalogos.tipos-equipo.ver')->name('catalogos.tipos-equipo');

    Route::get(
        '/catalogos/marcas',
        MarcasIndex::class
    )->can('catalogos.marcas.ver')->name('catalogos.marcas');

    Route::get(
        '/catalogos/departamentos',
        DepartamentosIndex::class
    )->can('catalogos.departamentos.ver')->name('catalogos.departamentos');

    Route::get(
        '/catalogos/unidades-medida',
        UnidadesMedidaIndex::class
    )->can('catalogos.unidades-medida.ver')->name('catalogos.unidades-medida');

    Route::get(
        '/inventario/equipos',
        EquiposIndex::class
    )->can('inventario.equipos.ver')->name('inventario.equipos');

    Route::get(
        '/inventario/herramientas',
        HerramientasIndex::class
    )->can('inventario.herramientas.ver')->name('inventario.herramientas');

    Route::get(
        '/inventario/insumos',
        InsumosIndex::class
    )->can('inventario.insumos.ver')->name('inventario.insumos');

    Route::get(
        '/inventario/tintas',
        TintasIndex::class
    )->can('inventario.tintas.ver')->name('inventario.tintas');

    Route::get(
        '/inventario/tintas/recargas',
        RecargasTintaIndex::class
    )->can('inventario.recargas.ver')->name('inventario.tintas.recargas');

    Route::get('/inventario/tintas/recargas/exportar', RecargasExportController::class)
        ->can('inventario.recargas.exportar')->name('inventario.tintas.recargas.exportar');

    Route::get(
        '/movimientos/entradas',
        EntradasIndex::class
    )->can('movimientos.entradas.ver')->name('movimientos.entradas');

    Route::get('/movimientos/entradas/exportar', EntradasExportController::class)
        ->can('movimientos.entradas.exportar')->name('movimientos.entradas.exportar');

    Route::get(
        '/movimientos/salidas',
        SalidasIndex::class
    )->can('movimientos.salidas.ver')->name('movimientos.salidas');

    Route::get('/movimientos/salidas/exportar', SalidasExportController::class)
        ->can('movimientos.salidas.exportar')->name('movimientos.salidas.exportar');

    Route::get(
        '/movimientos/prestamos',
        PrestamosIndex::class
    )->can('movimientos.prestamos.ver')->name('movimientos.prestamos');

    Route::get('/movimientos/prestamos/{prestamo}/imprimir', [PrestamoDocumentoController::class, 'imprimir'])
        ->can('movimientos.prestamos.registrar')->name('movimientos.prestamos.imprimir');

    Route::get('/movimientos/prestamos/{prestamo}/firmado', [PrestamoDocumentoController::class, 'descargar'])
        ->can('movimientos.prestamos.registrar')->name('movimientos.prestamos.firmado');

    Route::get('/movimientos/prestamos/exportar', PrestamosExportController::class)
        ->can('movimientos.prestamos.exportar')->name('movimientos.prestamos.exportar');

    Route::get(
        '/movimientos/devoluciones',
        DevolucionesIndex::class
    )->can('movimientos.devoluciones.ver')->name('movimientos.devoluciones');

    Route::get('/movimientos/devoluciones/exportar', DevolucionesExportController::class)
        ->can('movimientos.devoluciones.exportar')->name('movimientos.devoluciones.exportar');

    Route::get(
        '/historial/movimientos',
        HistorialMovimientosIndex::class
    )->can('historial.movimientos.ver')->name('historial.movimientos');

    Route::get('/historial/movimientos/exportar', HistorialMovimientosExportController::class)
        ->can('historial.movimientos.exportar')->name('historial.movimientos.exportar');

    Route::prefix('taller/atencion')->name('taller.atencion.')->middleware('can:acceder-taller')->group(function (): void {
        Route::get('/', IngresosTallerIndex::class)->can('taller.ingresos.ver')->name('index');
        Route::get('/exportar', IngresosTallerExportController::class)->can('taller.ingresos.exportar')->name('exportar');
        Route::get('/nueva', AtencionTallerDetalle::class)->can('taller.ingresos.crear')->name('nueva');
        Route::get('/{ingreso}/{etapa?}', AtencionTallerDetalle::class)
            ->whereNumber('ingreso')->where('etapa', 'ingreso|servicio|diagnostico|pase|documentos')->can('taller.ingresos.detalle')->name('ver');
    });

    Route::prefix('taller/ingresos')->name('taller.ingresos.')->middleware('can:acceder-taller')->group(function (): void {
        Route::get('/', IngresosTallerIndex::class)->can('taller.ingresos.ver')->name('index');
        Route::redirect('/nuevo', '/taller/ingresos')->can('taller.ingresos.crear')->name('nuevo');
        Route::get('/exportar', IngresosTallerExportController::class)->can('taller.ingresos.exportar')->name('exportar');
        Route::get('/{ingreso}', IngresoTallerFormulario::class)->whereNumber('ingreso')->can('taller.ingresos.detalle')->name('ver');
        Route::get('/{ingreso}/imprimir', [IngresoTallerDocumentoController::class, 'imprimir'])->whereNumber('ingreso')->can('taller.ingresos.imprimir')->name('imprimir');
        Route::get('/{ingreso}/firmado', [IngresoTallerDocumentoController::class, 'descargar'])->whereNumber('ingreso')->can('taller.ingresos.descargar-firmado')->name('firmado');
    });

    Route::prefix('taller/servicio')->name('taller.servicio.')->middleware('can:acceder-taller')->group(function (): void {
        Route::get('/', ServicioTallerIndex::class)->can('taller.servicio.ver')->name('index');
        Route::get('/exportar', ServicioTallerExportController::class)->can('taller.servicio.exportar')->name('exportar');
        Route::get('/{servicio}/imprimir', ServicioTallerDocumentoController::class)->whereNumber('servicio')->can('taller.servicio.imprimir')->name('imprimir');
    });

    Route::prefix('taller/diagnostico')->name('taller.diagnostico.')->middleware('can:acceder-taller')->group(function (): void {
        Route::get('/', DiagnosticoTallerIndex::class)->can('taller.diagnostico.ver')->name('index');
        Route::get('/exportar', DiagnosticosTallerExportController::class)->can('taller.diagnostico.exportar')->name('exportar');
        Route::get('/{servicio}/imprimir', DiagnosticoTallerDocumentoController::class)->whereNumber('servicio')->can('taller.diagnostico.imprimir')->name('imprimir');
    });

    Route::prefix('taller/salidas')->name('taller.salidas.')->middleware('can:acceder-taller')->group(function (): void {
        Route::get('/', SalidasTallerIndex::class)->can('taller.pases.ver')->name('index');
        Route::get('/exportar', PasesSalidaExportController::class)->can('taller.pases.exportar')->name('exportar');
        Route::get('/historial', SalidasTallerIndex::class)->can('taller.pases.historial')->name('historial');
        Route::get('/{pase}/imprimir', PaseSalidaDocumentoController::class)->whereNumber('pase')->can('taller.pases.imprimir')->name('imprimir');
    });

    Route::post('/logout', [LoginController::class, 'destroy'])
        ->name('logout');
});
