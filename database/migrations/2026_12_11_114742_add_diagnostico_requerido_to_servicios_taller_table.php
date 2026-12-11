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
        Schema::table('servicios_taller', function (Blueprint $table): void {
            $table->boolean('diagnostico_requerido')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('servicios_taller', function (Blueprint $table): void {
            $table->dropColumn('diagnostico_requerido');
        });
    }
};
