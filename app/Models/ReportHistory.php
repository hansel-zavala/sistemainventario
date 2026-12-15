<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

#[Guarded(['id'])]
class ReportHistory extends Model
{
    protected function casts(): array
    {
        return ['filters' => 'array', 'options' => 'array', 'permissions' => 'array', 'generated_at' => 'immutable_datetime', 'record_count' => 'integer'];
    }

    public function referencia(): string
    {
        return 'REP-'.str_pad((string) $this->id, 7, '0', STR_PAD_LEFT);
    }

    public function extension(): string
    {
        return $this->format === 'excel' ? 'xlsx' : 'pdf';
    }
}
