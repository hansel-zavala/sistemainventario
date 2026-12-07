<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('servicios_taller', function (Blueprint $table): void {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('ingreso_id')->nullable()->constrained('ingresos_taller')->nullOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('departamento');
            $table->string('usuario');
            $table->dateTime('entrega_en');
            $table->string('tipo_aparato', 100)->nullable();
            $table->string('marca', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('numero_inventario', 100)->nullable();
            $table->string('numero_serie', 100)->nullable();
            $table->text('descripcion_equipo')->nullable();
            $table->text('falla_reportada')->nullable();
            $table->text('accesorios')->nullable();
            $table->text('trabajo_realizado');
            $table->string('tecnico_asignado');
            $table->string('recibido_por')->nullable();
            $table->dateTime('recepcion_en')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('servicios_taller');
    }
};
