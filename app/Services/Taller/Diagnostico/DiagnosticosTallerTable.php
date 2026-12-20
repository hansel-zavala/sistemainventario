<?php

namespace App\Services\Taller\Diagnostico;

use App\Services\Taller\HojasServicioTable;

class DiagnosticosTallerTable extends HojasServicioTable
{
    protected const DOCUMENT_RELATION = 'diagnostico';

    protected const STATUS_COLUMN = 'diagnostico_exists';

    protected const PENDING_STATE = 'sin_diagnostico';

    public const COLUMNS = [...parent::COLUMNS, self::STATUS_COLUMN => 'Diagnóstico'];

    public const STATES = [
        self::PENDING_STATE => 'Sin diagnóstico',
        'registrado' => 'Registrado',
    ];

    public const FILTER_MESSAGES = [
        ...parent::FILTER_MESSAGES,
        'estado.in' => 'Seleccione un estado de diagnóstico válido.',
    ];
}
