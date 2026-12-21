<?php

namespace App\Services\Taller\Salidas;

use App\Services\Taller\HojasServicioTable;

class PasesSalidaTable extends HojasServicioTable
{
    protected const DOCUMENT_RELATION = 'paseSalida';

    protected const STATUS_COLUMN = 'pase_salida_exists';

    protected const INCLUIR_FOLIO_PASE = true;

    public const COLUMNS = [...parent::COLUMNS, 'numero_pase' => 'Folio del pase', self::STATUS_COLUMN => 'Estado del pase'];

    public const STATES = [
        self::PENDING_STATE => 'Pendiente',
        'registrado' => 'Emitido',
    ];

    public const FILTER_MESSAGES = [
        ...parent::FILTER_MESSAGES,
        'estado.in' => 'Seleccione un estado de pase válido.',
    ];
}
