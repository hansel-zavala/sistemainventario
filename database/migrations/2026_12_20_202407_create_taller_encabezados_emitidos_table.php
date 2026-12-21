<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOCUMENTOS = ['ingresos_taller', 'servicios_taller', 'diagnosticos_taller', 'pases_salida'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $esMySql = Schema::getConnection()->getDriverName() === 'mysql';
        Schema::create('taller_encabezados_emitidos', function (Blueprint $table) use ($esMySql): void {
            $id = $table->char('id', 64)->primary();
            if ($esMySql) {
                $id->charset('ascii')->collation('ascii_bin');
            }
            $table->json('lineas');
            $table->mediumText('logo');
            $table->string('logo_mime', 16);
            $table->string('nombre_jefe', 150);
        });

        foreach (self::DOCUMENTOS as $documento) {
            Schema::table($documento, function (Blueprint $table) use ($esMySql): void {
                $referencia = $table->char('encabezado_emitido_id', 64)->nullable();
                if ($esMySql) {
                    $referencia->charset('ascii')->collation('ascii_bin');
                }
                $table->foreign('encabezado_emitido_id')->references('id')->on('taller_encabezados_emitidos')->restrictOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::DOCUMENTOS as $documento) {
            Schema::table($documento, function (Blueprint $table): void {
                $table->dropForeign(['encabezado_emitido_id']);
                $table->dropColumn('encabezado_emitido_id');
            });
        }
        Schema::dropIfExists('taller_encabezados_emitidos');
    }
};
