<?php

declare(strict_types=1);

namespace App\Services\Reportes;

use App\Models\IngresoTaller;
use App\Models\User;
use App\Services\Taller\Ingresos\IngresosTallerTable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final readonly class ReporteTaller extends Reporte implements ReporteExportable
{
    /** @return array<string, string> */
    public static function titulos(): array
    {
        return self::titulosPorClave(self::definiciones());
    }

    /** @return array<string, array{0: string, ...}> */
    private static function definiciones(): array
    {
        $equipo = ['tipo' => 'Tipo de equipo', 'marca' => 'Marca', 'modelo' => 'Modelo', 'inventario' => 'N.º de inventario'];
        $ingreso = ['folio' => 'Ingreso', 'fecha' => 'Fecha de ingreso', 'departamento' => 'Procedencia', 'entregado_por' => 'Entregado por', 'tecnico' => 'Técnico receptor',
            ...$equipo, 'falla' => 'Falla reportada', 'documento' => 'Estado documental', 'etapa' => 'Etapa de atención'];
        $detalle = ['departamento' => 'Departamento', 'tecnico' => 'Técnico', 'fecha' => 'Inicio', 'folio' => 'Ingreso', 'servicio' => 'Servicio',
            'entrega' => 'Entrega', 'diagnostico' => 'Diagnóstico', 'fecha_diagnostico' => 'Fecha de diagnóstico', ...$equipo, 'falla' => 'Falla reportada', 'trabajo' => 'Trabajo realizado', 'resultado' => 'Diagnóstico realizado'];
        $todos = ['taller.ingresos', 'taller.servicio', 'taller.diagnostico'];

        return [
            'taller.ingresos' => ['Ingresos de taller', 'Distingue la firma del ingreso de la etapa de atención técnica.', ['taller.ingresos'], $ingreso],
            'taller.servicios' => ['Hojas de servicio', 'Consulta las hojas por fecha de entrega, con o sin ingreso vinculado.', ['taller.servicio'], [
                'servicio' => 'Servicio', 'folio' => 'Ingreso', 'departamento' => 'Departamento', 'usuario' => 'Solicitante', ...$equipo,
                'falla' => 'Falla reportada', 'trabajo' => 'Trabajo realizado', 'tecnico' => 'Técnico asignado', 'fecha' => 'Entrega', 'recepcion' => 'Recepción', 'estado' => 'Estado']],
            'taller.diagnosticos' => ['Diagnósticos técnicos', 'Revisa los diagnósticos registrados por equipo y técnico.', ['taller.diagnostico'], [
                'diagnostico' => 'Diagnóstico', 'servicio' => 'N.º de hoja', 'fecha' => 'Fecha', 'departamento' => 'Departamento', ...$equipo, 'resultado' => 'Diagnóstico realizado', 'tecnico' => 'Técnico responsable', 'estado' => 'Estado']],
            'taller.pendientes' => ['Atenciones pendientes', 'Identifica ingresos sin iniciar o incompletos según su etapa actual.', ['taller.ingresos'], $ingreso],
            'taller.historial' => ['Historial técnico por equipo', 'Selecciona un equipo para consultar sus ingresos emitidos y documentos vinculados por fecha de ingreso.', $todos, $detalle],
            'taller.tecnicos' => ['Atenciones por técnico', 'Una atención por caso iniciado en el período. Se agrupa por nombre del técnico asignado o, en su ausencia, del receptor.', $todos, [
                'cantidad' => 'Casos del técnico', ...$detalle]],
            'departamentos.atenciones' => ['Atenciones por departamento', 'Cuenta una vez cada ingreso emitido con sus documentos y cada servicio independiente, según la fecha de inicio.', $todos, [
                'cantidad' => 'Casos del departamento', ...$detalle]],
        ];

    }

    /** @return list<self> */
    public static function catalogo(User $usuario): array
    {
        $definiciones = self::definiciones();
        $reportes = [];
        foreach ($definiciones as $clave => [$nombre,$descripcion,$origenes,$columnas]) {
            $categoria = explode('.', $clave)[0];
            $permisos = ['acceder-taller', ...array_map(static fn (string $origen): string => $origen.'.ver', $origenes)];
            if (in_array('taller.ingresos', $origenes, true)) {
                $permisos[] = 'taller.ingresos.detalle';
            }
            $reportes[] = new self($clave, $nombre, $descripcion, $categoria, $categoria === 'taller' ? 'tools' : 'building', $permisos, $columnas,
                palabrasClave: array_values($columnas), formatos: self::formatosAutorizados($usuario, $origenes), historico: true);
        }

        return $reportes;
    }

    public function filtros(array $seleccion): array
    {
        $consulta = new ConsultaTaller($this->clave);
        $campo = static fn (string $etiqueta, array $opciones): array => compact('etiqueta', 'opciones');
        if ($this->clave === 'taller.historial') {
            return ['equipo' => $campo('Equipo (obligatorio)', $consulta->equipos())];
        }
        $campos = [];
        foreach (['departamento' => 'Departamento', 'tipo' => 'Tipo de equipo', 'tecnico' => 'Técnico'] as $clave => $nombre) {
            $campos[$clave] = $campo($nombre, $consulta->opciones($clave));
        }
        if (in_array($this->clave, ['taller.ingresos', 'taller.pendientes'], true)) {
            $campos['filtroEstado'] = $campo('Estado documental', IngresoTaller::ESTADOS_INGRESO);
            if ($this->clave === 'taller.pendientes') {
                $campos['etapaAtencion'] = $campo('Etapa pendiente', IngresosTallerTable::ETAPAS_ATENCION);
            } else {
                $campos['estadoAtencion'] = $campo('Estado de atención', IngresosTallerTable::ESTADOS_ATENCION);
            }
        }
        if ($this->clave === 'taller.servicios') {
            $campos['vinculo'] = $campo('Ingreso relacionado', ['con' => 'Con ingreso', 'sin' => 'Sin ingreso']);
        }

        return $campos;
    }

    public function reglas(array $campos, ?string $desde = null): array
    {
        $reglas = parent::reglas($campos, $desde);
        if ($this->clave === 'taller.historial') {
            array_unshift($reglas['filtros.equipo'], 'required');
        }

        return $reglas;
    }

    public function vistaPrevia(array $filtros): LengthAwarePaginator
    {
        $consulta = new ConsultaTaller($this->clave);

        return $consulta->query($filtros)->paginate(15)->through($consulta->fila(...));
    }

    public function filas(array $filtros): iterable
    {
        $consulta = new ConsultaTaller($this->clave);

        return $consulta->query($filtros)->lazy(500)->map($consulta->fila(...));
    }
}
