<?php

namespace App\Services\Compartido;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\Rule;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\AutoFilter;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TableExport
{
    public function __construct(private readonly DisenoImpresion $impresion) {}

    /** @param array<string, mixed> $input
     * @param  array<string, string>  $labels
     * @param  array<string, array>  $extraRules
     * @return array<string, mixed>
     */
    public function validate(array $input, array $labels, array $extraRules = []): array
    {
        return Validator::make($input, [
            'buscar' => ['nullable', 'string', 'max:200'],
            'sortColumn' => ['nullable', Rule::in(array_keys($labels))],
            'sortDirection' => ['nullable', Rule::in(['asc', 'desc'])],
            'columns' => ['required', 'array', 'min:1', 'max:'.count($labels)],
            'columns.*' => ['required', 'string', 'distinct', Rule::in(array_keys($labels))],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...(! empty($input['desde']) ? ['after_or_equal:desde'] : [])],
            'format' => ['nullable', Rule::in(['xlsx', 'csv', 'print'])],
            ...$extraRules,
        ], [
            'hasta.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            'columns.required' => 'Seleccione al menos una columna.',
            'columns.min' => 'Seleccione al menos una columna.',
        ])->validate();
    }

    /** @param Builder<Model> $query
     * @param  array<string, string>  $labels
     * @param  array<string, mixed>  $filters
     * @param  callable(Model, array<int, string>): array<int, string>  $row
     * @param  array{lineas: list<string>, logo: string, mime: string}|null  $encabezado
     */
    public function response(Builder $query, array $labels, array $filters, callable $row, string $title, string $filename, string $emptyMessage = 'No se encontraron registros con estos filtros.', ?array $encabezado = null): View|StreamedResponse
    {
        return $this->respondWithRows($labels, $filters, fn (array $columns): LazyCollection => $query->lazy(500)
            ->map(fn ($item): array => $row($item, $columns)), $title, $filename, $emptyMessage, encabezado: $encabezado);
    }

    /**
     * @param  callable(list<string>): LazyCollection<int, list<string>>  $makeRows
     * @param  array{lineas: list<string>, logo: string, mime: string}|null  $encabezado
     */
    public function respondWithRows(array $labels, array $filters, callable $makeRows, string $title, string $filename, string $emptyMessage = 'No se encontraron registros con estos filtros.', string $dateLabel = 'Fecha de registro', ?array $encabezado = null): View|StreamedResponse
    {
        $columns = array_values(array_intersect(array_keys($labels), $filters['columns']));
        $headers = array_map(fn (string $column): string => $labels[$column], $columns);
        $format = $filters['format'] ?? 'csv';

        if ($format === 'print') {
            $diseno = $this->impresion->para($filters);

            return view('components.tablas.data-table-print', [
                'diseno' => $diseno,
                'headers' => $headers,
                'title' => $diseno['titulo'] ?? $title,
                'emptyMessage' => $emptyMessage,
                'rows' => $makeRows($columns),
                'desde' => $filters['desde'] ?? null,
                'hasta' => $filters['hasta'] ?? null,
                'dateLabel' => $dateLabel,
                'encabezado' => $encabezado,
            ]);
        }

        $excel = $format === 'xlsx' ? new DisenoXlsx($this->impresion->para($filters)) : null;

        return response()->streamDownload(function () use ($excel, $makeRows, $headers, $columns, $encabezado): void {
            if ($excel !== null) {
                $this->escribirXlsx($excel, $headers, $makeRows($columns), $encabezado);

                return;
            }

            $output = fopen('php://output', 'wb');
            try {
                fwrite($output, "\xEF\xBB\xBF");
                foreach ($encabezado['lineas'] ?? [] as $linea) {
                    fputcsv($output, array_pad($this->protegerCsv([$linea]), count($headers), ''), ',', '"', '');
                }
                fputcsv($output, $headers, ',', '"', '');
                foreach ($makeRows($columns) as $row) {
                    fputcsv($output, $this->protegerCsv($row), ',', '"', '');
                }
            } finally {
                fclose($output);
            }
        }, $filename.'-'.now()->format('Y-m-d-His').'.'.$format, [
            'Content-Type' => $format === 'xlsx' ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<string>>  $rows
     * @param  array{lineas: list<string>, logo: string, mime: string}|null  $encabezado
     */
    private function escribirXlsx(DisenoXlsx $excel, array $headers, iterable $rows, ?array $encabezado): void
    {
        $archivo = $encabezado === null ? 'php://output' : tempnam(sys_get_temp_dir(), 'inventario-xlsx-');
        if ($archivo === false) {
            throw new RuntimeException('No se pudo preparar la exportación de Excel.');
        }

        try {
            $writer = $excel->writer;
            $writer->openToFile($archivo);
            try {
                $excel->iniciar($encabezado['lineas'] ?? [], count($headers));
                $inicio = $excel->columnas($headers);
                $total = 0;
                foreach ($rows as $row) {
                    $excel->fila($this->filaXlsx($row), $total++);
                }
                $writer->getCurrentSheet()->setAutoFilter(new AutoFilter(0, $inicio, count($headers) - 1, $inicio + $total));
                $excel->cerrarContenido();
            } finally {
                $writer->close();
            }

            if ($encabezado !== null) {
                $excel->insertarLogo($archivo, $encabezado);
                readfile($archivo);
            }
        } finally {
            if ($encabezado !== null) {
                unlink($archivo);
            }
        }
    }

    /** @param list<string> $values */
    private function filaXlsx(array $values): Row
    {
        return new Row(array_map(fn (string $value): StringCell => new StringCell($value, null), $values));
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function protegerCsv(array $values): array
    {
        return array_map(
            fn (string $value): string => preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value) ? "'".$value : $value,
            $values,
        );
    }
}
