<?php

declare(strict_types=1);

namespace App\Services\Compartido;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OpcionesDisenoExportaciones
{
    public const PLANTILLAS = [
        'institucional' => [
            'nombre' => 'Institucional', 'descripcion' => 'Usa el color del encabezado y alterna filas en un tono suave.',
            'fondo' => null, 'alterno' => null, 'borde' => '#dce3ec', 'cuadricula' => false,
        ],
        'moderno' => [
            'nombre' => 'Moderno', 'descripcion' => 'Azul oscuro, filas azuladas y mayor separación.',
            'fondo' => '#16385e', 'alterno' => '#edf3fa', 'borde' => '#ffffff', 'cuadricula' => false,
        ],
        'minimalista' => [
            'nombre' => 'Minimalista', 'descripcion' => 'Fondo blanco con líneas horizontales suaves.',
            'fondo' => '#f1f3f5', 'alterno' => '#ffffff', 'borde' => '#e1e5ea', 'cuadricula' => false,
        ],
        'clasico' => [
            'nombre' => 'Clásico', 'descripcion' => 'Encabezado gris y bordes en todas las celdas.',
            'fondo' => '#d4d7db', 'alterno' => '#ffffff', 'borde' => '#858b93', 'cuadricula' => true,
        ],
        'ejecutivo' => [
            'nombre' => 'Ejecutivo', 'descripcion' => 'Encabezado grafito y filas alternas en gris.',
            'fondo' => '#353940', 'alterno' => '#f0f1f2', 'borde' => '#d5d8dc', 'cuadricula' => false,
        ],
        'ahorro-tinta' => [
            'nombre' => 'Ahorro de tinta', 'descripcion' => 'Texto negro, bordes finos y sin rellenos.',
            'fondo' => '#ffffff', 'alterno' => '#ffffff', 'borde' => '#505050', 'cuadricula' => true,
        ],
    ];

    public const PAPELES = [
        'carta' => ['nombre' => 'Carta', 'ancho' => 215.9, 'alto' => 279.4],
        'a4' => ['nombre' => 'A4', 'ancho' => 210, 'alto' => 297],
        'oficio' => ['nombre' => 'Oficio', 'ancho' => 215.9, 'alto' => 330.2],
        'legal' => ['nombre' => 'Legal', 'ancho' => 215.9, 'alto' => 355.6],
    ];

    public const INICIALES = [
        'encabezado' => [
            'lineas' => EncabezadoExportacion::LINEAS_INICIALES,
            'mostrarLogo' => true, 'tamanoLogo' => 54, 'primeraLineaNegrita' => true,
            'tamanoTexto' => 12, 'distribucion' => 'izquierda', 'color' => '#243746',
            'mostrarLinea' => true, 'grosorLinea' => 1, 'colorLinea' => '#243746',
        ],
        'titulos' => [
            'personalizados' => [], 'tamano' => 16, 'alineacion' => 'centro',
            'negrita' => true, 'color' => '#243746',
        ],
        'pie' => [
            'mostrar' => false, 'texto' => '', 'alineacion' => 'centro', 'tamano' => 10,
            'color' => '#243746', 'mostrarLinea' => false, 'numeracion' => false,
            'fecha' => false, 'hora' => false, 'usuario' => false, 'filtros' => false,
        ],
        'tablas' => ['plantilla' => 'institucional'],
        'firmas' => [
            'activas' => false, 'responsables' => [], 'alineacion' => 'centro',
            'espacio' => 20, 'todas' => true, 'documentos' => [],
        ],
        'pagina' => [
            'papel' => 'carta', 'orientacion' => 'horizontal',
            'superior' => 12, 'inferior' => 12, 'izquierdo' => 12, 'derecho' => 12,
        ],
    ];

    public function __construct(private readonly CatalogoExportaciones $catalogo) {}

    /**
     * @param  array<string, mixed>  $opciones
     * @return array<string, array<string, mixed>>
     */
    public function validar(array $opciones): array
    {
        $documentos = $this->catalogo->todas();
        $alineacion = 'required|string|in:izquierda,centro,derecha';
        $color = 'required|string|regex:/^#[0-9a-fA-F]{6}$/D';
        $reglas = ['diseno' => 'required|array:'.implode(',', array_keys(self::INICIALES))];
        foreach (self::INICIALES as $seccion => $campos) {
            $reglas["diseno.$seccion"] = 'required|array:'.implode(',', array_keys($campos));
            foreach ($campos as $campo => $inicial) {
                if (is_array($inicial) && ! is_array($opciones[$seccion][$campo] ?? null)) {
                    throw ValidationException::withMessages(["diseno.$seccion.$campo" => 'Se esperaba una lista de valores.']);
                }

                if (is_bool($inicial)) {
                    $reglas["diseno.$seccion.$campo"] = 'required|boolean:strict';
                }
            }
        }

        Validator::make(['diseno' => $opciones], [
            ...$reglas,
            'diseno.encabezado.lineas' => 'required|list|max:'.EncabezadoExportacion::MAX_LINEAS,
            'diseno.encabezado.lineas.*' => ['string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/u'],
            'diseno.encabezado.tamanoLogo' => 'required|integer:strict|between:20,160',
            'diseno.encabezado.tamanoTexto' => 'required|integer:strict|between:8,24',
            'diseno.encabezado.distribucion' => $alineacion,
            'diseno.encabezado.color' => $color,
            'diseno.encabezado.grosorLinea' => 'required|integer:strict|between:1,5',
            'diseno.encabezado.colorLinea' => $color,
            'diseno.titulos.personalizados' => 'present|array|max:'.count($documentos),
            'diseno.titulos.personalizados.*' => 'nullable|string|max:120',
            'diseno.titulos.tamano' => 'required|integer:strict|between:8,36',
            'diseno.titulos.alineacion' => $alineacion,
            'diseno.titulos.color' => $color,
            'diseno.pie.texto' => 'present|string|max:960',
            'diseno.pie.alineacion' => $alineacion,
            'diseno.pie.tamano' => 'required|integer:strict|between:8,18',
            'diseno.pie.color' => $color,
            'diseno.tablas.plantilla' => ['required', 'string', Rule::in(array_keys(self::PLANTILLAS))],
            'diseno.firmas.responsables' => 'present|list|max:3',
            'diseno.firmas.responsables.*' => 'required|array:activa,nombre,cargo,responsabilidad',
            'diseno.firmas.responsables.*.activa' => 'required|boolean:strict',
            'diseno.firmas.responsables.*.nombre' => 'required|string|max:120',
            'diseno.firmas.responsables.*.cargo' => 'required|string|max:120',
            'diseno.firmas.responsables.*.responsabilidad' => 'nullable|string|max:120',
            'diseno.firmas.alineacion' => $alineacion,
            'diseno.firmas.espacio' => 'required|integer:strict|between:5,60',
            'diseno.firmas.documentos' => 'present|list|max:'.count($documentos),
            'diseno.firmas.documentos.*' => ['required', 'string', 'distinct', Rule::in(array_keys(array_filter(
                $documentos, static fn (array $documento): bool => ! $documento['firmasPropias']
            )))],
            'diseno.pagina.papel' => ['required', 'string', Rule::in(array_keys(self::PAPELES))],
            'diseno.pagina.orientacion' => 'required|string|in:vertical,horizontal',
            'diseno.pagina.superior' => 'required|integer:strict|between:5,40',
            'diseno.pagina.inferior' => 'required|integer:strict|between:5,40',
            'diseno.pagina.izquierdo' => 'required|integer:strict|between:5,40',
            'diseno.pagina.derecho' => 'required|integer:strict|between:5,40',
        ])->validate();

        if (trim(implode('', $opciones['encabezado']['lineas'])) === '') {
            throw ValidationException::withMessages(['diseno.encabezado.lineas' => 'Escribe al menos una línea.']);
        }

        $titulos = $opciones['titulos']['personalizados'];
        if (array_filter($titulos, CatalogoExportaciones::tituloDeTaller(...), ARRAY_FILTER_USE_KEY) !== []) {
            throw ValidationException::withMessages(['diseno.titulos.personalizados' => 'Los títulos de Taller se gestionan por separado.']);
        }
        if (array_diff_key($titulos, $documentos) !== []) {
            throw ValidationException::withMessages(['diseno.titulos.personalizados' => 'La exportación no existe.']);
        }

        $opciones['titulos']['personalizados'] = array_filter(
            array_map(static fn (?string $titulo): string => trim($titulo ?? ''), $titulos),
            static fn (string $titulo): bool => $titulo !== '',
        );

        foreach ($opciones['firmas']['responsables'] as $indice => $firma) {
            $opciones['firmas']['responsables'][$indice]['responsabilidad'] = trim($firma['responsabilidad'] ?? '');
        }

        return $opciones;
    }
}
