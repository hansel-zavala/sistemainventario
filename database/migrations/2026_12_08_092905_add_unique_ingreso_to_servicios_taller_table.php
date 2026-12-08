<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $duplicados = DB::table('servicios_taller')->whereNotNull('ingreso_id')
            ->select('ingreso_id')->groupBy('ingreso_id')->havingRaw('count(*) > 1')->exists();

        if ($duplicados) {
            throw new RuntimeException('Hay ingresos con más de una hoja de servicio. Revisa los vínculos duplicados antes de aplicar esta migración.');
        }

        Schema::table('servicios_taller', function (Blueprint $table): void {
            $table->unique('ingreso_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $tieneIndiceParaLaReferencia = collect(Schema::getIndexes('servicios_taller'))
                ->contains(fn (array $indice): bool => ($indice['columns'][0] ?? null) === 'ingreso_id'
                    && $indice['name'] !== 'servicios_taller_ingreso_id_unique');

            if (! $tieneIndiceParaLaReferencia) {
                Schema::table('servicios_taller', function (Blueprint $table): void {
                    $table->index('ingreso_id');
                });
            }
        }

        Schema::table('servicios_taller', function (Blueprint $table): void {
            $table->dropUnique(['ingreso_id']);
        });
    }
};
