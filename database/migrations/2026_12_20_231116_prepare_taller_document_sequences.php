<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLAS = [
        'servicio' => 'servicios_taller',
        'pase_salida' => 'pases_salida',
    ];

    public function up(): void
    {
        Schema::create('taller_consecutivos', function (Blueprint $table): void {
            $table->string('serie', 20)->primary();
            $table->unsignedBigInteger('siguiente_numero');
        });

        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->unsignedBigInteger('consecutivo')->nullable()->unique();
            });
        }

        DB::transaction(function (): void {
            $series = [
                ['serie' => 'ingreso', 'siguiente_numero' => $this->mayorConsecutivoDeIngreso() + 1],
            ];
            foreach (self::TABLAS as $serie => $tabla) {
                DB::table($tabla)->whereNull('consecutivo')->update(['consecutivo' => DB::raw('id')]);
                $series[] = ['serie' => $serie, 'siguiente_numero' => (int) DB::table($tabla)->max('consecutivo') + 1];
            }
            DB::table('taller_consecutivos')->insert($series);
        });
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropUnique(['consecutivo']);
                $table->dropColumn('consecutivo');
            });
        }

        Schema::dropIfExists('taller_consecutivos');
    }

    private function mayorConsecutivoDeIngreso(): int
    {
        $mayor = 0;
        $ingresos = DB::table('ingresos_taller')->select('id', 'folio')->whereNotNull('folio')->lazyById();

        foreach ($ingresos as $ingreso) {
            if (preg_match('/^T-([0-9]+)$/iD', $ingreso->folio, $coincidencias)) {
                $mayor = max($mayor, (int) $coincidencias[1]);
            }
        }

        return $mayor;
    }
};
