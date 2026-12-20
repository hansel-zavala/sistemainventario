<?php

namespace App\Http\Controllers;

use App\Services\Administracion\Usuarios\UsuariosTable;
use App\Services\Catalogos\CategoriasTable;
use App\Services\Catalogos\DepartamentosTable;
use App\Services\Catalogos\MarcasTable;
use App\Services\Catalogos\TiposEquipoTable;
use App\Services\Catalogos\UnidadesMedidaTable;
use App\Services\Compartido\EncabezadoExportacion;
use App\Services\Compartido\TableExport;
use App\Services\Inventario\Herramientas\HerramientasTable;
use App\Services\Inventario\Insumos\InsumosTable;
use App\Services\Inventario\Tintas\TintasTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryExportController extends Controller
{
    public function __invoke(Request $request, TableExport $export, EncabezadoExportacion $encabezado, string $module): View|StreamedResponse
    {
        abort_unless($request->user()?->activo, 403);
        [$table, $title] = match ($module) {
            'herramientas' => [app(HerramientasTable::class), 'Herramientas'],
            'insumos' => [app(InsumosTable::class), 'Insumos'],
            'tintas' => [app(TintasTable::class), 'Tintas'],
            'categorias' => [app(CategoriasTable::class), 'Categorías'],
            'tipos-equipo' => [app(TiposEquipoTable::class), 'Tipos de equipo'],
            'marcas' => [app(MarcasTable::class), 'Marcas'],
            'departamentos' => [app(DepartamentosTable::class), 'Departamentos'],
            'unidades-medida' => [app(UnidadesMedidaTable::class), 'Unidades de medida'],
            'usuarios' => [app(UsuariosTable::class), 'Usuarios'],
            default => abort(404),
        };
        $filters = $table->validate($request->query());

        return $export->response(
            $table->query($filters), $table::COLUMNS, $filters, $table::row(...),
            $title, $module,
            encabezado: in_array($module, ['herramientas', 'insumos', 'tintas'], true) ? $encabezado->leer() : null,
        );
    }
}
