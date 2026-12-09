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
        Schema::create('diagnosticos_taller', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('servicio_id')->unique()->constrained('servicios_taller')->restrictOnDelete();
            $table->foreignId('registrado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->date('fecha');
            $table->string('departamento');
            $table->string('tipo_aparato', 100)->nullable();
            $table->string('marca', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('numero_inventario', 100)->nullable();
            $table->string('numero_serie', 100)->nullable();
            $table->string('color', 100)->nullable();
            $table->text('descripcion_equipo')->nullable();
            $table->text('descripcion_fallo');
            $table->string('tecnico_asignado');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diagnosticos_taller');
    }
};
